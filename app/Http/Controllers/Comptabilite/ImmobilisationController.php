<?php

namespace App\Http\Controllers\Comptabilite;

use App\Actions\Comptabilite\GenererDotationsAmortissement;
use App\Actions\Comptabilite\SortirImmobilisation;
use App\Enums\ModeAmortissement;
use App\Enums\MotifSortie;
use App\Http\Controllers\Controller;
use App\Http\Requests\Comptabilite\ImmobilisationRequest;
use App\Models\Ecriture;
use App\Models\Exercice;
use App\Models\Immobilisation;
use App\Models\Organisation;
use App\Queries\ComptesImmobilisation;
use App\Queries\RegistreImmobilisations;
use App\Support\Montant;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ImmobilisationController extends Controller
{
    public function index(Request $request, RegistreImmobilisations $registre): Response
    {
        $organisation = $this->organisation($request);
        $exercices = $organisation->exercices()->get();

        $exercice = $exercices->firstWhere('id', (int) $request->query('exercice'))
            ?? $exercices->first(fn (Exercice $e) => today()->between($e->date_debut, $e->date_fin))
            ?? $exercices->first();

        $resultat = $exercice ? $registre->handle($organisation, $exercice) : null;

        $ecritures = $exercice ? $organisation->ecritures()->with('journal:id,code')
            ->where('nature', Ecriture::NATURE_DOTATIONS_AMORTISSEMENTS)
            ->where('exercice_id', $exercice->id)
            ->orderBy('id')->get() : collect();

        return Inertia::render('immobilisations/Index', [
            'exercices' => $exercices->map(fn (Exercice $e) => ['value' => (string) $e->id, 'label' => $e->libelle]),
            'exercice' => $exercice ? [
                'id' => $exercice->id,
                'libelle' => $exercice->libelle,
                'date_debut' => $exercice->date_debut->toDateString(),
                'date_fin' => $exercice->date_fin->toDateString(),
            ] : null,
            'lignes' => $resultat ? array_map(fn (array $l) => [
                'id' => $l['immobilisation']->id,
                'code' => $l['immobilisation']->code,
                'libelle' => $l['immobilisation']->libelle,
                'compte' => $l['immobilisation']->compte->numero,
                'mode' => $l['immobilisation']->mode->label(),
                'duree' => $l['immobilisation']->duree,
                'date_mise_en_service' => $l['immobilisation']->date_mise_en_service->toDateString(),
                'valeur_origine' => Montant::enCentimes($l['immobilisation']->valeur_origine) / 100,
                'cumul_debut' => $l['cumul_debut'] / 100,
                'dotation' => $l['dotation'] / 100,
                'vnc' => $l['vnc'] / 100,
                'a_comptabiliser' => $l['a_comptabiliser'] / 100,
                'sortie' => $l['sortie'],
            ], $resultat['lignes']) : [],
            'totaux' => $resultat ? array_map(fn (int $c) => $c / 100, $resultat['totaux']) : null,
            'ecritures' => $ecritures->map(fn (Ecriture $e) => [
                'id' => $e->id,
                'numero' => $e->numeroComplet(),
                'statut' => $e->statut->value,
                'montant' => Montant::enCentimes($e->montant) / 100,
            ]),
            'peutSaisir' => $request->user()->can('saisir', $organisation),
        ]);
    }

    public function create(Request $request, ComptesImmobilisation $comptes): Response
    {
        $organisation = $this->organisation($request);
        Gate::authorize('saisir', $organisation);

        return Inertia::render('immobilisations/Create', $this->formulaire($organisation, $comptes));
    }

    public function store(ImmobilisationRequest $request): RedirectResponse
    {
        $organisation = $this->organisation($request);
        Gate::authorize('saisir', $organisation);

        $immobilisation = $organisation->immobilisations()->create($request->donnees());

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$immobilisation->code} ajouté au registre."]);

        return to_route('immobilisations.show', $immobilisation);
    }

    public function show(Request $request, Immobilisation $immobilisation): Response
    {
        $organisation = $this->organisation($request);
        $this->verifier($immobilisation, $organisation);

        $immobilisation->load(['compte', 'compteAmortissement', 'compteDotation', 'ecritureSortie.journal', 'ecritureSortie.contrepassation']);
        $plan = $immobilisation->plan(RegistreImmobilisations::moisCloture($organisation));
        $sortie = $immobilisation->ecritureSortie !== null && $immobilisation->ecritureSortie->contrepassation === null;
        $dotations = $immobilisation->dotations()->with(['ecriture.journal', 'ecriture.exercice:id,libelle'])->orderBy('id')->get();
        $libelle = fn ($c) => $c ? "{$c->numero} {$c->libelle}" : null;

        return Inertia::render('immobilisations/Show', [
            'immobilisation' => [
                'id' => $immobilisation->id,
                'code' => $immobilisation->code,
                'libelle' => $immobilisation->libelle,
                'localisation' => $immobilisation->localisation,
                'compte' => $libelle($immobilisation->compte),
                'compte_amortissement' => $libelle($immobilisation->compteAmortissement),
                'compte_dotation' => $libelle($immobilisation->compteDotation),
                'mode' => $immobilisation->mode->label(),
                'duree' => $immobilisation->duree,
                'taux' => $plan->taux(),
                'date_acquisition' => $immobilisation->date_acquisition->toDateString(),
                'date_mise_en_service' => $immobilisation->date_mise_en_service->toDateString(),
                'valeur_origine' => Montant::enCentimes($immobilisation->valeur_origine) / 100,
                'valeur_residuelle' => Montant::enCentimes($immobilisation->valeur_residuelle) / 100,
                'cumul_aujourdhui' => $plan->cumulAu(CarbonImmutable::today()->min($sortie ? $immobilisation->date_sortie->toImmutable() : CarbonImmutable::today())) / 100,
                'sortie' => $sortie ? [
                    'date' => $immobilisation->date_sortie->toDateString(),
                    'motif' => $immobilisation->motif_sortie?->label(),
                    'prix' => $immobilisation->prix_cession !== null ? Montant::enCentimes($immobilisation->prix_cession) / 100 : null,
                    'ecriture_id' => $immobilisation->ecriture_sortie_id,
                    'ecriture' => $immobilisation->ecritureSortie->numeroComplet(),
                    'statut' => $immobilisation->ecritureSortie->statut->value,
                ] : null,
            ],
            'plan' => array_map(fn (array $a) => [
                'debut' => $a['debut']->toDateString(),
                'fin' => $a['fin']->toDateString(),
                'dotation' => $a['dotation'] / 100,
                'cumul' => $a['cumul'] / 100,
                'vnc' => ($a['vnc'] + Montant::enCentimes($immobilisation->valeur_residuelle)) / 100,
            ], $plan->annuites),
            'dotations' => $dotations->map(fn ($d) => [
                'id' => $d->id,
                'exercice' => $d->ecriture->exercice->libelle,
                'montant' => Montant::enCentimes($d->montant) / 100,
                'ecriture_id' => $d->ecriture_id,
                'ecriture' => $d->ecriture->numeroComplet(),
                'statut' => $d->ecriture->statut->value,
            ]),
            'motifs' => MotifSortie::options(),
            'modifiable' => ! $sortie && $dotations->isEmpty(),
            'peutSaisir' => $request->user()->can('saisir', $organisation),
        ]);
    }

    public function edit(Request $request, Immobilisation $immobilisation, ComptesImmobilisation $comptes): Response
    {
        $organisation = $this->organisation($request);
        $this->verifier($immobilisation, $organisation);
        Gate::authorize('saisir', $organisation);

        return Inertia::render('immobilisations/Edit', [
            ...$this->formulaire($organisation, $comptes),
            'immobilisation' => [
                'id' => $immobilisation->id,
                'code' => $immobilisation->code,
                'libelle' => $immobilisation->libelle,
                'localisation' => $immobilisation->localisation,
                'compte_id' => (string) $immobilisation->compte_id,
                'compte_amortissement_id' => $immobilisation->compte_amortissement_id ? (string) $immobilisation->compte_amortissement_id : '',
                'compte_dotation_id' => $immobilisation->compte_dotation_id ? (string) $immobilisation->compte_dotation_id : '',
                'mode' => $immobilisation->mode->value,
                'duree' => $immobilisation->duree,
                'date_acquisition' => $immobilisation->date_acquisition->toDateString(),
                'date_mise_en_service' => $immobilisation->date_mise_en_service->toDateString(),
                'valeur_origine' => Montant::enCentimes($immobilisation->valeur_origine) / 100,
                'valeur_residuelle' => Montant::enCentimes($immobilisation->valeur_residuelle) / 100,
            ],
            'verrouille' => $immobilisation->estVerrouillee(),
        ]);
    }

    public function update(ImmobilisationRequest $request, Immobilisation $immobilisation): RedirectResponse
    {
        $organisation = $this->organisation($request);
        $this->verifier($immobilisation, $organisation);
        Gate::authorize('saisir', $organisation);

        $immobilisation->update($request->donnees());

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$immobilisation->code} mis à jour."]);

        return to_route('immobilisations.show', $immobilisation);
    }

    public function destroy(Request $request, Immobilisation $immobilisation): RedirectResponse
    {
        $organisation = $this->organisation($request);
        $this->verifier($immobilisation, $organisation);
        Gate::authorize('saisir', $organisation);

        if ($immobilisation->estVerrouillee() || $immobilisation->ecriture_sortie_id !== null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Ce bien a des écritures : enregistrez plutôt sa sortie.']);

            return back();
        }

        $immobilisation->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$immobilisation->code} retiré du registre."]);

        return to_route('immobilisations.index');
    }

    public function dotations(Request $request, Exercice $exercice, GenererDotationsAmortissement $generer): RedirectResponse
    {
        $organisation = $this->organisation($request);
        abort_unless($exercice->organisation_id === $organisation->id, 404);
        Gate::authorize('saisir', $organisation);

        $ecriture = $generer->handle($organisation, $exercice, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Dotations créées au brouillard : vérifiez-les puis validez.']);

        return to_route('ecritures.show', $ecriture);
    }

    public function sortir(Request $request, Immobilisation $immobilisation, SortirImmobilisation $sortir): RedirectResponse
    {
        $organisation = $this->organisation($request);
        $this->verifier($immobilisation, $organisation);
        Gate::authorize('saisir', $organisation);

        $donnees = $request->validate([
            'date_sortie' => ['required', 'date_format:Y-m-d'],
            'motif' => ['required', Rule::enum(MotifSortie::class)],
            'prix' => ['nullable', function (string $a, mixed $v, Closure $echec) {
                if (! Montant::estValide($v)) {
                    $echec('Montant invalide.');
                }
            }],
        ], [], ['date_sortie' => 'date de sortie', 'prix' => 'prix de cession']);

        $ecriture = $sortir->handle(
            $immobilisation,
            $request->user(),
            CarbonImmutable::parse($donnees['date_sortie']),
            MotifSortie::from($donnees['motif']),
            Montant::enCentimes($donnees['prix'] ?? null),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Écriture de sortie créée au brouillard : vérifiez-la puis validez.']);

        return to_route('ecritures.show', $ecriture);
    }

    /**
     * @return array<string, mixed>
     */
    private function formulaire(Organisation $organisation, ComptesImmobilisation $comptes): array
    {
        return [
            'comptesActif' => $comptes->actifs($organisation),
            'comptesAmortissement' => $comptes->options($organisation, '28'),
            'comptesDotation' => $comptes->options($organisation, '681'),
            'modes' => ModeAmortissement::options(),
        ];
    }

    private function verifier(Immobilisation $immobilisation, Organisation $organisation): void
    {
        abort_unless($immobilisation->organisation_id === $organisation->id, 404);
    }

    private function organisation(Request $request): Organisation
    {
        return $request->user()->currentOrganisation;
    }
}
