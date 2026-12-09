<?php

namespace App\Queries;

use App\Enums\StatutPiece;
use App\Models\LigneBudgetaire;
use App\Models\Projet;
use App\Support\Montant;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Suivi d'un projet à partir des lignes d'écriture qui lui sont imputées.
 * Montants en centimes.
 *
 * - Emplois : charges (classe 6, hors dotations 68 et 69) et
 *   immobilisations (classe 2, hors amortissements et dépréciations),
 *   au débit moins le crédit.
 * - Ressources : financements reçus, c'est-à-dire les lignes imputées sur
 *   les comptes de fonds et de subventions (classes 1, 4 et 7, hors
 *   reprises 79), au crédit moins le débit.
 */
class SuiviProjet
{
    /**
     * Exécution budgétaire : prévu, réalisé sur la période, cumul depuis le
     * début du projet, écart et taux.
     *
     * @return array{lignes: list<array<string, mixed>>, total: array<string, int|float|null>}
     */
    public function execution(Projet $projet, CarbonInterface $du, CarbonInterface $au, bool $brouillard = false): array
    {
        $periode = $this->emplois($projet, $du, $au, $brouillard);
        $cumul = $this->emplois($projet, $projet->date_debut, $au, $brouillard);

        $lignes = $projet->lignesBudgetaires->map(fn (LigneBudgetaire $l) => $this->ligne(
            $l->code, $l->libelle, Montant::enCentimes($l->montant), $periode->get($l->id, 0), $cumul->get($l->id, 0),
        ))->all();

        // Dépenses imputées au projet sans ligne budgétaire.
        if ($periode->get(0, 0) !== 0 || $cumul->get(0, 0) !== 0) {
            $lignes[] = $this->ligne('—', 'Non ventilé sur une ligne budgétaire', 0, $periode->get(0, 0), $cumul->get(0, 0));
        }

        $somme = fn (string $champ) => array_sum(array_column($lignes, $champ));

        return [
            'lignes' => $lignes,
            'total' => $this->ligne('', 'Total', $somme('prevu'), $somme('periode'), $somme('cumul')),
        ];
    }

    /**
     * Tableau ressources-emplois de la période et en cumul.
     *
     * @return array{ressources: list<array<string, mixed>>, emplois: list<array<string, mixed>>, total_ressources: array{periode: int, cumul: int}, total_emplois: array{periode: int, cumul: int}, solde: array{periode: int, cumul: int}}
     */
    public function ressourcesEmplois(Projet $projet, CarbonInterface $du, CarbonInterface $au, bool $brouillard = false): array
    {
        $parCompte = function (CarbonInterface $debut) use ($projet, $au, $brouillard) {
            return $this->lignes($projet, $debut, $au, $brouillard)
                ->where(fn ($q) => $q->whereIn('c.classe', [1, 4, 7]))
                ->where('c.numero', 'not like', '79%')
                ->groupBy('c.numero', 'c.libelle')
                ->selectRaw('c.numero, c.libelle, sum(l.credit - l.debit)::text as montant')
                ->get()
                ->mapWithKeys(fn ($r) => [$r->numero => ['libelle' => $r->libelle, 'montant' => Mouvements::centimesSignes($r->montant)]]);
        };

        $periode = $parCompte($du);
        $cumul = $parCompte($projet->date_debut);

        $ressources = $cumul->keys()->merge($periode->keys())->unique()->sort()->values()
            ->map(fn (string $numero) => [
                'numero' => $numero,
                'libelle' => ($cumul[$numero] ?? $periode[$numero])['libelle'],
                'periode' => $periode[$numero]['montant'] ?? 0,
                'cumul' => $cumul[$numero]['montant'] ?? 0,
            ])->all();

        $execution = $this->execution($projet, $du, $au, $brouillard);
        $emplois = array_values(array_filter(
            array_map(fn (array $l) => ['numero' => $l['code'], 'libelle' => $l['libelle'], 'periode' => $l['periode'], 'cumul' => $l['cumul']], $execution['lignes']),
            fn (array $l) => $l['periode'] !== 0 || $l['cumul'] !== 0,
        ));

        $total = fn (array $lignes) => [
            'periode' => array_sum(array_column($lignes, 'periode')),
            'cumul' => array_sum(array_column($lignes, 'cumul')),
        ];
        $r = $total($ressources);
        $e = $total($emplois);

        return [
            'ressources' => $ressources,
            'emplois' => $emplois,
            'total_ressources' => $r,
            'total_emplois' => $e,
            'solde' => ['periode' => $r['periode'] - $e['periode'], 'cumul' => $r['cumul'] - $e['cumul']],
        ];
    }

    /**
     * Emplois par ligne budgétaire (0 : sans ligne).
     *
     * @return Collection<int, int>
     */
    /**
     * Tableau de réconciliation de trésorerie du compte dédié au projet :
     * solde d'ouverture, encaissements, décaissements, solde de clôture
     * comptable, comparé au relevé bancaire (s'il est saisi) et aux fonds
     * disponibles selon le tableau ressources-emplois. Centimes.
     *
     * @return array<string, mixed>|null
     */
    public function reconciliation(Projet $projet, CarbonInterface $du, CarbonInterface $au, bool $brouillard = false, ?int $releve = null): ?array
    {
        $compte = $projet->compteTresorerie;

        if ($compte === null) {
            return null;
        }

        $base = fn () => DB::table('lignes_ecriture as l')
            ->join('ecritures as e', 'e.id', '=', 'l.ecriture_id')
            ->where('e.organisation_id', $projet->organisation_id)
            ->where('l.compte_id', $compte->id)
            ->when(! $brouillard, fn ($q) => $q->where('e.statut', StatutPiece::Validee->value));

        $ouverture = Mouvements::centimesSignes((string) $base()
            ->where('e.date', '<', $du->toDateString())
            ->selectRaw('coalesce(sum(l.debit - l.credit), 0)::text as s')->value('s'));
        $flux = $base()->whereBetween('e.date', [$du->toDateString(), $au->toDateString()])
            ->selectRaw('coalesce(sum(l.debit), 0)::text as entrees, coalesce(sum(l.credit), 0)::text as sorties')->first();
        $encaissements = Montant::enCentimes((string) $flux->entrees);
        $decaissements = Montant::enCentimes((string) $flux->sorties);
        $cloture = $ouverture + $encaissements - $decaissements;
        $disponible = $this->ressourcesEmplois($projet, $projet->date_debut, $au, $brouillard)['solde']['cumul'];

        return [
            'compte' => "{$compte->numero} {$compte->libelle}",
            'ouverture' => $ouverture,
            'encaissements' => $encaissements,
            'decaissements' => $decaissements,
            'cloture' => $cloture,
            'releve' => $releve,
            'ecart_releve' => $releve === null ? null : $releve - $cloture,
            'disponible' => $disponible,
            'ecart_disponible' => $cloture - $disponible,
        ];
    }

    private function emplois(Projet $projet, CarbonInterface $du, CarbonInterface $au, bool $brouillard): Collection
    {
        return $this->lignes($projet, $du, $au, $brouillard)
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('c.classe', 6)->where('c.numero', 'not like', '68%')->where('c.numero', 'not like', '69%'))
                ->orWhere(fn ($q) => $q->where('c.classe', 2)->where('c.numero', 'not like', '28%')->where('c.numero', 'not like', '29%')))
            ->groupBy('l.ligne_budgetaire_id')
            ->selectRaw('coalesce(l.ligne_budgetaire_id, 0) as ligne, sum(l.debit - l.credit)::text as montant')
            ->get()
            ->mapWithKeys(fn ($r) => [(int) $r->ligne => Mouvements::centimesSignes($r->montant)]);
    }

    private function lignes(Projet $projet, CarbonInterface $du, CarbonInterface $au, bool $brouillard): Builder
    {
        return DB::table('lignes_ecriture as l')
            ->join('ecritures as e', 'e.id', '=', 'l.ecriture_id')
            ->join('comptes as c', 'c.id', '=', 'l.compte_id')
            ->where('e.organisation_id', $projet->organisation_id)
            ->where('l.projet_id', $projet->id)
            ->whereBetween('e.date', [$du->toDateString(), $au->toDateString()])
            ->when(! $brouillard, fn ($q) => $q->where('e.statut', StatutPiece::Validee->value));
    }

    /**
     * @return array{code: string, libelle: string, prevu: int, periode: int, cumul: int, ecart: int, taux: float|null}
     */
    private function ligne(string $code, string $libelle, int $prevu, int $periode, int $cumul): array
    {
        return [
            'code' => $code,
            'libelle' => $libelle,
            'prevu' => $prevu,
            'periode' => $periode,
            'cumul' => $cumul,
            'ecart' => $prevu - $cumul,
            'taux' => $prevu > 0 ? round($cumul * 100 / $prevu, 1) : null,
        ];
    }
}
