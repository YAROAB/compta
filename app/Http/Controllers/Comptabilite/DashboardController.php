<?php

namespace App\Http\Controllers\Comptabilite;

use App\Enums\StatutPiece;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $organisation = $request->user()->currentOrganisation;

        $exercice = $organisation->exercices()
            ->whereDate('date_debut', '<=', today())
            ->whereDate('date_fin', '>=', today())
            ->first();

        return Inertia::render('Dashboard', [
            'exerciceEnCours' => $exercice ? [
                'id' => $exercice->id,
                'libelle' => $exercice->libelle,
                'date_debut' => $exercice->date_debut->toDateString(),
                'date_fin' => $exercice->date_fin->toDateString(),
            ] : null,
            'nombreExercices' => $organisation->exercices()->count(),
            'nombreBrouillard' => $organisation->ecritures()->where('statut', StatutPiece::Brouillard)->count(),
            'peutSaisir' => $request->user()->can('saisir', $organisation),
        ]);
    }
}
