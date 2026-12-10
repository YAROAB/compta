<?php

namespace App\Models;

use App\Enums\ActionAudit;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Ligne de la piste d'audit. En ajout seul : un trigger PostgreSQL refuse
 * toute modification ou suppression.
 *
 * @property int $id
 * @property int $organisation_id
 * @property int|null $user_id
 * @property string|null $utilisateur
 * @property ActionAudit $action
 * @property string|null $objet_type
 * @property int|null $objet_id
 * @property string $description
 * @property array<string, mixed>|null $details
 * @property string|null $ip
 * @property string $empreinte
 * @property Carbon $created_at
 */
#[Table('journal_audit')]
#[Fillable(['user_id', 'utilisateur', 'action', 'objet_type', 'objet_id', 'description', 'details', 'ip', 'empreinte', 'created_at'])]
class TraceAudit extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'action' => ActionAudit::class,
            'details' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('La piste d\'audit ne se modifie pas.'));
        static::deleting(fn () => throw new LogicException('La piste d\'audit ne se supprime pas.'));
    }

    /**
     * @return BelongsTo<Organisation, $this>
     */
    public function organisation(): BelongsTo
    {
        return $this->belongsTo(Organisation::class);
    }

    /**
     * Empreinte SHA-256 de la ligne, chaînée à celle de la ligne précédente
     * de la même organisation.
     */
    public static function calculerEmpreinte(?string $precedente, self $trace): string
    {
        return hash('sha256', implode('|', [
            $precedente ?? '',
            $trace->organisation_id,
            $trace->user_id ?? '',
            $trace->action->value,
            $trace->objet_type ?? '',
            $trace->objet_id ?? '',
            $trace->description,
            json_encode(self::canonique($trace->details), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $trace->created_at->format('Y-m-d H:i:s'),
        ]));
    }

    /**
     * Clés triées récursivement : jsonb ne conserve pas l'ordre des clés.
     */
    private static function canonique(mixed $valeur): mixed
    {
        if (! is_array($valeur)) {
            return $valeur;
        }

        if (! array_is_list($valeur)) {
            ksort($valeur);
        }

        return array_map(self::canonique(...), $valeur);
    }
}
