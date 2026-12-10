<?php

namespace App\Queries;

use App\Models\Compte;
use App\Models\Organisation;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Comptes proposés pour une immobilisation : le compte d'amortissement suit
 * le compte d'actif (2441 → 2844), la dotation et la cession dépendent de la
 * nature incorporelle (21) ou corporelle (22 à 24). Mêmes numéros en SYSCOHADA
 * révisé et en SYCEBNL.
 */
class ComptesImmobilisation
{
    /** Comptes d'actif amortissables ou non : incorporelles, terrains, bâtiments, matériel. */
    public const PREFIXES_ACTIF = ['21', '22', '23', '24'];

    /**
     * Comptes d'actif imputables, avec les comptes proposés par défaut.
     *
     * @return list<array{value: string, label: string, amortissement: string|null, dotation: string|null}>
     */
    public function actifs(Organisation $organisation): array
    {
        $imputables = $this->imputables($organisation);

        return $imputables
            ->filter(fn (Compte $c) => in_array(substr($c->numero, 0, 2), self::PREFIXES_ACTIF, true))
            ->map(function (Compte $c) use ($imputables) {
                $amortissement = $this->amortissementPour($c->numero, $imputables);
                $dotation = $this->premier($imputables, $this->incorporel($c->numero) ? '6812' : '6813');

                return [
                    'value' => (string) $c->id,
                    'label' => "{$c->numero} {$c->libelle}",
                    'amortissement' => $amortissement ? (string) $amortissement->id : null,
                    'dotation' => $dotation ? (string) $dotation->id : null,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public function options(Organisation $organisation, string $prefixe): array
    {
        return $this->imputables($organisation)
            ->filter(fn (Compte $c) => str_starts_with($c->numero, $prefixe))
            ->map(fn (Compte $c) => ['value' => (string) $c->id, 'label' => "{$c->numero} {$c->libelle}"])
            ->values()
            ->all();
    }

    /**
     * Comptes de la sortie : valeur comptable (81), produit (82), créance (485).
     *
     * @return array{vnc: int, produit: int, creance: int}
     *
     * @throws ValidationException
     */
    public function sortie(Organisation $organisation, string $numeroActif): array
    {
        $imputables = $this->imputables($organisation);
        $suffixe = $this->incorporel($numeroActif) ? '1' : '2';
        $comptes = [];

        foreach (['vnc' => '81', 'produit' => '82', 'creance' => '485'] as $cle => $racine) {
            $compte = $this->premier($imputables, $racine.$suffixe);

            if ($compte === null) {
                throw ValidationException::withMessages(['sortie' => "Ouvrez à la saisie un compte {$racine}{$suffixe} pour comptabiliser la sortie."]);
            }

            $comptes[$cle] = $compte->id;
        }

        return $comptes;
    }

    private function incorporel(string $numero): bool
    {
        return str_starts_with($numero, '21');
    }

    /**
     * @param  Collection<int, Compte>  $imputables
     */
    private function amortissementPour(string $numero, Collection $imputables): ?Compte
    {
        for ($longueur = strlen($numero) - 1; $longueur >= 1; $longueur--) {
            $compte = $this->premier($imputables, '28'.substr($numero, 1, $longueur));

            if ($compte !== null) {
                return $compte;
            }
        }

        return null;
    }

    /**
     * Le compte lui-même s'il est imputable, sinon son premier sous-compte imputable.
     *
     * @param  Collection<int, Compte>  $imputables
     */
    private function premier(Collection $imputables, string $prefixe): ?Compte
    {
        return $imputables->firstWhere('numero', $prefixe)
            ?? $imputables->first(fn (Compte $c) => str_starts_with($c->numero, $prefixe));
    }

    /**
     * @return Collection<int, Compte>
     */
    private function imputables(Organisation $organisation): Collection
    {
        return $organisation->comptes()->imputables()->orderBy('numero')->get(['id', 'numero', 'libelle']);
    }
}
