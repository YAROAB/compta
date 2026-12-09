<?php

namespace App\Http\Controllers\Comptabilite;

use App\Enums\ActionAudit;
use App\Http\Controllers\Concerns\TraceLesActions;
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
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Saisie intelligente : dépôt d'une pièce, lecture locale (texte du PDF ou
 * OCR) et redirection vers une écriture pré-remplie à vérifier.
 */
class PieceController extends Controller
{
    use TraceLesActions;

    public function create(Request $request, ExtracteurTexte $extracteur): Response
    {
        $organisation = $this->organisation($request);
        Gate::authorize('saisir', $organisation);

        return Inertia::render('pieces/Create', [
            'ocrDisponible' => $extracteur->ocrDisponible(),
            'recentes' => $organisation->pieces()->with('ecriture.journal:id,code')->latest('id')->limit(10)->get()
                ->map(fn (PieceJustificative $p) => [
                    'id' => $p->id,
                    'nom' => $p->nom_original,
                    'date' => $p->created_at?->toDateString(),
                    'ecriture' => $p->ecriture ? ['id' => $p->ecriture->id, 'libelle' => $p->ecriture->numeroComplet() ?? $p->ecriture->libelle] : null,
                ]),
        ]);
    }

    public function store(Request $request, ExtracteurTexte $extracteur, AnalyseurPiece $analyseur): RedirectResponse
    {
        $organisation = $this->organisation($request);
        Gate::authorize('saisir', $organisation);

        $request->validate([
            'fichier' => ['required', 'file', 'max:10240', 'mimetypes:application/pdf,image/jpeg,image/png,image/webp'],
        ], [
            'fichier.required' => 'Choisissez une pièce.',
            'fichier.max' => 'La pièce dépasse 10 Mo.',
            'fichier.mimetypes' => 'Déposez un PDF ou une photo (JPEG, PNG, WebP).',
        ]);

        $fichier = $request->file('fichier');
        $mime = (string) $fichier->getMimeType();
        $chemin = $fichier->store("pieces/{$organisation->id}", 'local');

        try {
            $texte = $extracteur->extraire(Storage::disk('local')->path($chemin), $mime);
        } catch (PieceIlisible $e) {
            Storage::disk('local')->delete($chemin);

            throw ValidationException::withMessages(['fichier' => $e->getMessage()]);
        }

        $piece = $organisation->pieces()->create([
            'user_id' => $request->user()->id,
            'chemin' => $chemin,
            'nom_original' => mb_substr($fichier->getClientOriginalName(), 0, 255),
            'mime' => $mime,
            'taille' => (int) $fichier->getSize(),
            'texte' => $texte,
            'analyse' => $analyseur->analyser($texte, $organisation),
        ]);

        $this->tracer($request, ActionAudit::PieceDeposee, "Pièce « {$piece->nom_original} » déposée", $piece, ['taille' => $piece->taille, 'mime' => $mime]);

        return to_route('ecritures.create', ['piece' => $piece->id]);
    }

    public function fichier(Request $request, PieceJustificative $piece): StreamedResponse
    {
        $organisation = $this->organisation($request);
        abort_unless($piece->organisation_id === $organisation->id, 404);
        Gate::authorize('view', $organisation);

        return Storage::disk('local')->response($piece->chemin, $piece->nom_original, [
            'Content-Type' => $piece->mime,
        ]);
    }

    private function organisation(Request $request): Organisation
    {
        return $request->user()->currentOrganisation;
    }
}
