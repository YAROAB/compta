<?php

namespace App\Enums;

enum RoleOrganisation: string
{
    use HasOptions;

    case Admin = 'admin';
    case Comptable = 'comptable';
    case Lecteur = 'lecteur';

    /** Client d'un cabinet : dépose ses pièces, ne voit pas la comptabilité. */
    case Client = 'client';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrateur',
            self::Comptable => 'Comptable',
            self::Lecteur => 'Lecteur',
            self::Client => 'Client (dépôt de pièces)',
        };
    }
}
