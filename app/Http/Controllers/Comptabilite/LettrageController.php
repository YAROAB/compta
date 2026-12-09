<?php

namespace App\Http\Controllers\Comptabilite;

use App\Actions\Comptabilite\Lettrer;
use App\Enums\ActionAudit;
use App\Enums\StatutPiece;
use App\Http\Controllers\Concerns\TraceLesActions;
use App\Http\Controllers\Controller;
use App\Models\Compte;
use App\Models\LigneEcriture;
use App\Models\Organisation;
use App\Models\Tiers;
use App\Support\Montant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class LettrageController extends Controller
{
    use TraceLesActions;

    public const LIGNES_MAX = 500;

    public function index(Request $request): Response
    {
        $organisation = $this->organisation($request);

        $comptes = $organisation->comptes()->imputables()->where('lettrable', true)
            ->whereHas('lignes', fn ($q) => $q->whereHas('ecriture', fn ($q) => $q->where('statut', StatutPiece::Validee)))
            ->orderBy('numero')
            ->get(['id', 'numero', 'libelle']);

        $compte = $comptes->firstWhere('id', (int) $request->query('compte')) ?? $comptes->first();
        $tiers = $compte ? $organisation->tiers()->where('compte_id', $compte->id)->orderBy('nom')->get(['id', 'code', 'nom']) : collect();
        $tiersId = (int) $request->query('tiers') ?: null;
        $toutes = $request->boolean('toutes');

        $lignes = $compte === null ? collect() : LigneEcriture::query()
            ->with(['ecriture:id,date,numero,libelle,reference,journal_id', 'ecriture.journal:id,code', 'tiers:id,code'])
            ->where('compte_id', $compte->id)
            ->whereHas('ecriture', fn ($q) => $q->where('organisation_id', $organisation->id)->where('statut', StatutPiece::Validee))
            ->when($tiersId, fn ($q) => $q->where('tiers_id', $tiersId))
            ->when(! $toutes, fn ($q) => $q->whereNull('lettrage'))
            ->join('ecritures', 'ecritures.id', '=', 'lignes_ecriture.ecriture_id')
            ->orderBy('ecritures.date')
            ->orderBy('lignes_ecriture.id')
            ->select('lignes_ecriture.*')
            ->limit(self::LIGNES_MAX)
            ->get();

        return Inertia::render('consultation/Lettrage', [
            'comptes' => $comptes->map(fn (Compte $c) => ['value' => (string) $c->id, 'label' => "{$c->numero} {$c->libelle}"]),
            'tiers' => $tiers->map(fn (Tiers $t) => ['value' => (string) $t->id, 'label' => "{$t->code} · {$t->nom}"]),
            'filtres' => ['compte' => $compte?->id, 'tiers' => $tiersId, 'toutes' => $toutes],
            'lignes' => $lignes->map(fn (LigneEcriture $l) => [
                'id' => $l->id,
                'ecriture_id' => $l->ecriture_id,
                'date' => $l->ecriture->date->toDateString(),
                'numero' => $l->ecriture->numeroComplet(),
                'reference' => $l->ecriture->reference,
                'libelle' => $l->libelle ?? $l->ecriture->libelle,
                'tiers' => $l->tiers?->code,
                'tiers_id' => $l->tiers_id,
                'montant' => (Montant::enCentimes($l->debit) - Montant::enCentimes($l->credit)) / 100,
                'lettrage' => $l->lettrage,
            ]),
            'peutLettrer' => $request->user()->can('saisir', $organisation),
        ]);
    }

    public function store(Request $request, Lettrer $lettrer): RedirectResponse
    {
        $organisation = $this->organisation($request);
        Gate::authorize('saisir', $organisation);
        $request->validate(['lignes' => ['required', 'array', 'min:2', 'max:'.self::LIGNES_MAX], 'lignes.*' => ['integer']]);

        $lignes = array_map('intval', $request->input('lignes'));
        $code = $lettrer->handle($organisation, $lignes);
        $compte = LigneEcriture::with('compte:id,numero')->find($lignes[0])?->compte;
        $this->tracer($request, ActionAudit::Lettrage, "Lettrage {$code} sur le compte {$compte?->numero} (".count($lignes).' lignes)', $compte, ['code' => $code, 'lignes' => $lignes]);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Lignes lettrées ({$code})."]);

        return back();
    }

    public function destroy(Request $request, Compte $compte, string $code): RedirectResponse
    {
        $organisation = $this->organisation($request);
        abort_unless($compte->organisation_id === $organisation->id, 404);
        Gate::authorize('saisir', $organisation);

        $nombre = LigneEcriture::where('compte_id', $compte->id)->where('lettrage', $code)
            ->update(['lettrage' => null, 'lettree_le' => null]);
        $this->tracer($request, ActionAudit::Delettrage, "Délettrage {$code} sur le compte {$compte->numero} ({$nombre} lignes)", $compte, ['code' => $code]);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Lettrage {$code} supprimé ({$nombre} lignes)."]);

        return back();
    }

    private function organisation(Request $request): Organisation
    {
        return $request->user()->currentOrganisation;
    }
}
