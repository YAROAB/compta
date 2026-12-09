<?php

namespace App\Enums;

enum RoleOrganisation: string
{
    use HasOptions;

    case Admin = 'admin';
    case Comptable = 'comptable';
    case Lecteur = 'lecteur';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrateur',
            self::Comptable => 'Comptable',
            self::Lecteur => 'Lecteur',
        };
    }
}
