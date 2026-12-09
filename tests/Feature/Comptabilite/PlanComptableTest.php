<?php

namespace Tests\Feature\Comptabilite;

use App\Actions\Comptabilite\ChargerPlanComptable;
use App\Enums\RoleOrganisation;
use App\Enums\TypeCompte;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PlanComptableTest extends TestCase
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

    public function test_le_plan_syscohada_est_charge_avec_sa_hierarchie(): void
    {
        $comptes = $this->organisation->comptes()->get()->keyBy('numero');

        $this->assertGreaterThan(1400, $comptes->count());
        $this->assertSame(range(1, 9), $comptes->filter(fn ($c) => strlen($c->numero) === 1)->keys()->map(fn ($n) => (int) $n)->sort()->values()->all());

        $fournisseurs = $comptes['4011'];
        $this->assertSame($comptes['401']->id, $fournisseurs->parent_id);
        $this->assertSame(TypeCompte::Tiers, $fournisseurs->type);
        $this->assertTrue($fournisseurs->lettrable);
        $this->assertFalse($fournisseurs->regroupement);
        $this->assertTrue($comptes['401']->regroupement);

        foreach (['4431', '4452', '4441', '5211', '5711', '6011', '7011', '131', '139'] as $numero) {
            $this->assertArrayHasKey($numero, $comptes, "Compte {$numero} absent");
        }
    }

    public function test_tout_compte_sauf_les_classes_a_un_parent_dont_il_prolonge_le_numero(): void
    {
        $comptes = $this->organisation->comptes()->with('parent')->get();

        foreach ($comptes as $compte) {
            if (strlen($compte->numero) === 1) {
                $this->assertNull($compte->parent_id);

                continue;
            }
            $this->assertNotNull($compte->parent, "Compte {$compte->numero} sans parent");
            $this->assertStringStartsWith($compte->parent->numero, $compte->numero);
        }
    }

    public function test_le_chargement_ne_se_fait_qu_une_fois(): void
    {
        $this->assertSame(0, app(ChargerPlanComptable::class)->handle($this->organisation));
    }

    public function test_une_nouvelle_organisation_syscohada_recoit_son_plan(): void
    {
        $this->actingAs($this->user)->post(route('organisations.store'), [
            'nom' => 'Nouvelle SA',
            'referentiel' => 'syscohada',
            'systeme' => 'normal',
        ]);

        $this->assertGreaterThan(1400, Organisation::firstWhere('nom', 'Nouvelle SA')->comptes()->count());
    }

    public function test_la_liste_filtre_par_classe_et_par_recherche(): void
    {
        $this->actingAs($this->user)->get(route('comptes.index', ['classe' => 5]))
            ->assertInertia(fn (Assert $page) => $page
                ->component('comptes/Index')
                ->where('comptes.0.numero', '5')
                ->has('classes', 9));

        $this->actingAs($this->user)->get(route('comptes.index', ['q' => 'caisse']))
            ->assertInertia(fn (Assert $page) => $page->where('filtres.classe', null)
                ->where('comptes', fn ($comptes) => collect($comptes)->every(fn ($c) => str_contains(mb_strtolower($c['libelle']), 'caisse'))));
    }

    public function test_creer_un_sous_compte_transforme_le_parent_en_regroupement(): void
    {
        $this->actingAs($this->user)->post(route('comptes.store'), [
            'numero' => '521101',
            'libelle' => 'BOA Niger, compte courant',
        ])->assertSessionHasNoErrors();

        $sousCompte = $this->organisation->comptes()->where('numero', '521101')->firstOrFail();
        $this->assertSame('5211', $sousCompte->parent->numero);
        $this->assertTrue($sousCompte->personnalise);
        $this->assertTrue($sousCompte->parent->regroupement);
        $this->assertSame(TypeCompte::Tresorerie, $sousCompte->type);
    }

    public function test_un_numero_existant_ou_mal_forme_est_refuse(): void
    {
        $this->actingAs($this->user)->post(route('comptes.store'), ['numero' => '4011', 'libelle' => 'Doublon'])
            ->assertSessionHasErrors('numero');
        $this->actingAs($this->user)->post(route('comptes.store'), ['numero' => '0123', 'libelle' => 'Classe 0'])
            ->assertSessionHasErrors('numero');
        $this->actingAs($this->user)->post(route('comptes.store'), ['numero' => 'abc', 'libelle' => 'Lettres'])
            ->assertSessionHasErrors('numero');
    }

    public function test_supprimer_le_dernier_sous_compte_rouvre_le_parent_a_la_saisie(): void
    {
        $this->actingAs($this->user)->post(route('comptes.store'), ['numero' => '571101', 'libelle' => 'Caisse Niamey']);
        $sousCompte = $this->organisation->comptes()->where('numero', '571101')->firstOrFail();

        $this->actingAs($this->user)->delete(route('comptes.destroy', $sousCompte));

        $this->assertModelMissing($sousCompte);
        $this->assertFalse($this->organisation->comptes()->where('numero', '5711')->first()->regroupement);
    }

    public function test_un_compte_du_plan_de_reference_ne_peut_pas_etre_supprime(): void
    {
        $compte = $this->organisation->comptes()->where('numero', '4011')->firstOrFail();

        $this->actingAs($this->user)->delete(route('comptes.destroy', $compte));

        $this->assertModelExists($compte);
    }

    public function test_un_lecteur_ne_modifie_pas_le_plan(): void
    {
        $lecteur = User::factory()->create();
        $this->organisation->users()->attach($lecteur->id, ['role' => RoleOrganisation::Lecteur->value]);
        $lecteur->switchOrganisation($this->organisation);
        $compte = $this->organisation->comptes()->where('numero', '4011')->firstOrFail();

        $this->actingAs($lecteur)->get(route('comptes.index'))->assertOk();
        $this->actingAs($lecteur)->put(route('comptes.update', $compte), ['libelle' => 'X'])->assertForbidden();
        $this->actingAs($lecteur)->post(route('comptes.store'), ['numero' => '401101', 'libelle' => 'X'])->assertForbidden();
    }

    public function test_on_ne_modifie_pas_le_compte_d_une_autre_organisation(): void
    {
        $autre = Organisation::factory()->create();
        app(ChargerPlanComptable::class)->handle($autre);
        $compte = $autre->comptes()->where('numero', '4011')->firstOrFail();

        $this->actingAs($this->user)->put(route('comptes.update', $compte), ['libelle' => 'Piraté'])->assertNotFound();
    }

    public function test_seuls_les_comptes_de_detail_sont_lettrables_dans_les_deux_plans(): void
    {
        $sycebnl = Organisation::factory()->sycebnl()->create();
        app(ChargerPlanComptable::class)->handle($sycebnl);

        foreach ([$this->organisation, $sycebnl] as $organisation) {
            $this->assertSame(0, $organisation->comptes()->where('lettrable', true)->where('regroupement', true)->count());

            foreach (['4011', '4211', '4711', '4712'] as $numero) {
                $this->assertTrue($organisation->comptes()->where('numero', $numero)->value('lettrable'), "{$numero} lettrable");
            }

            foreach (['4452', '5211', '6011', '476'] as $numero) {
                $this->assertFalse($organisation->comptes()->where('numero', $numero)->value('lettrable'), "{$numero} non lettrable");
            }
        }
    }

    public function test_un_sous_compte_herite_du_lettrage_et_le_parent_le_perd(): void
    {
        $this->actingAs($this->user)->post(route('comptes.store'), ['numero' => '401101', 'libelle' => 'Fournisseur SONIDEP'])
            ->assertSessionHasNoErrors();

        $sousCompte = $this->organisation->comptes()->where('numero', '401101')->firstOrFail();
        $this->assertTrue($sousCompte->lettrable);
        $this->assertFalse($sousCompte->parent->lettrable);

        $this->actingAs($this->user)->delete(route('comptes.destroy', $sousCompte));
        $this->assertTrue($this->organisation->comptes()->where('numero', '4011')->value('lettrable'));
    }
}
