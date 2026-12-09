<?php

namespace App\Models;

use App\Enums\StatutPeriode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Période (mois) d'un exercice. Une période verrouillée refuse toute saisie.
 *
 * @property int $id
 * @property int $exercice_id
 * @property int $numero
 * @property Carbon $date_debut
 * @property Carbon $date_fin
 * @property StatutPeriode $statut
 */
#[Fillable(['numero', 'date_debut', 'date_fin', 'statut'])]
class Periode extends Model
{
    protected function casts(): array
    {
        return [
            'date_debut' => 'date',
            'date_fin' => 'date',
            'statut' => StatutPeriode::class,
        ];
    }

    /**
     * @return BelongsTo<Exercice, $this>
     */
    public function exercice(): BelongsTo
    {
        return $this->belongsTo(Exercice::class);
    }
}
