<?php

namespace App\Enums;

enum TypeDocumentVente: string
{
    use HasOptions;

    case Devis = 'devis';
    case Facture = 'facture';

    public function label(): string
    {
        return match ($this) {
            self::Devis => 'Devis',
            self::Facture => 'Facture',
        };
    }

    /**
     * Préfixe du numéro : DEV-2026-0001, FAC-2026-0001.
     */
    public function prefixe(): string
    {
        return match ($this) {
            self::Devis => 'DEV',
            self::Facture => 'FAC',
        };
    }
}
