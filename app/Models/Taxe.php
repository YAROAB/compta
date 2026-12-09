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
 * @property string $categorie
 * @property Carbon|null $date_debut
 * @property Carbon|null $date_fin
 * @property string|null $reference_legale
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['code', 'libelle', 'taux', 'categorie', 'date_debut', 'date_fin', 'reference_legale', 'compte_collecte_id', 'compte_deductible_id', 'actif'])]
class Taxe extends Model
{
    protected function casts(): array
    {
        return [
            'taux' => 'decimal:2',
            'actif' => 'boolean',
            'date_debut' => 'date',
            'date_fin' => 'date',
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

    public const CATEGORIES = ['normal' => 'Taux normal', 'reduit' => 'Taux réduit', 'exonere' => 'Exonéré'];

    public function estExoneree(): bool
    {
        return $this->categorie === 'exonere';
    }

    /**
     * Le code s'applique-t-il à une opération de cette date ?
     */
    public function applicableLe(\DateTimeInterface $date): bool
    {
        $jour = $date->format('Y-m-d');

        return ($this->date_debut === null || $this->date_debut->toDateString() <= $jour)
            && ($this->date_fin === null || $this->date_fin->toDateString() >= $jour);
    }
}
