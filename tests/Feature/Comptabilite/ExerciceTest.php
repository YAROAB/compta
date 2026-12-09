<?php

namespace Tests\Feature\Comptabilite;

use App\Enums\RoleOrganisation;
use App\Models\Exercice;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExerciceTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Organisation $organisation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->organisation = Organisation::factory()->avecMembre($this->user)->create();
    }

    public function test_creer_un_exercice_genere_douze_periodes(): void
    {
        $this->actingAs($this->user)->post(route('exercices.store'), [
            'libelle' => '2026',
            'date_debut' => '2026-01-01',
            'date_fin' => '2026-12-31',
        ])->assertRedirect();

        $exercice = $this->organisation->exercices()->firstOrFail();
        $periodes = $exercice->periodes;

        $this->assertCount(12, $periodes);
        $this->assertSame('2026-02-01', $periodes[1]->date_debut->toDateString());
        $this->assertSame('2026-02-28', $periodes[1]->date_fin->toDateString());
        $this->assertSame('2026-12-31', $periodes->last()->date_fin->toDateString());
    }

    public function test_un_premier_exercice_de_dix_huit_mois_est_accepte(): void
    {
        $this->actingAs($this->user)->post(route('exercices.store'), [
            'libelle' => '2025-2026',
            'date_debut' => '2025-07-01',
            'date_fin' => '2026-12-31',
        ])->assertSessionHasNoErrors();

        $this->assertSame(18, $this->organisation->exercices()->firstOrFail()->periodes()->count());
    }

    public function test_un_exercice_de_plus_de_dix_huit_mois_est_refuse(): void
    {
        $this->actingAs($this->user)->post(route('exercices.store'), [
            'libelle' => 'Trop long',
            'date_debut' => '2025-01-01',
            'date_fin' => '2026-12-31',
        ])->assertSessionHasErrors('date_fin');
    }

    public function test_deux_exercices_ne_peuvent_pas_se_chevaucher(): void
    {
        Exercice::factory()->for($this->organisation)->create();

        $this->actingAs($this->user)->post(route('exercices.store'), [
            'libelle' => 'Chevauchement',
            'date_debut' => '2026-06-01',
            'date_fin' => '2027-05-31',
        ])->assertSessionHasErrors('date_debut');
    }

    public function test_un_lecteur_ne_peut_pas_creer_d_exercice(): void
    {
        $lecteur = User::factory()->create();
        $this->organisation->users()->attach($lecteur->id, ['role' => RoleOrganisation::Lecteur->value]);
        $lecteur->switchOrganisation($this->organisation);

        $this->actingAs($lecteur)->post(route('exercices.store'), [
            'libelle' => '2027',
            'date_debut' => '2027-01-01',
            'date_fin' => '2027-12-31',
        ])->assertForbidden();
    }

    public function test_on_ne_voit_pas_l_exercice_d_une_autre_organisation(): void
    {
        $autre = Exercice::factory()->create();

        $this->actingAs($this->user)->get(route('exercices.show', $autre))->assertNotFound();
    }
}
