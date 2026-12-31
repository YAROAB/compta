<?php

namespace App\Models;

use App\Enums\Referentiel;
use App\Enums\RegimeFiscal;
use App\Enums\SystemeComptable;
use Database\Factories\OrganisationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Entité tenant une comptabilité : entreprise, association, ONG ou projet.
 *
 * @property int $id
 * @property string $nom
 * @property string|null $sigle
 * @property string|null $forme_juridique
 * @property string|null $nif
 * @property string|null $rccm
 * @property string|null $adresse
 * @property string|null $ville
 * @property string $pays
 * @property string|null $telephone
 * @property string|null $email
 * @property Referentiel $referentiel
 * @property SystemeComptable $systeme
 * @property RegimeFiscal|null $regime_fiscal
 * @property bool $assujetti_tva
 * @property string $devise
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'nom', 'sigle', 'forme_juridique', 'nif', 'rccm', 'adresse', 'ville', 'pays',
    'telephone', 'email', 'referentiel', 'systeme', 'regime_fiscal', 'assujetti_tva', 'devise',
])]
class Organisation extends Model
{
    /** @use HasFactory<OrganisationFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'referentiel' => Referentiel::class,
            'systeme' => SystemeComptable::class,
            'regime_fiscal' => RegimeFiscal::class,
            'assujetti_tva' => 'boolean',
        ];
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role')->withTimestamps();
    }

    /**
     * @return HasMany<Compte, $this>
     */
    public function comptes(): HasMany
    {
        return $this->hasMany(Compte::class);
    }

    /**
     * @return HasMany<Tiers, $this>
     */
    public function tiers(): HasMany
    {
        return $this->hasMany(Tiers::class);
    }

    /**
     * @return HasMany<Journal, $this>
     */
    public function journaux(): HasMany
    {
        return $this->hasMany(Journal::class);
    }

    /**
     * @return HasMany<Taxe, $this>
     */
    public function taxes(): HasMany
    {
        return $this->hasMany(Taxe::class);
    }

    /**
     * @return HasMany<Ecriture, $this>
     */
    public function ecritures(): HasMany
    {
        return $this->hasMany(Ecriture::class);
    }

    /**
     * @return HasMany<Exercice, $this>
     */
    public function exercices(): HasMany
    {
        return $this->hasMany(Exercice::class)->orderByDesc('date_debut');
    }

    /**
     * @return HasMany<Projet, $this>
     */
    public function projets(): HasMany
    {
        return $this->hasMany(Projet::class)->orderBy('code');
    }

    /**
     * @return HasMany<PlanAnalytique, $this>
     */
    public function plansAnalytiques(): HasMany
    {
        return $this->hasMany(PlanAnalytique::class)->orderBy('code');
    }

    /**
     * @return HasMany<PieceJustificative, $this>
     */
    public function pieces(): HasMany
    {
        return $this->hasMany(PieceJustificative::class);
    }

    /**
     * @return HasMany<Immobilisation, $this>
     */
    public function immobilisations(): HasMany
    {
        return $this->hasMany(Immobilisation::class);
    }
}
