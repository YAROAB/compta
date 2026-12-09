<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Projet de développement financé par un bailleur, avec son budget.
 *
 * @property int $id
 * @property int $organisation_id
 * @property string $code
 * @property string $intitule
 * @property string|null $bailleur
 * @property string|null $convention
 * @property int|null $compte_tresorerie_id
 * @property Carbon $date_debut
 * @property Carbon $date_fin
 * @property bool $actif
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['code', 'intitule', 'bailleur', 'convention', 'compte_tresorerie_id', 'date_debut', 'date_fin', 'actif'])]
class Projet extends Model
{
    protected function casts(): array
    {
        return [
            'date_debut' => 'date',
            'date_fin' => 'date',
            'actif' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Organisation, $this>
     */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /**
     * @return HasMany<LigneBudgetaire, $this>
     */
    public function lignesBudgetaires(): HasMany
    {
        return $this->hasMany(LigneBudgetaire::class)->orderBy('ordre')->orderBy('code');
    }

    /**
     * @return BelongsTo<Compte, $this>
     */
    public function compteTresorerie(): BelongsTo
    {
        return $this->belongsTo(Compte::class, 'compte_tresorerie_id');
    }
}
