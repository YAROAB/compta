<?php

namespace App\Etats;

use App\Enums\Referentiel;
use App\Queries\Mouvements;
use App\Queries\PeriodeConsultation;
use Illuminate\Support\Collection;

/**
 * Bilan et compte de résultat d'un exercice, à partir des soldes des
 * comptes à la date de fin. Montants en centimes.
 */
class EtatsFinanciers
{
    public function __construct(private Mouvements $mouvements) {}

    /**
     * @return array{
     *     actif: list<array<string, mixed>>,
     *     passif: list<array<string, mixed>>,
     *     resultat: list<array<string, mixed>>,
     *     non_classes: list<array{numero: string, libelle: string, solde: int}>
     * }
     */
    public function handle(PeriodeConsultation $periode): array
    {
        $table = self::table($periode->exercice->organisation->referentiel);

        /** @var Collection<int, array{numero: string, libelle: string, solde: int}> $soldes */
        $soldes = $this->mouvements->balance($periode)
            ->filter(fn (array $c) => $c['solde'] !== 0)
            ->map(fn (array $c) => ['numero' => $c['numero'], 'libelle' => $c['libelle'], 'solde' => $c['solde']])
            ->values();

        $cibles = $this->cibles($table);
        $brut = [];
        $amort = [];
        $nonClasses = [];

        foreach ($soldes as $c) {
            $cible = $this->classer($c['numero'], $c['solde'], $cibles);

            if ($cible === null) {
                $nonClasses[] = $c;

                continue;
            }

            [$etat, $ref, $type] = $cible;
            $valeur = match (true) {
                $type === 'amort' => -$c['solde'],
                $etat === 'actif' => $c['solde'],
                $etat === 'passif' => -$c['solde'],
                default => $type === 'P' ? -$c['solde'] : $c['solde'],
            };

            if ($type === 'amort') {
                $amort[$ref] = ($amort[$ref] ?? 0) + $valeur;
            } else {
                $brut[$ref] = ($brut[$ref] ?? 0) + $valeur;
            }
        }

        $resultat = $this->totaliser($table::resultat(), $brut, []);
        $net = collect($resultat)->firstWhere('ref', 'XI')['net'];

        // Avant affectation, le résultat de l'exercice vient s'ajouter au compte 13.
        $brut['CJ'] = ($brut['CJ'] ?? 0) + $net;

        return [
            'actif' => $this->totaliser($table::actif(), $brut, $amort),
            'passif' => $this->totaliser($table::passif(), $brut, []),
            'resultat' => $resultat,
            'non_classes' => $nonClasses,
        ];
    }

    /**
     * @return class-string<TablePassageSyscohada|TablePassageSycebnl>
     */
    public static function table(Referentiel $referentiel): string
    {
        return match ($referentiel) {
            Referentiel::Syscohada => TablePassageSyscohada::class,
            Referentiel::Sycebnl => TablePassageSycebnl::class,
        };
    }

    /**
     * Préfixes de chaque poste : [préfixe, état, ref, type, sens].
     *
     * @param  class-string<TablePassageSyscohada|TablePassageSycebnl>  $table
     * @return list<array{0: string, 1: string, 2: string, 3: string, 4: string|null}>
     */
    private function cibles(string $table = TablePassageSyscohada::class): array
    {
        $cibles = [];

        foreach (['actif' => $table::actif(), 'passif' => $table::passif(), 'resultat' => $table::resultat()] as $etat => $postes) {
            foreach ($postes as $p) {
                foreach ($p['comptes'] ?? [] as $prefixe) {
                    $cibles[] = [$prefixe, $etat, $p['ref'], $p['nature'] ?? 'brut', $p['sens'] ?? null];
                }

                foreach ($p['amort'] ?? [] as $prefixe) {
                    $cibles[] = [$prefixe, $etat, $p['ref'], 'amort', null];
                }
            }
        }

        return $cibles;
    }

    /**
     * Poste du préfixe le plus long compatible avec le sens du solde.
     *
     * @param  list<array{0: string, 1: string, 2: string, 3: string, 4: string|null}>  $cibles
     * @return array{0: string, 1: string, 2: string}|null
     */
    private function classer(string $numero, int $solde, array $cibles): ?array
    {
        $meilleure = null;

        foreach ($cibles as [$prefixe, $etat, $ref, $type, $sens]) {
            if (! str_starts_with($numero, $prefixe)) {
                continue;
            }

            if (($sens === 'D' && $solde < 0) || ($sens === 'C' && $solde > 0)) {
                continue;
            }

            if ($meilleure === null || strlen($prefixe) > strlen($meilleure[0])) {
                $meilleure = [$prefixe, $etat, $ref, $type];
            }
        }

        return $meilleure ? [$meilleure[1], $meilleure[2], $meilleure[3]] : null;
    }

    /**
     * Valeurs des postes et des totaux, dans l'ordre de l'état.
     *
     * @param  list<array<string, mixed>>  $postes
     * @param  array<string, int>  $brut
     * @param  array<string, int>  $amort
     * @return list<array{ref: string, libelle: string, total: bool, brut: int, amort: int, net: int}>
     */
    private function totaliser(array $postes, array $brut, array $amort): array
    {
        $valeurs = [];

        foreach ($postes as $p) {
            if (isset($p['total'])) {
                continue;
            }

            $b = $brut[$p['ref']] ?? 0;
            $a = $amort[$p['ref']] ?? 0;
            $valeurs[$p['ref']] = ['brut' => $b, 'amort' => $a, 'net' => $b - $a];
        }

        // Les totaux peuvent dépendre d'autres totaux : on calcule dans l'ordre.
        foreach ($postes as $p) {
            if (! isset($p['total'])) {
                continue;
            }

            $somme = ['brut' => 0, 'amort' => 0, 'net' => 0];

            foreach ($p['total'] as $terme) {
                $signe = str_starts_with($terme, '-') ? -1 : 1;
                $v = $valeurs[ltrim($terme, '-')] ?? ['brut' => 0, 'amort' => 0, 'net' => 0];

                foreach ($somme as $k => $_) {
                    $somme[$k] += $signe * $v[$k];
                }
            }

            $valeurs[$p['ref']] = $somme;
        }

        return array_map(fn (array $p) => [
            'ref' => $p['ref'],
            'libelle' => $p['libelle'],
            'total' => isset($p['total']),
            ...$valeurs[$p['ref']],
        ], $postes);
    }
}
