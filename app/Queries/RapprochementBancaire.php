<?php

namespace App\Queries;

use App\Enums\StatutPiece;
use App\Models\Compte;
use App\Models\LigneEcriture;
use App\Models\LigneReleve;
use App\Support\Montant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Lectures du rapprochement bancaire d'un compte de trésorerie : lignes non
 * pointées de part et d'autre, propositions automatiques et état de
 * rapprochement à une date.
 */
class RapprochementBancaire
{
    /**
     * Lignes de relevé non rapprochées, jusqu'à une date.
     *
     * @return Builder<LigneReleve>
     */
    public function releveNonRapproche(Compte $compte, ?CarbonImmutable $jusquau = null): Builder
    {
        return LigneReleve::query()
            ->where('compte_id', $compte->id)
            ->whereNull('rapprochement_id')
            ->when($jusquau, fn ($q) => $q->where('date', '<=', $jusquau->toDateString()))
            ->orderBy('date')
            ->orderBy('id');
    }

    /**
     * Lignes d'écritures validées du compte, non rapprochées, entre deux dates.
     *
     * @return Builder<LigneEcriture>
     */
    public function comptabiliteNonRapprochee(Compte $compte, ?CarbonImmutable $depuis = null, ?CarbonImmutable $jusquau = null): Builder
    {
        return LigneEcriture::query()
            ->with(['ecriture:id,date,numero,libelle,reference,journal_id,exercice_id', 'ecriture.journal:id,code'])
            ->join('ecritures', 'ecritures.id', '=', 'lignes_ecriture.ecriture_id')
            ->where('lignes_ecriture.compte_id', $compte->id)
            ->where('ecritures.organisation_id', $compte->organisation_id)
            ->where('ecritures.statut', StatutPiece::Validee)
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))
                ->from('rapprochement_ligne_ecriture as r')
                ->whereColumn('r.ligne_ecriture_id', 'lignes_ecriture.id'))
            ->when($depuis, fn ($q) => $q->where('ecritures.date', '>=', $depuis->toDateString()))
            ->when($jusquau, fn ($q) => $q->where('ecritures.date', '<=', $jusquau->toDateString()))
            ->orderBy('ecritures.date')
            ->orderBy('lignes_ecriture.id')
            ->select('lignes_ecriture.*');
    }

    /**
     * Rapprochements proposés : une ligne de relevé et une ligne d'écriture de
     * même montant, à quelques jours d'écart. Les meilleures paires d'abord
     * (date la plus proche, référence ou libellé communs), chaque ligne au
     * plus une fois.
     *
     * @return list<array{ligne_releve_id: int, ligne_ecriture_id: int, ecart_jours: int, score: int}>
     */
    public function propositions(Compte $compte, ?int $toleranceJours = null): array
    {
        $tolerance = $toleranceJours ?? (int) config('releves.tolerance_jours', 10);
        $releve = $this->releveNonRapproche($compte)->get();

        if ($releve->isEmpty()) {
            return [];
        }

        $ecriture = $this->comptabiliteNonRapprochee(
            $compte,
            $releve->min('date')->subDays($tolerance),
            $releve->max('date')->addDays($tolerance),
        )->get();

        /** @var Collection<int, Collection<int, LigneEcriture>> $parMontant */
        $parMontant = $ecriture->groupBy(fn (LigneEcriture $l) => self::montantEcriture($l));
        $paires = [];

        foreach ($releve as $lr) {
            foreach ($parMontant->get(self::montantReleve($lr), []) as $le) {
                $ecart = (int) abs($lr->date->diffInDays($le->ecriture->date));

                if ($ecart > $tolerance) {
                    continue;
                }

                $paires[] = [
                    'ligne_releve_id' => $lr->id,
                    'ligne_ecriture_id' => $le->id,
                    'ecart_jours' => $ecart,
                    'score' => 100 - 5 * $ecart + $this->ressemblance($lr, $le),
                ];
            }
        }

        usort($paires, fn ($a, $b) => [$b['score'], $a['ligne_releve_id']] <=> [$a['score'], $b['ligne_releve_id']]);

        $prisesReleve = [];
        $prisesEcriture = [];
        $retenues = [];

        foreach ($paires as $paire) {
            if (isset($prisesReleve[$paire['ligne_releve_id']]) || isset($prisesEcriture[$paire['ligne_ecriture_id']])) {
                continue;
            }

            $prisesReleve[$paire['ligne_releve_id']] = true;
            $prisesEcriture[$paire['ligne_ecriture_id']] = true;
            $retenues[] = $paire;
        }

        return $retenues;
    }

    /**
     * État de rapprochement à une date : le solde comptable, corrigé des
     * opérations non encore pointées de part et d'autre, doit redonner le
     * solde du relevé. Les suspens comptables partent du premier relevé
     * importé : les opérations antérieures sont réputées déjà rapprochées.
     *
     * @return array{date: string, solde_comptable: int, suspens_comptables: int, suspens_bancaires: int, solde_rapproche: int, solde_releve: int|null, ecart: int|null}
     */
    public function etat(Compte $compte, CarbonImmutable $date, ?int $soldeReleve): array
    {
        $soldeComptable = Mouvements::centimesSignes((string) DB::table('lignes_ecriture')
            ->join('ecritures', 'ecritures.id', '=', 'lignes_ecriture.ecriture_id')
            ->where('lignes_ecriture.compte_id', $compte->id)
            ->where('ecritures.statut', StatutPiece::Validee->value)
            ->where('ecritures.date', '<=', $date->toDateString())
            ->value(DB::raw('COALESCE(SUM(lignes_ecriture.debit - lignes_ecriture.credit), 0)')));

        $debut = DB::table('releves')->where('compte_id', $compte->id)->min('date_debut');

        $suspensComptables = $this->comptabiliteNonRapprochee($compte, $debut ? CarbonImmutable::parse($debut) : null, $date)
            ->get()
            ->sum(fn (LigneEcriture $l) => self::montantEcriture($l));

        $suspensBancaires = $this->releveNonRapproche($compte, $date)
            ->get()
            ->sum(fn (LigneReleve $l) => self::montantReleve($l));

        $soldeRapproche = $soldeComptable - $suspensComptables + $suspensBancaires;

        return [
            'date' => $date->toDateString(),
            'solde_comptable' => $soldeComptable,
            'suspens_comptables' => $suspensComptables,
            'suspens_bancaires' => $suspensBancaires,
            'solde_rapproche' => $soldeRapproche,
            'solde_releve' => $soldeReleve,
            'ecart' => $soldeReleve === null ? null : $soldeReleve - $soldeRapproche,
        ];
    }

    public static function montantEcriture(LigneEcriture $ligne): int
    {
        return Montant::enCentimes($ligne->debit) - Montant::enCentimes($ligne->credit);
    }

    public static function montantReleve(LigneReleve $ligne): int
    {
        return Mouvements::centimesSignes((string) $ligne->montant);
    }

    /**
     * Bonus quand la référence du relevé (n° de chèque, de virement) figure
     * dans l'écriture, ou quand les libellés partagent des mots.
     */
    private function ressemblance(LigneReleve $lr, LigneEcriture $le): int
    {
        $texteEcriture = mb_strtolower(implode(' ', array_filter([$le->ecriture->reference, $le->ecriture->libelle, $le->libelle])));

        if ($lr->reference !== null && mb_strlen($lr->reference) >= 3 && str_contains($texteEcriture, mb_strtolower($lr->reference))) {
            return 30;
        }

        $mots = fn (string $t) => array_filter(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($t)) ?: [], fn ($m) => mb_strlen($m) >= 4);
        $communs = array_intersect($mots($lr->libelle.' '.$lr->reference), $mots($texteEcriture));

        return min(20, 5 * count(array_unique($communs)));
    }
}
