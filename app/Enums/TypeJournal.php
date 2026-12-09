<?php

namespace App\Enums;

enum TypeJournal: string
{
    use HasOptions;

    case Achats = 'achats';
    case Ventes = 'ventes';
    case Tresorerie = 'tresorerie';
    case OperationsDiverses = 'operations_diverses';
    case ANouveaux = 'a_nouveaux';

    public function label(): string
    {
        return match ($this) {
            self::Achats => 'Achats',
            self::Ventes => 'Ventes',
            self::Tresorerie => 'Trésorerie',
            self::OperationsDiverses => 'Opérations diverses',
            self::ANouveaux => 'À-nouveaux',
        };
    }
}
