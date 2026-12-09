<?php

namespace App\Http\Controllers\Comptabilite;

use App\Http\Controllers\Controller;
use App\Http\Requests\Comptabilite\LigneBudgetaireRequest;
use App\Http\Requests\Comptabilite\ProjetRequest;
use App\Models\LigneBudgetaire;
use App\Models\Organisation;
use App\Models\Projet;
use App\Queries\SuiviProjet;
use App\Support\Montant;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProjetController extends Controller
{
    public function __construct(private SuiviProjet $suivi) {}

    public function index(Request $request): Response
    {
        $organisation = $this->organisation($request);
        $aujourdhui = CarbonImmutable::today();

        return Inertia::render('projets/Index', [
            'projets' => $organisation->projets()->with('lignesBudgetaires')->get()
                ->map(function (Projet $p) use ($aujourdhui) {
                    $au = $aujourdhui->min($p->date_fin)->max($p->date_debut);
                    $total = $this->suivi->execution($p, $p->date_debut, $au)['total'];

                    return [
                        ...$this->presenter($p),
                        'prevu' => $total['prevu'] / 100,
                        'realise' => $total['cumul'] / 100,
                        'taux' => $total['taux'],
                    ];
                }),
            'peutModifier' => $request->user()->can('parametrer', $organisation),
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('parametrer', $this->organisation($request));

        return Inertia::render('projets/Create', ['comptesTresorerie' => $this->comptesTresorerie($this->organisation($request))]);
    }

    public function store(ProjetRequest $request): RedirectResponse
    {
        $organisation = $this->organisation($request);
        Gate::authorize('parametrer', $organisation);

        $projet = $organisation->projets()->create($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Projet {$projet->code} créé. Saisissez maintenant son budget."]);

        return to_route('projets.show', ['projet' => $projet, 'onglet' => 'budget']);
    }

    public function show(Request $request, Projet $projet): Response
    {
        $organisation = $this->autoriser($request, $projet);
        [$du, $au, $brouillard] = $this->periode($request, $projet);
        $utilisees = DB::table('lignes_ecriture')->where('projet_id', $projet->id)
            ->whereNotNull('ligne_budgetaire_id')->distinct()->pluck('ligne_budgetaire_id');

        return Inertia::render('projets/Show', [
            'projet' => $this->presenter($projet),
            'lignesBudgetaires' => $projet->lignesBudgetaires->map(fn (LigneBudgetaire $l) => [
                'id' => $l->id,
                'code' => $l->code,
                'libelle' => $l->libelle,
                'montant' => $l->montant,
                'utilisee' => $utilisees->contains($l->id),
            ]),
            'filtres' => ['du' => $du->toDateString(), 'au' => $au->toDateString(), 'brouillard' => $brouillard],
            'execution' => $this->enUnites($this->suivi->execution($projet, $du, $au, $brouillard)),
            'ressourcesEmplois' => $this->enUnites($this->suivi->ressourcesEmplois($projet, $du, $au, $brouillard)),
            'reconciliation' => $this->enUnites($this->suivi->reconciliation($projet, $du, $au, $brouillard, $this->releve($request)) ?? []) ?: null,
            'releve' => $request->query('releve'),
            'onglet' => in_array($request->query('onglet'), ['execution', 'ressources', 'tresorerie', 'budget'], true) ? $request->query('onglet') : 'execution',
            'peutModifier' => $request->user()->can('parametrer', $organisation),
        ]);
    }

    public function edit(Request $request, Projet $projet): Response
    {
        $organisation = $this->autoriser($request, $projet);
        Gate::authorize('parametrer', $organisation);

        return Inertia::render('projets/Edit', ['projet' => $this->presenter($projet), 'comptesTresorerie' => $this->comptesTresorerie($organisation)]);
    }

    public function update(ProjetRequest $request, Projet $projet): RedirectResponse
    {
        $organisation = $this->autoriser($request, $projet);
        Gate::authorize('parametrer', $organisation);

        $projet->update($request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => "Projet {$projet->code} mis à jour."]);

        return to_route('projets.show', $projet);
    }

    public function storeLigne(LigneBudgetaireRequest $request, Projet $projet): RedirectResponse
    {
        $organisation = $this->autoriser($request, $projet);
        Gate::authorize('parametrer', $organisation);

        $projet->lignesBudgetaires()->create([
            ...$request->donnees(),
            'ordre' => (int) $projet->lignesBudgetaires()->max('ordre') + 1,
        ]);

        return to_route('projets.show', ['projet' => $projet, 'onglet' => 'budget']);
    }

    public function updateLigne(LigneBudgetaireRequest $request, LigneBudgetaire $ligne): RedirectResponse
    {
        $organisation = $this->autoriser($request, $ligne->projet);
        Gate::authorize('parametrer', $organisation);

        $ligne->update($request->donnees());

        return to_route('projets.show', ['projet' => $ligne->projet_id, 'onglet' => 'budget']);
    }

    public function destroyLigne(Request $request, LigneBudgetaire $ligne): RedirectResponse
    {
        $organisation = $this->autoriser($request, $ligne->projet);
        Gate::authorize('parametrer', $organisation);

        if (DB::table('lignes_ecriture')->where('ligne_budgetaire_id', $ligne->id)->exists()) {
            return back()->withErrors(['budget' => 'Des écritures sont imputées sur cette ligne : elle ne peut pas être supprimée.']);
        }

        $ligne->delete();

        return to_route('projets.show', ['projet' => $ligne->projet_id, 'onglet' => 'budget']);
    }

    public function exporter(Request $request, Projet $projet): StreamedResponse
    {
        $this->autoriser($request, $projet);
        [$du, $au, $brouillard] = $this->periode($request, $projet);
        $execution = $this->suivi->execution($projet, $du, $au, $brouillard);
        $re = $this->suivi->ressourcesEmplois($projet, $du, $au, $brouillard);
        $rt = $this->suivi->reconciliation($projet, $du, $au, $brouillard, $this->releve($request));
        $n = function (int $c): string {
            $texte = Montant::versDecimal(abs($c));
            $texte = str_ends_with($texte, '.00') ? substr($texte, 0, -3) : $texte;

            return ($c < 0 ? '-' : '').str_replace('.', ',', $texte);
        };

        return response()->streamDownload(function () use ($projet, $du, $au, $execution, $re, $rt, $n) {
            $s = fopen('php://output', 'w');
            fwrite($s, "\xEF\xBB\xBF");
            fputcsv($s, ["Projet {$projet->code} · {$projet->intitule}"], ';');
            fputcsv($s, ['Période du '.$du->format('d/m/Y').' au '.$au->format('d/m/Y')], ';');
            fputcsv($s, [], ';');
            fputcsv($s, ['EXÉCUTION BUDGÉTAIRE'], ';');
            fputcsv($s, ['Code', 'Ligne budgétaire', 'Prévu', 'Réalisé période', 'Réalisé cumulé', 'Écart', 'Taux %'], ';');

            foreach ([...$execution['lignes'], $execution['total']] as $l) {
                fputcsv($s, [$l['code'], $l['libelle'], $n($l['prevu']), $n($l['periode']), $n($l['cumul']), $n($l['ecart']), $l['taux'] === null ? '' : str_replace('.', ',', (string) $l['taux'])], ';');
            }

            fputcsv($s, [], ';');
            fputcsv($s, ['RESSOURCES ET EMPLOIS', '', 'Période', 'Cumul'], ';');

            foreach ($re['ressources'] as $l) {
                fputcsv($s, ['Ressource '.$l['numero'], $l['libelle'], $n($l['periode']), $n($l['cumul'])], ';');
            }

            fputcsv($s, ['', 'Total ressources', $n($re['total_ressources']['periode']), $n($re['total_ressources']['cumul'])], ';');

            foreach ($re['emplois'] as $l) {
                fputcsv($s, ['Emploi '.$l['numero'], $l['libelle'], $n($l['periode']), $n($l['cumul'])], ';');
            }

            fputcsv($s, ['', 'Total emplois', $n($re['total_emplois']['periode']), $n($re['total_emplois']['cumul'])], ';');
            fputcsv($s, ['', 'Solde (fonds disponibles)', $n($re['solde']['periode']), $n($re['solde']['cumul'])], ';');

            if ($rt !== null) {
                fputcsv($s, [], ';');
                fputcsv($s, ['RÉCONCILIATION DE TRÉSORERIE', $rt['compte']], ';');
                fputcsv($s, ['', 'Solde au '.$du->format('d/m/Y'), $n($rt['ouverture'])], ';');
                fputcsv($s, ['', 'Encaissements', $n($rt['encaissements'])], ';');
                fputcsv($s, ['', 'Décaissements', $n($rt['decaissements'])], ';');
                fputcsv($s, ['', 'Solde comptable au '.$au->format('d/m/Y'), $n($rt['cloture'])], ';');

                if ($rt['releve'] !== null) {
                    fputcsv($s, ['', 'Solde selon le relevé', $n($rt['releve'])], ';');
                    fputcsv($s, ['', 'Écart à justifier', $n($rt['ecart_releve'])], ';');
                }

                fputcsv($s, ['', 'Fonds disponibles (ressources - emplois)', $n($rt['disponible'])], ';');
                fputcsv($s, ['', 'Différence avec la trésorerie', $n($rt['ecart_disponible'])], ';');
            }

            fclose($s);
        }, "projet-{$projet->code}-{$au->toDateString()}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Période : du début du projet (ou date choisie) à aujourd'hui, bornée
     * par la fin du projet.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: bool}
     */
    private function periode(Request $request, Projet $projet): array
    {
        $date = fn (string $champ) => is_string($request->query($champ)) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->query($champ))
            ? CarbonImmutable::parse($request->query($champ))
            : null;

        $debut = CarbonImmutable::parse($projet->date_debut);
        $fin = CarbonImmutable::parse($projet->date_fin);
        $au = $date('au') ?? CarbonImmutable::today()->min($fin)->max($debut);
        $du = $date('du') ?? $debut;

        if ($du->gt($au)) {
            $du = $au;
        }

        return [$du, $au, $request->boolean('brouillard')];
    }

    /**
     * Solde du relevé bancaire saisi, en centimes.
     */
    private function releve(Request $request): ?int
    {
        $valeur = $request->query('releve');
        $negatif = is_string($valeur) && str_starts_with(trim($valeur), '-');
        $valeur = is_string($valeur) ? ltrim(trim($valeur), '-') : null;

        return $valeur !== null && $valeur !== '' && Montant::estValide($valeur)
            ? ($negatif ? -1 : 1) * Montant::enCentimes($valeur)
            : null;
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function comptesTresorerie(Organisation $organisation): array
    {
        return $organisation->comptes()->where('regroupement', false)->where('actif', true)
            ->where('numero', 'like', '5%')->orderBy('numero')->get(['id', 'numero', 'libelle'])
            ->map(fn ($c) => ['value' => (string) $c->id, 'label' => "{$c->numero} {$c->libelle}"])->all();
    }

    /**
     * Convertit récursivement les montants en unités.
     *
     * @param  array<string, mixed>  $donnees
     * @return array<string, mixed>
     */
    private function enUnites(array $donnees): array
    {
        $montants = ['prevu', 'periode', 'cumul', 'ecart', 'ouverture', 'encaissements', 'decaissements', 'cloture', 'releve', 'ecart_releve', 'disponible', 'ecart_disponible'];

        $convertir = function ($valeur, $cle = null) use (&$convertir, $montants) {
            if (is_array($valeur)) {
                $resultat = [];
                foreach ($valeur as $k => $v) {
                    $resultat[$k] = $convertir($v, $k);
                }

                return $resultat;
            }

            return is_int($valeur) && in_array($cle, $montants, true) ? $valeur / 100 : $valeur;
        };

        return $convertir($donnees);
    }

    /**
     * @return array<string, mixed>
     */
    private function presenter(Projet $projet): array
    {
        return [
            'id' => $projet->id,
            'code' => $projet->code,
            'intitule' => $projet->intitule,
            'bailleur' => $projet->bailleur,
            'convention' => $projet->convention,
            'compte_tresorerie_id' => $projet->compte_tresorerie_id,
            'date_debut' => $projet->date_debut->toDateString(),
            'date_fin' => $projet->date_fin->toDateString(),
            'actif' => $projet->actif,
        ];
    }

    private function autoriser(Request $request, Projet $projet): Organisation
    {
        $organisation = $this->organisation($request);
        abort_unless($projet->organisation_id === $organisation->id, 404);

        return $organisation;
    }

    private function organisation(Request $request): Organisation
    {
        return $request->user()->currentOrganisation;
    }
}
