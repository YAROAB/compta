<?php

namespace App\Models;

use App\Enums\RoleOrganisation;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property int|null $current_organisation_id
 * @property-read Organisation|null $currentOrganisation
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /**
     * Organisations dont l'utilisateur est membre, avec son rôle.
     *
     * @return BelongsToMany<Organisation, $this>
     */
    public function organisations(): BelongsToMany
    {
        return $this->belongsToMany(Organisation::class)->withPivot('role')->withTimestamps();
    }

    /**
     * Organisation sur laquelle l'utilisateur travaille actuellement.
     *
     * @return BelongsTo<Organisation, $this>
     */
    public function currentOrganisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class, 'current_organisation_id');
    }

    public function roleIn(Organisation $organisation): ?RoleOrganisation
    {
        $membre = $this->organisations()->whereKey($organisation->id)->first();

        return $membre ? RoleOrganisation::from($membre->pivot->role) : null;
    }

    public function belongsToOrganisation(Organisation $organisation): bool
    {
        return $this->roleIn($organisation) !== null;
    }

    public function switchOrganisation(Organisation $organisation): void
    {
        $this->forceFill(['current_organisation_id' => $organisation->id])->save();
        $this->setRelation('currentOrganisation', $organisation);
    }
}
