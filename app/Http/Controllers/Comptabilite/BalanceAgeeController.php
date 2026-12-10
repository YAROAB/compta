<?php

namespace App\Http\Controllers\Comptabilite;

use App\Http\Controllers\Controller;
use App\Models\Organisation;
use App\Models\Tiers;
use App\Queries\BalanceAgee;
use App\Support\Relance;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BalanceAgeeController extends Controller
{
    public function __construct(private BalanceAgee $balanceAgee) {}

    public function index(Request $request): Response
    {
        $organisation = $this->organisation($request);
        [$nature, $arrete] = $this->filtres($request);
        $balance = $this->balanceAgee->handle($organisation, $nature, $arrete);
        $unites = fn (array $montants) => array_map(fn (int $c) => $c / 100, $montants);

        return Inertia::render('consultation/BalanceAgee', [
            'filtres' => ['nature' => $nature, 'arrete' => $arrete->toDateString()],
            'tranches' => BalanceAgee::libellesTranches(),
            'tiers' => array_map(fn (array $t) => [
                ...$t,
                'total' => $t['total'] / 100,
                'tranches' => $unites($t['tranches']),
            ], $balance['tiers']),
            'totaux' => ['total' => $balance['totaux']['total'] / 100, 'tranches' => $unites($balance['totaux']['tranches'])],
        ]);
    }

    public function relance(Request $request, Tiers $tiers): Response
    {
        $organisation = $this->organisation($request);
        abort_unless($tiers->organisation_id === $organisation->id, 404);
        $request->validate(['arrete' => ['nullable', 'date'], 'niveau' => ['nullable', 'integer', 'between:1,3']]);

        $arrete = $request->filled('arrete') ? CarbonImmutable::parse($request->string('arrete')->toString()) : CarbonImmutable::today();
        $pieces = $this->balanceAgee->lignesOuvertes($organisation, BalanceAgee::CLIENTS, $arrete, $tiers->id);
        $total = (int) $pieces->sum('reste');
        $plusAncien = (int) ($pieces->max('age') ?? 0);
        $niveau = $request->integer('niveau') ?: Relance::niveauConseille($plusAncien);

        return Inertia::render('consultation/Relance', [
            'arrete' => $arrete->toDateString(),
            'niveau' => $niveau,
            'niveaux' => Relance::niveaux(),
            'emetteur' => $organisation->only(['nom', 'sigle', 'nif', 'rccm', 'adresse', 'ville', 'pays', 'telephone', 'email']),
            'tiers' => $tiers->only(['id', 'code', 'nom', 'adresse', 'ville', 'telephone', 'email']),
            'pieces' => $pieces->map(fn (array $p) => [
                'ligne_id' => $p['ligne_id'],
                'date' => $p['date'],
                'numero' => $p['numero'],
                'reference' => $p['reference'],
                'libelle' => $p['libelle'],
                'montant' => $p['montant'] / 100,
                'reste' => $p['reste'] / 100,
                'age' => $p['age'],
            ])->values(),
            'total' => $total / 100,
            'lettre' => $total > 0 ? Relance::lettre($niveau, $organisation, $tiers, $total, $arrete) : null,
            'message' => $total > 0 ? Relance::message($niveau, $organisation, $tiers, $pieces, $total) : null,
        ]);
    }

    /**
     * @return array{0: string, 1: CarbonImmutable}
     */
    private function filtres(Request $request): array
    {
        $request->validate([
            'nature' => ['nullable', Rule::in([BalanceAgee::CLIENTS, BalanceAgee::FOURNISSEURS])],
            'arrete' => ['nullable', 'date'],
        ]);

        return [
            $request->string('nature', BalanceAgee::CLIENTS)->toString(),
            $request->filled('arrete') ? CarbonImmutable::parse($request->string('arrete')->toString()) : CarbonImmutable::today(),
        ];
    }

    private function organisation(Request $request): Organisation
    {
        return $request->user()->currentOrganisation;
    }
}
