<?php

namespace App\Policies;

use App\Enums\RoleOrganisation;
use App\Models\Organisation;
use App\Models\User;

class OrganisationPolicy
{
    public function view(User $user, Organisation $organisation): bool
    {
        return $user->belongsToOrganisation($organisation);
    }

    public function update(User $user, Organisation $organisation): bool
    {
        return $user->roleIn($organisation) === RoleOrganisation::Admin;
    }

    /**
     * Créer ou paramétrer les exercices.
     */
    public function gererExercices(User $user, Organisation $organisation): bool
    {
        return $this->parametrer($user, $organisation);
    }

    /**
     * Paramétrer la comptabilité : plan de comptes, tiers, exercices.
     */
    public function parametrer(User $user, Organisation $organisation): bool
    {
        return in_array($user->roleIn($organisation), [RoleOrganisation::Admin, RoleOrganisation::Comptable], true);
    }

    /**
     * Saisir, valider et contre-passer les écritures.
     */
    public function saisir(User $user, Organisation $organisation): bool
    {
        return in_array($user->roleIn($organisation), [RoleOrganisation::Admin, RoleOrganisation::Comptable], true);
    }

    /**
     * Déposer des pièces justificatives (espace client ou saisie).
     */
    public function deposer(User $user, Organisation $organisation): bool
    {
        return in_array($user->roleIn($organisation), [RoleOrganisation::Admin, RoleOrganisation::Comptable, RoleOrganisation::Client], true);
    }
}
