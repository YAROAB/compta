<?php

namespace App\Http\Controllers\Comptabilite;

use App\Enums\ActionAudit;
use App\Enums\TypeJournal;
use App\Http\Controllers\Concerns\TraceLesActions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Comptabilite\JournalRequest;
use App\Models\Compte;
use App\Models\Journal;
use App\Models\Organisation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class JournalController extends Controller
{
    use TraceLesActions;

    public function index(Request $request): Response
    {
        $organisation = $request->user()->currentOrganisation;

        $journaux = $organisation->journaux()
            ->with('compte:id,numero,libelle')
            ->withCount([
                'ecritures as brouillard_count' => fn ($q) => $q->where('statut', 'brouillard'),
                'ecritures',
            ])
            ->orderBy('code')
            ->get()
            ->map(fn (Journal $j) => [
                'id' => $j->id,
                'code' => $j->code,
                'libelle' => $j->libelle,
                'type' => $j->type->value,
                'type_label' => $j->type->label(),
                'compte_id' => $j->compte_id,
                'compte' => $j->compte ? "{$j->compte->numero} {$j->compte->libelle}" : null,
                'actif' => $j->actif,
                'nombre_ecritures' => $j->ecritures_count,
                'nombre_brouillard' => $j->brouillard_count,
            ]);

        return Inertia::render('journaux/Index', [
            'journaux' => $journaux,
            'types' => TypeJournal::options(),
            'comptesTresorerie' => $organisation->comptes()->imputables()->where('classe', 5)->orderBy('numero')
                ->get(['id', 'numero', 'libelle'])
                ->map(fn (Compte $c) => ['value' => (string) $c->id, 'label' => "{$c->numero} {$c->libelle}"]),
            'peutModifier' => $request->user()->can('parametrer', $organisation),
        ]);
    }

    public function store(JournalRequest $request): RedirectResponse
    {
        $organisation = $request->user()->currentOrganisation;
        Gate::authorize('parametrer', $organisation);

        $journal = $organisation->journaux()->create($request->validated());
        $this->tracer($request, ActionAudit::Parametrage, "Journal {$journal->code} créé : {$journal->libelle}", $journal);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Journal {$journal->code} créé."]);

        return to_route('journaux.index');
    }

    public function update(JournalRequest $request, Journal $journal): RedirectResponse
    {
        $this->autoriser($request, $journal);

        $donnees = $request->validated();

        // Le code et le type figurent sur les écritures déjà passées.
        if ($journal->ecritures()->exists()) {
            unset($donnees['code'], $donnees['type']);
        }

        $journal->update($donnees);
        if ($journal->wasChanged()) {
            $this->tracer($request, ActionAudit::Parametrage, "Journal {$journal->code} modifié", $journal, $this->modifications($journal));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Journal {$journal->code} mis à jour."]);

        return to_route('journaux.index');
    }

    public function destroy(Request $request, Journal $journal): RedirectResponse
    {
        $this->autoriser($request, $journal);

        if ($journal->ecritures()->exists()) {
            return back()->withErrors(['journal' => 'Ce journal contient des écritures : désactivez-le plutôt.']);
        }

        $journal->delete();
        $this->tracer($request, ActionAudit::Parametrage, "Journal {$journal->code} supprimé : {$journal->libelle}", $journal);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Journal {$journal->code} supprimé."]);

        return to_route('journaux.index');
    }

    private function autoriser(Request $request, Journal $journal): Organisation
    {
        $organisation = $request->user()->currentOrganisation;
        abort_unless($journal->organisation_id === $organisation->id, 404);
        Gate::authorize('parametrer', $organisation);

        return $organisation;
    }
}
