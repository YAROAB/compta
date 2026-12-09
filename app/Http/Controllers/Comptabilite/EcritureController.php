<?php

namespace App\Http\Controllers\Comptabilite;

use App\Actions\Comptabilite\ContrePasserEcriture;
use App\Actions\Comptabilite\EnregistrerEcriture;
use App\Actions\Comptabilite\ProposerEcriture;
use App\Actions\Comptabilite\Tracer;
use App\Actions\Comptabilite\ValiderEcriture;
use App\Enums\ActionAudit;
use App\Enums\StatutPiece;
use App\Http\Controllers\Controller;
use App\Http\Requests\Comptabilite\EcritureRequest;
use App\Models\Compte;
use App\Models\Ecriture;
use App\Models\Exercice;
use App\Models\Journal;
use App\Models\LigneBudgetaire;
use App\Models\LigneEcriture;
use App\Models\Organisation;
use App\Models\Projet;
use App\Models\Taxe;
use App\Models\Tiers;
use App\Models\TraceAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class EcritureController extends Controller
{
    public function __construct(private Tracer $tracer) {}

    public function index(Request $request): Response
    {
        $organisation = $this->organisation($request);
        $exercices = $organisation->exercices()->get(['id', 'libelle', 'date_debut', 'date_fin']);
        $exercice = $exercices->firstWhere('id', (int) $request->query('exercice'))
            ?? $exercices->first(fn (Exercice $e) => today()->between($e->date_debut, $e->date_fin))
            ?? $exercices->first();

        $journal = (int) $request->query('journal') ?: null;
        $statut = StatutPiece::tryFrom((string) $request->query('statut'));
        $recherche = trim((string) $request->query('q', ''));

        $ecritures = $organisation->ecritures()
            ->with('journal:id,code')
            ->where('exercice_id', $exercice?->id)
            ->when($journal, fn ($q) => $q->where('journal_id', $journal))
            ->when($statut, fn ($q) => $q->where('statut', $statut))
            ->when($recherche !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('libelle', 'ilike', '%'.$recherche.'%')
                ->orWhere('reference', 'ilike', $recherche.'%')))
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString()
            ->through(fn (Ecriture $e) => [
                'id' => $e->id,
                'numero' => $e->numeroComplet(),
                'journal' => $e->journal->code,
                'date' => $e->date->toDateString(),
                'reference' => $e->reference,
                'libelle' => $e->libelle,
                'montant' => $e->montant,
                'statut' => $e->statut->value,
            ]);

        return Inertia::render('ecritures/Index', [
            'ecritures' => $ecritures,
            'exercices' => $exercices->map(fn (Exercice $e) => ['value' => (string) $e->id, 'label' => $e->libelle]),
            'journaux' => $this->journaux($organisation),
            'statuts' => StatutPiece::options(),
            'filtres' => [
                'exercice' => $exercice?->id,
                'journal' => $journal,
                'statut' => $statut?->value,
                'q' => $recherche,
            ],
            'nombreBrouillard' => $organisation->ecritures()->where('statut', StatutPiece::Brouillard)->count(),
            'peutSaisir' => $request->user()->can('saisir', $organisation),
        ]);
    }

    public function create(Request $request, ProposerEcriture $proposer): Response
    {
        $organisation = $this->organisation($request);
        Gate::authorize('saisir', $organisation);

        $journal = $organisation->journaux()->where('actif', true)->find((int) $request->query('journal'))
            ?? $organisation->journaux()->where('actif', true)->orderBy('code')->first();

        $piece = $request->filled('piece')
            ? $organisation->pieces()->whereNull('ecriture_id')->findOrFail((int) $request->query('piece'))
            : null;
        $proposition = $piece ? $proposer->handle($organisation, $piece->analyse ?? []) : null;

        return Inertia::render('ecritures/Create', [
            ...$this->options($organisation),
            'valeurs' => $proposition['valeurs'] ?? [
                'journal_id' => $journal?->id,
                'date' => (string) $request->query('date', today()->toDateString()),
                'reference' => '',
                'libelle' => '',
                'lignes' => [],
            ],
            'piece' => $piece ? [
                'id' => $piece->id,
                'nom' => $piece->nom_original,
                'image' => str_starts_with($piece->mime, 'image/'),
                'url' => route('pieces.fichier', $piece),
                'remarques' => $proposition['remarques'],
            ] : null,
        ]);
    }

    public function store(EcritureRequest $request, EnregistrerEcriture $enregistrer): RedirectResponse
    {
        $organisation = $this->organisation($request);
        Gate::authorize('saisir', $organisation);

        $ecriture = $enregistrer->handle($organisation, $request->user(), $this->entete($request), $request->lignes());

        if ($request->filled('piece_id')) {
            $organisation->pieces()->whereKey((int) $request->validated('piece_id'))->update(['ecriture_id' => $ecriture->id]);
        }

        $this->tracer->handle($organisation, $request->user(), ActionAudit::EcritureCreee,
            "Saisie au brouillard : {$ecriture->libelle}", $ecriture, $this->instantane($ecriture));

        if ($request->input('apres') === 'nouvelle') {
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Écriture enregistrée au brouillard.']);

            return to_route('ecritures.create', [
                'journal' => $ecriture->journal_id,
                'date' => $ecriture->date->toDateString(),
            ]);
        }

        return to_route('ecritures.show', $ecriture);
    }

    public function show(Request $request, Ecriture $ecriture): Response
    {
        $organisation = $this->organisation($request);
        $this->verifierAppartenance($organisation, $ecriture);

        $ecriture->load([
            'journal:id,code,libelle',
            'lignes.compte:id,numero,libelle',
            'lignes.tiers:id,code,nom',
            'lignes.taxe:id,code,libelle',
            'lignes.projet:id,code',
            'lignes.ligneBudgetaire:id,code,libelle',
            'auteur:id,name',
            'validateur:id,name',
            'contrepassation:id,contrepassation_de_id,journal_id,numero,statut',
            'contrepassation.journal:id,code',
            'contrepassationDe.journal:id,code',
        ]);

        $peutSaisir = $request->user()->can('saisir', $organisation);
        $peutValider = $request->user()->can('valider', $organisation);
        $voitAudit = $request->user()->can('consulterAudit', $organisation);

        return Inertia::render('ecritures/Show', [
            'ecriture' => [
                'id' => $ecriture->id,
                'numero' => $ecriture->numeroComplet(),
                'journal' => "{$ecriture->journal->code} · {$ecriture->journal->libelle}",
                'date' => $ecriture->date->toDateString(),
                'reference' => $ecriture->reference,
                'libelle' => $ecriture->libelle,
                'montant' => $ecriture->montant,
                'statut' => $ecriture->statut->value,
                'statut_label' => $ecriture->statut->label(),
                'auteur' => $ecriture->auteur?->name,
                'validateur' => $ecriture->validateur?->name,
                'validee_le' => $ecriture->validee_le?->toIso8601String(),
                'pieces' => $organisation->pieces()->where('ecriture_id', $ecriture->id)->get(['id', 'nom_original'])
                    ->map(fn ($p) => ['nom' => $p->nom_original, 'url' => route('pieces.fichier', $p->id)]),
                'contrepassation' => $ecriture->contrepassation ? [
                    'id' => $ecriture->contrepassation->id,
                    'numero' => $ecriture->contrepassation->numeroComplet(),
                ] : null,
                'contrepassation_de' => $ecriture->contrepassationDe ? [
                    'id' => $ecriture->contrepassationDe->id,
                    'numero' => $ecriture->contrepassationDe->numeroComplet(),
                ] : null,
                'lignes' => $ecriture->lignes->map(fn (LigneEcriture $l) => [
                    'id' => $l->id,
                    'compte' => $l->compte->numero,
                    'compte_libelle' => $l->compte->libelle,
                    'tiers' => $l->tiers ? "{$l->tiers->code} {$l->tiers->nom}" : null,
                    'taxe' => $l->taxe ? ['libelle' => $l->taxe->libelle, 'base' => $l->base_taxe] : null,
                    'imputation' => $l->projet ? trim($l->projet->code.' '.($l->ligneBudgetaire?->code ?? '').' '.($l->ligneBudgetaire?->libelle ?? '')) : null,
                    'libelle' => $l->libelle,
                    'debit' => $l->debit,
                    'credit' => $l->credit,
                ]),
            ],
            'peutModifier' => $peutSaisir && ! $ecriture->estValidee(),
            'peutValider' => $peutValider && ! $ecriture->estValidee(),
            'peutContrePasser' => $peutValider && $ecriture->estValidee() && $ecriture->contrepassation === null,
            'historique' => $voitAudit ? TraceAudit::where('organisation_id', $organisation->id)
                ->where('objet_type', 'ecriture')->where('objet_id', $ecriture->id)
                ->orderBy('id')->get()
                ->map(fn (TraceAudit $t) => [
                    'id' => $t->id,
                    'action' => $t->action->label(),
                    'utilisateur' => $t->utilisateur,
                    'le' => $t->created_at->toIso8601String(),
                ]) : null,
        ]);
    }

    public function edit(Request $request, Ecriture $ecriture): Response|RedirectResponse
    {
        $organisation = $this->autoriser($request, $ecriture);

        if ($ecriture->estValidee()) {
            return to_route('ecritures.show', $ecriture);
        }

        $ecriture->load('lignes');

        return Inertia::render('ecritures/Edit', [
            ...$this->options($organisation),
            'ecriture' => ['id' => $ecriture->id],
            'valeurs' => [
                'journal_id' => $ecriture->journal_id,
                'date' => $ecriture->date->toDateString(),
                'reference' => $ecriture->reference ?? '',
                'libelle' => $ecriture->libelle,
                'lignes' => $ecriture->lignes->map(fn (LigneEcriture $l) => [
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
            ],
        ]);
    }

    public function update(EcritureRequest $request, Ecriture $ecriture, EnregistrerEcriture $enregistrer): RedirectResponse
    {
        $organisation = $this->autoriser($request, $ecriture);
        abort_if($ecriture->estValidee(), 403, 'Une écriture validée ne se modifie pas.');

        $avant = $this->instantane($ecriture);
        $enregistrer->handle($organisation, $request->user(), $this->entete($request), $request->lignes(), $ecriture);

        $this->tracer->handle($organisation, $request->user(), ActionAudit::EcritureModifiee,
            "Brouillard modifié : {$ecriture->libelle}", $ecriture, ['avant' => $avant, 'apres' => $this->instantane($ecriture->refresh())]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Écriture mise à jour.']);

        return to_route('ecritures.show', $ecriture);
    }

    public function destroy(Request $request, Ecriture $ecriture): RedirectResponse
    {
        $organisation = $this->autoriser($request, $ecriture);
        abort_if($ecriture->estValidee(), 403, 'Une écriture validée ne se supprime pas : contre-passez-la.');

        $instantane = $this->instantane($ecriture);
        $ecriture->delete();

        $this->tracer->handle($organisation, $request->user(), ActionAudit::EcritureSupprimee,
            "Brouillard supprimé : {$ecriture->libelle}", $ecriture, $instantane);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Brouillard supprimé.']);

        return to_route('ecritures.index');
    }

    public function valider(Request $request, Ecriture $ecriture, ValiderEcriture $valider): RedirectResponse
    {
        $organisation = $this->autoriser($request, $ecriture, 'valider');

        $dejaValidee = $ecriture->estValidee();
        $valider->handle($ecriture, $request->user());

        if (! $dejaValidee) {
            $this->tracer->handle($organisation, $request->user(), ActionAudit::EcritureValidee,
                "Validée sous le n° {$ecriture->numeroComplet()} : {$ecriture->libelle}", $ecriture,
                ['numero' => $ecriture->numeroComplet(), 'montant' => (string) $ecriture->montant]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Écriture validée sous le n° {$ecriture->numeroComplet()}."]);

        return to_route('ecritures.show', $ecriture);
    }

    public function contrepasser(Request $request, Ecriture $ecriture, ContrePasserEcriture $contrePasser): RedirectResponse
    {
        $organisation = $this->autoriser($request, $ecriture, 'valider');
        $request->validate(['date' => ['required', 'date_format:Y-m-d']]);

        $inverse = $contrePasser->handle($ecriture, $request->user(), Carbon::createFromFormat('Y-m-d', $request->string('date'))->startOfDay());

        $this->tracer->handle($organisation, $request->user(), ActionAudit::EcritureContrePassee,
            "Contre-passation de {$ecriture->numeroComplet()} au {$inverse->date->format('d/m/Y')}", $ecriture,
            ['ecriture_inverse_id' => $inverse->id, 'date' => $inverse->date->toDateString()]);
        $this->tracer->handle($organisation, $request->user(), ActionAudit::EcritureCreee,
            "Saisie au brouillard : {$inverse->libelle}", $inverse, $this->instantane($inverse));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Contre-passation créée au brouillard : vérifiez-la puis validez-la.']);

        return to_route('ecritures.show', $inverse);
    }

    /**
     * @return array{journal_id: int, date: Carbon, reference: string|null, libelle: string}
     */
    private function entete(EcritureRequest $request): array
    {
        return [
            'journal_id' => (int) $request->validated('journal_id'),
            'date' => $request->dateEcriture(),
            'reference' => $request->validated('reference') ?: null,
            'libelle' => trim((string) $request->validated('libelle')),
        ];
    }

    /**
     * Montant tel qu'affiché dans le champ de saisie : vide si nul, sans
     * décimales inutiles.
     */
    private function saisie(string $montant): string
    {
        if ((float) $montant === 0.0) {
            return '';
        }

        return str_ends_with($montant, '.00') ? substr($montant, 0, -3) : $montant;
    }

    /**
     * @return array<string, mixed>
     */
    private function options(Organisation $organisation): array
    {
        return [
            'journaux' => $organisation->journaux()->where('actif', true)->orderBy('code')
                ->get(['id', 'code', 'libelle', 'type', 'compte_id'])
                ->map(fn (Journal $j) => [
                    'id' => $j->id,
                    'code' => $j->code,
                    'libelle' => $j->libelle,
                    'type' => $j->type->value,
                    'compte_id' => $j->compte_id,
                ]),
            'comptes' => $organisation->comptes()->imputables()->orderBy('numero')
                ->get(['id', 'numero', 'libelle'])
                ->map(fn (Compte $c) => [$c->id, $c->numero, $c->libelle]),
            'taxes' => $organisation->assujetti_tva ? $organisation->taxes()->where('actif', true)->orderBy('code')
                ->get(['id', 'code', 'libelle', 'taux', 'categorie', 'date_debut', 'date_fin', 'compte_collecte_id', 'compte_deductible_id'])
                ->map(fn (Taxe $t) => [
                    'id' => $t->id,
                    'code' => $t->code,
                    'libelle' => $t->libelle,
                    'taux' => (float) $t->taux,
                    'exoneree' => $t->estExoneree(),
                    'date_debut' => $t->date_debut?->toDateString(),
                    'date_fin' => $t->date_fin?->toDateString(),
                    'compte_collecte_id' => $t->compte_collecte_id,
                    'compte_deductible_id' => $t->compte_deductible_id,
                ]) : [],
            'projets' => $organisation->projets()->where('actif', true)->with('lignesBudgetaires:id,projet_id,code,libelle')
                ->get(['id', 'code', 'intitule'])
                ->map(fn (Projet $p) => [
                    'id' => $p->id,
                    'code' => $p->code,
                    'intitule' => $p->intitule,
                    'lignes' => $p->lignesBudgetaires->map(fn (LigneBudgetaire $l) => ['id' => $l->id, 'code' => $l->code, 'libelle' => $l->libelle]),
                ]),
            'tiers' => $organisation->tiers()->where('actif', true)->orderBy('nom')
                ->get(['id', 'code', 'nom', 'compte_id'])
                ->map(fn (Tiers $t) => ['id' => $t->id, 'code' => $t->code, 'nom' => $t->nom, 'compte_id' => $t->compte_id]),
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function journaux(Organisation $organisation): array
    {
        return $organisation->journaux()->orderBy('code')->get(['id', 'code', 'libelle'])
            ->map(fn (Journal $j) => ['value' => (string) $j->id, 'label' => "{$j->code} · {$j->libelle}"])
            ->all();
    }

    private function organisation(Request $request): Organisation
    {
        return $request->user()->currentOrganisation;
    }

    /**
     * Contenu de l'écriture conservé dans la piste d'audit.
     *
     * @return array<string, mixed>
     */
    private function instantane(Ecriture $ecriture): array
    {
        $ecriture->loadMissing('journal:id,code', 'lignes.compte:id,numero');

        return [
            'journal' => $ecriture->journal->code,
            'date' => $ecriture->date->toDateString(),
            'reference' => $ecriture->reference,
            'libelle' => $ecriture->libelle,
            'montant' => (string) $ecriture->montant,
            'lignes' => $ecriture->lignes->map(fn (LigneEcriture $l) => [
                'compte' => $l->compte->numero,
                'debit' => (string) $l->debit,
                'credit' => (string) $l->credit,
            ])->all(),
        ];
    }

    private function verifierAppartenance(Organisation $organisation, Ecriture $ecriture): void
    {
        abort_unless($ecriture->organisation_id === $organisation->id, 404);
    }

    private function autoriser(Request $request, Ecriture $ecriture, string $droit = 'saisir'): Organisation
    {
        $organisation = $this->organisation($request);
        $this->verifierAppartenance($organisation, $ecriture);
        Gate::authorize($droit, $organisation);

        return $organisation;
    }
}
