<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
            ],
            'organisation' => fn () => $this->organisationCourante($request),
            'organisations' => fn () => $request->user()?->organisations()
                ->orderBy('nom')
                ->get(['organisations.id', 'nom', 'sigle'])
                ->map(fn ($o) => ['id' => $o->id, 'nom' => $o->nom, 'sigle' => $o->sigle])
                ?? [],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function organisationCourante(Request $request): ?array
    {
        $organisation = $request->user()?->currentOrganisation;

        if (! $organisation) {
            return null;
        }

        return [
            'id' => $organisation->id,
            'nom' => $organisation->nom,
            'sigle' => $organisation->sigle,
            'referentiel' => $organisation->referentiel->value,
            'referentiel_label' => $organisation->referentiel->label(),
            'devise' => $organisation->devise,
            'role' => $request->user()->roleIn($organisation)?->value,
        ];
    }
}
