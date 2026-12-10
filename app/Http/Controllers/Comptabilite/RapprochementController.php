<?php

namespace App\Http\Controllers\Comptabilite;

use App\Actions\Comptabilite\ImporterReleve;
use App\Actions\Comptabilite\Rapprocher;
use App\Enums\ActionAudit;
use App\Http\Controllers\Concerns\TraceLesActions;
use App\Http\Controllers\Controller;
use App\Models\Compte;
use App\Models\LigneEcriture;
use App\Models\LigneReleve;
use App\Models\Organisation;
use App\Models\Rapprochement;
use App\Models\Releve;
use App\Queries\RapprochementBancaire;
use App\Services\Releves\LecteurReleve;
use App\Services\Releves\ReleveIllisible;
use App\Support\Montant;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Rapprochement bancaire : import d'un relevé, propositions de pointage avec
 * les lignes du compte de trésorerie et état de rapprochement.
 */
class RapprochementController extends Controller
{
    use TraceLesActions;

    public const LIGNES_MAX = 500;

    public function index(Request $request, RapprochementBancaire $rapprochement): Response
    {
        $organisation = $this->organisation($request);

        $comptes = $organisation->comptes()->imputables()
            ->where('classe', 5)
            // Hors titres de placement (50), virements internes (58) et dépréciations (59).
            ->where(fn ($q) => $q->where('numero', 'not like', '50%')->where('numero', 'not like', '58%')->where('numero', 'not like', '59%'))
            ->orderBy('numero')
            ->get(['id', 'organisation_id', 'numero', 'libelle']);

        $compte = $comptes->firstWhere('id', (int) $request->query('compte'))
            ?? $comptes->firstWhere('id', Releve::where('organisation_id', $organisation->id)->latest('id')->value('compte_id'))
            ?? $comptes->firstWhere('id', $this->compteBancaireActif($organisation))
            ?? $comptes->first();

        $releves = $compte === null ? collect() : Releve::where('compte_id', $compte->id)
            ->orderByDesc('date_fin')->orderByDesc('id')->limit(24)->get();
        $dernier = $releves->first();

        $lignesEcriture = collect();
        $lignesReleve = collect();
        $propositions = [];
        $etat = null;

        if ($compte !== null && $dernier !== null) {
            $tolerance = (int) config('releves.tolerance_jours', 10);
            $debut = CarbonImmutable::parse(Releve::where('compte_id', $compte->id)->min('date_debut'));

            $lignesReleve = $rapprochement->releveNonRapproche($compte)->limit(self::LIGNES_MAX)->get();
            $lignesEcriture = $rapprochement->comptabiliteNonRapprochee($compte, $debut->subDays($tolerance))->limit(self::LIGNES_MAX)->get();
            $propositions = $rapprochement->propositions($compte);
            $etat = $rapprochement->etat(
                $compte,
                $dernier->date_fin,
                $dernier->solde_final === null ? null : RapprochementBancaire::montantReleve(new LigneReleve(['montant' => $dernier->solde_final])),
            );
        }

        $rapproches = $compte === null ? collect() : Rapprochement::where('compte_id', $compte->id)
            ->with(['lignesReleve:id,rapprochement_id,date,libelle,montant', 'lignesEcriture.ecriture:id,date,numero,journal_id', 'lignesEcriture.ecriture.journal:id,code'])
            ->latest('id')->limit(30)->get();

        return Inertia::render('rapprochement/Index', [
            'comptes' => $comptes->map(fn (Compte $c) => ['value' => (string) $c->id, 'label' => "{$c->numero} {$c->libelle}"]),
            'compte' => $compte?->id,
            'releves' => $releves->map(fn (Releve $r) => [
                'id' => $r->id,
                'source' => $r->source,
                'fichier' => $r->fichier,
                'date_debut' => $r->date_debut->toDateString(),
                'date_fin' => $r->date_fin->toDateString(),
                'solde_final' => $r->solde_final === null ? null : RapprochementBancaire::montantReleve(new LigneReleve(['montant' => $r->solde_final])) / 100,
                'nombre_lignes' => $r->nombre_lignes,
                'nombre_doublons' => $r->nombre_doublons,
            ]),
            'lignesReleve' => $lignesReleve->map(fn (LigneReleve $l) => [
                'id' => $l->id,
                'date' => $l->date->toDateString(),
                'libelle' => $l->libelle,
                'reference' => $l->reference,
                'montant' => RapprochementBancaire::montantReleve($l) / 100,
            ]),
            'lignesEcriture' => $lignesEcriture->map(fn (LigneEcriture $l) => [
                'id' => $l->id,
                'ecriture_id' => $l->ecriture_id,
                'date' => $l->ecriture->date->toDateString(),
                'numero' => $l->ecriture->numeroComplet(),
                'reference' => $l->ecriture->reference,
                'libelle' => $l->libelle ?? $l->ecriture->libelle,
                'montant' => RapprochementBancaire::montantEcriture($l) / 100,
            ]),
            'propositions' => $propositions,
            'rapproches' => $rapproches->map(fn (Rapprochement $r) => [
                'id' => $r->id,
                'automatique' => $r->automatique,
                'releve' => $r->lignesReleve->map(fn (LigneReleve $l) => [
                    'date' => $l->date->toDateString(),
                    'libelle' => $l->libelle,
                    'montant' => RapprochementBancaire::montantReleve($l) / 100,
                ]),
                'ecritures' => $r->lignesEcriture->map(fn (LigneEcriture $l) => [
                    'ecriture_id' => $l->ecriture_id,
                    'numero' => $l->ecriture->numeroComplet(),
                    'date' => $l->ecriture->date->toDateString(),
                ]),
            ]),
            'etat' => $etat === null ? null : array_map(fn ($v) => is_int($v) ? $v / 100 : $v, $etat),
            'peutSaisir' => $request->user()->can('saisir', $organisation),
        ]);
    }

    public function importer(Request $request, LecteurReleve $lecteur, ImporterReleve $importer): RedirectResponse
    {
        $organisation = $this->organisation($request);
        Gate::authorize('saisir', $organisation);

        $donnees = $request->validate([
            'compte_id' => ['required', 'integer'],
            'fichier' => ['required', 'file', 'max:5120', 'extensions:csv,txt,xlsx'],
            'solde_final' => ['nullable', 'string', 'max:30', function (string $attribut, mixed $valeur, $echec) {
                if (! Montant::estValide(ltrim((string) $valeur, '-'))) {
                    $echec('Solde invalide.');
                }
            }],
        ], [
            'fichier.required' => 'Choisissez le relevé.',
            'fichier.max' => 'Le relevé dépasse 5 Mo.',
            'fichier.extensions' => 'Déposez un relevé CSV ou Excel (.xlsx).',
        ]);

        $compte = Compte::where('organisation_id', $organisation->id)->findOrFail($donnees['compte_id']);
        $fichier = $request->file('fichier');

        try {
            $lignes = $lecteur->lire($fichier->getRealPath(), extension: $fichier->getClientOriginalExtension());
        } catch (ReleveIllisible $e) {
            throw ValidationException::withMessages(['fichier' => $e->getMessage()]);
        }

        $solde = $donnees['solde_final'] ?? null;
        $releve = $importer->handle(
            $organisation,
            $compte,
            $lignes,
            'banque',
            $fichier->getClientOriginalName(),
            $solde === null ? null : (str_starts_with($solde, '-') ? -1 : 1) * Montant::enCentimes(ltrim($solde, '-')),
            $request->user(),
        );

        $this->tracer($request, ActionAudit::ReleveImporte, "Relevé « {$fichier->getClientOriginalName()} » importé sur le compte {$compte->numero} : {$releve->nombre_lignes} opération(s), {$releve->nombre_doublons} doublon(s)", $releve);

        $message = "{$releve->nombre_lignes} opération(s) importée(s)";
        $message .= $releve->nombre_doublons ? ", {$releve->nombre_doublons} déjà connue(s)." : '.';
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('rapprochement.index', ['compte' => $compte->id]);
    }

    public function rapprocher(Request $request, Rapprocher $rapprocher): RedirectResponse
    {
        $organisation = $this->organisation($request);
        Gate::authorize('saisir', $organisation);
        $request->validate([
            'lignes_releve' => ['required', 'array', 'max:'.self::LIGNES_MAX], 'lignes_releve.*' => ['integer'],
            'lignes_ecriture' => ['required', 'array', 'max:'.self::LIGNES_MAX], 'lignes_ecriture.*' => ['integer'],
        ]);

        $rapprochement = $rapprocher->handle(
            $organisation,
            array_map('intval', $request->input('lignes_releve')),
            array_map('intval', $request->input('lignes_ecriture')),
            $request->user(),
        );
        $this->tracer($request, ActionAudit::Rapprochement, 'Rapprochement manuel de '.count($request->input('lignes_releve')).' ligne(s) de relevé', null, [
            'rapprochement_id' => $rapprochement->id,
            'lignes_releve' => array_map('intval', $request->input('lignes_releve')),
            'lignes_ecriture' => array_map('intval', $request->input('lignes_ecriture')),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Lignes rapprochées.']);

        return back();
    }

    /**
     * Accepte des propositions : chaque paire est rapprochée séparément.
     */
    public function accepter(Request $request, Rapprocher $rapprocher): RedirectResponse
    {
        $organisation = $this->organisation($request);
        Gate::authorize('saisir', $organisation);
        $request->validate([
            'paires' => ['required', 'array', 'max:'.self::LIGNES_MAX],
            'paires.*.ligne_releve_id' => ['required', 'integer'],
            'paires.*.ligne_ecriture_id' => ['required', 'integer'],
        ]);

        $nombre = DB::transaction(function () use ($request, $organisation, $rapprocher) {
            foreach ($request->input('paires') as $paire) {
                $rapprocher->handle($organisation, [(int) $paire['ligne_releve_id']], [(int) $paire['ligne_ecriture_id']], $request->user(), automatique: true);
            }

            return count($request->input('paires'));
        });
        $this->tracer($request, ActionAudit::Rapprochement, "{$nombre} proposition(s) de rapprochement acceptée(s)", null, [
            'paires' => array_map(fn (array $p) => [(int) $p['ligne_releve_id'], (int) $p['ligne_ecriture_id']], $request->input('paires')),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$nombre} rapprochement(s) enregistré(s)."]);

        return back();
    }

    public function defaire(Request $request, Rapprochement $rapprochement): RedirectResponse
    {
        $organisation = $this->organisation($request);
        abort_unless($rapprochement->organisation_id === $organisation->id, 404);
        Gate::authorize('saisir', $organisation);

        $rapprochement->delete();
        $this->tracer($request, ActionAudit::RapprochementAnnule, 'Rapprochement annulé', null, ['rapprochement_id' => $rapprochement->id]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Rapprochement annulé.']);

        return back();
    }

    /**
     * Supprime un relevé importé et les rapprochements de ses lignes.
     */
    public function supprimerReleve(Request $request, Releve $releve): RedirectResponse
    {
        $organisation = $this->organisation($request);
        abort_unless($releve->organisation_id === $organisation->id, 404);
        Gate::authorize('saisir', $organisation);

        DB::transaction(function () use ($releve) {
            Rapprochement::whereIn('id', $releve->lignes()->whereNotNull('rapprochement_id')->select('rapprochement_id'))->delete();
            $releve->delete();
        });
        $this->tracer($request, ActionAudit::ReleveSupprime, "Relevé « {$releve->fichier} » supprimé", $releve);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Relevé supprimé.']);

        return back();
    }

    /**
     * Compte de banque (52) le plus mouvementé, proposé par défaut.
     */
    private function compteBancaireActif(Organisation $organisation): ?int
    {
        return LigneEcriture::query()
            ->join('comptes', 'comptes.id', '=', 'lignes_ecriture.compte_id')
            ->where('comptes.organisation_id', $organisation->id)
            ->where('comptes.numero', 'like', '52%')
            ->groupBy('lignes_ecriture.compte_id')
            ->orderByRaw('count(*) desc')
            ->value('lignes_ecriture.compte_id');
    }

    private function organisation(Request $request): Organisation
    {
        return $request->user()->currentOrganisation;
    }
}
