<?php

namespace App\Http\Controllers\Concerns;

use App\Actions\Comptabilite\Tracer;
use App\Enums\ActionAudit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Ajoute à la piste d'audit l'action de l'utilisateur connecté, dans son
 * organisation courante.
 */
trait TraceLesActions
{
    /**
     * @param  array<string, mixed>  $details
     */
    protected function tracer(Request $request, ActionAudit $action, string $description, ?Model $objet = null, array $details = []): void
    {
        app(Tracer::class)->handle($request->user()->currentOrganisation, $request->user(), $action, $description, $objet, $details);
    }

    /**
     * Champs changés par le dernier enregistrement du modèle, avant et après.
     *
     * @return array<string, array{avant: mixed, apres: mixed}>
     */
    protected function modifications(Model $modele): array
    {
        $avant = $modele->getPrevious();

        return collect($modele->getChanges())
            ->except(['updated_at', 'created_at'])
            ->map(fn ($apres, $champ) => ['avant' => $this->scalaire($avant[$champ] ?? null), 'apres' => $this->scalaire($apres)])
            ->all();
    }

    private function scalaire(mixed $valeur): string|bool|int|null
    {
        return is_float($valeur) || is_object($valeur) || is_array($valeur) ? json_encode($valeur) : $valeur;
    }
}
