<?php

namespace App\Http\Controllers\Comptabilite;

use App\Actions\Comptabilite\CreerOrganisation;
use App\Actions\Comptabilite\Tracer;
use App\Enums\ActionAudit;
use App\Enums\Referentiel;
use App\Enums\RegimeFiscal;
use App\Enums\RoleOrganisation;
use App\Enums\SystemeComptable;
use App\Http\Controllers\Concerns\TraceLesActions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Comptabilite\OrganisationRequest;
use App\Models\Organisation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class OrganisationController extends Controller
{
    use TraceLesActions;

    public function index(Request $request): Response
    {
        $organisations = $request->user()->organisations()->orderBy('nom')->get()
            ->map(fn (Organisation $o) => [
                'id' => $o->id,
                'nom' => $o->nom,
                'sigle' => $o->sigle,
                'referentiel' => $o->referentiel->label(),
                'role' => RoleOrganisation::from($o->pivot->role)->label(),
                'peut_modifier' => $o->pivot->role === RoleOrganisation::Admin->value,
            ]);

        return Inertia::render('organisations/Index', [
            'organisations' => $organisations,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('organisations/Create', $this->options());
    }

    public function store(OrganisationRequest $request, CreerOrganisation $creer): RedirectResponse
    {
        $organisation = $creer->handle($request->user(), $request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Organisation « {$organisation->nom} » créée."]);

        return to_route('exercices.index');
    }

    public function edit(Organisation $organisation): Response
    {
        Gate::authorize('update', $organisation);

        return Inertia::render('organisations/Edit', [
            'organisation' => $organisation,
            ...$this->options(),
        ]);
    }

    public function update(OrganisationRequest $request, Organisation $organisation): RedirectResponse
    {
        Gate::authorize('update', $organisation);

        $organisation->update($request->validated());
        if ($organisation->wasChanged()) {
            app(Tracer::class)->handle($organisation, $request->user(), ActionAudit::OrganisationModifiee, 'Paramètres de l\'organisation modifiés', $organisation, $this->modifications($organisation));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Organisation mise à jour.']);

        return to_route('organisations.index');
    }

    public function switch(Request $request, Organisation $organisation): RedirectResponse
    {
        Gate::authorize('view', $organisation);

        $request->user()->switchOrganisation($organisation);

        return to_route('dashboard');
    }

    /**
     * @return array<string, mixed>
     */
    private function options(): array
    {
        return [
            'referentiels' => Referentiel::options(),
            'systemes' => SystemeComptable::options(),
            'regimesFiscaux' => RegimeFiscal::options(),
        ];
    }
}
