<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pointage d'une ou plusieurs lignes de relevé avec une ou plusieurs lignes
 * d'écriture du même compte, de même total.
 *
 * @property int $id
 * @property int $organisation_id
 * @property int $compte_id
 * @property int|null $user_id
 * @property bool $automatique
 */
#[Fillable(['organisation_id', 'compte_id', 'user_id', 'automatique'])]
class Rapprochement extends Model
{
    protected function casts(): array
    {
        return ['automatique' => 'boolean'];
    }

    /**
     * @return HasMany<LigneReleve, $this>
     */
    public function lignesReleve(): HasMany
    {
        return $this->hasMany(LigneReleve::class);
    }

    /**
     * @return BelongsToMany<LigneEcriture, $this>
     */
    public function lignesEcriture(): BelongsToMany
    {
        return $this->belongsToMany(LigneEcriture::class, 'rapprochement_ligne_ecriture');
    }
}
