<?php

namespace App\Queries;

use App\Enums\StatutPiece;
use App\Models\LigneEcriture;
use App\Models\Organisation;
use App\Support\Montant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Balance âgée des clients ou des fournisseurs à une date d'arrêté.
 *
 * On part des lignes validées non lettrées (ou lettrées après l'arrêté) des
 * comptes 40 (fournisseurs) ou 41 (clients, adhérents, usagers), mêmes
 * racines en SYSCOHADA révisé et en SYCEBNL. Pour chaque tiers, les
 * règlements non lettrés s'imputent d'abord sur les factures les plus
 * anciennes (FIFO) ; ce qui reste est classé par ancienneté depuis la date de
 * la pièce, faute de date d'échéance saisie.
 *
 * À confirmer : exclusion des comptes de régularisation 408 et 418
 * (factures non parvenues, à établir), et ancienneté comptée depuis la date
 * de la pièce plutôt que depuis l'échéance.
 */
class BalanceAgee
{
    public const CLIENTS = 'clients';

    public const FOURNISSEURS = 'fournisseurs';

    /** Bornes hautes (jours) des tranches ; la dernière est ouverte. */
    public const TRANCHES = [30, 60, 90, 180];

    /** @var array<string, string> */
    private const RACINES = [self::CLIENTS => '41', self::FOURNISSEURS => '40'];

    /** @var array<string, string> */
    private const EXCLUS = [self::CLIENTS => '418', self::FOURNISSEURS => '408'];

    /**
     * @return array{
     *     tiers: list<array{tiers_id: int|null, code: string|null, nom: string, telephone: string|null, email: string|null, total: int, tranches: list<int>, plus_ancien: int}>,
     *     totaux: array{total: int, tranches: list<int>}
     * }
     */
    public function handle(Organisation $organisation, string $nature, CarbonImmutable $arrete): array
    {
        $lignes = $this->lignesOuvertes($organisation, $nature, $arrete);

        $tiers = $lignes->groupBy(fn (array $l) => $l['tiers_id'] ?? 0)
            ->map(function (Collection $pieces) {
                $premiere = $pieces->first();
                $tranches = array_fill(0, count(self::TRANCHES) + 1, 0);

                foreach ($pieces as $p) {
                    $tranches[self::tranche($p['age'])] += $p['reste'];
                }

                return [
                    'tiers_id' => $premiere['tiers_id'],
                    'code' => $premiere['tiers_code'],
                    'nom' => $premiere['tiers_nom'] ?? 'Sans tiers',
                    'telephone' => $premiere['telephone'],
                    'email' => $premiere['email'],
                    'total' => array_sum($tranches),
                    'tranches' => $tranches,
                    'plus_ancien' => $pieces->max('age'),
                ];
            })
            ->filter(fn (array $t) => $t['total'] !== 0)
            ->sortByDesc('total')
            ->values();

        $totaux = array_fill(0, count(self::TRANCHES) + 1, 0);
        foreach ($tiers as $t) {
            foreach ($t['tranches'] as $i => $m) {
                $totaux[$i] += $m;
            }
        }

        return ['tiers' => $tiers->all(), 'totaux' => ['total' => array_sum($totaux), 'tranches' => $totaux]];
    }

    /**
     * Pièces restant dues par un tiers à l'arrêté, après imputation FIFO des
     * règlements. Montants en centimes, positifs pour une créance client ou
     * une dette fournisseur.
     *
     * @return Collection<int, array{ligne_id: int, date: string, numero: string|null, reference: string|null, libelle: string, montant: int, reste: int, age: int, tiers_id: int|null, tiers_code: string|null, tiers_nom: string|null, telephone: string|null, email: string|null}>
     */
    public function lignesOuvertes(Organisation $organisation, string $nature, CarbonImmutable $arrete, ?int $tiersId = null): Collection
    {
        $racine = self::RACINES[$nature] ?? abort(404);
        $finArrete = $arrete->endOfDay();

        $lignes = LigneEcriture::query()
            ->with(['ecriture:id,date,numero,libelle,reference,journal_id', 'ecriture.journal:id,code', 'tiers:id,code,nom,telephone,email'])
            ->join('ecritures', 'ecritures.id', '=', 'lignes_ecriture.ecriture_id')
            ->join('comptes', 'comptes.id', '=', 'lignes_ecriture.compte_id')
            ->where('ecritures.organisation_id', $organisation->id)
            ->where('ecritures.statut', StatutPiece::Validee)
            ->whereDate('ecritures.date', '<=', $arrete)
            ->where('comptes.numero', 'like', $racine.'%')
            ->where('comptes.numero', 'not like', self::EXCLUS[$nature].'%')
            ->where(fn ($q) => $q->whereNull('lignes_ecriture.lettrage')->orWhere('lignes_ecriture.lettree_le', '>', $finArrete))
            ->when($tiersId !== null, fn ($q) => $q->where('lignes_ecriture.tiers_id', $tiersId))
            ->orderBy('ecritures.date')
            ->orderBy('lignes_ecriture.id')
            ->select('lignes_ecriture.*')
            ->get();

        $sens = $nature === self::CLIENTS ? 1 : -1;

        return $lignes->groupBy(fn (LigneEcriture $l) => $l->tiers_id ?? 0)
            ->flatMap(fn (Collection $parTiers) => $this->imputer($parTiers->map(fn (LigneEcriture $l) => [
                'ligne_id' => $l->id,
                'date' => $l->ecriture->date->toDateString(),
                'numero' => $l->ecriture->numeroComplet(),
                'reference' => $l->ecriture->reference,
                'libelle' => $l->libelle ?? $l->ecriture->libelle,
                'montant' => $sens * (Montant::enCentimes($l->debit) - Montant::enCentimes($l->credit)),
                'age' => (int) CarbonImmutable::parse($l->ecriture->date)->startOfDay()->diffInDays($arrete->startOfDay()),
                'tiers_id' => $l->tiers_id,
                'tiers_code' => $l->tiers?->code,
                'tiers_nom' => $l->tiers?->nom,
                'telephone' => $l->tiers?->telephone,
                'email' => $l->tiers?->email,
            ])))
            ->values();
    }

    public static function tranche(int $age): int
    {
        foreach (self::TRANCHES as $i => $borne) {
            if ($age <= $borne) {
                return $i;
            }
        }

        return count(self::TRANCHES);
    }

    /** @return list<string> */
    public static function libellesTranches(): array
    {
        $libelles = [];
        $debut = 0;
        foreach (self::TRANCHES as $borne) {
            $libelles[] = "{$debut}–{$borne} j";
            $debut = $borne + 1;
        }
        $libelles[] = '+ de '.self::TRANCHES[count(self::TRANCHES) - 1].' j';

        return $libelles;
    }

    /**
     * Impute les montants de sens contraire (règlements, avoirs) sur les plus
     * anciens du sens dominant, et ne garde que les restes non nuls.
     *
     * @param  Collection<int, array<string, mixed>>  $pieces  triées par date
     * @return Collection<int, array<string, mixed>>
     */
    private function imputer(Collection $pieces): Collection
    {
        $solde = $pieces->sum('montant');
        $signe = $solde >= 0 ? 1 : -1;
        $aImputer = $pieces->filter(fn ($p) => $p['montant'] * $signe < 0)->sum(fn ($p) => abs($p['montant']));

        return $pieces->filter(fn ($p) => $p['montant'] * $signe > 0)
            ->map(function (array $p) use (&$aImputer, $signe) {
                $impute = min(abs($p['montant']), $aImputer);
                $aImputer -= $impute;

                return [...$p, 'reste' => $p['montant'] - $signe * $impute];
            })
            ->filter(fn ($p) => $p['reste'] !== 0)
            ->values();
    }
}
