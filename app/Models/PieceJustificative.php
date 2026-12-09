<?php

namespace App\Models;

use App\Enums\OriginePiece;
use Carbon\CarbonImmutable;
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
 * @property OriginePiece $origine
 * @property string|null $commentaire
 * @property CarbonImmutable|null $ecartee_le
 * @property string|null $motif_ecart
 * @property string $chemin
 * @property string $nom_original
 * @property string $mime
 * @property int $taille
 * @property string|null $texte
 * @property array<string, mixed>|null $analyse
 */
#[Table('pieces_justificatives')]
#[Fillable(['user_id', 'origine', 'ecriture_id', 'chemin', 'nom_original', 'commentaire', 'mime', 'taille', 'texte', 'analyse', 'ecartee_le', 'motif_ecart'])]
class PieceJustificative extends Model
{
    protected function casts(): array
    {
        return [
            'analyse' => 'array',
            'taille' => 'integer',
            'origine' => OriginePiece::class,
            'ecartee_le' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Statut vu du client : reçue, comptabilisée ou écartée.
     */
    public function statut(): string
    {
        return match (true) {
            $this->ecriture_id !== null => 'comptabilisee',
            $this->ecartee_le !== null => 'ecartee',
            default => 'recue',
        };
    }

    /**
     * @return BelongsTo<Ecriture, $this>
     */
    public function ecriture(): BelongsTo
    {
        return $this->belongsTo(Ecriture::class);
    }
}
