<?php

namespace App\Enums;

/**
 * Système de présentation des états financiers (Acte uniforme OHADA 2017).
 */
enum SystemeComptable: string
{
    use HasOptions;

    case Normal = 'normal';
    case Minimal = 'minimal';

    public function label(): string
    {
        return match ($this) {
            self::Normal => 'Système normal',
            self::Minimal => 'Système minimal de trésorerie (SMT)',
        };
    }
}
