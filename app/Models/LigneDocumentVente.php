<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ligne d'un devis ou d'une facture : article ou prestation, quantité,
 * prix unitaire hors taxe, code de TVA et compte de produit.
 *
 * @property int $id
 * @property int $document_vente_id
 * @property int $ordre
 * @property string $designation
 * @property string $quantite
 * @property string $prix_unitaire
 * @property int|null $taxe_id
 * @property int $compte_id
 * @property string $montant_ht
 */
#[Fillable(['ordre', 'designation', 'quantite', 'prix_unitaire', 'taxe_id', 'compte_id', 'montant_ht'])]
class LigneDocumentVente extends Model
{
    protected $table = 'lignes_document_vente';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'quantite' => 'decimal:3',
            'prix_unitaire' => 'decimal:2',
            'montant_ht' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<DocumentVente, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(DocumentVente::class, 'document_vente_id');
    }

    /**
     * @return BelongsTo<Taxe, $this>
     */
    public function taxe(): BelongsTo
    {
        return $this->belongsTo(Taxe::class);
    }

    /**
     * @return BelongsTo<Compte, $this>
     */
    public function compte(): BelongsTo
    {
        return $this->belongsTo(Compte::class);
    }
}
