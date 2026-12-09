<?php

namespace App\Models;

use App\Enums\TypeTiers;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Client, fournisseur, salarié ou autre tiers, rattaché à un compte collectif.
 *
 * @property int $id
 * @property int $organisation_id
 * @property int $compte_id
 * @property TypeTiers $type
 * @property string $code
 * @property string $nom
 * @property string|null $nif
 * @property string|null $rccm
 * @property string|null $telephone
 * @property string|null $email
 * @property string|null $adresse
 * @property string|null $ville
 * @property bool $actif
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['compte_id', 'type', 'code', 'nom', 'nif', 'rccm', 'telephone', 'email', 'adresse', 'ville', 'actif'])]
class Tiers extends Model
{
    protected $table = 'tiers';

    protected function casts(): array
    {
        return [
            'type' => TypeTiers::class,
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
}
