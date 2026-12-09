<?php

namespace App\Enums;

enum ModeAmortissement: string
{
    use HasOptions;

    /** Annuités constantes, prorata temporis au jour près. */
    case Lineaire = 'lineaire';

    /** Taux linéaire majoré d'un coefficient, sur la valeur nette ; bascule en linéaire quand c'est plus favorable. */
    case Degressif = 'degressif';

    /** Terrains, œuvres d'art… : ne se déprécient pas par l'usage. */
    case NonAmortissable = 'non_amortissable';

    public function label(): string
    {
        return match ($this) {
            self::Lineaire => 'Linéaire',
            self::Degressif => 'Dégressif',
            self::NonAmortissable => 'Non amortissable',
        };
    }

    /**
     * Coefficient du dégressif selon la durée. À confirmer : barème du Code
     * général des impôts du Niger (repris ici des coefficients usuels 1,5 / 2 / 2,5).
     */
    public static function coefficientDegressif(int $duree): float
    {
        return match (true) {
            $duree <= 4 => 1.5,
            $duree <= 6 => 2.0,
            default => 2.5,
        };
    }

    /** Durée minimale pour amortir en dégressif (à confirmer). */
    public const DUREE_MIN_DEGRESSIF = 3;
}
