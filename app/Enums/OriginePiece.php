<?php

namespace App\Enums;

enum OriginePiece: string
{
    use HasOptions;

    /** Déposée par le comptable, directement depuis la saisie. */
    case Cabinet = 'cabinet';

    /** Déposée par le client depuis son espace, à comptabiliser par le cabinet. */
    case Client = 'client';

    public function label(): string
    {
        return match ($this) {
            self::Cabinet => 'Cabinet',
            self::Client => 'Client',
        };
    }
}
