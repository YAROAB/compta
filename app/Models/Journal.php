<?php

namespace App\Models;

use App\Enums\TypeJournal;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Journal de saisie : achats, ventes, banque, caisse, opérations diverses.
 *
 * @property int $id
 * @property int $organisation_id
 * @property string $code
 * @property string $libelle
 * @property TypeJournal $type
 * @property int|null $compte_id
 * @property bool $actif
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['code', 'libelle', 'type', 'compte_id', 'actif'])]
class Journal extends Model
{
    protected $table = 'journaux';

    protected function casts(): array
    {
        return [
            'type' => TypeJournal::class,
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
     * @return BelongsTo<Compte, $this>
     */
    public function compte(): BelongsTo
    {
        return $this->belongsTo(Compte::class);
    }

    /**
     * @return HasMany<Ecriture, $this>
     */
    public function ecritures(): HasMany
    {
        return $this->hasMany(Ecriture::class);
    }
}
