<?php

namespace App\Actions\Ventes;

use App\Enums\StatutDocumentVente;
use App\Enums\TypeDocumentVente;
use App\Models\DocumentVente;
use App\Models\LigneDocumentVente;
use App\Models\Organisation;
use App\Models\User;
use App\Support\Montant;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Reprend un devis dans une facture brouillon datée du jour, à vérifier puis
 * à émettre. Le devis passe à l'état « Facturé » et ne se modifie plus.
 */
class TransformerDevis
{
    public function __construct(private EnregistrerDocumentVente $enregistrer) {}

    public function handle(Organisation $organisation, User $auteur, DocumentVente $devis, CarbonInterface $date): DocumentVente
    {
        if ($devis->type !== TypeDocumentVente::Devis || $devis->statut !== StatutDocumentVente::Brouillon) {
            throw new LogicException('Seul un devis non facturé se transforme en facture.');
        }

        return DB::transaction(function () use ($organisation, $auteur, $devis, $date) {
            $facture = $this->enregistrer->handle($organisation, $auteur, [
                'type' => TypeDocumentVente::Facture,
                'tiers_id' => $devis->tiers_id,
                'date' => $date,
                'date_echeance' => null,
                'objet' => $devis->objet,
                'notes' => $devis->notes,
                'devis_id' => $devis->id,
            ], $devis->lignes->map(fn (LigneDocumentVente $l) => [
                'designation' => $l->designation,
                'quantite' => (string) $l->quantite,
                'prix_unitaire' => Montant::enCentimes($l->prix_unitaire),
                'taxe_id' => $l->taxe_id,
                'compte_id' => $l->compte_id,
            ])->values()->all());

            $devis->update(['statut' => StatutDocumentVente::Transforme]);

            return $facture;
        });
    }
}
