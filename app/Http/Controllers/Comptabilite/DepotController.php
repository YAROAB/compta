<?php

namespace App\Http\Controllers\Comptabilite;

use App\Enums\OriginePiece;
use App\Http\Controllers\Controller;
use App\Models\Organisation;
use App\Models\PieceJustificative;
use App\Services\Pieces\AnalyseurPiece;
use App\Services\Pieces\ExtracteurTexte;
use App\Services\Pieces\PieceIlisible;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Espace client : le client du cabinet dépose ses pièces (photo ou PDF,
 * depuis son téléphone) et suit leur prise en charge. La lecture est tentée
 * dès le dépôt ; une pièce illisible est tout de même acceptée, le cabinet
 * la saisira à la main.
 */
class DepotController extends Controller
{
    public function index(Request $request): Response
    {
        $organisation = $this->organisation($request);
        Gate::authorize('deposer', $organisation);

        $pieces = $organisation->pieces()->where('origine', OriginePiece::Client)
            ->with('user:id,name')->latest('id')->limit(50)->get();

        return Inertia::render('depot/Index', [
            'pieces' => $pieces->map(fn (PieceJustificative $p) => [
                'id' => $p->id,
                'nom' => $p->nom_original,
                'commentaire' => $p->commentaire,
                'date' => $p->created_at?->toDateString(),
                'deposant' => $p->user?->name,
                'statut' => $p->statut(),
                'motif_ecart' => $p->motif_ecart,
            ]),
        ]);
    }

    public function store(Request $request, ExtracteurTexte $extracteur, AnalyseurPiece $analyseur): RedirectResponse
    {
        $organisation = $this->organisation($request);
        Gate::authorize('deposer', $organisation);

        $request->validate([
            'fichiers' => ['required', 'array', 'max:10'],
            'fichiers.*' => ['file', 'max:10240', 'mimetypes:application/pdf,image/jpeg,image/png,image/webp'],
            'commentaire' => ['nullable', 'string', 'max:500'],
        ], [
            'fichiers.required' => 'Choisissez au moins une pièce.',
            'fichiers.max' => 'Déposez 10 pièces au plus à la fois.',
            'fichiers.*.max' => 'Une pièce dépasse 10 Mo.',
            'fichiers.*.mimetypes' => 'Déposez des PDF ou des photos (JPEG, PNG, WebP).',
        ]);

        foreach ($request->file('fichiers') as $fichier) {
            $mime = (string) $fichier->getMimeType();
            $chemin = $fichier->store("pieces/{$organisation->id}", 'local');

            try {
                $texte = $extracteur->extraire(Storage::disk('local')->path($chemin), $mime);
            } catch (PieceIlisible) {
                $texte = null;
            }

            $organisation->pieces()->create([
                'user_id' => $request->user()->id,
                'origine' => OriginePiece::Client,
                'chemin' => $chemin,
                'nom_original' => mb_substr($fichier->getClientOriginalName(), 0, 255),
                'commentaire' => $request->input('commentaire') ?: null,
                'mime' => $mime,
                'taille' => (int) $fichier->getSize(),
                'texte' => $texte,
                'analyse' => $texte !== null ? $analyseur->analyser($texte, $organisation) : null,
            ]);
        }

        $nombre = count($request->file('fichiers'));

        Inertia::flash('toast', ['type' => 'success', 'message' => $nombre > 1 ? "$nombre pièces envoyées au cabinet." : 'Pièce envoyée au cabinet.']);

        return to_route('depot.index');
    }

    public function fichier(Request $request, PieceJustificative $piece): StreamedResponse
    {
        $organisation = $this->organisation($request);
        abort_unless($piece->organisation_id === $organisation->id && $piece->origine === OriginePiece::Client, 404);
        Gate::authorize('deposer', $organisation);

        return Storage::disk('local')->response($piece->chemin, $piece->nom_original, [
            'Content-Type' => $piece->mime,
        ]);
    }

    private function organisation(Request $request): Organisation
    {
        return $request->user()->currentOrganisation;
    }
}
