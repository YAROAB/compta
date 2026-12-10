<?php

namespace App\Http\Controllers\Comptabilite;

use App\Enums\StatutPiece;
use App\Http\Controllers\Controller;
use App\Models\Exercice;
use App\Queries\IndicateursDirigeant;
use App\Queries\PeriodeConsultation;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, IndicateursDirigeant $indicateurs): Response
    {
        $organisation = $request->user()->currentOrganisation;

        $exercice = $organisation->exercices()
            ->whereDate('date_debut', '<=', today())
            ->whereDate('date_fin', '>=', today())
            ->first();

        $periode = PeriodeConsultation::depuis($request, $organisation);

        if ($periode !== null && ! $request->filled('au')) {
            // Exercice en cours : les mois à venir n'ont pas encore d'écritures.
            $au = $periode->au->min(today()->toImmutable())->max($periode->du);
            $periode = new PeriodeConsultation($periode->exercice, $periode->du, $au, $periode->brouillard);
        }

        $tableau = $periode === null ? null : $indicateurs->handle($periode);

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
            'exercices' => $organisation->exercices()->get()->map(fn (Exercice $e) => [
                'value' => (string) $e->id,
                'label' => $e->libelle,
                'date_debut' => $e->date_debut->toDateString(),
                'date_fin' => $e->date_fin->toDateString(),
            ]),
            'filtres' => $periode?->filtres(),
            'libelleActivite' => IndicateursDirigeant::libelleActivite($organisation->referentiel),
            'indicateurs' => $tableau === null ? null : self::enUnites($tableau),
        ]);
    }

    /**
     * Centimes vers unités pour le front.
     *
     * @param  array<string, mixed>  $valeurs
     * @return array<string, mixed>
     */
    private static function enUnites(array $valeurs): array
    {
        return array_map(fn ($v) => match (true) {
            is_int($v) => $v / 100,
            is_array($v) => self::enUnites($v),
            default => $v,
        }, $valeurs);
    }
}
