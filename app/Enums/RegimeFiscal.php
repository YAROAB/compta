<?php

namespace App\Enums;

/**
 * Régime d'imposition de l'organisation (Niger). Paramétrable, sans effet
 * comptable direct en J0 : il pilotera les déclarations fiscales (J4).
 */
enum RegimeFiscal: string
{
    use HasOptions;

    case ReelNormal = 'reel_normal';
    case ReelSimplifie = 'reel_simplifie';
    case Synthetique = 'synthetique';
    case NonAssujetti = 'non_assujetti';

    public function label(): string
    {
        return match ($this) {
            self::ReelNormal => 'Réel normal',
            self::ReelSimplifie => 'Réel simplifié',
            self::Synthetique => 'Synthétique',
            self::NonAssujetti => 'Non assujetti (exonéré)',
        };
    }
}
