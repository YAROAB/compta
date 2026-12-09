<?php

namespace App\Enums;

enum StatutDocumentVente: string
{
    use HasOptions;

    /** Modifiable et supprimable. Une facture brouillon n'a pas de numéro. */
    case Brouillon = 'brouillon';

    /** Facture numérotée et comptabilisée : elle ne se modifie plus. */
    case Emis = 'emis';

    /** Devis transformé en facture. */
    case Transforme = 'transforme';

    public function label(): string
    {
        return match ($this) {
            self::Brouillon => 'Brouillon',
            self::Emis => 'Émise',
            self::Transforme => 'Facturé',
        };
    }
}
