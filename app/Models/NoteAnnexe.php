<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Note annexe rédigée d'un exercice.
 *
 * @property int $id
 * @property int $exercice_id
 * @property string $code
 * @property string $contenu
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('notes_annexes')]
#[Fillable(['code', 'contenu'])]
class NoteAnnexe extends Model
{
    /**
     * @return BelongsTo<Exercice, $this>
     */
    public function exercice(): BelongsTo
    {
        return $this->belongsTo(Exercice::class);
    }
}
