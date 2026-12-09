<?php

namespace Database\Factories;

use App\Enums\Referentiel;
use App\Enums\RegimeFiscal;
use App\Enums\RoleOrganisation;
use App\Enums\SystemeComptable;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Organisation>
 */
class OrganisationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nom' => fake()->company(),
            'sigle' => strtoupper(fake()->lexify('???')),
            'nif' => fake()->numerify('#######'),
            'ville' => 'Niamey',
            'pays' => 'NE',
            'referentiel' => Referentiel::Syscohada,
            'systeme' => SystemeComptable::Normal,
            'regime_fiscal' => RegimeFiscal::ReelNormal,
            'assujetti_tva' => true,
            'devise' => 'XOF',
        ];
    }

    public function sycebnl(): static
    {
        return $this->state(fn () => [
            'referentiel' => Referentiel::Sycebnl,
            'regime_fiscal' => RegimeFiscal::NonAssujetti,
            'assujetti_tva' => false,
        ]);
    }

    /**
     * Rattache un membre et en fait son organisation courante.
     */
    public function avecMembre(User $user, RoleOrganisation $role = RoleOrganisation::Admin): static
    {
        return $this->afterCreating(function (Organisation $organisation) use ($user, $role) {
            $organisation->users()->attach($user->id, ['role' => $role->value]);
            $user->switchOrganisation($organisation);
        });
    }
}
