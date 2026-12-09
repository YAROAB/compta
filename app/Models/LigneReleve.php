<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Opération d'un relevé. Montant signé : + entrée de fonds, - sortie.
 *
 * @property int $id
 * @property int $organisation_id
 * @property int $compte_id
 * @property int $releve_id
 * @property int|null $rapprochement_id
 * @property CarbonImmutable $date
 * @property string $libelle
 * @property string|null $reference
 * @property string $montant
 * @property string $empreinte
 */
#[Fillable(['organisation_id', 'compte_id', 'releve_id', 'rapprochement_id', 'date', 'libelle', 'reference', 'montant', 'empreinte'])]
class LigneReleve extends Model
{
    protected $table = 'lignes_releve';

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'montant' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Releve, $this>
     */
    public function releve(): BelongsTo
    {
        return $this->belongsTo(Releve::class);
    }

    /**
     * @return BelongsTo<Rapprochement, $this>
     */
    public function rapprochement(): BelongsTo
    {
        return $this->belongsTo(Rapprochement::class);
    }
}
