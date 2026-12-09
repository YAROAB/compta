<?php

namespace Tests\Feature\Comptabilite;

use App\Actions\Comptabilite\ChargerPlanComptable;
use App\Actions\Comptabilite\CreerExercice;
use App\Actions\Comptabilite\CreerJournauxParDefaut;
use App\Enums\RoleOrganisation;
use App\Models\Ecriture;
use App\Models\Organisation;
use App\Models\Projet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ProjetTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Organisation $organisation;

    private Projet $projet;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->organisation = Organisation::factory()->sycebnl()->avecMembre($this->user)->create();
        app(ChargerPlanComptable::class)->handle($this->organisation);
        app(CreerJournauxParDefaut::class)->handle($this->organisation);
        app(CreerExercice::class)->handle($this->organisation, '2026', Carbon::parse('2026-01-01'), Carbon::parse('2026-12-31'));

        $this->actingAs($this->user)->post(route('projets.store'), [
            'code' => 'EAU-26',
            'intitule' => 'Accès à l\'eau potable à Tillabéri',
            'bailleur' => 'Union européenne',
            'convention' => 'UE-2026-014',
            'date_debut' => '2026-01-01',
            'date_fin' => '2027-12-31',
        ])->assertSessionHasNoErrors();

        $this->projet = $this->organisation->projets()->firstOrFail();

        foreach ([['L1', 'Formation des comités', '500 000'], ['L2', 'Équipements', '400000']] as [$code, $libelle, $montant]) {
            $this->actingAs($this->user)->post(route('projets.lignes.store', $this->projet), compact('code', 'libelle', 'montant'))
                ->assertSessionHasNoErrors();
        }
    }

    private function compte(string $numero): int
    {
        return $this->organisation->comptes()->where('numero', $numero)->value('id');
    }

    private function ligne(string $code): int
    {
        return $this->projet->lignesBudgetaires()->where('code', $code)->value('id');
    }

    /**
     * @param  list<array{0: string, 1: int, 2: int, 3?: string|null, 4?: string|null}>  $lignes
     */
    private function saisir(string $date, array $lignes, bool $valider = true): Ecriture
    {
        $this->actingAs($this->user)->post(route('ecritures.store'), [
            'journal_id' => $this->organisation->journaux()->where('code', 'BQ')->value('id'),
            'date' => $date,
            'reference' => null,
            'libelle' => "Opération du $date",
            'lignes' => array_map(fn ($l) => [
                'compte_id' => $this->compte($l[0]),
                'debit' => $l[1] ? (string) $l[1] : '',
                'credit' => $l[2] ? (string) $l[2] : '',
                'projet_id' => ($l[3] ?? null) ? $this->projet->id : '',
                'ligne_budgetaire_id' => ($l[4] ?? null) ? $this->ligne($l[4]) : '',
            ], $lignes),
        ])->assertSessionHasNoErrors();

        $ecriture = $this->organisation->ecritures()->latest('id')->firstOrFail();

        if ($valider) {
            $this->actingAs($this->user)->post(route('ecritures.valider', $ecriture))->assertSessionHasNoErrors();
        }

        return $ecriture->refresh();
    }

    private function activite(): void
    {
        // Versement du bailleur, mission de formation, achat d'équipement, amortissement.
        $this->saisir('2026-02-01', [['5211', 1000000, 0], ['713', 0, 1000000, 'p']]);
        $this->saisir('2026-03-01', [['6384', 300000, 0, 'p', 'L1'], ['5211', 0, 300000]]);
        $this->saisir('2026-04-01', [['2441', 200000, 0, 'p', 'L2'], ['5211', 0, 200000]]);
        $this->saisir('2026-12-31', [['6813', 40000, 0, 'p', 'L2'], ['2844', 0, 40000]]);
    }

    private function show(array $query = []): array
    {
        $reponse = $this->actingAs($this->user)->get(route('projets.show', ['projet' => $this->projet, 'au' => '2026-12-31', ...$query]));
        $reponse->assertOk()->assertInertia(fn ($page) => $page->component('projets/Show'));

        return $reponse->viewData('page')['props'];
    }

    public function test_le_projet_et_son_budget(): void
    {
        $this->assertSame('Union européenne', $this->projet->bailleur);
        $this->assertEquals(500000, $this->projet->lignesBudgetaires()->where('code', 'L1')->value('montant'));

        $this->actingAs($this->user)->post(route('projets.store'), [
            'code' => 'EAU-26', 'intitule' => 'Doublon', 'date_debut' => '2026-01-01', 'date_fin' => '2026-12-31',
        ])->assertSessionHasErrors('code');

        $this->actingAs($this->user)->post(route('projets.lignes.store', $this->projet), ['code' => 'L1', 'libelle' => 'x', 'montant' => '1'])
            ->assertSessionHasErrors('code');

        $this->actingAs($this->user)->get(route('projets.index'))
            ->assertInertia(fn ($page) => $page->component('projets/Index')->where('projets.0.prevu', 900000));
    }

    public function test_execution_budgetaire_et_ressources_emplois(): void
    {
        $this->activite();
        $p = $this->show();

        $execution = collect($p['execution']['lignes'])->keyBy('code');
        $this->assertEquals(300000, $execution['L1']['cumul']);
        $this->assertEquals(60, $execution['L1']['taux']);
        // L'amortissement n'est pas une dépense du projet : l'équipement l'est.
        $this->assertEquals(200000, $execution['L2']['cumul']);
        $this->assertEquals(200000, $execution['L2']['ecart']);
        $this->assertEquals(900000, $p['execution']['total']['prevu']);
        $this->assertEquals(500000, $p['execution']['total']['cumul']);

        $re = $p['ressourcesEmplois'];
        $this->assertSame('713', $re['ressources'][0]['numero']);
        $this->assertEquals(1000000, $re['total_ressources']['cumul']);
        $this->assertEquals(500000, $re['total_emplois']['cumul']);
        $this->assertEquals(500000, $re['solde']['cumul']);

        // Période réduite : le cumul reste depuis le début du projet.
        $p = $this->show(['du' => '2026-04-01']);
        $execution = collect($p['execution']['lignes'])->keyBy('code');
        $this->assertEquals(0, $execution['L1']['periode']);
        $this->assertEquals(300000, $execution['L1']['cumul']);
        $this->assertTrue(collect($p['lignesBudgetaires'])->firstWhere('code', 'L1')['utilisee']);

        $this->actingAs($this->user)->get(route('projets.export', ['projet' => $this->projet, 'au' => '2026-12-31']))
            ->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    public function test_le_brouillard_et_la_contre_passation(): void
    {
        $this->saisir('2026-03-01', [['6384', 300000, 0, 'p', 'L1'], ['5211', 0, 300000]], valider: false);

        $this->assertEquals(0, $this->show()['execution']['total']['cumul']);
        $this->assertEquals(300000, $this->show(['brouillard' => 1])['execution']['total']['cumul']);

        $ecriture = $this->organisation->ecritures()->firstOrFail();
        $this->actingAs($this->user)->post(route('ecritures.valider', $ecriture));
        $this->actingAs($this->user)->post(route('ecritures.contrepasser', $ecriture), ['date' => '2026-03-31'])->assertSessionHasNoErrors();
        $contre = $this->organisation->ecritures()->latest('id')->firstOrFail();
        $this->actingAs($this->user)->post(route('ecritures.valider', $contre));

        $this->assertEquals(0, $this->show()['execution']['total']['cumul']);
    }

    public function test_la_ligne_budgetaire_doit_appartenir_au_projet(): void
    {
        $autre = $this->organisation->projets()->create([
            'code' => 'AUTRE', 'intitule' => 'Autre', 'date_debut' => '2026-01-01', 'date_fin' => '2026-12-31',
        ]);

        $this->actingAs($this->user)->post(route('ecritures.store'), [
            'journal_id' => $this->organisation->journaux()->where('code', 'BQ')->value('id'),
            'date' => '2026-03-01',
            'libelle' => 'Erreur',
            'lignes' => [
                ['compte_id' => $this->compte('6384'), 'debit' => '100', 'credit' => '', 'projet_id' => $autre->id, 'ligne_budgetaire_id' => $this->ligne('L1')],
                ['compte_id' => $this->compte('5211'), 'debit' => '', 'credit' => '100'],
            ],
        ])->assertSessionHasErrors('lignes.0.projet_id');
    }

    public function test_une_ligne_utilisee_ne_se_supprime_pas(): void
    {
        $this->activite();

        $this->actingAs($this->user)->delete(route('lignes-budgetaires.destroy', $this->ligne('L1')))
            ->assertSessionHasErrors('budget');

        $this->actingAs($this->user)->post(route('projets.lignes.store', $this->projet), ['code' => 'L3', 'libelle' => 'Divers', 'montant' => '1000']);
        $this->actingAs($this->user)->delete(route('lignes-budgetaires.destroy', $this->ligne('L3')))
            ->assertSessionHasNoErrors();
        $this->assertSame(2, $this->projet->lignesBudgetaires()->count());
    }

    public function test_un_lecteur_consulte_sans_modifier(): void
    {
        $lecteur = User::factory()->create();
        $this->organisation->users()->attach($lecteur->id, ['role' => RoleOrganisation::Lecteur->value]);
        $lecteur->switchOrganisation($this->organisation);

        $this->actingAs($lecteur)->get(route('projets.show', $this->projet))
            ->assertOk()->assertInertia(fn ($page) => $page->where('peutModifier', false));
        $this->actingAs($lecteur)->post(route('projets.lignes.store', $this->projet), ['code' => 'X', 'libelle' => 'x', 'montant' => '1'])
            ->assertForbidden();
    }

    public function test_un_projet_d_une_autre_organisation_est_introuvable(): void
    {
        $autre = Organisation::factory()->create();
        $projet = $autre->projets()->create(['code' => 'P', 'intitule' => 'P', 'date_debut' => '2026-01-01', 'date_fin' => '2026-12-31']);

        $this->actingAs($this->user)->get(route('projets.show', $projet))->assertNotFound();
    }

    public function test_la_reconciliation_de_tresorerie_du_compte_dedie(): void
    {
        $this->actingAs($this->user)->put(route('projets.update', $this->projet), [
            'code' => 'EAU-26', 'intitule' => 'Accès à l\'eau potable à Tillabéri',
            'date_debut' => '2026-01-01', 'date_fin' => '2027-12-31',
            'compte_tresorerie_id' => $this->compte('5215'),
        ])->assertSessionHasNoErrors();

        // Un compte hors trésorerie est refusé.
        $this->actingAs($this->user)->put(route('projets.update', $this->projet), [
            'code' => 'EAU-26', 'intitule' => 'Eau', 'date_debut' => '2026-01-01', 'date_fin' => '2027-12-31',
            'compte_tresorerie_id' => $this->compte('6041'),
        ])->assertSessionHasErrors('compte_tresorerie_id');

        $this->saisir('2026-02-01', [['5215', 1000000, 0], ['711', 0, 1000000, 'p']]);
        $this->saisir('2026-03-01', [['6041', 300000, 0, 'p', 'L1'], ['5215', 0, 300000]]);
        // Facture non payée : emploi du projet, sans effet sur la banque.
        $this->saisir('2026-03-15', [['6041', 100000, 0, 'p', 'L1'], ['4011', 0, 100000]]);

        $r = $this->show(['au' => '2026-12-31', 'releve' => '690000'])['reconciliation'];
        $this->assertSame('5215 Banques en devises', $r['compte']);
        $this->assertEquals(0, $r['ouverture']);
        $this->assertEquals(1000000, $r['encaissements']);
        $this->assertEquals(300000, $r['decaissements']);
        $this->assertEquals(700000, $r['cloture']);
        $this->assertEquals(-10000, $r['ecart_releve']);
        $this->assertEquals(600000, $r['disponible']);
        $this->assertEquals(100000, $r['ecart_disponible']);

        $csv = $this->actingAs($this->user)->get(route('projets.export', ['projet' => $this->projet, 'au' => '2026-12-31']))->streamedContent();
        $this->assertStringContainsString('RÉCONCILIATION DE TRÉSORERIE', $csv);
    }
}
