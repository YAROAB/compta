<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Plan analytique : un axe d'analyse des charges et des produits (centres
 * de coût, activités, agences…).
 *
 * @property int $id
 * @property int $organisation_id
 * @property string $code
 * @property string $intitule
 * @property bool $actif
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['code', 'intitule', 'actif'])]
class PlanAnalytique extends Model
{
    protected $table = 'plans_analytiques';

    protected function casts(): array
    {
        return ['actif' => 'boolean'];
    }

    /**
     * @return BelongsTo<Organisation, $this>
     */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /**
     * @return HasMany<SectionAnalytique, $this>
     */
    public function sections(): HasMany
    {
        return $this->hasMany(SectionAnalytique::class)->orderBy('code');
    }
}
