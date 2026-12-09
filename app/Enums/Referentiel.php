<?php

namespace App\Enums;

/**
 * Référentiel comptable OHADA appliqué par une organisation.
 */
enum Referentiel: string
{
    use HasOptions;

    case Syscohada = 'syscohada';
    case Sycebnl = 'sycebnl';

    public function label(): string
    {
        return match ($this) {
            self::Syscohada => 'SYSCOHADA révisé (entreprises)',
            self::Sycebnl => 'SYCEBNL (associations, ONG, fondations)',
        };
    }
}
