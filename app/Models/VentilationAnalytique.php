<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Part du montant d'une ligne d'écriture affectée à une section analytique.
 *
 * @property int $id
 * @property int $ligne_ecriture_id
 * @property int $section_analytique_id
 * @property string $montant
 */
#[Fillable(['section_analytique_id', 'montant'])]
class VentilationAnalytique extends Model
{
    protected $table = 'ventilations_analytiques';

    protected function casts(): array
    {
        return ['montant' => 'decimal:2'];
    }

    /**
     * @return BelongsTo<LigneEcriture, $this>
     */
    public function ligne(): BelongsTo
    {
        return $this->belongsTo(LigneEcriture::class, 'ligne_ecriture_id');
    }

    /**
     * @return BelongsTo<SectionAnalytique, $this>
     */
    public function section(): BelongsTo
    {
        return $this->belongsTo(SectionAnalytique::class, 'section_analytique_id');
    }
}
