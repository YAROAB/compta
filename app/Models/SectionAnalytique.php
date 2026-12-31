<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Section d'un plan analytique : un centre de coût, une activité, une agence.
 *
 * @property int $id
 * @property int $plan_analytique_id
 * @property string $code
 * @property string $intitule
 * @property bool $actif
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['code', 'intitule', 'actif'])]
class SectionAnalytique extends Model
{
    protected $table = 'sections_analytiques';

    protected function casts(): array
    {
        return ['actif' => 'boolean'];
    }

    /**
     * @return BelongsTo<PlanAnalytique, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(PlanAnalytique::class, 'plan_analytique_id');
    }

    /**
     * @return HasMany<VentilationAnalytique, $this>
     */
    public function ventilations(): HasMany
    {
        return $this->hasMany(VentilationAnalytique::class);
    }
}
