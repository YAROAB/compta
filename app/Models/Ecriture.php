<?php

namespace App\Models;

use App\Enums\StatutPiece;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Pièce comptable : un ensemble de lignes équilibrées passées dans un journal.
 *
 * @property int $id
 * @property int $organisation_id
 * @property int $exercice_id
 * @property int $periode_id
 * @property int $journal_id
 * @property int|null $numero
 * @property Carbon $date
 * @property string|null $reference
 * @property string $libelle
 * @property string $montant
 * @property StatutPiece $statut
 * @property string|null $nature
 * @property string|null $cle_nature
 * @property int|null $contrepassation_de_id
 * @property int|null $cree_par
 * @property int|null $validee_par
 * @property Carbon|null $validee_le
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'exercice_id', 'periode_id', 'journal_id', 'numero', 'date', 'reference', 'libelle',
    'montant', 'statut', 'nature', 'cle_nature', 'contrepassation_de_id', 'cree_par', 'validee_par', 'validee_le',
])]
class Ecriture extends Model
{
    protected function casts(): array
    {
        return [
            'date' => 'date',
            'montant' => 'decimal:2',
            'statut' => StatutPiece::class,
            'validee_le' => 'datetime',
        ];
    }

    /** Liquidation mensuelle de la TVA (OD générée). */
    public const NATURE_LIQUIDATION_TVA = 'liquidation_tva';

    public const NATURE_A_NOUVEAUX = 'a_nouveaux';

    public const NATURE_AFFECTATION_RESULTAT = 'affectation_resultat';

    /** Dotations aux amortissements de l'exercice (registre des immobilisations). */
    public const NATURE_DOTATIONS_AMORTISSEMENTS = 'dotations_amortissements';

    public const NATURE_SORTIE_IMMOBILISATION = 'sortie_immobilisation';

    public function estValidee(): bool
    {
        return $this->statut === StatutPiece::Validee;
    }

    /**
     * Numéro affiché : code journal et rang dans l'exercice, ex. VE-00012.
     */
    public function numeroComplet(): ?string
    {
        return $this->numero === null
            ? null
            : $this->journal->code.'-'.str_pad((string) $this->numero, 5, '0', STR_PAD_LEFT);
    }

    /**
     * @return BelongsTo<Organisation, $this>
     */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /**
     * @return BelongsTo<Exercice, $this>
     */
    public function exercice(): BelongsTo
    {
        return $this->belongsTo(Exercice::class);
    }

    /**
     * @return BelongsTo<Periode, $this>
     */
    public function periode(): BelongsTo
    {
        return $this->belongsTo(Periode::class);
    }

    /**
     * @return BelongsTo<Journal, $this>
     */
    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }

    /**
     * @return HasMany<LigneEcriture, $this>
     */
    public function lignes(): HasMany
    {
        return $this->hasMany(LigneEcriture::class)->orderBy('ordre');
    }

    /**
     * Écriture annulée par celle-ci.
     *
     * @return BelongsTo<Ecriture, $this>
     */
    public function contrepassationDe(): BelongsTo
    {
        return $this->belongsTo(Ecriture::class, 'contrepassation_de_id');
    }

    /**
     * Écriture qui annule celle-ci.
     *
     * @return HasOne<Ecriture, $this>
     */
    public function contrepassation(): HasOne
    {
        return $this->hasOne(Ecriture::class, 'contrepassation_de_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cree_par');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function validateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validee_par');
    }
}
