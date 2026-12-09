<?php

namespace Tests\Feature\Comptabilite;

use App\Actions\Comptabilite\ChargerPlanComptable;
use App\Actions\Comptabilite\CreerExercice;
use App\Actions\Comptabilite\CreerJournauxParDefaut;
use App\Enums\RoleOrganisation;
use App\Enums\StatutPeriode;
use App\Models\Ecriture;
use App\Models\Exercice;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EcritureTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Organisation $organisation;

    private Exercice $exercice;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->organisation = Organisation::factory()->avecMembre($this->user)->create();
        app(ChargerPlanComptable::class)->handle($this->organisation);
        app(CreerJournauxParDefaut::class)->handle($this->organisation);
        $this->exercice = app(CreerExercice::class)->handle(
            $this->organisation, '2026', Carbon::parse('2026-01-01'), Carbon::parse('2026-12-31'),
        );
    }

    private function compte(string $numero): int
    {
        return $this->organisation->comptes()->where('numero', $numero)->value('id');
    }

    private function journal(string $code): int
    {
        return $this->organisation->journaux()->where('code', $code)->value('id');
    }

    /**
     * Vente de marchandises 100 000 HT + TVA 19 % au comptant en caisse.
     *
     * @return array<string, mixed>
     */
    private function vente(array $surcharge = []): array
    {
        return [
            'journal_id' => $this->journal('VE'),
            'date' => '2026-03-15',
            'reference' => 'FA-001',
            'libelle' => 'Vente comptant',
            'lignes' => [
                ['compte_id' => $this->compte('5711'), 'debit' => '119 000', 'credit' => ''],
                ['compte_id' => $this->compte('7011'), 'debit' => '', 'credit' => '100000'],
                ['compte_id' => $this->compte('4431'), 'debit' => '', 'credit' => '19000'],
                ['compte_id' => '', 'debit' => '', 'credit' => ''],
            ],
            ...$surcharge,
        ];
    }

    private function saisir(array $donnees = []): Ecriture
    {
        $this->actingAs($this->user)->post(route('ecritures.store'), $this->vente($donnees))->assertSessionHasNoErrors();

        return $this->organisation->ecritures()->latest('id')->firstOrFail();
    }

    public function test_une_nouvelle_organisation_recoit_ses_journaux(): void
    {
        $this->assertSame(['AC', 'AN', 'BQ', 'CA', 'OD', 'VE'], $this->organisation->journaux()->orderBy('code')->pluck('code')->all());
        $this->assertSame($this->compte('5711'), $this->organisation->journaux()->where('code', 'CA')->value('compte_id'));
    }

    public function test_saisir_une_ecriture_equilibree_au_brouillard(): void
    {
        $ecriture = $this->saisir();

        $this->assertSame('brouillard', $ecriture->statut->value);
        $this->assertNull($ecriture->numero);
        $this->assertSame('119000.00', $ecriture->montant);
        $this->assertSame(3, $ecriture->lignes()->count(), 'la ligne vide est ignorée');
        $this->assertSame(3, $ecriture->periode->numero);
        $this->assertSame($this->exercice->id, $ecriture->exercice_id);
    }

    public function test_une_ecriture_desequilibree_est_refusee(): void
    {
        $donnees = $this->vente();
        $donnees['lignes'][2]['credit'] = '18000';

        $this->actingAs($this->user)->post(route('ecritures.store'), $donnees)
            ->assertSessionHasErrors(['lignes' => "L'écriture n'est pas équilibrée : écart de 1 000,00."]);
        $this->assertSame(0, $this->organisation->ecritures()->count());
    }

    public function test_les_centimes_sont_calcules_exactement(): void
    {
        $donnees = $this->vente(['lignes' => [
            ['compte_id' => $this->compte('5711'), 'debit' => '0,30'],
            ['compte_id' => $this->compte('7011'), 'credit' => '0.1'],
            ['compte_id' => $this->compte('7011'), 'credit' => '0,2'],
        ]]);

        $this->actingAs($this->user)->post(route('ecritures.store'), $donnees)->assertSessionHasNoErrors();
    }

    public function test_une_ligne_a_un_seul_montant(): void
    {
        $donnees = $this->vente();
        $donnees['lignes'][0]['credit'] = '5';

        $this->actingAs($this->user)->post(route('ecritures.store'), $donnees)->assertSessionHasErrors('lignes.0.debit');

        $donnees = $this->vente();
        $donnees['lignes'][1]['credit'] = '12,345';
        $this->actingAs($this->user)->post(route('ecritures.store'), $donnees)->assertSessionHasErrors('lignes.1.debit');
    }

    public function test_un_compte_de_regroupement_est_refuse(): void
    {
        $donnees = $this->vente();
        $donnees['lignes'][0]['compte_id'] = $this->compte('571');

        $this->actingAs($this->user)->post(route('ecritures.store'), $donnees)->assertSessionHasErrors('lignes.0.compte_id');
    }

    public function test_le_tiers_doit_correspondre_au_compte_collectif(): void
    {
        $client = $this->organisation->tiers()->create([
            'type' => 'client', 'code' => 'CLI0001', 'nom' => 'Boutique Kaocen', 'compte_id' => $this->compte('4111'),
        ]);

        $donnees = $this->vente();
        $donnees['lignes'][0]['tiers_id'] = $client->id;
        $this->actingAs($this->user)->post(route('ecritures.store'), $donnees)->assertSessionHasErrors('lignes.0.tiers_id');

        $donnees['lignes'][0]['compte_id'] = $this->compte('4111');
        $this->actingAs($this->user)->post(route('ecritures.store'), $donnees)->assertSessionHasNoErrors();
    }

    public function test_hors_exercice_ou_mois_verrouille_la_saisie_est_refusee(): void
    {
        $this->actingAs($this->user)->post(route('ecritures.store'), $this->vente(['date' => '2027-01-05']))
            ->assertSessionHasErrors(['date' => "Aucun exercice ne couvre cette date. Créez d'abord l'exercice."]);

        $this->exercice->periodes()->where('numero', 3)->update(['statut' => StatutPeriode::Verrouillee]);

        $this->actingAs($this->user)->post(route('ecritures.store'), $this->vente())
            ->assertSessionHasErrors('date');
    }

    public function test_valider_numerote_sans_trou_par_journal(): void
    {
        $a = $this->saisir();
        $b = $this->saisir();
        $achat = $this->saisir(['journal_id' => $this->journal('AC')]);

        foreach ([$b, $a, $achat] as $e) {
            $this->actingAs($this->user)->post(route('ecritures.valider', $e))->assertSessionHasNoErrors();
        }

        $this->assertSame('VE-00001', $b->fresh()->numeroComplet());
        $this->assertSame('VE-00002', $a->fresh()->numeroComplet());
        $this->assertSame('AC-00001', $achat->fresh()->numeroComplet());
        $this->assertSame($this->user->id, $a->fresh()->validee_par);
    }

    public function test_une_ecriture_validee_ne_se_modifie_ni_ne_se_supprime(): void
    {
        $ecriture = $this->saisir();
        $this->actingAs($this->user)->post(route('ecritures.valider', $ecriture));

        $this->actingAs($this->user)->put(route('ecritures.update', $ecriture), $this->vente())->assertForbidden();
        $this->actingAs($this->user)->delete(route('ecritures.destroy', $ecriture))->assertForbidden();
        $this->assertDatabaseHas('ecritures', ['id' => $ecriture->id]);
    }

    public function test_la_base_refuse_toute_alteration_d_une_ecriture_validee(): void
    {
        $ecriture = $this->saisir();
        $this->actingAs($this->user)->post(route('ecritures.valider', $ecriture));

        foreach ([
            fn () => DB::table('lignes_ecriture')->where('ecriture_id', $ecriture->id)->update(['libelle' => 'Falsifiée']),
            fn () => DB::table('ecritures')->where('id', $ecriture->id)->update(['date' => '2026-03-16']),
            fn () => DB::table('ecritures')->where('id', $ecriture->id)->delete(),
        ] as $alteration) {
            try {
                DB::transaction($alteration);
                $this->fail('Altération acceptée');
            } catch (QueryException $e) {
                $this->assertStringContainsString('interdite', $e->getMessage());
            }
        }
    }

    public function test_modifier_et_supprimer_un_brouillard(): void
    {
        $ecriture = $this->saisir();

        $this->actingAs($this->user)->put(route('ecritures.update', $ecriture), $this->vente(['libelle' => 'Vente corrigée', 'date' => '2026-04-02']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('ecritures.show', $ecriture));
        $this->assertSame('Vente corrigée', $ecriture->fresh()->libelle);
        $this->assertSame(4, $ecriture->fresh()->periode->numero);

        $this->actingAs($this->user)->delete(route('ecritures.destroy', $ecriture))->assertRedirect(route('ecritures.index'));
        $this->assertDatabaseMissing('ecritures', ['id' => $ecriture->id]);
        $this->assertDatabaseMissing('lignes_ecriture', ['ecriture_id' => $ecriture->id]);
    }

    public function test_contre_passer_inverse_debits_et_credits(): void
    {
        $ecriture = $this->saisir();
        $this->actingAs($this->user)->post(route('ecritures.valider', $ecriture));

        $this->actingAs($this->user)->post(route('ecritures.contrepasser', $ecriture), ['date' => '2026-03-31'])->assertSessionHasNoErrors();

        $inverse = $ecriture->fresh()->contrepassation;
        $this->assertSame('brouillard', $inverse->statut->value);
        $this->assertSame('VE-00001', $inverse->reference);
        $this->assertSame(['119000.00', '0.00'], [$inverse->lignes[0]->credit, $inverse->lignes[0]->debit]);
        $this->assertSame('100000.00', $inverse->lignes[1]->debit);

        $this->actingAs($this->user)->post(route('ecritures.contrepasser', $ecriture), ['date' => '2026-03-31'])
            ->assertSessionHasErrors('ecriture');
    }

    public function test_un_brouillard_ne_se_contre_passe_pas(): void
    {
        $ecriture = $this->saisir();

        $this->actingAs($this->user)->post(route('ecritures.contrepasser', $ecriture), ['date' => '2026-03-31'])
            ->assertSessionHasErrors('ecriture');
    }

    public function test_verrouiller_un_mois_exige_un_brouillard_vide(): void
    {
        $ecriture = $this->saisir();
        $mars = $ecriture->periode;

        $this->actingAs($this->user)->post(route('periodes.basculer', $mars))->assertSessionHasErrors('periode');

        $this->actingAs($this->user)->post(route('ecritures.valider', $ecriture));
        $this->actingAs($this->user)->post(route('periodes.basculer', $mars))->assertSessionHasNoErrors();
        $this->assertSame(StatutPeriode::Verrouillee, $mars->fresh()->statut);

        $this->actingAs($this->user)->post(route('periodes.basculer', $mars));
        $this->assertSame(StatutPeriode::Ouverte, $mars->fresh()->statut);
    }

    public function test_un_lecteur_consulte_mais_ne_saisit_pas(): void
    {
        $ecriture = $this->saisir();
        $lecteur = User::factory()->create();
        $this->organisation->users()->attach($lecteur->id, ['role' => RoleOrganisation::Lecteur->value]);
        $lecteur->switchOrganisation($this->organisation);

        $this->actingAs($lecteur)->get(route('ecritures.index'))->assertOk()
            ->assertInertia(fn ($page) => $page->where('peutSaisir', false)->has('ecritures.data', 1));
        $this->actingAs($lecteur)->get(route('ecritures.show', $ecriture))->assertOk();
        $this->actingAs($lecteur)->post(route('ecritures.store'), $this->vente())->assertForbidden();
        $this->actingAs($lecteur)->post(route('ecritures.valider', $ecriture))->assertForbidden();
    }

    public function test_on_ne_voit_pas_les_ecritures_d_une_autre_organisation(): void
    {
        $ecriture = $this->saisir();
        $autre = User::factory()->create();
        Organisation::factory()->avecMembre($autre)->create();

        $this->actingAs($autre)->get(route('ecritures.show', $ecriture))->assertNotFound();
        $this->actingAs($autre)->post(route('ecritures.store'), $this->vente())->assertSessionHasErrors(['journal_id', 'lignes.0.compte_id']);
    }

    public function test_les_ecrans_de_saisie_s_affichent(): void
    {
        $ecriture = $this->saisir();

        $this->actingAs($this->user)->get(route('ecritures.create', ['journal' => $this->journal('CA')]))->assertOk()
            ->assertInertia(fn ($page) => $page->component('ecritures/Create')
                ->where('valeurs.journal_id', $this->journal('CA'))
                ->has('comptes.0', 3));
        $this->actingAs($this->user)->get(route('ecritures.edit', $ecriture))->assertOk()
            ->assertInertia(fn ($page) => $page->where('valeurs.lignes.0.debit', '119000')->where('valeurs.lignes.0.credit', ''));
        $this->actingAs($this->user)->get(route('ecritures.show', $ecriture))->assertOk()
            ->assertInertia(fn ($page) => $page->where('peutModifier', true)->has('ecriture.lignes', 3));
    }
}
