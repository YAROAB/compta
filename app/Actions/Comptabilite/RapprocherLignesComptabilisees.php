<?php

namespace App\Actions\Comptabilite;

use App\Enums\StatutPiece;
use App\Models\LigneReleve;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Rapproche automatiquement chaque ligne de relevé avec l'écriture générée
 * depuis elle, dès que cette écriture est validée. Une écriture modifiée
 * entre-temps (montant ou compte différent) est laissée au rapprochement
 * manuel.
 */
class RapprocherLignesComptabilisees
{
    public function __construct(private Rapprocher $rapprocher) {}

    /**
     * @return int nombre de lignes rapprochées
     */
    public function handle(Organisation $organisation, ?User $auteur = null): int
    {
        $lignes = LigneReleve::query()
            ->where('organisation_id', $organisation->id)
            ->whereNull('rapprochement_id')
            ->whereHas('ecriture', fn ($q) => $q->where('statut', StatutPiece::Validee))
            ->with('ecriture.lignes')
            ->get();

        $nombre = 0;

        foreach ($lignes as $ligne) {
            $lignesEcriture = $ligne->ecriture->lignes->where('compte_id', $ligne->compte_id)->pluck('id')->all();

            try {
                $this->rapprocher->handle($organisation, [$ligne->id], $lignesEcriture, $auteur, automatique: true);
                $nombre++;
            } catch (ValidationException) {
                continue;
            }
        }

        return $nombre;
    }
}
