<?php

namespace Tests\Feature\Comptabilite;

use App\Enums\Referentiel;
use App\Enums\RoleOrganisation;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OrganisationTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_utilisateur_cree_une_organisation_et_en_devient_admin(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('organisations.store'), [
            'nom' => 'Société Sahel Commerce',
            'sigle' => 'SSC',
            'nif' => '1234567',
            'referentiel' => 'syscohada',
            'systeme' => 'normal',
            'regime_fiscal' => 'reel_simplifie',
            'assujetti_tva' => '1',
        ])->assertRedirect(route('exercices.index'));

        $organisation = Organisation::firstWhere('nom', 'Société Sahel Commerce');

        $this->assertSame(Referentiel::Syscohada, $organisation->referentiel);
        $this->assertSame('NE', $organisation->pays);
        $this->assertSame('XOF', $organisation->devise);
        $this->assertTrue($organisation->assujetti_tva);
        $this->assertSame(RoleOrganisation::Admin, $user->roleIn($organisation));
        $this->assertSame($organisation->id, $user->fresh()->current_organisation_id);
    }

    public function test_le_referentiel_est_obligatoire_et_controle(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('organisations.store'), ['nom' => 'X', 'referentiel' => 'ifrs', 'systeme' => 'normal'])
            ->assertSessionHasErrors('referentiel');
    }

    public function test_seul_un_admin_modifie_l_organisation(): void
    {
        $admin = User::factory()->create();
        $lecteur = User::factory()->create();
        $organisation = Organisation::factory()->avecMembre($admin)->create();
        $organisation->users()->attach($lecteur->id, ['role' => RoleOrganisation::Lecteur->value]);

        $donnees = [
            'nom' => 'Nouveau nom',
            'referentiel' => 'syscohada',
            'systeme' => 'normal',
            'regime_fiscal' => 'synthetique',
        ];

        $this->actingAs($lecteur)->put(route('organisations.update', $organisation), $donnees)->assertForbidden();
        $this->actingAs($admin)->put(route('organisations.update', $organisation), $donnees)
            ->assertRedirect(route('organisations.index'));

        $this->assertSame('Nouveau nom', $organisation->fresh()->nom);
    }

    public function test_on_ne_bascule_que_vers_ses_organisations(): void
    {
        $user = User::factory()->create();
        $mienne = Organisation::factory()->avecMembre($user)->create();
        $autre = Organisation::factory()->create();

        $this->actingAs($user)->post(route('organisations.switch', $autre))->assertForbidden();

        $seconde = Organisation::factory()->create();
        $seconde->users()->attach($user->id, ['role' => RoleOrganisation::Comptable->value]);

        $this->actingAs($user)->post(route('organisations.switch', $seconde))->assertRedirect(route('dashboard'));
        $this->assertSame($seconde->id, $user->fresh()->current_organisation_id);
        $this->assertNotSame($mienne->id, $user->fresh()->current_organisation_id);
    }

    public function test_l_organisation_courante_est_partagee_avec_l_interface(): void
    {
        $user = User::factory()->create();
        Organisation::factory()->avecMembre($user)->create(['nom' => 'ONG Espoir']);

        $this->actingAs($user)->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('organisation.nom', 'ONG Espoir')
                ->has('organisations', 1));
    }
}
