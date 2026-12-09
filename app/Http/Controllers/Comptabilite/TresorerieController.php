<?php

namespace App\Http\Controllers\Comptabilite;

use App\Enums\FrequenceRecurrence;
use App\Enums\SensFlux;
use App\Http\Controllers\Controller;
use App\Models\Exercice;
use App\Models\OperationRecurrente;
use App\Models\Organisation;
use App\Queries\PeriodeConsultation;
use App\Queries\PrevisionTresorerie;
use App\Support\Montant;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Prévision de trésorerie et opérations récurrentes qui l'alimentent.
 */
class TresorerieController extends Controller
{
    public function index(Request $request, PrevisionTresorerie $prevision): Response
    {
        $organisation = $this->organisation($request);
        $exercice = PeriodeConsultation::depuis($request, $organisation)?->exercice;
        $horizons = config('tresorerie.horizons', [3, 6, 12]);
        $horizon = in_array($request->integer('horizon'), $horizons, true) ? $request->integer('horizon') : 6;

        $resultat = null;
        if ($exercice !== null) {
            // Départ : aujourd'hui, ramené dans l'exercice consulté.
            $depart = CarbonImmutable::today()
                ->max(CarbonImmutable::parse($exercice->date_debut->toDateString()))
                ->min(CarbonImmutable::parse($exercice->date_fin->toDateString()));
            $resultat = $prevision->handle($exercice, $depart, $horizon);
        }

        return Inertia::render('tresorerie/Index', [
            'exercices' => $organisation->exercices()->get()->map(fn (Exercice $e) => ['value' => (string) $e->id, 'label' => $e->libelle]),
            'exercice' => $exercice?->id,
            'horizon' => $horizon,
            'horizons' => $horizons,
            'prevision' => $resultat === null ? null : [
                'depart' => $resultat['depart'],
                'solde_initial' => $resultat['solde_initial'] / 100,
                'comptes' => array_map(fn ($c) => [...$c, 'solde' => $c['solde'] / 100], $resultat['comptes']),
                'mois' => array_map(fn ($m) => [
                    'mois' => $m['mois'],
                    'encaissements' => $m['encaissements'] / 100,
                    'decaissements' => $m['decaissements'] / 100,
                    'solde_fin' => $m['solde_fin'] / 100,
                ], $resultat['mois']),
                'flux' => array_map(fn ($f) => [...$f, 'montant' => $f['montant'] / 100], $resultat['flux']),
            ],
            'operations' => OperationRecurrente::where('organisation_id', $organisation->id)->orderBy('libelle')->get()
                ->map(fn (OperationRecurrente $o) => [
                    'id' => $o->id,
                    'libelle' => $o->libelle,
                    'sens' => $o->sens->value,
                    'montant' => Montant::enCentimes($o->montant) / 100,
                    'frequence' => $o->frequence->value,
                    'frequence_label' => $o->frequence->label(),
                    'date_debut' => $o->date_debut->toDateString(),
                    'date_fin' => $o->date_fin?->toDateString(),
                    'actif' => $o->actif,
                ]),
            'sens' => SensFlux::options(),
            'frequences' => FrequenceRecurrence::options(),
            'delais' => [
                'clients' => (int) config('tresorerie.delai_clients_jours'),
                'fournisseurs' => (int) config('tresorerie.delai_fournisseurs_jours'),
            ],
            'peutModifier' => $request->user()->can('saisir', $organisation),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $organisation = $this->organisation($request);
        Gate::authorize('saisir', $organisation);

        OperationRecurrente::create(['organisation_id' => $organisation->id, ...$this->valider($request)]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Opération récurrente ajoutée.']);

        return back();
    }

    public function update(Request $request, OperationRecurrente $operation): RedirectResponse
    {
        $organisation = $this->organisation($request);
        abort_unless($operation->organisation_id === $organisation->id, 404);
        Gate::authorize('saisir', $organisation);

        $operation->update($this->valider($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Opération récurrente modifiée.']);

        return back();
    }

    public function destroy(Request $request, OperationRecurrente $operation): RedirectResponse
    {
        $organisation = $this->organisation($request);
        abort_unless($operation->organisation_id === $organisation->id, 404);
        Gate::authorize('saisir', $organisation);

        $operation->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Opération récurrente supprimée.']);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function valider(Request $request): array
    {
        $donnees = $request->validate([
            'libelle' => ['required', 'string', 'max:150'],
            'sens' => ['required', Rule::enum(SensFlux::class)],
            'montant' => ['required', 'string', 'max:30', function (string $attribut, mixed $valeur, $echec) {
                if (! Montant::estValide($valeur) || Montant::enCentimes($valeur) === 0) {
                    $echec('Montant invalide.');
                }
            }],
            'frequence' => ['required', Rule::enum(FrequenceRecurrence::class)],
            'date_debut' => ['required', 'date_format:Y-m-d'],
            'date_fin' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_debut'],
            'actif' => ['boolean'],
        ], [
            'libelle.required' => 'Indiquez le libellé.',
            'montant.required' => 'Indiquez le montant.',
            'date_debut.required' => 'Indiquez la première échéance.',
            'date_fin.after_or_equal' => 'La fin précède la première échéance.',
        ]);

        return [
            ...$donnees,
            'montant' => Montant::versDecimal(Montant::enCentimes($donnees['montant'])),
            'actif' => $request->boolean('actif', true),
        ];
    }

    private function organisation(Request $request): Organisation
    {
        return $request->user()->currentOrganisation;
    }
}
