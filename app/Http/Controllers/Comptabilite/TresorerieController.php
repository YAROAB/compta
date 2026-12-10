<?php

namespace App\Http\Controllers\Comptabilite;

use App\Http\Controllers\Controller;
use App\Models\Exercice;
use App\Models\ModeleEcriture;
use App\Models\Organisation;
use App\Queries\PeriodeConsultation;
use App\Queries\PrevisionTresorerie;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Prévision de trésorerie : disponibilités, échéances et abonnements.
 */
class TresorerieController extends Controller
{
    public function index(Request $request, PrevisionTresorerie $prevision): Response
    {
        $organisation = $this->organisation($request);
        $exercice = PeriodeConsultation::depuis($request, $organisation)?->exercice;
        $horizons = config('tresorerie.horizons', [3, 6, 12]);
        $horizon = in_array($request->integer('horizon'), $horizons, true) ? $request->integer('horizon') : 6;

        $resultat = null;
        if ($exercice !== null) {
            // Départ : aujourd'hui, ramené dans l'exercice consulté.
            $depart = CarbonImmutable::today()
                ->max(CarbonImmutable::parse($exercice->date_debut->toDateString()))
                ->min(CarbonImmutable::parse($exercice->date_fin->toDateString()));
            $resultat = $prevision->handle($exercice, $depart, $horizon);
        }

        return Inertia::render('tresorerie/Index', [
            'exercices' => $organisation->exercices()->get()->map(fn (Exercice $e) => ['value' => (string) $e->id, 'label' => $e->libelle]),
            'exercice' => $exercice?->id,
            'horizon' => $horizon,
            'horizons' => $horizons,
            'prevision' => $resultat === null ? null : [
                'depart' => $resultat['depart'],
                'solde_initial' => $resultat['solde_initial'] / 100,
                'comptes' => array_map(fn ($c) => [...$c, 'solde' => $c['solde'] / 100], $resultat['comptes']),
                'mois' => array_map(fn ($m) => [
                    'mois' => $m['mois'],
                    'encaissements' => $m['encaissements'] / 100,
                    'decaissements' => $m['decaissements'] / 100,
                    'solde_fin' => $m['solde_fin'] / 100,
                ], $resultat['mois']),
                'flux' => array_map(fn ($f) => [...$f, 'montant' => $f['montant'] / 100], $resultat['flux']),
            ],
            'abonnements' => ModeleEcriture::where('organisation_id', $organisation->id)
                ->whereNotNull('periodicite')->whereNotNull('prochaine_echeance')
                ->orderBy('prochaine_echeance')->get()
                ->map(fn (ModeleEcriture $m) => [
                    'id' => $m->id,
                    'nom' => $m->nom,
                    'periodicite' => $m->periodicite->label(),
                    'prochaine_echeance' => $m->prochaine_echeance->toDateString(),
                    'actif' => $m->actif && ! $m->estTermine(),
                ]),
            'delais' => [
                'clients' => (int) config('tresorerie.delai_clients_jours'),
                'fournisseurs' => (int) config('tresorerie.delai_fournisseurs_jours'),
            ],
        ]);
    }

    private function organisation(Request $request): Organisation
    {
        return $request->user()->currentOrganisation;
    }
}
