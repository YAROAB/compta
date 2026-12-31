<?php

namespace App\Http\Controllers\Comptabilite;

use App\Actions\Comptabilite\ControlerVentilation;
use App\Enums\ActionAudit;
use App\Http\Controllers\Concerns\TraceLesActions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Comptabilite\AnalytiqueRequest;
use App\Models\Exercice;
use App\Models\LigneEcriture;
use App\Models\Organisation;
use App\Models\PlanAnalytique;
use App\Models\SectionAnalytique;
use App\Queries\BalanceAnalytique;
use App\Queries\PeriodeConsultation;
use App\Support\Montant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Comptabilité analytique : plans et sections (structure), ventilation d'une
 * ligne déjà enregistrée, balance et grand livre analytiques (états).
 */
class AnalytiqueController extends Controller
{
    use TraceLesActions;

    /** Au-delà, le grand livre d'une section se consulte sur une période plus courte. */
    public const LIGNES_MAX = 2000;

    public function index(Request $request): Response
    {
        $organisation = $this->organisation($request);

        return Inertia::render('analytique/Plans', [
            'plans' => $organisation->plansAnalytiques()
                ->with(['sections' => fn ($q) => $q->withCount('ventilations')])
                ->get()
                ->map(fn (PlanAnalytique $p) => [
                    'id' => $p->id,
                    'code' => $p->code,
                    'intitule' => $p->intitule,
                    'actif' => $p->actif,
                    'sections' => $p->sections->map(fn (SectionAnalytique $s) => [
                        'id' => $s->id,
                        'code' => $s->code,
                        'intitule' => $s->intitule,
                        'actif' => $s->actif,
                        'utilisee' => $s->ventilations_count > 0,
                    ]),
                ]),
            'peutModifier' => $request->user()->can('parametrer', $organisation),
        ]);
    }

    public function storePlan(AnalytiqueRequest $request): RedirectResponse
    {
        $organisation = $this->organisation($request);
        Gate::authorize('parametrer', $organisation);

        $plan = $organisation->plansAnalytiques()->create($request->validated());
        $this->tracer($request, ActionAudit::Parametrage, "Plan analytique {$plan->code} créé : {$plan->intitule}", $plan);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Plan {$plan->intitule} créé. Ajoutez ses sections."]);

        return to_route('plans-analytiques.index');
    }

    public function updatePlan(AnalytiqueRequest $request, PlanAnalytique $plan): RedirectResponse
    {
        $this->autoriser($request, $plan);

        $plan->update($request->validated());
        if ($plan->wasChanged()) {
            $this->tracer($request, ActionAudit::Parametrage, "Plan analytique {$plan->code} modifié", $plan, $this->modifications($plan));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Plan {$plan->intitule} mis à jour."]);

        return to_route('plans-analytiques.index');
    }

    public function destroyPlan(Request $request, PlanAnalytique $plan): RedirectResponse
    {
        $this->autoriser($request, $plan);

        $utilise = DB::table('ventilations_analytiques as v')
            ->join('sections_analytiques as s', 's.id', '=', 'v.section_analytique_id')
            ->where('s.plan_analytique_id', $plan->id)
            ->exists();

        if ($utilise) {
            return back()->withErrors(['analytique' => 'Des écritures sont ventilées sur ce plan : désactivez-le plutôt.']);
        }

        $plan->delete();
        $this->tracer($request, ActionAudit::Parametrage, "Plan analytique {$plan->code} supprimé : {$plan->intitule}", $plan);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Plan {$plan->intitule} supprimé."]);

        return to_route('plans-analytiques.index');
    }

    public function storeSection(AnalytiqueRequest $request, PlanAnalytique $plan): RedirectResponse
    {
        $this->autoriser($request, $plan);

        $section = $plan->sections()->create($request->validated());
        $this->tracer($request, ActionAudit::Parametrage, "Section analytique {$section->code} créée dans le plan {$plan->code} : {$section->intitule}", $section);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Section {$section->code} ajoutée."]);

        return to_route('plans-analytiques.index');
    }

    public function updateSection(AnalytiqueRequest $request, SectionAnalytique $section): RedirectResponse
    {
        $this->autoriser($request, $section->plan);

        $section->update($request->validated());
        if ($section->wasChanged()) {
            $this->tracer($request, ActionAudit::Parametrage, "Section analytique {$section->code} modifiée", $section, $this->modifications($section));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Section {$section->code} mise à jour."]);

        return to_route('plans-analytiques.index');
    }

    public function destroySection(Request $request, SectionAnalytique $section): RedirectResponse
    {
        $this->autoriser($request, $section->plan);

        if ($section->ventilations()->exists()) {
            return back()->withErrors(['analytique' => 'Des écritures sont ventilées sur cette section : désactivez-la plutôt.']);
        }

        $section->delete();
        $this->tracer($request, ActionAudit::Parametrage, "Section analytique {$section->code} supprimée : {$section->intitule}", $section);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Section {$section->code} supprimée."]);

        return to_route('plans-analytiques.index');
    }

    /**
     * Ventile une ligne déjà enregistrée, même validée : la ventilation ne
     * touche ni au compte ni au montant, comme le lettrage.
     */
    public function ventiler(Request $request, LigneEcriture $ligne, ControlerVentilation $controle): RedirectResponse
    {
        $organisation = $this->organisation($request);
        $ligne->load('ecriture.journal:id,code', 'compte:id,numero');
        abort_unless($ligne->ecriture->organisation_id === $organisation->id, 404);
        Gate::authorize('saisir', $organisation);

        $resultat = $controle->handle(
            $request->input('ventilations', []),
            Montant::enCentimes($ligne->debit) + Montant::enCentimes($ligne->credit),
            $ligne->compte->numero,
            $controle->sections($organisation),
        );

        if ($resultat['erreur'] !== null) {
            throw ValidationException::withMessages(['ventilations' => $resultat['erreur']]);
        }

        $avant = $this->resume($ligne);

        DB::transaction(function () use ($ligne, $resultat) {
            $ligne->ventilations()->delete();
            $ligne->ventilations()->createMany(array_map(fn (array $v) => [
                'section_analytique_id' => $v['section_id'],
                'montant' => Montant::versDecimal($v['montant']),
            ], $resultat['ventilations']));
        });

        $ecriture = $ligne->ecriture;
        $this->tracer($request, ActionAudit::VentilationAnalytique,
            'Ventilation analytique du compte '.$ligne->compte->numero.' : '.($ecriture->numeroComplet() ?? $ecriture->libelle),
            $ecriture, ['ligne' => $ligne->ordre, 'avant' => $avant, 'apres' => $this->resume($ligne->unsetRelation('ventilations'))]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Ventilation enregistrée.']);

        return to_route('ecritures.show', $ecriture);
    }

    public function balance(Request $request, BalanceAnalytique $etat): Response
    {
        $organisation = $this->organisation($request);
        $periode = PeriodeConsultation::depuis($request, $organisation);
        $plans = $organisation->plansAnalytiques()->get();
        $plan = $plans->firstWhere('id', (int) $request->query('plan')) ?? $plans->firstWhere('actif', true) ?? $plans->first();

        $r = $periode && $plan ? $etat->handle($periode, $plan) : null;
        $unites = fn (array $bloc) => [
            ...$bloc,
            'comptes' => array_map(fn (array $c) => [...$c, 'debit' => $c['debit'] / 100, 'credit' => $c['credit'] / 100], $bloc['comptes']),
            'debit' => $bloc['debit'] / 100,
            'credit' => $bloc['credit'] / 100,
        ];

        return Inertia::render('analytique/Balance', [
            ...$this->contexte($organisation, $periode),
            'plans' => $plans->map(fn (PlanAnalytique $p) => ['value' => (string) $p->id, 'label' => $p->intitule])->values(),
            'plan' => $plan?->only(['id', 'code', 'intitule']),
            'etat' => $r ? [
                'sections' => array_map($unites, $r['sections']),
                'non_ventile' => $r['non_ventile'] ? $unites($r['non_ventile']) : null,
                'debit' => $r['debit'] / 100,
                'credit' => $r['credit'] / 100,
            ] : null,
        ]);
    }

    public function grandLivre(Request $request, BalanceAnalytique $etat): Response
    {
        $organisation = $this->organisation($request);
        $periode = PeriodeConsultation::depuis($request, $organisation);
        $plans = $organisation->plansAnalytiques()->with('sections')->get();
        $sections = $plans->flatMap(fn (PlanAnalytique $p) => $p->sections->map(fn (SectionAnalytique $s) => [
            'value' => (string) $s->id,
            'label' => "{$p->intitule} · {$s->code} {$s->intitule}",
        ]))->values();
        $section = $plans->flatMap->sections->firstWhere('id', (int) $request->query('section'))
            ?? $plans->flatMap->sections->first();

        $releve = null;

        if ($periode && $section) {
            $lignes = $etat->lignesDeLaSection($periode, $section->id)->limit(self::LIGNES_MAX + 1)->get();
            $debit = 0;
            $credit = 0;

            $releve = [
                'tronque' => $lignes->count() > self::LIGNES_MAX,
                'lignes' => $lignes->take(self::LIGNES_MAX)->map(function ($l) use (&$debit, &$credit) {
                    $montant = Montant::enCentimes((string) $l->montant);
                    $d = $l->au_debit ? $montant : 0;
                    $c = $l->au_debit ? 0 : $montant;
                    $debit += $d;
                    $credit += $c;

                    return [
                        'id' => $l->id,
                        'ecriture_id' => $l->ecriture_id,
                        'date' => $l->date,
                        'journal' => $l->journal,
                        'numero' => $l->numero ? $l->journal.'-'.str_pad((string) $l->numero, 5, '0', STR_PAD_LEFT) : null,
                        'reference' => $l->reference,
                        'compte' => $l->compte,
                        'libelle' => $l->libelle_ligne ?? $l->libelle,
                        'debit' => $d / 100,
                        'credit' => $c / 100,
                    ];
                })->values(),
            ];
            $releve['debit'] = $debit / 100;
            $releve['credit'] = $credit / 100;
        }

        return Inertia::render('analytique/GrandLivre', [
            ...$this->contexte($organisation, $periode),
            'sections' => $sections,
            'section' => $section ? [
                'id' => $section->id,
                'code' => $section->code,
                'intitule' => $section->intitule,
                'plan' => $plans->firstWhere('id', $section->plan_analytique_id)->intitule,
            ] : null,
            'releve' => $releve,
        ]);
    }

    /**
     * @return list<array{section: string, montant: string}>
     */
    private function resume(LigneEcriture $ligne): array
    {
        return $ligne->ventilations()->with('section:id,code')->get()
            ->map(fn ($v) => ['section' => $v->section->code, 'montant' => (string) $v->montant])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function contexte(Organisation $organisation, ?PeriodeConsultation $periode): array
    {
        return [
            'exercices' => $organisation->exercices()->get()->map(fn (Exercice $e) => [
                'value' => (string) $e->id,
                'label' => $e->libelle,
                'date_debut' => $e->date_debut->toDateString(),
                'date_fin' => $e->date_fin->toDateString(),
            ]),
            'filtres' => $periode?->filtres(),
            'query' => $periode?->query() ?? [],
        ];
    }

    private function organisation(Request $request): Organisation
    {
        return $request->user()->currentOrganisation;
    }

    private function autoriser(Request $request, PlanAnalytique $plan): Organisation
    {
        $organisation = $this->organisation($request);
        abort_unless($plan->organisation_id === $organisation->id, 404);
        Gate::authorize('parametrer', $organisation);

        return $organisation;
    }
}
