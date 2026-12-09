<?php

namespace App\Models;

use App\Enums\TypeCompte;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Compte du plan comptable d'une organisation.
 *
 * @property int $id
 * @property int $organisation_id
 * @property int|null $parent_id
 * @property string $numero
 * @property string $libelle
 * @property int $classe
 * @property TypeCompte $type
 * @property bool $lettrable
 * @property bool $regroupement
 * @property bool $actif
 * @property bool $personnalise
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['parent_id', 'numero', 'libelle', 'classe', 'type', 'lettrable', 'regroupement', 'actif', 'personnalise'])]
class Compte extends Model
{
    protected function casts(): array
    {
        return [
            'type' => TypeCompte::class,
            'lettrable' => 'boolean',
            'regroupement' => 'boolean',
            'actif' => 'boolean',
            'personnalise' => 'boolean',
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
     * @return BelongsTo<Compte, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Compte::class, 'parent_id');
    }

    /**
     * @return HasMany<Compte, $this>
     */
    public function enfants(): HasMany
    {
        return $this->hasMany(Compte::class, 'parent_id');
    }

    /**
     * @return HasMany<Tiers, $this>
     */
    public function tiers(): HasMany
    {
        return $this->hasMany(Tiers::class);
    }

    /**
     * @return HasMany<LigneEcriture, $this>
     */
    public function lignes(): HasMany
    {
        return $this->hasMany(LigneEcriture::class);
    }

    /**
     * Comptes ouverts à la saisie : actifs et sans sous-compte.
     *
     * @param  Builder<Compte>  $query
     */
    public function scopeImputables(Builder $query): void
    {
        $query->where('actif', true)->where('regroupement', false);
    }
}
