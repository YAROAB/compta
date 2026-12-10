<?php

namespace App\Enums;

enum MotifSortie: string
{
    use HasOptions;

    case Cession = 'cession';

    /** Mise au rebut, destruction, vol : sortie sans prix. */
    case MiseAuRebut = 'mise_au_rebut';

    public function label(): string
    {
        return match ($this) {
            self::Cession => 'Cession (vente)',
            self::MiseAuRebut => 'Mise au rebut, perte ou vol',
        };
    }
}
