<?php

namespace App\Http\Controllers\Comptabilite;

use App\Enums\StatutPeriode;
use App\Enums\StatutPiece;
use App\Http\Controllers\Controller;
use App\Models\Exercice;
use App\Models\Journal;
use App\Models\Periode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Journaux de saisie : un tableau journaux × mois qui montre d'un coup d'œil
 * ce qui est saisi, ce qui reste au brouillard et les mois verrouillés, et
 * qui ouvre la période choisie.
 */
class JournauxSaisieController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $organisation = $request->user()->currentOrganisation;
        $exercices = $organisation->exercices()->get(['id', 'libelle', 'date_debut', 'date_fin']);
        $exercice = $exercices->firstWhere('id', (int) $request->query('exercice'))
            ?? $exercices->first(fn (Exercice $e) => today()->between($e->date_debut, $e->date_fin))
            ?? $exercices->first();

        $periodes = $exercice ? $exercice->periodes()->orderBy('numero')->get() : collect();

        // Nombre d'écritures par journal, mois et statut.
        $comptages = $exercice ? $organisation->ecritures()
            ->where('exercice_id', $exercice->id)
            ->groupBy('journal_id', DB::raw("to_char(date, 'YYYY-MM')"), 'statut')
            ->get(['journal_id', DB::raw("to_char(date, 'YYYY-MM') as mois"), 'statut', DB::raw('count(*) as nombre')])
            : collect();

        $cellules = [];

        foreach ($comptages as $c) {
            $cellule = &$cellules[$c->journal_id][$c->mois];
            $cellule ??= ['total' => 0, 'brouillard' => 0];
            $cellule['total'] += (int) $c->nombre;

            if ($c->statut === StatutPiece::Brouillard) {
                $cellule['brouillard'] += (int) $c->nombre;
            }

            unset($cellule);
        }

        // Les journaux désactivés restent visibles s'ils portent des écritures.
        $journaux = $organisation->journaux()->orderBy('code')->get(['id', 'code', 'libelle', 'type', 'actif'])
            ->filter(fn (Journal $j) => $j->actif || isset($cellules[$j->id]))
            ->values();

        return Inertia::render('journaux-saisie/Index', [
            'exercices' => $exercices->map(fn (Exercice $e) => ['value' => (string) $e->id, 'label' => $e->libelle]),
            'exercice' => $exercice?->id,
            'periodes' => $periodes->map(fn (Periode $p) => [
                'mois' => $p->date_debut->format('Y-m'),
                'debut' => $p->date_debut->toDateString(),
                'fin' => $p->date_fin->toDateString(),
                'verrouillee' => $p->statut === StatutPeriode::Verrouillee,
            ]),
            'journaux' => $journaux->map(fn (Journal $j) => [
                'id' => $j->id,
                'code' => $j->code,
                'libelle' => $j->libelle,
                'type' => $j->type->label(),
                'actif' => $j->actif,
                'mois' => (object) ($cellules[$j->id] ?? []),
            ]),
            'peutSaisir' => $request->user()->can('saisir', $organisation),
        ]);
    }
}
