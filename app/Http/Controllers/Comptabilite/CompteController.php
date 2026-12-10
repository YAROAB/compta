<?php

namespace App\Http\Controllers\Comptabilite;

use App\Actions\Comptabilite\CreerSousCompte;
use App\Enums\ActionAudit;
use App\Http\Controllers\Concerns\TraceLesActions;
use App\Http\Controllers\Controller;
use App\Models\Compte;
use App\Models\Organisation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CompteController extends Controller
{
    use TraceLesActions;

    public function index(Request $request): Response
    {
        $organisation = $this->organisation($request);
        $recherche = trim((string) $request->query('q', ''));
        $classe = $request->integer('classe') ?: null;

        $comptes = $organisation->comptes()
            ->when($recherche !== '', function ($q) use ($recherche) {
                $q->where(fn ($q) => $q
                    ->where('numero', 'like', $recherche.'%')
                    ->orWhere('libelle', 'ilike', '%'.$recherche.'%'));
            })
            ->when($recherche === '', fn ($q) => $q->where('classe', $classe ?? 1))
            ->orderBy('numero')
            ->limit(500)
            ->get()
            ->map(fn (Compte $c) => [
                'id' => $c->id,
                'numero' => $c->numero,
                'libelle' => $c->libelle,
                'niveau' => strlen($c->numero),
                'regroupement' => $c->regroupement,
                'lettrable' => $c->lettrable,
                'actif' => $c->actif,
                'personnalise' => $c->personnalise,
            ]);

        $classes = $organisation->comptes()
            ->whereRaw('length(numero) = 1')
            ->orderBy('numero')
            ->get(['numero', 'libelle'])
            ->map(fn (Compte $c) => ['numero' => (int) $c->numero, 'libelle' => $c->libelle]);

        return Inertia::render('comptes/Index', [
            'comptes' => $comptes,
            'classes' => $classes,
            'filtres' => ['q' => $recherche, 'classe' => $recherche === '' ? ($classe ?? 1) : null],
            'peutModifier' => $request->user()->can('parametrer', $organisation),
        ]);
    }

    public function store(Request $request, CreerSousCompte $creer): RedirectResponse
    {
        $organisation = $this->organisation($request);
        Gate::authorize('parametrer', $organisation);

        $donnees = $request->validate([
            'numero' => [
                'required', 'regex:/^[1-9][0-9]{2,11}$/',
                Rule::unique('comptes', 'numero')->where('organisation_id', $organisation->id),
            ],
            'libelle' => ['required', 'string', 'max:255'],
        ], [
            'numero.regex' => 'Le numéro doit comporter de 3 à 12 chiffres et commencer par la classe (1 à 9).',
        ], ['numero' => 'numéro', 'libelle' => 'libellé']);

        $compte = $creer->handle($organisation, $donnees['numero'], $donnees['libelle']);
        $this->tracer($request, ActionAudit::Parametrage, "Compte {$compte->numero} créé : {$compte->libelle}", $compte);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Compte {$compte->numero} créé."]);

        return to_route('comptes.index', ['classe' => $compte->classe]);
    }

    public function update(Request $request, Compte $compte): RedirectResponse
    {
        $organisation = $this->autoriser($request, $compte);

        $donnees = $request->validate([
            'libelle' => ['required', 'string', 'max:255'],
            'lettrable' => ['boolean'],
            'actif' => ['boolean'],
        ], [], ['libelle' => 'libellé']);

        $lettrable = (bool) ($donnees['lettrable'] ?? $compte->lettrable);

        if ($lettrable && $compte->regroupement) {
            throw ValidationException::withMessages([
                'lettrable' => 'Le lettrage se fait sur les comptes de détail, pas sur un compte de regroupement.',
            ]);
        }

        if (! $lettrable && $compte->lettrable && $compte->lignes()->whereNotNull('lettrage')->exists()) {
            throw ValidationException::withMessages([
                'lettrable' => 'Des lignes de ce compte sont lettrées : délettrez-les avant de retirer le lettrage.',
            ]);
        }

        $compte->update($donnees);
        if ($compte->wasChanged()) {
            $this->tracer($request, ActionAudit::Parametrage, "Compte {$compte->numero} modifié", $compte, $this->modifications($compte));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Compte {$compte->numero} modifié."]);

        return back();
    }

    public function destroy(Request $request, Compte $compte): RedirectResponse
    {
        $this->autoriser($request, $compte);

        if (! $compte->personnalise || $compte->enfants()->exists() || $compte->tiers()->exists()) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'Seul un sous-compte créé par vous, sans sous-compte ni tiers rattaché, peut être supprimé.',
            ]);

            return back();
        }

        DB::transaction(function () use ($compte) {
            $parent = $compte->parent;
            $compte->delete();

            if ($parent && ! $parent->enfants()->exists()) {
                $parent->update(['regroupement' => false, 'lettrable' => $compte->lettrable]);
            }
        });
        $this->tracer($request, ActionAudit::Parametrage, "Compte {$compte->numero} supprimé : {$compte->libelle}", $compte);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Compte {$compte->numero} supprimé."]);

        return back();
    }

    private function organisation(Request $request): Organisation
    {
        return $request->user()->currentOrganisation;
    }

    private function autoriser(Request $request, Compte $compte): Organisation
    {
        $organisation = $this->organisation($request);
        abort_unless($compte->organisation_id === $organisation->id, 404);
        Gate::authorize('parametrer', $organisation);

        return $organisation;
    }
}
