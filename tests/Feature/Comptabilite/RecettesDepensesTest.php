<?php

namespace Tests\Feature\Comptabilite;

use App\Actions\Comptabilite\ChargerPlanComptable;
use App\Actions\Comptabilite\CreerExercice;
use App\Actions\Comptabilite\CreerJournauxParDefaut;
use App\Actions\Comptabilite\EnregistrerEcriture;
use App\Actions\Comptabilite\ValiderEcriture;
use App\Models\Exercice;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class RecettesDepensesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Organisation $organisation;

    private Exercice $exercice;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->organisation = Organisation::factory()->sycebnl()->avecMembre($this->user)->create();
        app(ChargerPlanComptable::class)->handle($this->organisation);
        app(CreerJournauxParDefaut::class)->handle($this->organisation);
        $this->exercice = app(CreerExercice::class)->handle($this->organisation, '2026', Carbon::parse('2026-01-01'), Carbon::parse('2026-12-31'));
    }

    private function ecriture(string $journal, string $date, array $lignes): void
    {
        $ecriture = app(EnregistrerEcriture::class)->handle($this->organisation, $this->user, [
            'journal_id' => $this->organisation->journaux()->where('code', $journal)->value('id'),
            'date' => Carbon::parse($date),
            'reference' => null,
            'libelle' => "Écriture du $date",
        ], array_map(fn ($l) => [
            'compte_id' => $this->organisation->comptes()->where('numero', $l[0])->value('id'),
            'tiers_id' => null,
            'libelle' => null,
            'debit' => $l[1] * 100,
            'credit' => $l[2] * 100,
        ], $lignes));

        app(ValiderEcriture::class)->handle($ecriture, $this->user);
    }

    public function test_les_recettes_et_depenses_expliquent_la_variation_de_tresorerie(): void
    {
        $this->ecriture('AN', '2026-01-01', [['5711', 200000, 0], ['1011', 0, 200000]]);
        $this->ecriture('BQ', '2026-02-01', [['5211', 1500000, 0], ['7041', 0, 1500000]]);
        $this->ecriture('BQ', '2026-02-10', [['5211', 2000000, 0], ['1411', 0, 2000000]]);
        $this->ecriture('CA', '2026-03-01', [['6041', 300000, 0], ['5711', 0, 300000]]);
        // Virement interne : ni recette ni dépense.
        $this->ecriture('BQ', '2026-03-05', [['5711', 500000, 0], ['5211', 0, 500000]]);
        // Achat à crédit, non payé : hors trésorerie.
        $this->ecriture('AC', '2026-04-01', [['6051', 80000, 0], ['4011', 0, 80000]]);

        $this->actingAs($this->user)->get(route('recettes-depenses'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('consultation/RecettesDepenses')
                ->where('etat.total_recettes', 3500000)
                ->where('etat.total_depenses', 300000)
                ->where('etat.ouverture', 200000)
                ->where('etat.cloture', 3400000)
                ->where('etat.recettes.0.rubrique', '14')
                ->where('etat.recettes.1.rubrique', '70')
                ->where('etat.depenses.0.rubrique', '60')
                ->where('etat.depenses.0.montant', 300000)
                ->where('etat.smt.eligible', true)
                ->where('etat.smt.seuil', 30000000)
                ->where('etat.smt.categories.0.n', 2000000)
                ->where('etat.smt.categories.2.n', 1500000));

        $csv = $this->actingAs($this->user)->get(route('recettes-depenses.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString("14;\"Subventions d'investissement\";2000000", $csv);
    }

    public function test_le_smt_se_juge_par_categorie_et_en_cumul_sur_deux_exercices(): void
    {
        app(CreerExercice::class)->handle($this->organisation, '2025', Carbon::parse('2025-01-01'), Carbon::parse('2025-12-31'));
        $this->ecriture('BQ', '2025-05-01', [['5211', 20000000, 0], ['711', 0, 20000000]]);
        $this->ecriture('BQ', '2026-05-01', [['5211', 15000000, 0], ['711', 0, 15000000]]);
        // Une autre catégorie sous le seuil ne change rien.
        $this->ecriture('BQ', '2026-05-02', [['5211', 25000000, 0], ['7041', 0, 25000000]]);

        $this->actingAs($this->user)->get(route('recettes-depenses'))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('etat.smt.eligible', false)
                ->where('etat.smt.precedent', '2025')
                ->where('etat.smt.categories.0.n', 15000000)
                ->where('etat.smt.categories.0.cumul', 35000000)
                ->where('etat.smt.categories.0.depasse', true)
                ->where('etat.smt.categories.2.depasse', false)
                ->where('etat.smt.motifs', ['Subventions cumulées sur deux exercices au-dessus du seuil']));
    }
}
