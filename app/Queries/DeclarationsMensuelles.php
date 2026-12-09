<?php

namespace App\Queries;

use App\Enums\Referentiel;
use App\Enums\StatutPiece;
use App\Enums\TypeJournal;
use App\Models\Organisation;
use App\Models\Periode;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Déclarations fiscales du mois préparées depuis la comptabilité, prêtes à
 * recopier sur la plateforme de la DGI : TVA, retenues à la source et
 * acompte d'impôt sur les bénéfices (ISB).
 *
 * Seules les écritures validées du mois comptent. Aucun dépôt ni écriture
 * n'est produit. Taux, comptes et échéance viennent de config/fiscalite.php
 * et sont à confirmer.
 *
 * Tous les montants sont en centimes.
 */
class DeclarationsMensuelles
{
    public function __construct(private DeclarationTva $tva) {}

    /**
     * @return array{
     *     echeance: string,
     *     declarations: list<array{code: string, titre: string, applicable: bool, motif: string|null, lignes: list<array{libelle: string, compte: string|null, base: int|null, taux: string|null, montant: int}>, a_payer: int, a_confirmer: list<string>}>,
     *     total: int
     * }
     */
    public function handle(Organisation $organisation, Periode $periode): array
    {
        $declarations = [
            $this->declarationTva($organisation, $periode),
            $this->retenues($organisation, $periode),
            $this->acompteIsb($organisation, $periode),
        ];

        return [
            'echeance' => $periode->date_fin->addDay()->day((int) config('fiscalite.jour_echeance', 15))->toDateString(),
            'declarations' => $declarations,
            'total' => array_sum(array_column($declarations, 'a_payer')),
        ];
    }

    /**
     * @return array{code: string, titre: string, applicable: bool, motif: string|null, lignes: list<array{libelle: string, compte: string|null, base: int|null, taux: string|null, montant: int}>, a_payer: int, a_confirmer: list<string>}
     */
    private function declarationTva(Organisation $organisation, Periode $periode): array
    {
        if (! $organisation->assujetti_tva) {
            return $this->nonApplicable('tva', 'TVA', 'Organisation non assujettie à la TVA (paramètres de l\'organisation).');
        }

        $d = $this->tva->handle($organisation, $periode);
        $lignes = [];

        foreach ($d['par_taux'] as $t) {
            $lignes[] = $this->ligne("Opérations taxables {$t['libelle']}", null, $this->arrondi($t['montant']), base: $this->arrondi($t['base']), taux: $t['taux']);
        }

        foreach ($d['exonerees'] as $e) {
            if ($e['ventes'] !== 0) {
                $lignes[] = $this->ligne("Opérations exonérées {$e['libelle']}", null, 0, base: $this->arrondi($e['ventes']));
            }
        }

        $lignes[] = $this->ligne('TVA facturée (collectée)', '443', $this->arrondi($d['total_collectee']));
        $lignes[] = $this->ligne('TVA récupérable (déductible)', '445', $this->arrondi($d['total_deductible']));

        if ($d['credit_anterieur'] > 0) {
            $lignes[] = $this->ligne('Crédit de TVA du mois précédent', DeclarationTva::COMPTE_CREDIT, $this->arrondi($d['credit_anterieur']));
        }

        if ($d['credit_a_reporter'] > 0) {
            $lignes[] = $this->ligne('Crédit de TVA à reporter', DeclarationTva::COMPTE_CREDIT, $this->arrondi($d['credit_a_reporter']));
        }

        $aConfirmer = [];

        if ($d['non_ventile'] !== 0) {
            $aConfirmer[] = 'Une partie de la TVA facturée n\'a pas de code de taxe : la ventilation par taux est incomplète.';
        }

        return [
            'code' => 'tva',
            'titre' => 'TVA',
            'applicable' => true,
            'motif' => null,
            'lignes' => $lignes,
            'a_payer' => $this->arrondi($d['a_payer']),
            'a_confirmer' => $aConfirmer,
        ];
    }

    /**
     * Retenues comptabilisées au crédit des comptes d'impôts retenus à la
     * source pendant le mois : c'est ce qui est à reverser.
     *
     * @return array{code: string, titre: string, applicable: bool, motif: string|null, lignes: list<array{libelle: string, compte: string|null, base: int|null, taux: string|null, montant: int}>, a_payer: int, a_confirmer: list<string>}
     */
    private function retenues(Organisation $organisation, Periode $periode): array
    {
        /** @var list<string> $prefixes */
        $prefixes = config('fiscalite.retenues.prefixes', ['447']);

        $lignes = $this->lignesDuMois($organisation, $periode)
            ->where(function (Builder $q) use ($prefixes) {
                foreach ($prefixes as $prefixe) {
                    $q->orWhere('c.numero', 'like', $prefixe.'%');
                }
            })
            ->groupBy('c.id', 'c.numero', 'c.libelle')
            ->orderBy('c.numero')
            ->select('c.numero', 'c.libelle')
            ->selectRaw('coalesce(sum(l.credit), 0) as retenu')
            ->get()
            ->map(fn ($r) => $this->ligne($r->libelle, $r->numero, $this->arrondi(Mouvements::centimesSignes((string) $r->retenu))))
            ->filter(fn (array $l) => $l['montant'] !== 0)
            ->values()
            ->all();

        return [
            'code' => 'retenues',
            'titre' => 'Retenues à la source',
            'applicable' => true,
            'motif' => null,
            'lignes' => $lignes,
            'a_payer' => array_sum(array_column($lignes, 'montant')),
            'a_confirmer' => [],
        ];
    }

    /**
     * Acompte d'impôt sur les bénéfices sur le chiffre d'affaires du mois.
     *
     * @return array{code: string, titre: string, applicable: bool, motif: string|null, lignes: list<array{libelle: string, compte: string|null, base: int|null, taux: string|null, montant: int}>, a_payer: int, a_confirmer: list<string>}
     */
    private function acompteIsb(Organisation $organisation, Periode $periode): array
    {
        $titre = 'Acompte ISB (impôt sur les bénéfices)';

        if ($organisation->referentiel === Referentiel::Sycebnl) {
            return $this->nonApplicable('isb', $titre, 'Entité à but non lucratif : pas d\'acompte, sauf activités lucratives imposables (à confirmer).');
        }

        $regime = $organisation->regime_fiscal;

        if ($regime !== null && ! in_array($regime->value, config('fiscalite.isb.regimes', []), true)) {
            return $this->nonApplicable('isb', $titre, "Régime {$regime->label()} : pas d'acompte mensuel (à confirmer).");
        }

        /** @var list<string> $prefixes */
        $prefixes = config('fiscalite.isb.prefixes_chiffre_affaires', ['70']);
        $taux = (string) config('fiscalite.isb.taux_acompte', '1.00');

        $base = Mouvements::centimesSignes((string) $this->lignesDuMois($organisation, $periode)
            ->where(function (Builder $q) use ($prefixes) {
                foreach ($prefixes as $prefixe) {
                    $q->orWhere('c.numero', 'like', $prefixe.'%');
                }
            })
            ->selectRaw('coalesce(sum(l.credit - l.debit), 0) as base')
            ->value('base'));

        $base = max(0, $base);
        $montant = $this->arrondi(intdiv($base * (int) round((float) $taux * 100) + 5000, 10000));

        $aConfirmer = ["Taux de l'acompte ({$taux} %) et assiette (comptes ".implode(', ', $prefixes).') à confirmer.'];

        if ($regime === null) {
            $aConfirmer[] = 'Régime fiscal non renseigné dans les paramètres de l\'organisation.';
        }

        return [
            'code' => 'isb',
            'titre' => $titre,
            'applicable' => true,
            'motif' => null,
            'lignes' => [$this->ligne('Chiffre d\'affaires hors taxe du mois', implode(', ', $prefixes), $montant, base: $this->arrondi($base), taux: $taux)],
            'a_payer' => $montant,
            'a_confirmer' => $aConfirmer,
        ];
    }

    /**
     * Lignes validées du mois, hors à-nouveaux.
     */
    private function lignesDuMois(Organisation $organisation, Periode $periode): Builder
    {
        return DB::table('lignes_ecriture as l')
            ->join('ecritures as e', 'e.id', '=', 'l.ecriture_id')
            ->join('journaux as j', 'j.id', '=', 'e.journal_id')
            ->join('comptes as c', 'c.id', '=', 'l.compte_id')
            ->where('e.organisation_id', $organisation->id)
            ->where('e.statut', StatutPiece::Validee->value)
            ->where('j.type', '<>', TypeJournal::ANouveaux->value)
            ->whereBetween('e.date', [$periode->date_debut->toDateString(), $periode->date_fin->toDateString()]);
    }

    /**
     * Arrondi au franc (ou au multiple configuré), en centimes.
     */
    private function arrondi(int $centimes): int
    {
        $pas = max(1, (int) config('fiscalite.arrondi', 1)) * 100;
        $signe = $centimes < 0 ? -1 : 1;

        return $signe * intdiv(abs($centimes) + intdiv($pas, 2), $pas) * $pas;
    }

    /**
     * @return array{libelle: string, compte: string|null, base: int|null, taux: string|null, montant: int}
     */
    private function ligne(string $libelle, ?string $compte, int $montant, ?int $base = null, ?string $taux = null): array
    {
        return ['libelle' => $libelle, 'compte' => $compte, 'base' => $base, 'taux' => $taux, 'montant' => $montant];
    }

    /**
     * @return array{code: string, titre: string, applicable: bool, motif: string|null, lignes: list<array{libelle: string, compte: string|null, base: int|null, taux: string|null, montant: int}>, a_payer: int, a_confirmer: list<string>}
     */
    private function nonApplicable(string $code, string $titre, string $motif): array
    {
        return ['code' => $code, 'titre' => $titre, 'applicable' => false, 'motif' => $motif, 'lignes' => [], 'a_payer' => 0, 'a_confirmer' => []];
    }
}
