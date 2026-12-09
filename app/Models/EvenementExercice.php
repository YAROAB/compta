<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Trace d'une opération sensible sur un exercice.
 *
 * @property int $id
 * @property int $exercice_id
 * @property int|null $user_id
 * @property string $action
 * @property string|null $motif
 * @property int|null $ecriture_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('evenements_exercice')]
#[Fillable(['user_id', 'action', 'motif', 'ecriture_id'])]
class EvenementExercice extends Model
{
    public const CLOTURE = 'cloture';

    public const AFFECTATION = 'affectation';

    public const REOUVERTURE = 'reouverture';

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Ecriture, $this>
     */
    public function ecriture(): BelongsTo
    {
        return $this->belongsTo(Ecriture::class);
    }

    public function libelleAction(): string
    {
        return match ($this->action) {
            self::CLOTURE => 'Clôture',
            self::AFFECTATION => 'Affectation du résultat',
            self::REOUVERTURE => 'Réouverture',
            default => $this->action,
        };
    }
}
