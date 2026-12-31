<?php

namespace Tests\Feature\Comptabilite;

use App\Actions\Comptabilite\ChargerPlanComptable;
use App\Actions\Comptabilite\CreerExercice;
use App\Actions\Comptabilite\CreerJournauxParDefaut;
use App\Enums\RoleOrganisation;
use App\Models\Ecriture;
use App\Models\Organisation;
use App\Models\PlanAnalytique;
use App\Models\SectionAnalytique;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class AnalytiqueTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Organisation $organisation;

    private PlanAnalytique $plan;

    private SectionAnalytique $siege;

    private SectionAnalytique $agence;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->organisation = Organisation::factory()->avecMembre($this->user)->create();
        app(ChargerPlanComptable::class)->handle($this->organisation);
        app(CreerJournauxParDefaut::class)->handle($this->organisation);
        app(CreerExercice::class)->handle($this->organisation, '2026', Carbon::parse('2026-01-01'), Carbon::parse('2026-12-31'));

        $this->plan = $this->organisation->plansAnalytiques()->create(['code' => 'CC', 'intitule' => 'Centres de coût']);
        $this->siege = $this->plan->sections()->create(['code' => 'SIEGE', 'intitule' => 'Siège']);
        $this->agence = $this->plan->sections()->create(['code' => 'ZINDER', 'intitule' => 'Agence de Zinder']);
    }

    private function compte(string $numero): int
    {
        return $this->organisation->comptes()->where('numero', $numero)->value('id');
    }

    /**
     * Achat de fournitures de 100 000 payé en caisse.
     *
     * @param  list<array<string, mixed>>  $ventilations
     * @return array<string, mixed>
     */
    private function achat(array $ventilations, string $date = '2026-03-15'): array
    {
        return [
            'journal_id' => $this->organisation->journaux()->where('code', 'CA')->value('id'),
            'date' => $date,
            'reference' => 'RC-1',
            'libelle' => 'Fournitures de bureau',
            'lignes' => [
                ['compte_id' => $this->compte('6047'), 'debit' => '100000', 'credit' => '', 'ventilations' => $ventilations],
                ['compte_id' => $this->compte('5711'), 'debit' => '', 'credit' => '100000'],
            ],
        ];
    }

    private function saisir(array $ventilations, string $date = '2026-03-15'): Ecriture
    {
        $this->actingAs($this->user)->post(route('ecritures.store'), $this->achat($ventilations, $date))->assertSessionHasNoErrors();

        return $this->organisation->ecritures()->latest('id')->firstOrFail();
    }

    public function test_creer_un_plan_et_ses_sections(): void
    {
        $this->actingAs($this->user)->post(route('plans-analytiques.store'), ['code' => 'act', 'intitule' => 'Activités'])
            ->assertSessionHasNoErrors();
        $plan = $this->organisation->plansAnalytiques()->where('code', 'ACT')->firstOrFail();

        $this->actingAs($this->user)->post(route('plans-analytiques.sections.store', $plan), ['code' => 'form', 'intitule' => 'Formation'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('sections_analytiques', ['plan_analytique_id' => $plan->id, 'code' => 'FORM']);

        // Même code dans le même plan : refusé ; dans un autre plan : accepté.
        $this->actingAs($this->user)->post(route('plans-analytiques.sections.store', $plan), ['code' => 'FORM', 'intitule' => 'Bis'])
            ->assertSessionHasErrors('code');
        $this->actingAs($this->user)->post(route('plans-analytiques.sections.store', $this->plan), ['code' => 'FORM', 'intitule' => 'Formation'])
            ->assertSessionHasNoErrors();

        $this->actingAs($this->user)->get(route('plans-analytiques.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->component('analytique/Plans')->has('plans', 2));
    }

    public function test_le_parametrage_est_reserve_et_cloisonne(): void
    {
        $aide = User::factory()->create();
        $this->organisation->users()->attach($aide->id, ['role' => RoleOrganisation::AideComptable->value]);
        $aide->switchOrganisation($this->organisation);

        $this->actingAs($aide)->post(route('plans-analytiques.store'), ['code' => 'X', 'intitule' => 'X'])->assertForbidden();

        $autre = User::factory()->create();
        Organisation::factory()->avecMembre($autre)->create();
        $this->actingAs($autre)->put(route('plans-analytiques.update', $this->plan), ['code' => 'CC', 'intitule' => 'Piraté'])->assertNotFound();
    }

    public function test_une_section_seule_recoit_toute_la_ligne(): void
    {
        $ecriture = $this->saisir([['section_id' => $this->siege->id, 'montant' => '']]);

        $this->assertDatabaseHas('ventilations_analytiques', [
            'ligne_ecriture_id' => $ecriture->lignes()->orderBy('ordre')->value('id'),
            'section_analytique_id' => $this->siege->id,
            'montant' => '100000.00',
        ]);
    }

    public function test_repartir_une_ligne_sur_plusieurs_sections(): void
    {
        $ecriture = $this->saisir([
            ['section_id' => $this->siege->id, 'montant' => '60000'],
            ['section_id' => $this->agence->id, 'montant' => '40000'],
        ]);

        $this->assertSame(['60000.00', '40000.00'], $ecriture->lignes()->orderBy('ordre')->first()->ventilations->pluck('montant')->all());
    }

    public function test_la_repartition_doit_couvrir_toute_la_ligne(): void
    {
        $this->actingAs($this->user)->post(route('ecritures.store'), $this->achat([
            ['section_id' => $this->siege->id, 'montant' => '60000'],
            ['section_id' => $this->agence->id, 'montant' => '30000'],
        ]))->assertSessionHasErrors('lignes.0.ventilations');

        $this->assertSame(0, $this->organisation->ecritures()->count());
    }

    public function test_la_ventilation_ne_se_porte_pas_sur_un_compte_de_bilan(): void
    {
        $donnees = $this->achat([]);
        $donnees['lignes'][1]['ventilations'] = [['section_id' => $this->siege->id, 'montant' => '']];

        $this->actingAs($this->user)->post(route('ecritures.store'), $donnees)->assertSessionHasErrors('lignes.1.ventilations');
    }

    public function test_une_section_d_une_autre_organisation_est_refusee(): void
    {
        $etrangere = Organisation::factory()->create()->plansAnalytiques()->create(['code' => 'CC', 'intitule' => 'Ailleurs'])
            ->sections()->create(['code' => 'X', 'intitule' => 'X']);

        $this->actingAs($this->user)->post(route('ecritures.store'), $this->achat([['section_id' => $etrangere->id, 'montant' => '']]))
            ->assertSessionHasErrors('lignes.0.ventilations');
    }

    public function test_chaque_plan_se_ventile_separement(): void
    {
        $activites = $this->organisation->plansAnalytiques()->create(['code' => 'ACT', 'intitule' => 'Activités']);
        $formation = $activites->sections()->create(['code' => 'FORM', 'intitule' => 'Formation']);

        $ecriture = $this->saisir([
            ['section_id' => $this->siege->id, 'montant' => ''],
            ['section_id' => $formation->id, 'montant' => ''],
        ]);

        $this->assertSame(2, $ecriture->lignes()->orderBy('ordre')->first()->ventilations()->where('montant', '100000.00')->count());
    }

    public function test_modifier_le_brouillard_remplace_la_ventilation(): void
    {
        $ecriture = $this->saisir([['section_id' => $this->siege->id, 'montant' => '']]);

        $this->actingAs($this->user)->get(route('ecritures.edit', $ecriture))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('valeurs.lignes.0.ventilations.0.section_id', $this->siege->id)
                ->has('plansAnalytiques', 1));

        $this->actingAs($this->user)->put(route('ecritures.update', $ecriture), $this->achat([['section_id' => $this->agence->id, 'montant' => '']]))
            ->assertSessionHasNoErrors();

        $this->assertSame([$this->agence->id], DB::table('ventilations_analytiques')->pluck('section_analytique_id')->all());
    }

    public function test_ventiler_une_ecriture_deja_validee(): void
    {
        $ecriture = $this->saisir([]);
        $this->actingAs($this->user)->post(route('ecritures.valider', $ecriture))->assertSessionHasNoErrors();
        $ligne = $ecriture->lignes()->orderBy('ordre')->first();

        $this->actingAs($this->user)->put(route('lignes-ecriture.ventiler', $ligne), ['ventilations' => [
            ['section_id' => $this->siege->id, 'montant' => '25000'],
            ['section_id' => $this->agence->id, 'montant' => '75000'],
        ]])->assertRedirect(route('ecritures.show', $ecriture));

        $this->assertSame(2, $ligne->ventilations()->count());
        $this->assertDatabaseHas('journal_audit', ['action' => 'ventilation_analytique']);

        // Retirer la ventilation reste possible, une répartition incomplète non.
        $this->actingAs($this->user)->put(route('lignes-ecriture.ventiler', $ligne), ['ventilations' => [
            ['section_id' => $this->siege->id, 'montant' => '25000'],
            ['section_id' => $this->agence->id, 'montant' => '1'],
        ]])->assertSessionHasErrors('ventilations');
        $this->actingAs($this->user)->put(route('lignes-ecriture.ventiler', $ligne), ['ventilations' => []])->assertSessionHasNoErrors();
        $this->assertSame(0, $ligne->ventilations()->count());

        $this->actingAs($this->user)->get(route('ecritures.show', $ecriture))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('ecriture.lignes.0.ventilable', true)
                ->where('ecriture.lignes.1.ventilable', false));
    }

    public function test_la_contre_passation_reprend_la_ventilation(): void
    {
        $ecriture = $this->saisir([['section_id' => $this->siege->id, 'montant' => '']]);
        $this->actingAs($this->user)->post(route('ecritures.valider', $ecriture));
        $this->actingAs($this->user)->post(route('ecritures.contrepasser', $ecriture), ['date' => '2026-03-20'])->assertSessionHasNoErrors();

        $inverse = $this->organisation->ecritures()->latest('id')->firstOrFail();
        $this->actingAs($this->user)->post(route('ecritures.valider', $inverse));

        // La section retombe à zéro : 100 000 au débit, 100 000 au crédit.
        $this->actingAs($this->user)->get(route('balance-analytique'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('etat.sections.0.debit', 100000)
                ->where('etat.sections.0.credit', 100000));
    }

    public function test_la_balance_analytique_repartit_par_section_et_montre_le_non_ventile(): void
    {
        foreach ([
            [['section_id' => $this->siege->id, 'montant' => '60000'], ['section_id' => $this->agence->id, 'montant' => '40000']],
            [['section_id' => $this->siege->id, 'montant' => '']],
            [],
        ] as $ventilations) {
            $this->actingAs($this->user)->post(route('ecritures.valider', $this->saisir($ventilations)));
        }
        // Un brouillard ne compte pas.
        $this->saisir([['section_id' => $this->agence->id, 'montant' => '']]);

        $this->actingAs($this->user)->get(route('balance-analytique'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('analytique/Balance')
                ->where('plan.code', 'CC')
                ->has('etat.sections', 2)
                ->where('etat.sections.0.code', 'SIEGE')
                ->where('etat.sections.0.debit', 160000)
                ->where('etat.sections.0.comptes.0.numero', '6047')
                ->where('etat.sections.1.debit', 40000)
                ->where('etat.non_ventile.debit', 100000)
                ->where('etat.debit', 300000));

        // Hors période : rien.
        $this->actingAs($this->user)->get(route('balance-analytique', ['du' => '2026-04-01']))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('etat.sections', 0)->where('etat.non_ventile', null));
    }

    public function test_le_grand_livre_analytique_detaille_une_section(): void
    {
        $ecriture = $this->saisir([
            ['section_id' => $this->siege->id, 'montant' => '60000'],
            ['section_id' => $this->agence->id, 'montant' => '40000'],
        ]);
        $this->actingAs($this->user)->post(route('ecritures.valider', $ecriture));

        $this->actingAs($this->user)->get(route('grand-livre-analytique', ['section' => $this->agence->id]))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('analytique/GrandLivre')
                ->where('section.code', 'ZINDER')
                ->has('releve.lignes', 1)
                ->where('releve.lignes.0.compte', '6047')
                ->where('releve.lignes.0.debit', 40000)
                ->where('releve.debit', 40000));
    }

    public function test_une_section_utilisee_ne_se_supprime_pas(): void
    {
        $this->saisir([['section_id' => $this->siege->id, 'montant' => '']]);

        $this->actingAs($this->user)->delete(route('sections-analytiques.destroy', $this->siege))->assertSessionHasErrors('analytique');
        $this->actingAs($this->user)->delete(route('plans-analytiques.destroy', $this->plan))->assertSessionHasErrors('analytique');
        $this->actingAs($this->user)->delete(route('sections-analytiques.destroy', $this->agence))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('sections_analytiques', ['id' => $this->agence->id]);

        // Désactivée, elle n'est plus proposée à la saisie.
        $this->actingAs($this->user)->put(route('sections-analytiques.update', $this->siege), ['code' => 'SIEGE', 'intitule' => 'Siège', 'actif' => '0'])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->user)->get(route('ecritures.create'))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('plansAnalytiques', 0));
    }
}
