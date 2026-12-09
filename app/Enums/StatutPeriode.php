<?php

namespace App\Enums;

enum StatutPeriode: string
{
    use HasOptions;

    case Ouverte = 'ouverte';
    case Verrouillee = 'verrouillee';

    public function label(): string
    {
        return match ($this) {
            self::Ouverte => 'Ouverte',
            self::Verrouillee => 'Verrouillée',
        };
    }
}
