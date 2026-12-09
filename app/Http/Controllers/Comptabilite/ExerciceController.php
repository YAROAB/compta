<?php

namespace App\Http\Controllers\Comptabilite;

use App\Actions\Comptabilite\CreerExercice;
use App\Http\Controllers\Controller;
use App\Http\Requests\Comptabilite\ExerciceRequest;
use App\Models\Exercice;
use App\Models\Organisation;
use App\Models\Periode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ExerciceController extends Controller
{
    public function index(Request $request): Response
    {
        $organisation = $this->organisation($request);

        return Inertia::render('exercices/Index', [
            'exercices' => $organisation->exercices()->withCount('periodes')->get()
                ->map(fn (Exercice $e) => $this->presenter($e)),
            'peutGerer' => $request->user()->can('gererExercices', $organisation),
            'suggestion' => $this->suggestion($organisation),
        ]);
    }

    public function store(ExerciceRequest $request, CreerExercice $creer): RedirectResponse
    {
        $organisation = $this->organisation($request);
        Gate::authorize('gererExercices', $organisation);

        $exercice = $creer->handle($organisation, $request->string('libelle'), $request->debut(), $request->fin());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Exercice {$exercice->libelle} créé."]);

        return to_route('exercices.show', $exercice);
    }

    public function show(Request $request, Exercice $exercice): Response
    {
        abort_unless($exercice->organisation_id === $this->organisation($request)->id, 404);

        return Inertia::render('exercices/Show', [
            'exercice' => $this->presenter($exercice),
            'periodes' => $exercice->periodes->map(fn (Periode $p) => [
                'id' => $p->id,
                'numero' => $p->numero,
                'date_debut' => $p->date_debut->toDateString(),
                'date_fin' => $p->date_fin->toDateString(),
                'statut' => $p->statut->value,
                'statut_label' => $p->statut->label(),
            ]),
        ]);
    }

    private function organisation(Request $request): Organisation
    {
        return $request->user()->currentOrganisation;
    }

    /**
     * @return array<string, mixed>
     */
    private function presenter(Exercice $exercice): array
    {
        return [
            'id' => $exercice->id,
            'libelle' => $exercice->libelle,
            'date_debut' => $exercice->date_debut->toDateString(),
            'date_fin' => $exercice->date_fin->toDateString(),
            'statut' => $exercice->statut->value,
            'statut_label' => $exercice->statut->label(),
            'nombre_periodes' => $exercice->periodes_count ?? $exercice->periodes()->count(),
        ];
    }

    /**
     * Propose l'exercice suivant le dernier, ou l'année civile en cours.
     *
     * @return array{libelle: string, date_debut: string, date_fin: string}
     */
    private function suggestion(Organisation $organisation): array
    {
        $dernier = $organisation->exercices()->first();

        $debut = $dernier
            ? $dernier->date_fin->copy()->addDay()
            : now()->startOfYear();
        $fin = $debut->copy()->addYear()->subDay();

        return [
            'libelle' => $debut->year === $fin->year ? (string) $debut->year : "{$debut->year}-{$fin->year}",
            'date_debut' => $debut->toDateString(),
            'date_fin' => $fin->toDateString(),
        ];
    }
}
