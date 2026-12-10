<?php

namespace App\Http\Controllers\Comptabilite;

use App\Enums\OriginePiece;
use App\Http\Controllers\Controller;
use App\Models\Organisation;
use App\Models\PieceJustificative;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Côté cabinet : pièces reçues et pas encore comptabilisées. Chacune se
 * comptabilise par la saisie depuis une pièce, ou s'écarte avec un motif
 * (doublon, pièce illisible…) que le client voit dans son espace.
 */
class PieceDeposeeController extends Controller
{
    public function index(Request $request): Response
    {
        $organisation = $this->organisation($request);
        Gate::authorize('saisir', $organisation);

        $pieces = $organisation->pieces()->whereNull('ecriture_id')->whereNull('ecartee_le')
            ->with('user:id,name')->orderBy('id')->get();

        return Inertia::render('pieces/Index', [
            'pieces' => $pieces->map(fn (PieceJustificative $p) => [
                'id' => $p->id,
                'nom' => $p->nom_original,
                'commentaire' => $p->commentaire,
                'date' => $p->created_at?->toDateString(),
                'deposant' => $p->user?->name,
                'client' => $p->origine === OriginePiece::Client,
                'image' => str_starts_with($p->mime, 'image/'),
                'lue' => $p->texte !== null,
                'ttc' => isset($p->analyse['ttc']) ? $p->analyse['ttc'] / 100 : null,
                'url' => route('pieces.fichier', $p),
            ]),
        ]);
    }

    public function ecarter(Request $request, PieceJustificative $piece): RedirectResponse
    {
        $organisation = $this->organisation($request);
        abort_unless($piece->organisation_id === $organisation->id, 404);
        Gate::authorize('saisir', $organisation);
        abort_if($piece->ecriture_id !== null, 422, 'Pièce déjà comptabilisée.');

        $request->validate(['motif' => ['required', 'string', 'max:255']], [
            'motif.required' => 'Indiquez au client pourquoi la pièce est écartée.',
        ]);

        $piece->update(['ecartee_le' => now(), 'motif_ecart' => $request->input('motif')]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pièce écartée.']);

        return to_route('pieces.index');
    }

    private function organisation(Request $request): Organisation
    {
        return $request->user()->currentOrganisation;
    }
}
