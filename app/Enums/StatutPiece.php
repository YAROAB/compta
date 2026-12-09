<?php

namespace App\Enums;

enum StatutPiece: string
{
    use HasOptions;

    /** Modifiable et supprimable, absent des états. */
    case Brouillard = 'brouillard';

    /** Numérotée et définitive : seule une contre-passation l'annule. */
    case Validee = 'validee';

    public function label(): string
    {
        return match ($this) {
            self::Brouillard => 'Brouillard',
            self::Validee => 'Validée',
        };
    }
}
