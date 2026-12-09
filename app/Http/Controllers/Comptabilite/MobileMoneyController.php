<?php

namespace App\Http\Controllers\Comptabilite;

use App\Actions\Comptabilite\ComptabiliserLignesReleve;
use App\Actions\Comptabilite\ImporterReleve;
use App\Actions\Comptabilite\RapprocherLignesComptabilisees;
use App\Enums\TypeJournal;
use App\Http\Controllers\Controller;
use App\Models\Compte;
use App\Models\Journal;
use App\Models\LigneReleve;
use App\Models\Organisation;
use App\Models\Tiers;
use App\Queries\Mouvements;
use App\Services\Releves\FormatReleve;
use App\Services\Releves\LecteurReleve;
use App\Services\Releves\ReleveIllisible;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Relevés mobile money (Airtel Money, Moov Money, Zamani Cash, Nita…) :
 * import du relevé exporté par l'opérateur, puis génération au brouillard
 * d'une écriture par opération, contre la contrepartie choisie.
 */
class MobileMoneyController extends Controller
{
    public const LIGNES_MAX = 300;

    public function index(Request $request): Response
    {
        $organisation = $this->organisation($request);
        Gate::authorize('view', $organisation);

        $journaux = $organisation->journaux()
            ->where('type', TypeJournal::Tresorerie)->where('actif', true)->whereNotNull('compte_id')
            ->with('compte:id,numero,libelle')->orderBy('code')->get();
        $journal = $journaux->firstWhere('id', (int) $request->query('journal'))
            ?? $journaux->first(fn (Journal $j) => str_starts_with($j->compte->numero, '55'))
            ?? $journaux->first();

        $lignes = $journal === null ? collect() : LigneReleve::query()
            ->where('organisation_id', $organisation->id)
            ->where('compte_id', $journal->compte_id)
            ->whereNull('ecriture_id')
            ->whereNull('rapprochement_id')
            ->orderBy('date')->orderBy('id')
            ->limit(self::LIGNES_MAX)
            ->get();

        $tiers = $organisation->tiers()->where('actif', true)->orderBy('nom')->get(['id', 'code', 'nom', 'telephone', 'compte_id']);
        $compteFrais = $organisation->comptes()->imputables()
            ->where('numero', 'like', config('releves.mobile_money.compte_frais').'%')->orderBy('numero')->value('id');

        return Inertia::render('releves/MobileMoney', [
            'operateurs' => $this->operateurs(),
            'journaux' => $journaux->map(fn (Journal $j) => [
                'value' => (string) $j->id,
                'label' => "{$j->code} · {$j->libelle} ({$j->compte->numero})",
            ]),
            'journal' => $journal?->id,
            'aucunCompteMobileMoney' => $journaux->doesntContain(fn (Journal $j) => str_starts_with($j->compte->numero, '55')),
            'comptes' => $organisation->comptes()->imputables()->where('actif', true)
                ->when($journal, fn ($q) => $q->where('id', '!=', $journal->compte_id))
                ->orderBy('numero')->get(['id', 'numero', 'libelle'])
                ->map(fn (Compte $c) => [$c->id, $c->numero, $c->libelle]),
            'tiers' => $tiers->map(fn (Tiers $t) => ['value' => (string) $t->id, 'label' => "{$t->code} · {$t->nom}"]),
            'lignes' => $lignes->map(fn (LigneReleve $l) => [
                'id' => $l->id,
                'date' => $l->date->toDateString(),
                'libelle' => $l->libelle,
                'reference' => $l->reference,
                'montant' => Mouvements::centimesSignes((string) $l->montant) / 100,
                'frais' => $l->frais,
                'compte_id' => $l->frais ? $compteFrais : null,
                'tiers_id' => $l->frais ? null : $this->tiersSuggere($l->libelle, $tiers),
            ]),
            'peutSaisir' => $request->user()->can('saisir', $organisation),
        ]);
    }

    public function store(Request $request, LecteurReleve $lecteur, ImporterReleve $importer): RedirectResponse
    {
        $organisation = $this->organisation($request);
        Gate::authorize('saisir', $organisation);

        $request->validate([
            'operateur' => ['required', Rule::in(array_column($this->operateurs(), 'value'))],
            'journal_id' => ['required', 'integer'],
            'fichier' => ['required', 'file', 'max:5120', 'extensions:csv,txt,xlsx'],
        ], [
            'fichier.required' => 'Choisissez le relevé exporté par l\'opérateur.',
            'fichier.max' => 'Le relevé dépasse 5 Mo.',
            'fichier.extensions' => 'Déposez un fichier CSV ou Excel (.xlsx).',
            'operateur.in' => 'Opérateur inconnu.',
        ]);

        $journal = $this->journal($organisation, (int) $request->input('journal_id'));
        $fichier = $request->file('fichier');

        try {
            $lignes = $lecteur->lire(
                (string) $fichier->getRealPath(),
                FormatReleve::predefini($request->string('operateur')->toString()),
                strtolower($fichier->getClientOriginalExtension()),
            );
        } catch (ReleveIllisible $e) {
            throw ValidationException::withMessages(['fichier' => $e->getMessage()]);
        }

        $releve = $importer->handle(
            $organisation, $journal->compte, $lignes, $request->string('operateur')->toString(),
            $fichier->getClientOriginalName(), auteur: $request->user(),
        );

        $message = "{$releve->nombre_lignes} opération(s) importée(s)";
        $message .= $releve->nombre_doublons > 0 ? ", {$releve->nombre_doublons} déjà connue(s) ignorée(s)." : '.';
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return to_route('releves.mobile-money', ['journal' => $journal->id]);
    }

    public function comptabiliser(Request $request, ComptabiliserLignesReleve $comptabiliser, RapprocherLignesComptabilisees $rapprocher): RedirectResponse
    {
        $organisation = $this->organisation($request);
        Gate::authorize('saisir', $organisation);

        $request->validate([
            'journal_id' => ['required', 'integer'],
            'lignes' => ['required', 'array', 'min:1', 'max:'.self::LIGNES_MAX],
            'lignes.*.id' => ['required', 'integer'],
            'lignes.*.compte_id' => ['nullable', 'integer'],
            'lignes.*.tiers_id' => ['nullable', 'integer'],
        ], ['lignes.required' => 'Sélectionnez au moins une opération.']);

        $journal = $this->journal($organisation, (int) $request->input('journal_id'));
        $imputations = [];

        foreach ($request->input('lignes') as $ligne) {
            $imputations[(int) $ligne['id']] = [
                'compte_id' => isset($ligne['compte_id']) ? (int) $ligne['compte_id'] : null,
                'tiers_id' => isset($ligne['tiers_id']) ? (int) $ligne['tiers_id'] : null,
            ];
        }

        $ecritures = $comptabiliser->handle($organisation, $request->user(), $journal, $imputations);
        $rapprocher->handle($organisation, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => count($ecritures).' écriture(s) créée(s) au brouillard, à vérifier puis valider.']);

        return to_route('releves.mobile-money', ['journal' => $journal->id]);
    }

    /**
     * Formats de config/releves.php marqués mobile money.
     *
     * @return list<array{value: string, label: string}>
     */
    private function operateurs(): array
    {
        $operateurs = [];

        foreach (config('releves.formats') as $cle => $format) {
            if ($format['mobile_money'] ?? false) {
                $operateurs[] = ['value' => (string) $cle, 'label' => (string) ($format['nom'] ?? $cle)];
            }
        }

        return $operateurs;
    }

    private function journal(Organisation $organisation, int $id): Journal
    {
        $journal = $organisation->journaux()->with('compte')->find($id);

        if ($journal === null || $journal->type !== TypeJournal::Tresorerie || ! $journal->actif || $journal->compte === null) {
            throw ValidationException::withMessages(['journal_id' => 'Choisissez un journal de trésorerie actif rattaché à un compte.']);
        }

        return $journal;
    }

    /**
     * Tiers dont le numéro de téléphone (8 derniers chiffres) figure dans le
     * libellé de l'opération.
     *
     * @param  Collection<int, Tiers>  $tiers
     */
    private function tiersSuggere(string $libelle, Collection $tiers): ?string
    {
        $chiffres = (string) preg_replace('/\D+/', '', $libelle);

        if (strlen($chiffres) < 8) {
            return null;
        }

        foreach ($tiers as $t) {
            $telephone = substr((string) preg_replace('/\D+/', '', (string) $t->telephone), -8);

            if (strlen($telephone) === 8 && str_contains($chiffres, $telephone)) {
                return (string) $t->id;
            }
        }

        return null;
    }

    private function organisation(Request $request): Organisation
    {
        return $request->user()->currentOrganisation;
    }
}
