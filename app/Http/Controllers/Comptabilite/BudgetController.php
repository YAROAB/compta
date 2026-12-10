<?php

namespace App\Http\Controllers\Comptabilite;

use App\Actions\Comptabilite\EnregistrerBudget;
use App\Actions\Comptabilite\ReprendreBudget;
use App\Http\Controllers\Controller;
use App\Models\Budget;
use App\Models\Compte;
use App\Models\Exercice;
use App\Models\Organisation;
use App\Queries\PeriodeConsultation;
use App\Queries\SuiviBudgetaire;
use App\Support\Montant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Budget de l'exercice par compte et par mois, et suivi réalisé / budget.
 */
class BudgetController extends Controller
{
    public function index(Request $request, SuiviBudgetaire $suivi): Response
    {
        $organisation = $this->organisation($request);
        $periode = PeriodeConsultation::depuis($request, $organisation);
        $exercice = $periode?->exercice;
        $brouillard = $request->boolean('brouillard');
        $montants = ['budget', 'realise', 'total_budget', 'total_realise', 'budget_a_date', 'realise_a_date'];
        $unites = fn (array $valeurs) => array_map(fn ($v) => is_array($v) ? array_map(fn ($x) => $x / 100, $v) : $v / 100, $valeurs);
        $ligne = fn (array $l) => [...$l, ...$unites(array_intersect_key($l, array_flip($montants)))];

        $resultat = $exercice ? $suivi->handle($exercice, $brouillard) : null;

        return Inertia::render('budget/Index', [
            'exercices' => $organisation->exercices()->get()->map(fn (Exercice $e) => ['value' => (string) $e->id, 'label' => $e->libelle]),
            'exercice' => $exercice?->id,
            'brouillard' => $brouillard,
            'suivi' => $resultat === null ? null : [
                'periodes' => $resultat['periodes'],
                'lignes' => array_map($ligne, $resultat['lignes']),
                'totaux' => array_map($unites, $resultat['totaux']),
                'hors_budget' => $unites($resultat['hors_budget']),
                'a_date' => $resultat['a_date'],
            ],
            'comptes' => $organisation->comptes()->whereIn('classe', SuiviBudgetaire::CLASSES)->where('actif', true)
                ->orderBy('numero')->get(['id', 'numero', 'libelle'])
                ->map(fn (Compte $c) => [$c->id, $c->numero, $c->libelle]),
            'aPrecedent' => $exercice !== null && $organisation->exercices()->where('date_fin', '<', $exercice->date_debut)->exists(),
            'peutModifier' => $request->user()->can('saisir', $organisation),
        ]);
    }

    public function store(Request $request, EnregistrerBudget $enregistrer): RedirectResponse
    {
        $organisation = $this->organisation($request);
        Gate::authorize('saisir', $organisation);

        $donnees = $request->validate([
            'exercice_id' => ['required', 'integer'],
            'compte_id' => ['required', 'integer'],
            'montants' => ['required', 'array', 'max:24'],
            'montants.*' => ['nullable', 'string', 'max:30', function (string $attribut, mixed $valeur, $echec) {
                if (! Montant::estValide($valeur)) {
                    $echec('Montant invalide.');
                }
            }],
        ], ['compte_id.required' => 'Choisissez le compte.']);

        $exercice = Exercice::where('organisation_id', $organisation->id)->findOrFail($donnees['exercice_id']);
        $compte = Compte::where('organisation_id', $organisation->id)->findOrFail($donnees['compte_id']);

        $montants = [];
        foreach ($donnees['montants'] as $periode => $valeur) {
            $montants[(int) $periode] = Montant::enCentimes($valeur);
        }

        $enregistrer->handle($exercice, $compte, $montants);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Budget du compte {$compte->numero} enregistré."]);

        return to_route('budget.index', ['exercice' => $exercice->id]);
    }

    public function destroy(Request $request, Exercice $exercice, Compte $compte): RedirectResponse
    {
        $organisation = $this->organisation($request);
        abort_unless($exercice->organisation_id === $organisation->id && $compte->organisation_id === $organisation->id, 404);
        Gate::authorize('saisir', $organisation);

        Budget::where('exercice_id', $exercice->id)->where('compte_id', $compte->id)->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => "Budget du compte {$compte->numero} supprimé."]);

        return to_route('budget.index', ['exercice' => $exercice->id]);
    }

    public function reprendre(Request $request, Exercice $exercice, ReprendreBudget $reprendre): RedirectResponse
    {
        $organisation = $this->organisation($request);
        abort_unless($exercice->organisation_id === $organisation->id, 404);
        Gate::authorize('saisir', $organisation);

        $donnees = $request->validate(['variation' => ['nullable', 'integer', 'between:-90,200']]);
        $nombre = $reprendre->handle($exercice, (int) ($donnees['variation'] ?? 0));

        Inertia::flash('toast', ['type' => 'success', 'message' => "Budget préparé sur {$nombre} compte(s) à partir du réalisé précédent."]);

        return to_route('budget.index', ['exercice' => $exercice->id]);
    }

    private function organisation(Request $request): Organisation
    {
        return $request->user()->currentOrganisation;
    }
}
