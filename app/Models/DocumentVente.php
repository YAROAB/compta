<?php

namespace App\Models;

use App\Enums\StatutDocumentVente;
use App\Enums\TypeDocumentVente;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Devis ou facture de vente adressé à un client.
 *
 * @property int $id
 * @property int $organisation_id
 * @property TypeDocumentVente $type
 * @property StatutDocumentVente $statut
 * @property string|null $numero
 * @property int $tiers_id
 * @property Carbon $date
 * @property Carbon|null $date_echeance
 * @property string|null $objet
 * @property string|null $notes
 * @property string $total_ht
 * @property string $total_tva
 * @property string $total_ttc
 * @property int|null $devis_id
 * @property int|null $ecriture_id
 * @property int|null $cree_par
 * @property Carbon|null $emis_le
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'type', 'statut', 'numero', 'tiers_id', 'date', 'date_echeance', 'objet', 'notes',
    'total_ht', 'total_tva', 'total_ttc', 'devis_id', 'ecriture_id', 'cree_par', 'emis_le',
])]
class DocumentVente extends Model
{
    protected $table = 'documents_vente';

    protected function casts(): array
    {
        return [
            'type' => TypeDocumentVente::class,
            'statut' => StatutDocumentVente::class,
            'date' => 'date',
            'date_echeance' => 'date',
            'total_ht' => 'decimal:2',
            'total_tva' => 'decimal:2',
            'total_ttc' => 'decimal:2',
            'emis_le' => 'datetime',
        ];
    }

    public function estFacture(): bool
    {
        return $this->type === TypeDocumentVente::Facture;
    }

    /**
     * Brouillon de facture ou devis non encore facturé.
     */
    public function estModifiable(): bool
    {
        return $this->statut === StatutDocumentVente::Brouillon;
    }

    /**
     * Numéro ou, pour une facture brouillon, la mention « Brouillon ».
     */
    public function intitule(): string
    {
        return $this->type->label().' '.($this->numero ?? 'brouillon');
    }

    /**
     * @return BelongsTo<Organisation, $this>
     */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /**
     * @return BelongsTo<Tiers, $this>
     */
    public function tiers(): BelongsTo
    {
        return $this->belongsTo(Tiers::class);
    }

    /**
     * @return HasMany<LigneDocumentVente, $this>
     */
    public function lignes(): HasMany
    {
        return $this->hasMany(LigneDocumentVente::class)->orderBy('ordre');
    }

    /**
     * @return BelongsTo<DocumentVente, $this>
     */
    public function devis(): BelongsTo
    {
        return $this->belongsTo(DocumentVente::class, 'devis_id');
    }

    /**
     * Facture issue de ce devis.
     *
     * @return HasOne<DocumentVente, $this>
     */
    public function facture(): HasOne
    {
        return $this->hasOne(DocumentVente::class, 'devis_id');
    }

    /**
     * @return BelongsTo<Ecriture, $this>
     */
    public function ecriture(): BelongsTo
    {
        return $this->belongsTo(Ecriture::class);
    }
}
