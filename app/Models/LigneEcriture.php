<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Ligne d'une écriture : un montant au débit ou au crédit d'un compte.
 *
 * @property int $id
 * @property int $ecriture_id
 * @property int $ordre
 * @property int $compte_id
 * @property int|null $tiers_id
 * @property int|null $taxe_id
 * @property int|null $projet_id
 * @property int|null $ligne_budgetaire_id
 * @property string|null $base_taxe
 * @property string|null $libelle
 * @property string $debit
 * @property string $credit
 * @property string|null $lettrage
 * @property Carbon|null $lettree_le
 */
#[Fillable(['ordre', 'compte_id', 'tiers_id', 'taxe_id', 'projet_id', 'ligne_budgetaire_id', 'libelle', 'debit', 'credit', 'base_taxe'])]
class LigneEcriture extends Model
{
    protected $table = 'lignes_ecriture';

    protected function casts(): array
    {
        return [
            'debit' => 'decimal:2',
            'credit' => 'decimal:2',
            'base_taxe' => 'decimal:2',
            'lettree_le' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Ecriture, $this>
     */
    public function ecriture(): BelongsTo
    {
        return $this->belongsTo(Ecriture::class);
    }

    /**
     * @return BelongsTo<Compte, $this>
     */
    public function compte(): BelongsTo
    {
        return $this->belongsTo(Compte::class);
    }

    /**
     * @return BelongsTo<Projet, $this>
     */
    public function projet(): BelongsTo
    {
        return $this->belongsTo(Projet::class);
    }

    /**
     * @return BelongsTo<LigneBudgetaire, $this>
     */
    public function ligneBudgetaire(): BelongsTo
    {
        return $this->belongsTo(LigneBudgetaire::class);
    }

    /**
     * Ventilation analytique de la ligne, section par section.
     *
     * @return HasMany<VentilationAnalytique, $this>
     */
    public function ventilations(): HasMany
    {
        return $this->hasMany(VentilationAnalytique::class)->orderBy('id');
    }

    /**
     * @return BelongsTo<Taxe, $this>
     */
    public function taxe(): BelongsTo
    {
        return $this->belongsTo(Taxe::class);
    }

    /**
     * @return BelongsTo<Tiers, $this>
     */
    public function tiers(): BelongsTo
    {
        return $this->belongsTo(Tiers::class);
    }
}
