<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Relevé importé (banque, mobile money…) d'un compte de trésorerie.
 *
 * @property int $id
 * @property int $organisation_id
 * @property int $compte_id
 * @property int|null $user_id
 * @property string $source
 * @property string|null $fichier
 * @property CarbonImmutable $date_debut
 * @property CarbonImmutable $date_fin
 * @property string|null $solde_final
 * @property int $nombre_lignes
 * @property int $nombre_doublons
 */
#[Fillable(['organisation_id', 'compte_id', 'user_id', 'source', 'fichier', 'date_debut', 'date_fin', 'solde_final', 'nombre_lignes', 'nombre_doublons'])]
class Releve extends Model
{
    protected function casts(): array
    {
        return [
            'date_debut' => 'date',
            'date_fin' => 'date',
            'solde_final' => 'decimal:2',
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
     * @return HasMany<LigneReleve, $this>
     */
    public function lignes(): HasMany
    {
        return $this->hasMany(LigneReleve::class);
    }
}
