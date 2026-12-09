<?php

namespace App\Actions\Comptabilite;

use App\Enums\RoleOrganisation;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreerOrganisation
{
    /**
     * Crée l'organisation, en fait l'utilisateur administrateur
     * et la sélectionne comme organisation courante.
     *
     * @param  array<string, mixed>  $donnees
     */
    public function handle(User $user, array $donnees): Organisation
    {
        return DB::transaction(function () use ($user, $donnees) {
            $organisation = Organisation::create($donnees);
            $organisation->users()->attach($user->id, ['role' => RoleOrganisation::Admin->value]);
            $user->switchOrganisation($organisation);

            return $organisation;
        });
    }
}
