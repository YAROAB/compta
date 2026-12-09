<?php

namespace App\Exports;

/**
 * Colonne d'un tableau exporté. Les cellules d'une colonne « montant » sont
 * des centimes (int), celles d'une colonne « date » des chaînes aaaa-mm-jj.
 */
final readonly class Colonne
{
    public const TEXTE = 'texte';

    public const MONTANT = 'montant';

    public const DATE = 'date';

    public function __construct(
        public string $libelle,
        public string $type = self::TEXTE,
        public int $largeur = 12,
    ) {}

    public static function texte(string $libelle, int $largeur = 12): self
    {
        return new self($libelle, self::TEXTE, $largeur);
    }

    public static function montant(string $libelle): self
    {
        return new self($libelle, self::MONTANT, 16);
    }

    public static function date(string $libelle): self
    {
        return new self($libelle, self::DATE, 11);
    }
}
