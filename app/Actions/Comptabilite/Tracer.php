<?php

namespace App\Actions\Comptabilite;

use App\Enums\ActionAudit;
use App\Models\Compte;
use App\Models\Ecriture;
use App\Models\Exercice;
use App\Models\Journal;
use App\Models\Organisation;
use App\Models\Periode;
use App\Models\PieceJustificative;
use App\Models\Projet;
use App\Models\Releve;
use App\Models\Taxe;
use App\Models\Tiers;
use App\Models\TraceAudit;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Ajoute une ligne à la piste d'audit de l'organisation : qui, quoi, quand,
 * sur quel objet, depuis quelle adresse.
 */
class Tracer
{
    /**
     * Type d'objet affiché et filtrable, par classe de modèle.
     */
    private const TYPES = [
        Ecriture::class => 'ecriture',
        Exercice::class => 'exercice',
        Periode::class => 'periode',
        Releve::class => 'releve',
        PieceJustificative::class => 'piece',
        Compte::class => 'compte',
        Tiers::class => 'tiers',
        Journal::class => 'journal',
        Taxe::class => 'taxe',
        Projet::class => 'projet',
        Organisation::class => 'organisation',
    ];

    /**
     * @param  array<string, mixed>  $details  sans flottants : montants en chaînes ou centimes
     */
    public function handle(Organisation $organisation, ?User $auteur, ActionAudit $action, string $description, ?Model $objet = null, array $details = []): TraceAudit
    {
        return DB::transaction(function () use ($organisation, $auteur, $action, $description, $objet, $details) {
            // Un verrou par organisation : les empreintes s'enchaînent sans trou.
            DB::select('SELECT pg_advisory_xact_lock(?, ?)', [7461, $organisation->id]);

            $precedente = TraceAudit::where('organisation_id', $organisation->id)->latest('id')->value('empreinte');

            $trace = new TraceAudit([
                'user_id' => $auteur?->id,
                'utilisateur' => $auteur?->name,
                'action' => $action,
                'objet_type' => $objet ? (self::TYPES[$objet::class] ?? class_basename($objet)) : null,
                'objet_id' => $objet?->getKey(),
                'description' => mb_substr($description, 0, 500),
                'details' => $details ?: null,
                'ip' => request()->ip(),
                'created_at' => now()->startOfSecond(),
            ]);
            $trace->organisation_id = $organisation->id;
            $trace->empreinte = TraceAudit::calculerEmpreinte($precedente, $trace);
            $trace->save();

            return $trace;
        });
    }
}
