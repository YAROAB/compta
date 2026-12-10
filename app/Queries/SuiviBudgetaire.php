<?php

namespace App\Queries;

use App\Enums\StatutPiece;
use App\Models\Budget;
use App\Models\Exercice;
use App\Models\Periode;
use App\Support\Montant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Budget de l'exercice comparé au réalisé, par compte et par mois.
 *
 * Le réalisé d'un compte budgété regroupe ses sous-comptes (budget sur 62,
 * réalisé de 621, 622…). Il se lit dans le sens du compte : charges au
 * débit (classe 6), produits au crédit (classe 7). Montants en centimes.
 */
class SuiviBudgetaire
{
    /** Classes que l'on budgète : charges et produits des activités ordinaires. */
    public const CLASSES = [6, 7];

    /**
     * @return array{
     *     periodes: list<array{id: int, numero: int, date_debut: string}>,
     *     lignes: list<array{compte_id: int, numero: string, libelle: string, classe: int, budget: list<int>, realise: list<int>, total_budget: int, total_realise: int, budget_a_date: int, realise_a_date: int}>,
     *     totaux: array<int, array{budget: int, realise: int, budget_a_date: int, realise_a_date: int}>,
     *     hors_budget: array<int, int>,
     *     a_date: string|null,
     * }
     */
    public function handle(Exercice $exercice, bool $brouillard = false, ?CarbonImmutable $aujourdhui = null): array
    {
        /** @var Collection<int, Periode> $periodes */
        $periodes = $exercice->periodes()->get();
        $aujourdhui ??= CarbonImmutable::today();

        // Mois écoulés ou en cours : base de la comparaison « à date ».
        $echus = $periodes->filter(fn (Periode $p) => $p->date_debut->lessThanOrEqualTo($aujourdhui))->pluck('id')->all();

        $budgets = Budget::where('exercice_id', $exercice->id)
            ->with('compte:id,numero,libelle,classe')
            ->get()
            ->groupBy('compte_id');

        $realise = $this->realise($exercice, $brouillard);

        $lignes = [];
        $couverts = [];
        foreach ($budgets as $montants) {
            $compte = $montants->first()->compte;
            $parPeriode = $montants->mapWithKeys(fn (Budget $b) => [$b->periode_id => Montant::enCentimes($b->montant)]);

            $sousComptes = $realise->filter(fn ($r) => str_starts_with($r->numero, $compte->numero));
            foreach ($sousComptes as $cle => $r) {
                $couverts[$cle] = true;
            }
            $realiseParPeriode = $sousComptes->groupBy('periode_id')
                ->map(fn ($rs) => $rs->sum(fn ($r) => $this->dansLeSens($compte->classe, $r->solde)));

            $budget = $periodes->map(fn (Periode $p) => (int) ($parPeriode[$p->id] ?? 0))->values()->all();
            $reel = $periodes->map(fn (Periode $p) => (int) ($realiseParPeriode[$p->id] ?? 0))->values()->all();
            $aDate = fn (array $valeurs) => array_sum(array_map(
                fn (Periode $p, int $v) => in_array($p->id, $echus, true) ? $v : 0,
                $periodes->all(), $valeurs,
            ));

            $lignes[] = [
                'compte_id' => $compte->id,
                'numero' => $compte->numero,
                'libelle' => $compte->libelle,
                'classe' => (int) $compte->classe,
                'budget' => $budget,
                'realise' => $reel,
                'total_budget' => array_sum($budget),
                'total_realise' => array_sum($reel),
                'budget_a_date' => $aDate($budget),
                'realise_a_date' => $aDate($reel),
            ];
        }

        usort($lignes, fn ($a, $b) => strcmp($a['numero'], $b['numero']));

        $totaux = [];
        foreach (self::CLASSES as $classe) {
            $deLaClasse = array_filter($lignes, fn ($l) => $l['classe'] === $classe);
            $totaux[$classe] = [
                'budget' => array_sum(array_column($deLaClasse, 'total_budget')),
                'realise' => array_sum(array_column($deLaClasse, 'total_realise')),
                'budget_a_date' => array_sum(array_column($deLaClasse, 'budget_a_date')),
                'realise_a_date' => array_sum(array_column($deLaClasse, 'realise_a_date')),
            ];
        }

        // Réalisé sur des comptes sans budget : à surveiller.
        $horsBudget = array_fill_keys(self::CLASSES, 0);
        foreach ($realise as $cle => $r) {
            if (! isset($couverts[$cle])) {
                $horsBudget[$r->classe] += $this->dansLeSens($r->classe, $r->solde);
            }
        }

        $dernierEchu = $periodes->whereIn('id', $echus)->last();

        return [
            'periodes' => $periodes->map(fn (Periode $p) => [
                'id' => $p->id,
                'numero' => $p->numero,
                'date_debut' => $p->date_debut->toDateString(),
            ])->values()->all(),
            'lignes' => $lignes,
            'totaux' => $totaux,
            'hors_budget' => $horsBudget,
            'a_date' => $dernierEchu?->date_fin->toDateString(),
        ];
    }

    /**
     * Soldes (débit - crédit) par compte de classe 6 ou 7 et par mois.
     *
     * @return Collection<int, object{numero: string, classe: int, periode_id: int, solde: string}>
     */
    private function realise(Exercice $exercice, bool $brouillard): Collection
    {
        return DB::table('lignes_ecriture as l')
            ->join('ecritures as e', 'e.id', '=', 'l.ecriture_id')
            ->join('comptes as c', 'c.id', '=', 'l.compte_id')
            ->where('e.exercice_id', $exercice->id)
            ->whereIn('c.classe', self::CLASSES)
            ->when(! $brouillard, fn ($q) => $q->where('e.statut', StatutPiece::Validee->value))
            ->groupBy('c.numero', 'c.classe', 'e.periode_id')
            ->select('c.numero', 'c.classe', 'e.periode_id')
            ->selectRaw('sum(l.debit - l.credit)::text as solde')
            ->get()
            ->map(function ($r) {
                $r->classe = (int) $r->classe;
                $r->periode_id = (int) $r->periode_id;

                return $r;
            })
            ->values();
    }

    /**
     * Solde débiteur positif pour une charge, créditeur positif pour un produit.
     */
    private function dansLeSens(int $classe, string $solde): int
    {
        $centimes = Mouvements::centimesSignes($solde);

        return $classe === 6 ? $centimes : -$centimes;
    }
}
