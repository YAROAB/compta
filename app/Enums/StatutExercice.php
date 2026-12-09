<?php

namespace App\Enums;

enum StatutExercice: string
{
    use HasOptions;

    case Ouvert = 'ouvert';
    case Cloture = 'cloture';

    public function label(): string
    {
        return match ($this) {
            self::Ouvert => 'Ouvert',
            self::Cloture => 'Clôturé',
        };
    }
}
