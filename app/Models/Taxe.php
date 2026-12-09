<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Code de TVA : taux et comptes de TVA facturée et récupérable.
 *
 * @property int $id
 * @property int $organisation_id
 * @property string $code
 * @property string $libelle
 * @property string $taux
 * @property int|null $compte_collecte_id
 * @property int|null $compte_deductible_id
 * @property bool $actif
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['code', 'libelle', 'taux', 'compte_collecte_id', 'compte_deductible_id', 'actif'])]
class Taxe extends Model
{
    protected function casts(): array
    {
        return [
            'taux' => 'decimal:2',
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
    public function compteCollecte(): BelongsTo
    {
        return $this->belongsTo(Compte::class, 'compte_collecte_id');
    }

    /**
     * @return BelongsTo<Compte, $this>
     */
    public function compteDeductible(): BelongsTo
    {
        return $this->belongsTo(Compte::class, 'compte_deductible_id');
    }
}
