<?php

namespace App\Models;

use App\Enums\Periodicite;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Modèle d'écriture : des lignes types que l'on réutilise à la saisie. Avec
 * une périodicité, c'est un abonnement dont chaque échéance est générée au
 * brouillard ; la validation (et donc la numérotation) reste manuelle.
 *
 * @property int $id
 * @property int $organisation_id
 * @property int $journal_id
 * @property string $nom
 * @property string $libelle
 * @property string|null $reference
 * @property Periodicite|null $periodicite
 * @property int|null $jour
 * @property CarbonImmutable|null $prochaine_echeance
 * @property CarbonImmutable|null $date_fin
 * @property bool $actif
 * @property int|null $cree_par
 */
#[Fillable(['journal_id', 'nom', 'libelle', 'reference', 'periodicite', 'jour', 'prochaine_echeance', 'date_fin', 'actif', 'cree_par'])]
class ModeleEcriture extends Model
{
    protected $table = 'modeles_ecriture';

    /** Nature des écritures générées ; la clé est « modèle:date ». */
    public const NATURE = 'abonnement';

    protected function casts(): array
    {
        return [
            'periodicite' => Periodicite::class,
            'prochaine_echeance' => 'date',
            'date_fin' => 'date',
            'actif' => 'boolean',
        ];
    }

    public function estRecurrent(): bool
    {
        return $this->periodicite !== null && $this->prochaine_echeance !== null;
    }

    /** Une échéance reste à générer au plus tard à cette date. */
    public function estDu(CarbonInterface $date): bool
    {
        return $this->actif
            && $this->estRecurrent()
            && $this->prochaine_echeance->lte($date)
            && ($this->date_fin === null || $this->prochaine_echeance->lte($this->date_fin));
    }

    public function estTermine(): bool
    {
        return $this->estRecurrent() && $this->date_fin !== null && $this->prochaine_echeance->gt($this->date_fin);
    }

    /**
     * Échéance suivante : même jour, ramené au dernier jour des mois courts
     * (un loyer du 31 tombe le 28 février puis le 31 mars).
     */
    public function echeanceApres(CarbonInterface $date): CarbonImmutable
    {
        $mois = CarbonImmutable::parse($date)->startOfMonth()->addMonthsNoOverflow($this->periodicite->mois());

        return $mois->day(min($this->jour ?? $date->day, $mois->daysInMonth));
    }

    public function cleEcheance(CarbonInterface $date): string
    {
        return $this->id.':'.$date->format('Y-m-d');
    }

    /**
     * @return BelongsTo<Organisation, $this>
     */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /**
     * @return BelongsTo<Journal, $this>
     */
    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }

    /**
     * @return HasMany<LigneModeleEcriture, $this>
     */
    public function lignes(): HasMany
    {
        return $this->hasMany(LigneModeleEcriture::class)->orderBy('ordre');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cree_par');
    }
}
