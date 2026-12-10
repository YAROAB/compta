<?php

namespace App\Http\Controllers\Comptabilite;

use App\Enums\ActionAudit;
use App\Enums\TypeTiers;
use App\Http\Controllers\Concerns\TraceLesActions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Comptabilite\TiersRequest;
use App\Models\Compte;
use App\Models\Organisation;
use App\Models\Tiers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class TiersController extends Controller
{
    use TraceLesActions;

    public function index(Request $request): Response
    {
        $organisation = $this->organisation($request);
        $recherche = trim((string) $request->query('q', ''));
        $type = TypeTiers::tryFrom((string) $request->query('type'));

        $tiers = $organisation->tiers()
            ->with('compte:id,numero')
            ->when($type, fn ($q) => $q->where('type', $type))
            ->when($recherche !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('nom', 'ilike', '%'.$recherche.'%')
                ->orWhere('code', 'ilike', $recherche.'%')
                ->orWhere('nif', 'like', $recherche.'%')))
            ->orderBy('nom')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (Tiers $t) => [
                'id' => $t->id,
                'code' => $t->code,
                'nom' => $t->nom,
                'type' => $t->type->value,
                'type_label' => $t->type->label(),
                'compte' => $t->compte->numero,
                'telephone' => $t->telephone,
                'actif' => $t->actif,
            ]);

        return Inertia::render('tiers/Index', [
            'tiers' => $tiers,
            'types' => TypeTiers::options(),
            'filtres' => ['q' => $recherche, 'type' => $type?->value],
            'peutModifier' => $request->user()->can('parametrer', $organisation),
        ]);
    }

    public function create(Request $request): Response
    {
        $organisation = $this->organisation($request);
        Gate::authorize('parametrer', $organisation);

        $type = TypeTiers::tryFrom((string) $request->query('type')) ?? TypeTiers::Client;

        return Inertia::render('tiers/Create', [
            ...$this->options($organisation),
            'typeInitial' => $type->value,
        ]);
    }

    public function store(TiersRequest $request): RedirectResponse
    {
        $organisation = $this->organisation($request);
        Gate::authorize('parametrer', $organisation);

        $donnees = $request->validated();
        $type = TypeTiers::from($donnees['type']);
        $donnees['code'] ??= $this->prochainCode($organisation, $type);

        $tiers = $organisation->tiers()->create($donnees);
        $this->tracer($request, ActionAudit::Parametrage, "Tiers {$tiers->code} créé : {$tiers->nom}", $tiers);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$type->label()} {$tiers->nom} créé ({$tiers->code})."]);

        return to_route('tiers.index', ['type' => $type->value]);
    }

    public function edit(Request $request, Tiers $tiers): Response
    {
        $organisation = $this->autoriser($request, $tiers);

        return Inertia::render('tiers/Edit', [
            'tiers' => $tiers->only([
                'id', 'type', 'code', 'nom', 'compte_id', 'nif', 'rccm', 'telephone', 'email', 'adresse', 'ville', 'actif',
            ]),
            ...$this->options($organisation),
        ]);
    }

    public function update(TiersRequest $request, Tiers $tiers): RedirectResponse
    {
        $this->autoriser($request, $tiers);

        $donnees = $request->validated();
        $donnees['code'] ??= $tiers->code;
        $tiers->update($donnees);
        if ($tiers->wasChanged()) {
            $this->tracer($request, ActionAudit::Parametrage, "Tiers {$tiers->code} modifié : {$tiers->nom}", $tiers, $this->modifications($tiers));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$tiers->nom} mis à jour."]);

        return to_route('tiers.index', ['type' => $tiers->type->value]);
    }

    /**
     * Code suivant pour le type : CLI0001, CLI0002…
     */
    private function prochainCode(Organisation $organisation, TypeTiers $type): string
    {
        $prefixe = $type->prefixe();
        $dernier = $organisation->tiers()
            ->where('code', 'like', $prefixe.'%')
            ->pluck('code')
            ->map(fn (string $code) => (int) preg_replace('/\D/', '', substr($code, strlen($prefixe))))
            ->max() ?? 0;

        return $prefixe.str_pad((string) ($dernier + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * @return array<string, mixed>
     */
    private function options(Organisation $organisation): array
    {
        $comptes = $organisation->comptes()
            ->imputables()
            ->where('classe', 4)
            ->orderBy('numero')
            ->get(['id', 'numero', 'libelle']);

        $parNumero = $comptes->keyBy('numero');

        return [
            'types' => TypeTiers::options(),
            'comptes' => $comptes->map(fn (Compte $c) => ['value' => (string) $c->id, 'label' => "{$c->numero} {$c->libelle}"]),
            'comptesParDefaut' => collect(TypeTiers::cases())->mapWithKeys(fn (TypeTiers $t) => [
                $t->value => $parNumero->get($t->compteCollectif())?->id,
            ]),
        ];
    }

    private function organisation(Request $request): Organisation
    {
        return $request->user()->currentOrganisation;
    }

    private function autoriser(Request $request, Tiers $tiers): Organisation
    {
        $organisation = $this->organisation($request);
        abort_unless($tiers->organisation_id === $organisation->id, 404);
        Gate::authorize('parametrer', $organisation);

        return $organisation;
    }
}
