<?php

namespace App\Exports;

/**
 * Tableau d'un document exporté : une feuille du classeur Excel, un bloc du
 * PDF. Chaque ligne porte ses cellules et un style : normal, total (gras)
 * ou intertitre (ligne de regroupement sur toute la largeur).
 */
final class Section
{
    public const NORMAL = 'normal';

    public const TOTAL = 'total';

    public const INTERTITRE = 'intertitre';

    /** @var list<array{cellules: list<string|int|null>, style: string}> */
    private array $lignes = [];

    /**
     * @param  list<Colonne>  $colonnes
     */
    public function __construct(
        public readonly string $titre,
        public readonly array $colonnes,
    ) {}

    /**
     * @param  list<string|int|null>  $cellules
     */
    public function ligne(array $cellules, string $style = self::NORMAL): self
    {
        $this->lignes[] = ['cellules' => array_values($cellules), 'style' => $style];

        return $this;
    }

    /**
     * @param  list<string|int|null>  $cellules
     */
    public function total(array $cellules): self
    {
        return $this->ligne($cellules, self::TOTAL);
    }

    public function intertitre(string $texte): self
    {
        return $this->ligne([$texte], self::INTERTITRE);
    }

    /**
     * @return list<array{cellules: list<string|int|null>, style: string}>
     */
    public function lignes(): array
    {
        return $this->lignes;
    }

    public function nombreDeLignes(): int
    {
        return count($this->lignes);
    }
}
