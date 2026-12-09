<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Rubrique du budget d'un projet (activité, nature de dépense…).
 *
 * @property int $id
 * @property int $projet_id
 * @property string $code
 * @property string $libelle
 * @property string $montant
 * @property int $ordre
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['code', 'libelle', 'montant', 'ordre'])]
class LigneBudgetaire extends Model
{
    protected $table = 'lignes_budgetaires';

    protected function casts(): array
    {
        return [
            'montant' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Projet, $this>
     */
    public function projet(): BelongsTo
    {
        return $this->belongsTo(Projet::class);
    }
}
