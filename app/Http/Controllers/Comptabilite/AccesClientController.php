<?php

namespace App\Http\Controllers\Comptabilite;

use App\Enums\RoleOrganisation;
use App\Http\Controllers\Controller;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Accès des clients du cabinet à l'espace de dépôt : l'administrateur ouvre
 * un accès (compte créé avec un mot de passe provisoire, ou compte existant)
 * et peut le retirer.
 */
class AccesClientController extends Controller
{
    public function index(Request $request): Response
    {
        $organisation = $this->organisation($request);
        Gate::authorize('update', $organisation);

        return Inertia::render('acces-clients/Index', [
            'clients' => $organisation->users()->wherePivot('role', RoleOrganisation::Client->value)
                ->orderBy('name')->get(['users.id', 'name', 'email'])
                ->map(fn (User $u) => ['id' => $u->id, 'nom' => $u->name, 'email' => $u->email]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $organisation = $this->organisation($request);
        Gate::authorize('update', $organisation);

        $donnees = $request->validate([
            'nom' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255'],
        ], [
            'nom.required' => 'Indiquez le nom du client.',
            'email.required' => "Indiquez l'adresse e-mail du client.",
        ]);

        $user = User::where('email', $donnees['email'])->first();

        if ($user && $user->belongsToOrganisation($organisation)) {
            throw ValidationException::withMessages(['email' => 'Cette personne a déjà accès à cette organisation.']);
        }

        if (! $user) {
            $request->validate(['password' => ['required', 'string', Password::default()]], [
                'password.required' => 'Choisissez un mot de passe provisoire à transmettre au client.',
            ]);

            $user = User::create([
                'name' => $donnees['nom'],
                'email' => $donnees['email'],
                'password' => $request->input('password'),
            ]);
        }

        $organisation->users()->attach($user->id, ['role' => RoleOrganisation::Client->value]);

        if ($user->current_organisation_id === null) {
            $user->forceFill(['current_organisation_id' => $organisation->id])->save();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Accès ouvert pour {$user->name}."]);

        return to_route('acces-clients.index');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $organisation = $this->organisation($request);
        Gate::authorize('update', $organisation);
        abort_unless($user->roleIn($organisation) === RoleOrganisation::Client, 404);

        $organisation->users()->detach($user->id);

        if ($user->current_organisation_id === $organisation->id) {
            $user->forceFill(['current_organisation_id' => null])->save();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Accès retiré pour {$user->name}."]);

        return to_route('acces-clients.index');
    }

    private function organisation(Request $request): Organisation
    {
        return $request->user()->currentOrganisation;
    }
}
