<?php

namespace App\Http\Controllers\Comptabilite;

use App\Http\Controllers\Controller;
use App\Queries\TableauDeBordDossiers;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Tableau de bord multi-dossiers : toutes les organisations de l'utilisateur,
 * les plus en retard d'abord.
 */
class DossierController extends Controller
{
    public function __invoke(Request $request, TableauDeBordDossiers $tableau): Response
    {
        $dossiers = $tableau->handle($request->user());

        return Inertia::render('dossiers/Index', [
            'dossiers' => $dossiers,
            'synthese' => [
                'total' => count($dossiers),
                'retard' => count(array_filter($dossiers, fn ($d) => $d['niveau'] === TableauDeBordDossiers::RETARD)),
                'attention' => count(array_filter($dossiers, fn ($d) => $d['niveau'] === TableauDeBordDossiers::ATTENTION)),
                'brouillard' => array_sum(array_map(fn ($d) => $d['brouillard']['nombre'], $dossiers)),
                'non_rapprochees' => array_sum(array_map(fn ($d) => $d['rapprochement']['non_rapprochees'] ?? 0, $dossiers)),
            ],
            'courante' => $request->user()->current_organisation_id,
        ]);
    }
}
