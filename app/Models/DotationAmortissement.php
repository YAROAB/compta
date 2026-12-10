<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Part d'une écriture de dotation (ou de sortie) revenant à une immobilisation.
 *
 * @property int $id
 * @property int $immobilisation_id
 * @property int $ecriture_id
 * @property int $exercice_id
 * @property string $montant
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('dotations_amortissement')]
#[Fillable(['immobilisation_id', 'ecriture_id', 'exercice_id', 'montant'])]
class DotationAmortissement extends Model
{
    protected function casts(): array
    {
        return ['montant' => 'decimal:2'];
    }

    /**
     * @return BelongsTo<Immobilisation, $this>
     */
    public function immobilisation(): BelongsTo
    {
        return $this->belongsTo(Immobilisation::class);
    }

    /**
     * @return BelongsTo<Ecriture, $this>
     */
    public function ecriture(): BelongsTo
    {
        return $this->belongsTo(Ecriture::class);
    }
}
