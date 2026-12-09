<?php

namespace App\Http\Controllers\Comptabilite;

use App\Actions\Comptabilite\EnregistrerModeleEcriture;
use App\Actions\Comptabilite\GenererEcrituresRecurrentes;
use App\Enums\Periodicite;
use App\Http\Controllers\Controller;
use App\Http\Requests\Comptabilite\EcritureRequest;
use App\Models\Ecriture;
use App\Models\LigneEcriture;
use App\Models\LigneModeleEcriture;
use App\Models\ModeleEcriture;
use App\Models\Organisation;
use App\Queries\OptionsSaisie;
use App\Support\Montant;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Modèles d'écritures et abonnements (loyer, salaires, électricité).
 */
class ModeleEcritureController extends Controller
{
    public function index(Request $request): Response
    {
        $organisation = $this->organisation($request);
        $aujourdhui = today();

        $modeles = ModeleEcriture::query()
            ->where('organisation_id', $organisation->id)
            ->with('journal:id,code,libelle')
            ->withSum('lignes as total_debit', 'debit')
            ->orderBy('nom')
            ->get()
            ->map(fn (ModeleEcriture $m) => [
                'id' => $m->id,
                'nom' => $m->nom,
                'libelle' => $m->libelle,
                'reference' => $m->reference,
                'journal' => $m->journal->code,
                'montant' => $m->total_debit ?? '0',
                'periodicite' => $m->periodicite?->value,
                'periodicite_label' => $m->periodicite?->label(),
                'prochaine_echeance' => $m->prochaine_echeance?->toDateString(),
                'date_fin' => $m->date_fin?->toDateString(),
                'actif' => $m->actif,
                'du' => $m->estDu($aujourdhui),
                'termine' => $m->estTermine(),
            ]);

        return Inertia::render('modeles/Index', [
            'modeles' => $modeles,
            'periodicites' => Periodicite::options(),
            'peutSaisir' => $request->user()->can('saisir', $organisation),
        ]);
    }

    /**
     * Enregistre les lignes d'une écriture existante comme modèle.
     */
    public function store(Request $request, Ecriture $ecriture, EnregistrerModeleEcriture $enregistrer): RedirectResponse
    {
        $organisation = $this->organisation($request);
        abort_unless($ecriture->organisation_id === $organisation->id, 404);
        Gate::authorize('saisir', $organisation);

        $planning = $this->planning($request, $organisation);
        $ecriture->load('lignes');

        $enregistrer->handle($organisation, $request->user(), [
            'nom' => $planning['nom'],
            'journal_id' => $ecriture->journal_id,
            'libelle' => $ecriture->libelle,
            'reference' => $ecriture->reference,
        ], $ecriture->lignes->map(fn (LigneEcriture $l) => [
            'compte_id' => $l->compte_id,
            'tiers_id' => $l->tiers_id,
            'taxe_id' => $l->taxe_id,
            'projet_id' => $l->projet_id,
            'ligne_budgetaire_id' => $l->ligne_budgetaire_id,
            'base_taxe' => $l->base_taxe !== null ? Montant::enCentimes($l->base_taxe) : null,
            'libelle' => $l->libelle,
            'debit' => Montant::enCentimes($l->debit),
            'credit' => Montant::enCentimes($l->credit),
        ])->values()->all(), $planning);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Modèle « {$planning['nom']} » enregistré."]);

        return to_route('modeles-ecriture.index');
    }

    /**
     * Ouvre la saisie d'une écriture pré-remplie avec le modèle.
     */
    public function utiliser(Request $request, ModeleEcriture $modele, OptionsSaisie $options): Response
    {
        $organisation = $this->autoriser($request, $modele);

        return Inertia::render('ecritures/Create', [
            ...$options->handle($organisation),
            'valeurs' => $this->valeurs($modele, today()->toDateString()),
        ]);
    }

    public function edit(Request $request, ModeleEcriture $modele, OptionsSaisie $options): Response
    {
        $organisation = $this->autoriser($request, $modele);

        return Inertia::render('modeles/Edit', [
            ...$options->handle($organisation),
            'modele' => ['id' => $modele->id, 'nom' => $modele->nom],
            'valeurs' => $this->valeurs($modele, ($modele->prochaine_echeance ?? today())->toDateString()),
        ]);
    }

    /**
     * Remplace les lignes du modèle ; la date du formulaire ne sert qu'aux
     * contrôles (TVA en vigueur), le calendrier se règle à part.
     */
    public function update(EcritureRequest $request, ModeleEcriture $modele, EnregistrerModeleEcriture $enregistrer): RedirectResponse
    {
        $organisation = $this->autoriser($request, $modele);

        $enregistrer->handle($organisation, $request->user(), [
            'journal_id' => (int) $request->validated('journal_id'),
            'libelle' => trim((string) $request->validated('libelle')),
            'reference' => $request->validated('reference') ?: null,
        ], $request->lignes(), modele: $modele);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Modèle mis à jour.']);

        return to_route('modeles-ecriture.index');
    }

    public function planifier(Request $request, ModeleEcriture $modele): RedirectResponse
    {
        $organisation = $this->autoriser($request, $modele);

        $modele->update($this->planning($request, $organisation, $modele));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Modèle mis à jour.']);

        return to_route('modeles-ecriture.index');
    }

    public function destroy(Request $request, ModeleEcriture $modele): RedirectResponse
    {
        $this->autoriser($request, $modele);

        // Les écritures déjà générées restent : elles ne dépendent pas du modèle.
        $modele->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Modèle supprimé.']);

        return to_route('modeles-ecriture.index');
    }

    /**
     * Génère au brouillard les échéances dues à ce jour (toutes, ou celles
     * d'un seul modèle).
     */
    public function generer(Request $request, GenererEcrituresRecurrentes $generer): RedirectResponse
    {
        $organisation = $this->organisation($request);
        Gate::authorize('saisir', $organisation);

        $request->validate([
            'modele' => ['nullable', Rule::exists('modeles_ecriture', 'id')->where('organisation_id', $organisation->id)],
        ]);
        $seul = $request->filled('modele') ? ModeleEcriture::find($request->integer('modele')) : null;

        ['generees' => $generees, 'erreurs' => $erreurs] = $generer->handle($organisation, today(), $request->user(), $seul);

        $nombre = count($generees);
        Inertia::flash('toast', [
            'type' => $erreurs === [] ? 'success' : 'warning',
            'message' => match (true) {
                $nombre === 0 && $erreurs === [] => 'Aucune échéance à générer.',
                default => "{$nombre} écriture(s) générée(s) au brouillard.",
            },
        ]);

        if ($erreurs !== []) {
            return back()->withErrors(['generation' => implode("\n", $erreurs)]);
        }

        return $nombre > 0
            ? to_route('ecritures.index', ['statut' => 'brouillard'])
            : back();
    }

    /**
     * @return array<string, mixed>
     */
    private function planning(Request $request, Organisation $organisation, ?ModeleEcriture $modele = null): array
    {
        $donnees = $request->validate([
            'nom' => [
                'required', 'string', 'max:100',
                Rule::unique('modeles_ecriture', 'nom')->where('organisation_id', $organisation->id)->ignore($modele?->id),
            ],
            'periodicite' => ['nullable', Rule::enum(Periodicite::class)],
            'prochaine_echeance' => ['nullable', 'required_with:periodicite', 'date_format:Y-m-d'],
            'date_fin' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:prochaine_echeance'],
            'actif' => ['sometimes', 'boolean'],
        ], [
            'nom.unique' => 'Un modèle porte déjà ce nom.',
            'prochaine_echeance.required_with' => 'Indiquez la date de la prochaine échéance.',
            'date_fin.after_or_equal' => 'La fin doit suivre la prochaine échéance.',
        ]);

        $recurrent = ! empty($donnees['periodicite']);
        $echeance = $recurrent ? CarbonImmutable::createFromFormat('Y-m-d', $donnees['prochaine_echeance'])->startOfDay() : null;

        return [
            'nom' => trim($donnees['nom']),
            'periodicite' => $recurrent ? $donnees['periodicite'] : null,
            'jour' => $echeance?->day,
            'prochaine_echeance' => $echeance?->toDateString(),
            'date_fin' => $recurrent ? ($donnees['date_fin'] ?? null) : null,
            'actif' => (bool) ($donnees['actif'] ?? true),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function valeurs(ModeleEcriture $modele, string $date): array
    {
        $modele->load('lignes');

        return [
            'journal_id' => $modele->journal_id,
            'date' => $date,
            'reference' => $modele->reference ?? '',
            'libelle' => $modele->libelle,
            'lignes' => $modele->lignes->map(fn (LigneModeleEcriture $l) => [
                'compte_id' => $l->compte_id,
                'tiers_id' => $l->tiers_id,
                'taxe_id' => $l->taxe_id,
                'base_taxe' => $l->base_taxe !== null ? $this->saisie($l->base_taxe) : '',
                'projet_id' => $l->projet_id,
                'ligne_budgetaire_id' => $l->ligne_budgetaire_id,
                'libelle' => $l->libelle ?? '',
                'debit' => $this->saisie($l->debit),
                'credit' => $this->saisie($l->credit),
            ]),
        ];
    }

    private function saisie(string $montant): string
    {
        if ((float) $montant === 0.0) {
            return '';
        }

        return str_ends_with($montant, '.00') ? substr($montant, 0, -3) : $montant;
    }

    private function organisation(Request $request): Organisation
    {
        return $request->user()->currentOrganisation;
    }

    private function autoriser(Request $request, ModeleEcriture $modele): Organisation
    {
        $organisation = $this->organisation($request);
        abort_unless($modele->organisation_id === $organisation->id, 404);
        Gate::authorize('saisir', $organisation);

        return $organisation;
    }
}
