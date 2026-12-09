<?php

namespace App\Queries;

use App\Enums\Referentiel;
use App\Enums\TypeJournal;
use App\Support\Montant;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * État des recettes et des dépenses (système minimal de trésorerie) : les
 * encaissements et décaissements de la période, classés selon le compte de
 * contrepartie, et la situation de la trésorerie. Montants en centimes.
 *
 * Seules comptent les écritures qui mouvementent la trésorerie (classes 50
 * à 58) ; les virements internes s'y annulent. Recettes moins dépenses est
 * donc toujours égal à la variation de la trésorerie.
 */
class RecettesDepenses
{
    /** Seuil du SMT (subventions, dons et legs de l'exercice), en centimes. */
    public const SEUIL_SMT = 30_000_000_00;

    public function __construct(private Mouvements $mouvements) {}

    /**
     * @return array{
     *     recettes: list<array{rubrique: string, libelle: string, montant: int}>,
     *     depenses: list<array{rubrique: string, libelle: string, montant: int}>,
     *     total_recettes: int,
     *     total_depenses: int,
     *     tresorerie: list<array{numero: string, libelle: string, ouverture: int, cloture: int}>,
     *     ouverture: int,
     *     cloture: int,
     *     smt: array{ressources: int, seuil: int}|null
     * }
     */
    public function handle(PeriodeConsultation $periode): array
    {
        $tresorerie = $this->estTresorerie('c.numero');

        $avecTresorerie = $this->periode($periode)
            ->join('comptes as c', 'c.id', '=', 'l.compte_id')
            ->whereRaw($tresorerie)
            ->select('l.ecriture_id');

        $parRubrique = $this->periode($periode)
            ->join('comptes as c', 'c.id', '=', 'l.compte_id')
            ->whereIn('l.ecriture_id', $avecTresorerie)
            ->whereRaw("not $tresorerie")
            ->groupByRaw('substr(c.numero, 1, 2)')
            ->selectRaw('substr(c.numero, 1, 2) as rubrique, sum(l.credit - l.debit)::text as montant')
            ->orderBy('rubrique')
            ->get();

        $libelles = DB::table('comptes')
            ->where('organisation_id', $periode->exercice->organisation_id)
            ->whereIn('numero', $parRubrique->pluck('rubrique'))
            ->pluck('libelle', 'numero');

        $recettes = [];
        $depenses = [];

        foreach ($parRubrique as $r) {
            $montant = Mouvements::centimesSignes($r->montant);
            $ligne = ['rubrique' => $r->rubrique, 'libelle' => $libelles[$r->rubrique] ?? $r->rubrique];

            if ($montant > 0) {
                $recettes[] = [...$ligne, 'montant' => $montant];
            } elseif ($montant < 0) {
                $depenses[] = [...$ligne, 'montant' => -$montant];
            }
        }

        $comptes = $this->mouvements->balance($periode)
            ->filter(fn (array $c) => preg_match('/^5[0-8]/', $c['numero']) === 1)
            ->map(fn (array $c) => ['numero' => $c['numero'], 'libelle' => $c['libelle'], 'ouverture' => $c['ouverture'], 'cloture' => $c['solde']])
            ->values()
            ->all();

        return [
            'recettes' => $recettes,
            'depenses' => $depenses,
            'total_recettes' => array_sum(array_column($recettes, 'montant')),
            'total_depenses' => array_sum(array_column($depenses, 'montant')),
            'tresorerie' => $comptes,
            'ouverture' => array_sum(array_column($comptes, 'ouverture')),
            'cloture' => array_sum(array_column($comptes, 'cloture')),
            'smt' => $periode->exercice->organisation->referentiel === Referentiel::Sycebnl
                ? ['ressources' => $this->ressourcesSmt($periode), 'seuil' => self::SEUIL_SMT]
                : null,
        ];
    }

    /**
     * Subventions, dons et legs de l'exercice entier (704, 71, 14), pour
     * apprécier le seuil du système minimal de trésorerie.
     */
    private function ressourcesSmt(PeriodeConsultation $periode): int
    {
        $montant = DB::table('lignes_ecriture as l')
            ->join('ecritures as e', 'e.id', '=', 'l.ecriture_id')
            ->join('journaux as j', 'j.id', '=', 'e.journal_id')
            ->join('comptes as c', 'c.id', '=', 'l.compte_id')
            ->where('e.exercice_id', $periode->exercice->id)
            ->where('j.type', '<>', TypeJournal::ANouveaux->value)
            ->when(! $periode->brouillard, fn (Builder $q) => $q->where('e.statut', 'validee'))
            ->where(fn (Builder $q) => $q->where('c.numero', 'like', '704%')->orWhere('c.numero', 'like', '71%')->orWhere('c.numero', 'like', '14%'))
            ->selectRaw('coalesce(sum(l.credit - l.debit), 0)::text as montant')
            ->value('montant');

        return max(Mouvements::centimesSignes((string) $montant), 0);
    }

    /**
     * Lignes des écritures de la période, hors à-nouveaux.
     */
    private function periode(PeriodeConsultation $periode): Builder
    {
        return $this->mouvements->lignes($periode)
            ->where('e.date', '>=', $periode->du->toDateString())
            ->where('j.type', '<>', TypeJournal::ANouveaux->value);
    }

    private function estTresorerie(string $colonne): string
    {
        return "($colonne like '5%' and $colonne not like '59%')";
    }
}
