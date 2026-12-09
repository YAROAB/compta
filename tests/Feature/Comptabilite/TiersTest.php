<?php

namespace Tests\Feature\Comptabilite;

use App\Actions\Comptabilite\ChargerPlanComptable;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TiersTest extends TestCase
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
    }

    private function compte(string $numero): int
    {
        return $this->organisation->comptes()->where('numero', $numero)->value('id');
    }

    public function test_creer_un_client_genere_son_code(): void
    {
        $donnees = ['type' => 'client', 'nom' => 'Boutique Kaocen', 'compte_id' => $this->compte('4111')];

        $this->actingAs($this->user)->post(route('tiers.store'), $donnees)->assertSessionHasNoErrors();
        $this->actingAs($this->user)->post(route('tiers.store'), [...$donnees, 'nom' => 'Pharmacie du Plateau']);

        $this->assertSame(['CLI0001', 'CLI0002'], $this->organisation->tiers()->orderBy('code')->pluck('code')->all());
    }

    public function test_le_formulaire_propose_le_compte_collectif_par_defaut(): void
    {
        $this->actingAs($this->user)->get(route('tiers.create', ['type' => 'fournisseur']))
            ->assertInertia(fn ($page) => $page
                ->where('typeInitial', 'fournisseur')
                ->where('comptesParDefaut.fournisseur', $this->compte('4011'))
                ->where('comptesParDefaut.client', $this->compte('4111')));
    }

    public function test_le_compte_collectif_doit_etre_un_compte_de_tiers_imputable(): void
    {
        $this->actingAs($this->user)->post(route('tiers.store'), [
            'type' => 'client', 'nom' => 'X', 'compte_id' => $this->compte('5711'),
        ])->assertSessionHasErrors('compte_id');

        $this->actingAs($this->user)->post(route('tiers.store'), [
            'type' => 'client', 'nom' => 'X', 'compte_id' => $this->compte('411'),
        ])->assertSessionHasErrors('compte_id');
    }

    public function test_le_code_saisi_est_unique_et_mis_en_majuscules(): void
    {
        $donnees = ['type' => 'fournisseur', 'nom' => 'SONIDEP', 'code' => 'sonidep', 'compte_id' => $this->compte('4011')];

        $this->actingAs($this->user)->post(route('tiers.store'), $donnees)->assertSessionHasNoErrors();
        $this->assertSame('SONIDEP', $this->organisation->tiers()->value('code'));

        $this->actingAs($this->user)->post(route('tiers.store'), $donnees)->assertSessionHasErrors('code');
    }

    public function test_un_compte_collectif_utilise_ne_peut_pas_etre_subdivise(): void
    {
        $this->actingAs($this->user)->post(route('tiers.store'), [
            'type' => 'client', 'nom' => 'Client', 'compte_id' => $this->compte('4111'),
        ]);

        $this->actingAs($this->user)->post(route('comptes.store'), ['numero' => '41111', 'libelle' => 'Clients Niamey'])
            ->assertSessionHasErrors('numero');
    }

    public function test_modifier_un_tiers(): void
    {
        $tiers = $this->organisation->tiers()->create([
            'type' => 'client', 'code' => 'CLI0001', 'nom' => 'Ancien nom', 'compte_id' => $this->compte('4111'),
        ]);

        $this->actingAs($this->user)->put(route('tiers.update', $tiers), [
            'type' => 'client', 'nom' => 'Nouveau nom', 'compte_id' => $this->compte('4111'), 'telephone' => '+227 90 00 00 00',
        ])->assertRedirect(route('tiers.index', ['type' => 'client']));

        $tiers->refresh();
        $this->assertSame('Nouveau nom', $tiers->nom);
        $this->assertSame('CLI0001', $tiers->code);
    }
}
