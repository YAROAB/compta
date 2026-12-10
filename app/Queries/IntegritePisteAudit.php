<?php

namespace App\Queries;

use App\Models\Organisation;
use App\Models\TraceAudit;

/**
 * Recalcule la chaîne d'empreintes de la piste d'audit d'une organisation.
 * Une ligne altérée ou supprimée hors application casse la chaîne.
 */
class IntegritePisteAudit
{
    /**
     * @return array{intacte: bool, lignes: int, premiere_anomalie: int|null}
     */
    public function handle(Organisation $organisation): array
    {
        $precedente = null;
        $lignes = 0;

        foreach (TraceAudit::where('organisation_id', $organisation->id)->orderBy('id')->lazyById(500) as $trace) {
            $lignes++;

            if (! hash_equals(TraceAudit::calculerEmpreinte($precedente, $trace), $trace->empreinte)) {
                return ['intacte' => false, 'lignes' => $lignes, 'premiere_anomalie' => $trace->id];
            }

            $precedente = $trace->empreinte;
        }

        return ['intacte' => true, 'lignes' => $lignes, 'premiere_anomalie' => null];
    }
}
