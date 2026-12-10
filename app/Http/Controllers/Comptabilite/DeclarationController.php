<?php

namespace App\Http\Controllers\Comptabilite;

use App\Http\Controllers\Controller;
use App\Models\Periode;
use App\Queries\DeclarationsMensuelles;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Déclarations fiscales du mois, à recopier sur la plateforme de la DGI.
 */
class DeclarationController extends Controller
{
    public function index(Request $request, DeclarationsMensuelles $declarations): Response
    {
        $organisation = $request->user()->currentOrganisation;

        $periodes = Periode::query()
            ->whereHas('exercice', fn ($q) => $q->where('organisation_id', $organisation->id))
            ->orderByDesc('date_debut')
            ->get();

        // Par défaut, le mois précédent : celui qu'on déclare.
        $periode = $periodes->firstWhere('id', (int) $request->query('periode'))
            ?? $periodes->first(fn (Periode $p) => today()->subMonthNoOverflow()->between($p->date_debut, $p->date_fin))
            ?? $periodes->first();

        $resultat = $periode ? $declarations->handle($organisation, $periode) : null;
        $unites = fn (?int $c) => $c === null ? null : $c / 100;

        return Inertia::render('declarations/Index', [
            'periodes' => $periodes->map(fn (Periode $p) => [
                'value' => (string) $p->id,
                'label' => ucfirst($p->date_debut->locale('fr')->translatedFormat('F Y')),
            ]),
            'periode' => $periode ? [
                'id' => $periode->id,
                'date_debut' => $periode->date_debut->toDateString(),
                'date_fin' => $periode->date_fin->toDateString(),
            ] : null,
            'regime' => $organisation->regime_fiscal?->label(),
            'resultat' => $resultat ? [
                'echeance' => $resultat['echeance'],
                'total' => $unites($resultat['total']),
                'declarations' => array_map(fn (array $d) => [
                    ...$d,
                    'a_payer' => $unites($d['a_payer']),
                    'lignes' => array_map(fn (array $l) => [
                        ...$l,
                        'base' => $unites($l['base']),
                        'montant' => $unites($l['montant']),
                    ], $d['lignes']),
                ], $resultat['declarations']),
            ] : null,
        ]);
    }
}
