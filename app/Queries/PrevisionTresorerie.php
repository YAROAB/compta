<?php

namespace App\Queries;

use App\Enums\StatutPiece;
use App\Models\Exercice;
use App\Models\OperationRecurrente;
use App\Support\Montant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Prévision de trésorerie mois par mois : disponibilités du jour (classe 5),
 * puis échéances clients et fournisseurs non lettrées et opérations
 * récurrentes. Montants en centimes, positifs pour un encaissement.
 */
class PrevisionTresorerie
{
    /**
     * Comptes de trésorerie retenus : classe 5, hors titres de placement
     * (50), virements internes (58) et dépréciations (59). Les crédits de
     * trésorerie (56) viennent en moins.
     */
    public static function estTresorerie(string $numero): bool
    {
        return str_starts_with($numero, '5') && ! in_array(substr($numero, 0, 2), ['50', '58', '59'], true);
    }

    /**
     * @return array{
     *     depart: string,
     *     comptes: list<array{numero: string, libelle: string, solde: int}>,
     *     solde_initial: int,
     *     mois: list<array{mois: string, encaissements: int, decaissements: int, solde_fin: int}>,
     *     flux: list<array{date: string, libelle: string, origine: string, montant: int, en_retard: bool}>,
     * }
     */
    public function handle(Exercice $exercice, CarbonImmutable $depart, int $horizon = 6): array
    {
        $comptes = $this->disponibilites($exercice, $depart);
        $fin = $depart->startOfMonth()->addMonthsNoOverflow($horizon - 1)->endOfMonth()->startOfDay();

        $flux = [
            ...$this->echeances($exercice, $depart),
            ...$this->recurrentes($exercice->organisation_id, $depart, $fin),
        ];
        $flux = array_values(array_filter($flux, fn ($f) => $f['date'] <= $fin->toDateString()));
        usort($flux, fn ($a, $b) => [$a['date'], $a['libelle']] <=> [$b['date'], $b['libelle']]);

        $solde = array_sum(array_column($comptes, 'solde'));
        $initial = $solde;
        $mois = [];
        for ($i = 0; $i < $horizon; $i++) {
            $debutMois = $depart->startOfMonth()->addMonthsNoOverflow($i);
            $cle = $debutMois->format('Y-m');
            // Une échéance dépassée est attendue au plus tôt : le premier mois.
            $duMois = array_filter($flux, fn ($f) => substr(max($f['date'], $depart->toDateString()), 0, 7) === $cle);
            $entrees = array_sum(array_filter(array_column($duMois, 'montant'), fn ($m) => $m > 0));
            $sorties = -array_sum(array_filter(array_column($duMois, 'montant'), fn ($m) => $m < 0));
            $solde += $entrees - $sorties;

            $mois[] = [
                'mois' => $debutMois->toDateString(),
                'encaissements' => $entrees,
                'decaissements' => $sorties,
                'solde_fin' => $solde,
            ];
        }

        return [
            'depart' => $depart->toDateString(),
            'comptes' => $comptes,
            'solde_initial' => $initial,
            'mois' => $mois,
            'flux' => $flux,
        ];
    }

    /**
     * Soldes des comptes de trésorerie au jour du départ (écritures validées).
     *
     * @return list<array{numero: string, libelle: string, solde: int}>
     */
    private function disponibilites(Exercice $exercice, CarbonImmutable $depart): array
    {
        return DB::table('lignes_ecriture as l')
            ->join('ecritures as e', 'e.id', '=', 'l.ecriture_id')
            ->join('comptes as c', 'c.id', '=', 'l.compte_id')
            ->where('e.exercice_id', $exercice->id)
            ->where('e.statut', StatutPiece::Validee->value)
            ->where('e.date', '<=', $depart->toDateString())
            ->where('c.classe', 5)
            ->groupBy('c.numero', 'c.libelle')
            ->orderBy('c.numero')
            ->select('c.numero', 'c.libelle')
            ->selectRaw('sum(l.debit - l.credit)::text as solde')
            ->get()
            ->filter(fn ($r) => self::estTresorerie($r->numero))
            ->map(fn ($r) => ['numero' => $r->numero, 'libelle' => $r->libelle, 'solde' => Mouvements::centimesSignes($r->solde)])
            ->values()
            ->all();
    }

    /**
     * Factures clients (41) et fournisseurs (40) restant dues : par compte et
     * par tiers, les lignes non lettrées se compensent, les règlements
     * soldant d'abord les plus anciennes. Ce qui reste est attendu à la date
     * de l'écriture plus le délai de règlement. Les avances (409, 419) sont
     * écartées : elles ne donnent pas lieu à un nouveau flux.
     *
     * @return list<array{date: string, libelle: string, origine: string, montant: int, en_retard: bool}>
     */
    private function echeances(Exercice $exercice, CarbonImmutable $depart): array
    {
        $lignes = DB::table('lignes_ecriture as l')
            ->join('ecritures as e', 'e.id', '=', 'l.ecriture_id')
            ->join('comptes as c', 'c.id', '=', 'l.compte_id')
            ->leftJoin('tiers as t', 't.id', '=', 'l.tiers_id')
            ->where('e.exercice_id', $exercice->id)
            ->where('e.statut', StatutPiece::Validee->value)
            ->where('e.date', '<=', $depart->toDateString())
            ->whereNull('l.lettrage')
            ->where(fn ($q) => $q->where('c.numero', 'like', '40%')->orWhere('c.numero', 'like', '41%'))
            ->where('c.numero', 'not like', '409%')
            ->where('c.numero', 'not like', '419%')
            ->orderBy('e.date')->orderBy('l.id')
            ->select('l.compte_id', 'l.tiers_id', 'c.numero', 'c.libelle as compte', 't.nom as tiers', 'e.date', 'e.libelle')
            ->selectRaw('(l.debit - l.credit)::text as montant')
            ->get()
            ->groupBy(fn ($l) => $l->compte_id.'-'.($l->tiers_id ?? ''));

        $flux = [];
        foreach ($lignes as $groupe) {
            $montants = $groupe->map(fn ($l) => Mouvements::centimesSignes($l->montant));
            $reste = $montants->sum();
            if ($reste === 0) {
                continue;
            }

            $client = str_starts_with($groupe->first()->numero, '41');
            $delai = (int) config($client ? 'tresorerie.delai_clients_jours' : 'tresorerie.delai_fournisseurs_jours', 30);
            $signe = $reste > 0 ? 1 : -1;

            // Les dernières pièces du sens du solde restent dues.
            foreach ($groupe->keys()->reverse() as $i) {
                $montant = $montants[$i];
                if ($montant * $signe <= 0) {
                    continue;
                }
                $part = $signe * min(abs($montant), abs($reste));
                $reste -= $part;
                $l = $groupe[$i];
                $echeance = CarbonImmutable::parse($l->date)->addDays($delai);

                $flux[] = [
                    'date' => $echeance->toDateString(),
                    'libelle' => ($l->tiers ?? $l->compte).' · '.$l->libelle,
                    'origine' => $client ? 'client' : 'fournisseur',
                    'montant' => $part,
                    'en_retard' => $echeance->lessThan($depart),
                ];

                if ($reste === 0) {
                    break;
                }
            }
        }

        return $flux;
    }

    /**
     * @return list<array{date: string, libelle: string, origine: string, montant: int, en_retard: bool}>
     */
    private function recurrentes(int $organisationId, CarbonImmutable $depart, CarbonImmutable $fin): array
    {
        $flux = [];
        $operations = OperationRecurrente::where('organisation_id', $organisationId)->where('actif', true)->get();

        foreach ($operations as $operation) {
            $montant = $operation->sens->signe() * Montant::enCentimes($operation->montant);
            foreach ($operation->echeances($depart->addDay(), $fin) as $date) {
                $flux[] = [
                    'date' => $date->toDateString(),
                    'libelle' => $operation->libelle,
                    'origine' => 'recurrente',
                    'montant' => $montant,
                    'en_retard' => false,
                ];
            }
        }

        return $flux;
    }
}
