<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Montant budgété d'un compte de charge ou de produit pour un mois de
 * l'exercice. Un compte de regroupement (ex. 62) couvre ses sous-comptes.
 *
 * @property int $id
 * @property int $organisation_id
 * @property int $exercice_id
 * @property int $periode_id
 * @property int $compte_id
 * @property string $montant
 */
#[Fillable(['organisation_id', 'exercice_id', 'periode_id', 'compte_id', 'montant'])]
class Budget extends Model
{
    protected function casts(): array
    {
        return [
            'montant' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Compte, $this>
     */
    public function compte(): BelongsTo
    {
        return $this->belongsTo(Compte::class);
    }

    /**
     * @return BelongsTo<Periode, $this>
     */
    public function periode(): BelongsTo
    {
        return $this->belongsTo(Periode::class);
    }
}
