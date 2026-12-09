<?php

namespace App\Models;

use App\Enums\StatutExercice;
use Database\Factories\ExerciceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Exercice comptable d'une organisation, découpé en périodes mensuelles.
 *
 * @property int $id
 * @property int $organisation_id
 * @property string $libelle
 * @property Carbon $date_debut
 * @property Carbon $date_fin
 * @property StatutExercice $statut
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['libelle', 'date_debut', 'date_fin', 'statut'])]
class Exercice extends Model
{
    /** @use HasFactory<ExerciceFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'date_debut' => 'date',
            'date_fin' => 'date',
            'statut' => StatutExercice::class,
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
     * @return HasMany<Periode, $this>
     */
    public function periodes(): HasMany
    {
        return $this->hasMany(Periode::class)->orderBy('numero');
    }

    /**
     * @return HasMany<NoteAnnexe, $this>
     */
    public function notesAnnexes(): HasMany
    {
        return $this->hasMany(NoteAnnexe::class);
    }

    /**
     * @return HasMany<EvenementExercice, $this>
     */
    public function evenements(): HasMany
    {
        return $this->hasMany(EvenementExercice::class)->latest('id');
    }
}
