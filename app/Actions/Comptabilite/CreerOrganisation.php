<?php

namespace App\Actions\Comptabilite;

use App\Enums\RoleOrganisation;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreerOrganisation
{
    public function __construct(private ChargerPlanComptable $chargerPlan) {}

    /**
     * Crée l'organisation, charge son plan de comptes de référence,
     * en fait l'utilisateur administrateur et la sélectionne.
     *
     * @param  array<string, mixed>  $donnees
     */
    public function handle(User $user, array $donnees): Organisation
    {
        return DB::transaction(function () use ($user, $donnees) {
            $organisation = Organisation::create($donnees);
            $this->chargerPlan->handle($organisation);
            $organisation->users()->attach($user->id, ['role' => RoleOrganisation::Admin->value]);
            $user->switchOrganisation($organisation);

            return $organisation;
        });
    }
}
