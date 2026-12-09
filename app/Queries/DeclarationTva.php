<?php

namespace App\Queries;

use App\Enums\StatutPiece;
use App\Models\Ecriture;
use App\Models\Organisation;
use App\Models\Periode;
use App\Support\Montant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Déclaration mensuelle de TVA calculée sur les écritures validées du mois :
 * TVA facturée (443) moins TVA récupérable (445) et crédit antérieur (4449).
 *
 * Tous les montants sont en centimes.
 */
class DeclarationTva
{
    public const COMPTE_DUE = '4441';

    public const COMPTE_CREDIT = '4449';

    public function __construct(private Mouvements $mouvements) {}

    /**
     * @return array{
     *     collectee: list<array{compte_id: int, numero: string, libelle: string, montant: int}>,
     *     deductible: list<array{compte_id: int, numero: string, libelle: string, montant: int}>,
     *     par_taux: list<array{code: string, libelle: string, taux: string, base: int, montant: int}>,
     *     total_collectee: int,
     *     total_deductible: int,
     *     credit_anterieur: int,
     *     a_payer: int,
     *     credit_a_reporter: int,
     *     non_ventile: int
     * }
     */
    public function handle(Organisation $organisation, Periode $periode): array
    {
        $collectee = $this->soldesParCompte($organisation, $periode, '443', sensCredit: true);
        $deductible = $this->soldesParCompte($organisation, $periode, '445', sensCredit: false);
        $parTaux = $this->parTaux($organisation, $periode);

        $totalCollectee = array_sum(array_column($collectee, 'montant'));
        $totalDeductible = array_sum(array_column($deductible, 'montant'));
        $creditAnterieur = max(0, $this->creditAnterieur($organisation, $periode));
        $solde = $totalCollectee - $totalDeductible - $creditAnterieur;

        return [
            'collectee' => $collectee,
            'deductible' => $deductible,
            'par_taux' => $parTaux,
            'exonerees' => $this->exonerees($organisation, $periode),
            'total_collectee' => $totalCollectee,
            'total_deductible' => $totalDeductible,
            'credit_anterieur' => $creditAnterieur,
            'a_payer' => max(0, $solde),
            'credit_a_reporter' => max(0, -$solde),
            'non_ventile' => $totalCollectee - array_sum(array_column($parTaux, 'montant')),
        ];
    }

    /**
     * Lignes validées du mois, hors liquidation de TVA.
     */
    private function lignes(Organisation $organisation, Periode $periode): Builder
    {
        return DB::table('lignes_ecriture as l')
            ->join('ecritures as e', 'e.id', '=', 'l.ecriture_id')
            ->join('comptes as c', 'c.id', '=', 'l.compte_id')
            ->where('e.organisation_id', $organisation->id)
            ->where('e.statut', StatutPiece::Validee->value)
            ->whereBetween('e.date', [$periode->date_debut->toDateString(), $periode->date_fin->toDateString()])
            ->where(fn ($q) => $q->whereNull('e.nature')->orWhere('e.nature', '<>', Ecriture::NATURE_LIQUIDATION_TVA));
    }

    /**
     * @return list<array{compte_id: int, numero: string, libelle: string, montant: int}>
     */
    private function soldesParCompte(Organisation $organisation, Periode $periode, string $prefixe, bool $sensCredit): array
    {
        $expression = $sensCredit ? 'sum(l.credit - l.debit)' : 'sum(l.debit - l.credit)';

        return $this->lignes($organisation, $periode)
            ->where('c.numero', 'like', $prefixe.'%')
            ->groupBy('c.id', 'c.numero', 'c.libelle')
            ->orderBy('c.numero')
            ->select('c.id', 'c.numero', 'c.libelle')
            ->selectRaw("$expression as montant")
            ->get()
            ->map(fn ($r) => [
                'compte_id' => (int) $r->id,
                'numero' => $r->numero,
                'libelle' => $r->libelle,
                'montant' => Mouvements::centimesSignes((string) $r->montant),
            ])
            ->filter(fn (array $r) => $r['montant'] !== 0)
            ->values()
            ->all();
    }

    /**
     * TVA facturée ventilée par code, avec la base hors taxe.
     *
     * @return list<array{code: string, libelle: string, taux: string, base: int, montant: int}>
     */
    private function parTaux(Organisation $organisation, Periode $periode): array
    {
        return $this->lignes($organisation, $periode)
            ->join('taxes as t', 't.id', '=', 'l.taxe_id')
            ->whereColumn('l.compte_id', 't.compte_collecte_id')
            ->groupBy('t.id', 't.code', 't.libelle', 't.taux')
            ->orderBy('t.code')
            ->select('t.code', 't.libelle', 't.taux')
            ->selectRaw('sum(case when l.credit > 0 then l.base_taxe else -l.base_taxe end) as base')
            ->selectRaw('sum(l.credit - l.debit) as montant')
            ->get()
            ->map(fn ($r) => [
                'code' => $r->code,
                'libelle' => $r->libelle,
                'taux' => $r->taux,
                'base' => Mouvements::centimesSignes((string) $r->base),
                'montant' => Mouvements::centimesSignes((string) $r->montant),
            ])
            ->all();
    }

    /**
     * Solde débiteur du compte de crédit de TVA au début du mois.
     */
    /**
     * Opérations exonérées de la période, par code : ventes (classe 7) et
     * achats (classes 2 et 6), en centimes.
     *
     * @return list<array{code: string, libelle: string, reference_legale: string|null, ventes: int, achats: int}>
     */
    private function exonerees(Organisation $organisation, Periode $periode): array
    {
        return $this->lignes($organisation, $periode)
            ->join('taxes as t', 't.id', '=', 'l.taxe_id')
            ->where('t.categorie', 'exonere')
            ->groupBy('t.id', 't.code', 't.libelle', 't.reference_legale')
            ->orderBy('t.code')
            ->select('t.code', 't.libelle', 't.reference_legale')
            ->selectRaw("coalesce(sum(case when c.numero like '7%' then l.credit - l.debit else 0 end), 0) as ventes")
            ->selectRaw("coalesce(sum(case when c.numero like '6%' or c.numero like '2%' then l.debit - l.credit else 0 end), 0) as achats")
            ->get()
            ->map(fn ($r) => [
                'code' => $r->code,
                'libelle' => $r->libelle,
                'reference_legale' => $r->reference_legale,
                'ventes' => Mouvements::centimesSignes((string) $r->ventes),
                'achats' => Mouvements::centimesSignes((string) $r->achats),
            ])
            ->all();
    }

    private function creditAnterieur(Organisation $organisation, Periode $periode): int
    {
        $compte = $organisation->comptes()->where('numero', self::COMPTE_CREDIT)->value('id');

        if ($compte === null) {
            return 0;
        }

        $consultation = new PeriodeConsultation(
            $periode->exercice,
            CarbonImmutable::parse($periode->date_debut),
            CarbonImmutable::parse($periode->date_fin),
            false,
        );

        return $this->mouvements->soldeOuverture($consultation, $compte);
    }

    public static function versDecimal(int $centimes): string
    {
        return ($centimes < 0 ? '-' : '').Montant::versDecimal(abs($centimes));
    }
}
