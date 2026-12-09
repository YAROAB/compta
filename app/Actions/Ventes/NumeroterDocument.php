<?php

namespace App\Actions\Ventes;

use App\Enums\TypeDocumentVente;
use App\Models\DocumentVente;
use App\Models\Organisation;
use Carbon\CarbonInterface;

/**
 * Numéro suivant, sans trou, par type et par année : FAC-2026-0001. À
 * appeler dans une transaction : la ligne de l'organisation est verrouillée
 * pour que deux émissions simultanées n'obtiennent pas le même numéro.
 */
class NumeroterDocument
{
    public function handle(Organisation $organisation, TypeDocumentVente $type, CarbonInterface $date): string
    {
        Organisation::query()->whereKey($organisation->id)->lockForUpdate()->value('id');

        $prefixe = $type->prefixe().'-'.$date->format('Y').'-';

        $dernier = DocumentVente::query()
            ->where('organisation_id', $organisation->id)
            ->where('type', $type)
            ->where('numero', 'like', $prefixe.'%')
            ->pluck('numero')
            ->map(fn (string $numero) => (int) substr($numero, strlen($prefixe)))
            ->max() ?? 0;

        return $prefixe.str_pad((string) ($dernier + 1), 4, '0', STR_PAD_LEFT);
    }
}
