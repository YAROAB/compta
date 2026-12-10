<?php

namespace App\Services\Import;

use App\Models\Organisation;

/**
 * Retrouve un compte du plan à partir d'un numéro de fichier. Les logiciels
 * comme Sage ou Ciel complètent souvent les numéros par des zéros
 * (« 60100000 ») : si le numéro exact n'existe pas, on essaie sans ces zéros.
 */
class ResolveurComptes
{
    /** @var array<string, array{id: int, numero: string, libelle: string, classe: int, regroupement: bool, actif: bool}> */
    private array $comptes;

    public function __construct(Organisation $organisation)
    {
        $this->comptes = $organisation->comptes()
            ->get(['id', 'numero', 'libelle', 'classe', 'regroupement', 'actif'])
            ->mapWithKeys(fn ($c) => [$c->numero => [
                'id' => $c->id,
                'numero' => $c->numero,
                'libelle' => $c->libelle,
                'classe' => $c->classe,
                'regroupement' => $c->regroupement,
                'actif' => $c->actif,
            ]])
            ->all();
    }

    /**
     * @return array{id: int, numero: string, libelle: string, classe: int, regroupement: bool, actif: bool}|null
     */
    public function trouver(string $numero): ?array
    {
        if (isset($this->comptes[$numero])) {
            return $this->comptes[$numero];
        }

        $court = rtrim($numero, '0');

        if (strlen($court) >= 2 && isset($this->comptes[$court])) {
            return $this->comptes[$court];
        }

        return null;
    }

    /**
     * Compte imputable : actif et sans sous-compte.
     *
     * @param  array{regroupement: bool, actif: bool}|null  $compte
     */
    public static function imputable(?array $compte): bool
    {
        return $compte !== null && $compte['actif'] && ! $compte['regroupement'];
    }

    public function existe(string $numero): bool
    {
        return isset($this->comptes[$numero]);
    }
}
