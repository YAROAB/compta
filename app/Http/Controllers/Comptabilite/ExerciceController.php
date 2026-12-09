<?php

namespace App\Http\Controllers\Comptabilite;

use App\Actions\Comptabilite\CloturerExercice;
use App\Actions\Comptabilite\CreerExercice;
use App\Enums\StatutExercice;
use App\Enums\StatutPeriode;
use App\Enums\StatutPiece;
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
        $organisation = $this->organisation($request);
        abort_unless($exercice->organisation_id === $organisation->id, 404);

        $brouillards = $organisation->ecritures()
            ->where('exercice_id', $exercice->id)
            ->where('statut', StatutPiece::Brouillard)
            ->selectRaw('periode_id, count(*) as nombre')
            ->groupBy('periode_id')
            ->pluck('nombre', 'periode_id');

        return Inertia::render('exercices/Show', [
            'exercice' => $this->presenter($exercice),
            'peutCloturer' => $exercice->statut === StatutExercice::Ouvert
                && $request->user()->can('gererExercices', $organisation),
            'peutVerrouiller' => $exercice->statut === StatutExercice::Ouvert
                && $request->user()->can('gererExercices', $organisation),
            'periodes' => $exercice->periodes->map(fn (Periode $p) => [
                'nombre_brouillard' => (int) $brouillards->get($p->id, 0),
                'id' => $p->id,
                'numero' => $p->numero,
                'date_debut' => $p->date_debut->toDateString(),
                'date_fin' => $p->date_fin->toDateString(),
                'statut' => $p->statut->value,
                'statut_label' => $p->statut->label(),
            ]),
        ]);
    }

    /**
     * Écran de pré-clôture : contrôles, résultat et exercice suivant.
     */
    public function cloture(Request $request, Exercice $exercice, CloturerExercice $cloturer): Response
    {
        $organisation = $this->organisation($request);
        abort_unless($exercice->organisation_id === $organisation->id, 404);

        $c = $cloturer->controles($exercice);

        return Inertia::render('exercices/Cloture', [
            'exercice' => $this->presenter($exercice),
            'resultat' => $c['resultat'] / 100,
            'comptesResultat' => CloturerExercice::comptesResultat($organisation->referentiel),
            'suivant' => $c['suivant'] ? $this->presenter($c['suivant']) : null,
            'controles' => $c['controles'],
            'peutCloturer' => $exercice->statut === StatutExercice::Ouvert
                && $request->user()->can('gererExercices', $organisation)
                && collect($c['controles'])->every(fn (array $x) => $x['ok'] || ! $x['bloquant']),
        ]);
    }

    public function cloturer(Request $request, Exercice $exercice, CloturerExercice $cloturer): RedirectResponse
    {
        $organisation = $this->organisation($request);
        abort_unless($exercice->organisation_id === $organisation->id, 404);
        Gate::authorize('gererExercices', $organisation);
        $request->validate(['confirmation' => ['accepted']], ['confirmation.accepted' => 'Cochez la case de confirmation.']);

        $suivant = $cloturer->handle($exercice, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Exercice {$exercice->libelle} clôturé. À-nouveaux reportés sur {$suivant->libelle}."]);

        return to_route('exercices.show', $suivant);
    }

    /**
     * Verrouille un mois (plus aucune saisie) ou le rouvre.
     */
    public function basculerPeriode(Request $request, Periode $periode): RedirectResponse
    {
        $organisation = $this->organisation($request);
        $exercice = $periode->exercice;
        abort_unless($exercice->organisation_id === $organisation->id, 404);
        Gate::authorize('gererExercices', $organisation);
        abort_if($exercice->statut === StatutExercice::Cloture, 403, 'Exercice clôturé.');

        if ($periode->statut === StatutPeriode::Verrouillee) {
            $periode->update(['statut' => StatutPeriode::Ouverte]);
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Mois rouvert à la saisie.']);

            return back();
        }

        $brouillard = $organisation->ecritures()
            ->where('periode_id', $periode->id)
            ->where('statut', StatutPiece::Brouillard)
            ->count();

        if ($brouillard > 0) {
            return back()->withErrors(['periode' => "Validez ou supprimez d'abord les {$brouillard} écriture(s) au brouillard de ce mois."]);
        }

        $periode->update(['statut' => StatutPeriode::Verrouillee]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Mois verrouillé.']);

        return back();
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
