<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ligne type d'un modèle d'écriture, recopiée telle quelle à la génération.
 *
 * @property int $id
 * @property int $modele_ecriture_id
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
 */
#[Fillable(['ordre', 'compte_id', 'tiers_id', 'taxe_id', 'projet_id', 'ligne_budgetaire_id', 'libelle', 'debit', 'credit', 'base_taxe'])]
class LigneModeleEcriture extends Model
{
    protected $table = 'lignes_modele_ecriture';

    protected function casts(): array
    {
        return [
            'debit' => 'decimal:2',
            'credit' => 'decimal:2',
            'base_taxe' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<ModeleEcriture, $this>
     */
    public function modele(): BelongsTo
    {
        return $this->belongsTo(ModeleEcriture::class, 'modele_ecriture_id');
    }

    /**
     * @return BelongsTo<Compte, $this>
     */
    public function compte(): BelongsTo
    {
        return $this->belongsTo(Compte::class);
    }
}
