<?php

namespace Tests\Feature\Comptabilite;

use App\Actions\Comptabilite\ChargerPlanComptable;
use App\Actions\Comptabilite\CreerJournauxParDefaut;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JournalTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Organisation $organisation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->organisation = Organisation::factory()->avecMembre($this->user)->create();
        app(ChargerPlanComptable::class)->handle($this->organisation);
        app(CreerJournauxParDefaut::class)->handle($this->organisation);
    }

    public function test_creer_un_journal_de_banque(): void
    {
        $compte = $this->organisation->comptes()->where('numero', '5211')->value('id');

        $this->actingAs($this->user)->post(route('journaux.store'), [
            'code' => 'bq2', 'libelle' => 'Banque Sahel', 'type' => 'tresorerie', 'compte_id' => $compte,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('journaux', ['organisation_id' => $this->organisation->id, 'code' => 'BQ2', 'compte_id' => $compte]);
    }

    public function test_un_journal_de_tresorerie_exige_un_compte_de_classe_5(): void
    {
        $this->actingAs($this->user)->post(route('journaux.store'), [
            'code' => 'BQ2', 'libelle' => 'Banque', 'type' => 'tresorerie',
        ])->assertSessionHasErrors('compte_id');

        $this->actingAs($this->user)->post(route('journaux.store'), [
            'code' => 'BQ2', 'libelle' => 'Banque', 'type' => 'tresorerie',
            'compte_id' => $this->organisation->comptes()->where('numero', '4111')->value('id'),
        ])->assertSessionHasErrors('compte_id');
    }

    public function test_le_code_est_unique(): void
    {
        $this->actingAs($this->user)->post(route('journaux.store'), [
            'code' => 'VE', 'libelle' => 'Ventes bis', 'type' => 'ventes',
        ])->assertSessionHasErrors('code');
    }

    public function test_la_liste_des_journaux(): void
    {
        $this->actingAs($this->user)->get(route('journaux.index'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('journaux/Index')->has('journaux', 6)->where('peutModifier', true));
    }

    public function test_supprimer_un_journal_vide(): void
    {
        $journal = $this->organisation->journaux()->where('code', 'AN')->firstOrFail();

        $this->actingAs($this->user)->delete(route('journaux.destroy', $journal))->assertRedirect(route('journaux.index'));
        $this->assertDatabaseMissing('journaux', ['id' => $journal->id]);
    }
}
