<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Garantit qu'une organisation courante est sélectionnée avant d'accéder
 * aux écrans comptables. Sinon : sélection de la première organisation
 * de l'utilisateur, ou invitation à en créer une.
 */
class EnsureOrganisationSelected
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var User $user */
        $user = $request->user();

        $courante = $user->currentOrganisation;

        if ($courante && $user->belongsToOrganisation($courante)) {
            return $next($request);
        }

        $premiere = $user->organisations()->orderBy('nom')->first();

        if (! $premiere) {
            return to_route('organisations.create');
        }

        $user->switchOrganisation($premiere);

        return $next($request);
    }
}
