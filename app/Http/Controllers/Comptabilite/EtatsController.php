<?php

namespace App\Http\Controllers\Comptabilite;

use App\Enums\Referentiel;
use App\Etats\EtatsFinanciers;
use App\Http\Controllers\Controller;
use App\Models\Exercice;
use App\Models\Organisation;
use App\Queries\PeriodeConsultation;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class EtatsController extends Controller
{
    public function __construct(private EtatsFinanciers $etats) {}

    public function index(Request $request): Response
    {
        $organisation = $request->user()->currentOrganisation;
        $periode = PeriodeConsultation::depuis($request, $organisation);
        $syscohada = $organisation->referentiel === Referentiel::Syscohada;

        $n = $periode && $syscohada ? $this->etats->handle($periode) : null;
        $precedent = $periode ? $this->precedent($organisation, $periode->exercice) : null;
        $n1 = $precedent && $syscohada ? $this->etats->handle(new PeriodeConsultation(
            $precedent,
            CarbonImmutable::parse($precedent->date_debut),
            CarbonImmutable::parse($precedent->date_fin),
            false,
        )) : null;

        return Inertia::render('etats/Index', [
            'syscohada' => $syscohada,
            'exercices' => $organisation->exercices()->get()->map(fn (Exercice $e) => [
                'value' => (string) $e->id,
                'label' => $e->libelle,
                'date_debut' => $e->date_debut->toDateString(),
                'date_fin' => $e->date_fin->toDateString(),
            ]),
            'filtres' => $periode?->filtres(),
            'exercicePrecedent' => $precedent?->libelle,
            'etats' => $n ? [
                'actif' => $this->fusionner($n['actif'], $n1['actif'] ?? null),
                'passif' => $this->fusionner($n['passif'], $n1['passif'] ?? null),
                'resultat' => $this->fusionner($n['resultat'], $n1['resultat'] ?? null),
                'non_classes' => array_map(fn ($c) => [...$c, 'solde' => $c['solde'] / 100], $n['non_classes']),
            ] : null,
        ]);
    }

    /**
     * Lignes de l'exercice en unités, avec le net de l'exercice précédent.
     *
     * @param  list<array<string, mixed>>  $n
     * @param  list<array<string, mixed>>|null  $n1
     * @return list<array<string, mixed>>
     */
    private function fusionner(array $n, ?array $n1): array
    {
        $precedent = collect($n1 ?? [])->keyBy('ref');

        return array_map(fn (array $l) => [
            'ref' => $l['ref'],
            'libelle' => $l['libelle'],
            'total' => $l['total'],
            'brut' => $l['brut'] / 100,
            'amort' => $l['amort'] / 100,
            'net' => $l['net'] / 100,
            'net_n1' => $n1 === null ? null : ($precedent->get($l['ref'])['net'] ?? 0) / 100,
        ], $n);
    }

    private function precedent(Organisation $organisation, Exercice $exercice): ?Exercice
    {
        return $organisation->exercices()
            ->whereDate('date_fin', '<', $exercice->date_debut)
            ->reorder('date_fin', 'desc')
            ->first();
    }
}
