<?php

namespace App\Models;

use App\Enums\ModeAmortissement;
use App\Enums\MotifSortie;
use App\Support\Montant;
use App\Support\PlanAmortissement;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Fiche du registre des immobilisations.
 *
 * @property int $id
 * @property int $organisation_id
 * @property string $code
 * @property string $libelle
 * @property string|null $localisation
 * @property int $compte_id
 * @property int|null $compte_amortissement_id
 * @property int|null $compte_dotation_id
 * @property Carbon $date_acquisition
 * @property Carbon $date_mise_en_service
 * @property string $valeur_origine
 * @property string $valeur_residuelle
 * @property ModeAmortissement $mode
 * @property int|null $duree
 * @property Carbon|null $date_sortie
 * @property MotifSortie|null $motif_sortie
 * @property string|null $prix_cession
 * @property int|null $ecriture_sortie_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'code', 'libelle', 'localisation', 'compte_id', 'compte_amortissement_id', 'compte_dotation_id',
    'date_acquisition', 'date_mise_en_service', 'valeur_origine', 'valeur_residuelle', 'mode', 'duree',
    'date_sortie', 'motif_sortie', 'prix_cession', 'ecriture_sortie_id',
])]
class Immobilisation extends Model
{
    protected function casts(): array
    {
        return [
            'date_acquisition' => 'date',
            'date_mise_en_service' => 'date',
            'date_sortie' => 'date',
            'valeur_origine' => 'decimal:2',
            'valeur_residuelle' => 'decimal:2',
            'prix_cession' => 'decimal:2',
            'mode' => ModeAmortissement::class,
            'motif_sortie' => MotifSortie::class,
        ];
    }

    /**
     * Plan théorique, du jour de mise en service à la fin de l'amortissement.
     *
     * @param  int  $moisCloture  mois de fin des exercices de l'organisation (12 = décembre)
     */
    public function plan(int $moisCloture = 12): PlanAmortissement
    {
        return new PlanAmortissement(
            Montant::enCentimes($this->valeur_origine) - Montant::enCentimes($this->valeur_residuelle),
            $this->mode,
            $this->duree,
            $this->date_mise_en_service->toImmutable(),
            $moisCloture,
            in_array($this->organisation->devise ?? 'XOF', ['XOF', 'XAF'], true) ? 100 : 1,
        );
    }

    /**
     * Sortie comptabilisée (écriture de sortie existante et non contre-passée).
     */
    public function estSortie(): bool
    {
        return $this->ecriture_sortie_id !== null
            && ! $this->ecritureSortie()->whereHas('contrepassation')->exists();
    }

    /**
     * Des dotations ou une sortie sont comptabilisées : la base du plan ne
     * change plus (contre-passez d'abord ces écritures).
     */
    public function estVerrouillee(): bool
    {
        return $this->dotations()->exists() || $this->estSortie();
    }

    /**
     * @param  Builder<Immobilisation>  $query
     */
    public function scopeSorties(Builder $query): void
    {
        $query->whereHas('ecritureSortie', fn ($q) => $q->whereDoesntHave('contrepassation'));
    }

    /**
     * Incorporelle (classe 21) : change les comptes de dotation et de cession.
     */
    public function estIncorporelle(): bool
    {
        return str_starts_with($this->compte->numero, '21');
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

    /**
     * @return BelongsTo<Compte, $this>
     */
    public function compteAmortissement(): BelongsTo
    {
        return $this->belongsTo(Compte::class, 'compte_amortissement_id');
    }

    /**
     * @return BelongsTo<Compte, $this>
     */
    public function compteDotation(): BelongsTo
    {
        return $this->belongsTo(Compte::class, 'compte_dotation_id');
    }

    /**
     * @return BelongsTo<Ecriture, $this>
     */
    public function ecritureSortie(): BelongsTo
    {
        return $this->belongsTo(Ecriture::class, 'ecriture_sortie_id');
    }

    /**
     * Dotations passées en écriture et non annulées par contre-passation.
     *
     * @return HasMany<DotationAmortissement, $this>
     */
    public function dotations(): HasMany
    {
        return $this->hasMany(DotationAmortissement::class)
            ->whereHas('ecriture', fn ($q) => $q->whereDoesntHave('contrepassation'));
    }
}
