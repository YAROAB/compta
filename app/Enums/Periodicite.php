<?php

namespace App\Enums;

/**
 * Rythme de génération d'un abonnement (modèle d'écriture récurrent).
 */
enum Periodicite: string
{
    use HasOptions;

    case Mensuelle = 'mensuelle';
    case Trimestrielle = 'trimestrielle';
    case Semestrielle = 'semestrielle';
    case Annuelle = 'annuelle';

    public function label(): string
    {
        return match ($this) {
            self::Mensuelle => 'Tous les mois',
            self::Trimestrielle => 'Tous les trimestres',
            self::Semestrielle => 'Tous les semestres',
            self::Annuelle => 'Tous les ans',
        };
    }

    public function mois(): int
    {
        return match ($this) {
            self::Mensuelle => 1,
            self::Trimestrielle => 3,
            self::Semestrielle => 6,
            self::Annuelle => 12,
        };
    }
}
