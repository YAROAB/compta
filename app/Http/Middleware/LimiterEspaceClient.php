<?php

namespace App\Http\Middleware;

use App\Enums\RoleOrganisation;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Un client du cabinet ne voit que son espace de dépôt des pièces : tout
 * autre écran de l'organisation le renvoie vers cet espace.
 */
class LimiterEspaceClient
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var User $user */
        $user = $request->user();
        $organisation = $user->currentOrganisation;

        if ($organisation && $user->roleIn($organisation) === RoleOrganisation::Client && ! $request->routeIs('depot.*')) {
            return to_route('depot.index');
        }

        return $next($request);
    }
}
