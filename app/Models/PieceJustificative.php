<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pièce justificative déposée (facture, reçu…) : le fichier, le texte lu et
 * l'analyse qui a servi à proposer une écriture.
 *
 * @property int $id
 * @property int $organisation_id
 * @property int|null $user_id
 * @property int|null $ecriture_id
 * @property string $chemin
 * @property string $nom_original
 * @property string $mime
 * @property int $taille
 * @property string|null $texte
 * @property array<string, mixed>|null $analyse
 */
#[Table('pieces_justificatives')]
#[Fillable(['user_id', 'ecriture_id', 'chemin', 'nom_original', 'mime', 'taille', 'texte', 'analyse'])]
class PieceJustificative extends Model
{
    protected function casts(): array
    {
        return [
            'analyse' => 'array',
            'taille' => 'integer',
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
     * @return BelongsTo<Ecriture, $this>
     */
    public function ecriture(): BelongsTo
    {
        return $this->belongsTo(Ecriture::class);
    }
}
