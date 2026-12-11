<?php

namespace Tests\Feature\Comptabilite;

use App\Actions\Comptabilite\ChargerPlanComptable;
use App\Actions\Comptabilite\CreerExercice;
use App\Actions\Comptabilite\CreerJournauxParDefaut;
use App\Enums\StatutPeriode;
use App\Models\Exercice;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class JournauxSaisieTest extends TestCase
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

    private function saisir(string $journal, string $date): void
    {
        $this->actingAs($this->user)->post(route('ecritures.store'), [
            'journal_id' => $this->organisation->journaux()->where('code', $journal)->value('id'),
            'date' => $date,
            'reference' => '',
            'libelle' => 'Essai',
            'lignes' => [
                ['compte_id' => $this->compte('5711'), 'debit' => '10000', 'credit' => ''],
                ['compte_id' => $this->compte('7011'), 'debit' => '', 'credit' => '10000'],
            ],
        ])->assertSessionHasNoErrors();
    }

    public function test_le_tableau_compte_les_ecritures_par_journal_et_par_mois(): void
    {
        $this->saisir('VE', '2026-03-10');
        $this->saisir('VE', '2026-03-20');
        $this->saisir('CA', '2026-04-02');
        $this->exercice->periodes()->where('numero', 1)->update(['statut' => StatutPeriode::Verrouillee]);

        $this->actingAs($this->user)->get(route('journaux-saisie.index'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('journaux-saisie/Index')
                ->where('exercice', $this->exercice->id)
                ->has('periodes', 12)
                ->where('periodes.0.mois', '2026-01')
                ->where('periodes.0.verrouillee', true)
                ->where('periodes.2.verrouillee', false)
                ->has('journaux', 6)
                ->where('journaux', fn ($journaux) => collect($journaux)->firstWhere('code', 'VE')['mois'] == ['2026-03' => ['total' => 2, 'brouillard' => 2]]
                    && collect($journaux)->firstWhere('code', 'CA')['mois'] == ['2026-04' => ['total' => 1, 'brouillard' => 1]]
                    && collect($journaux)->firstWhere('code', 'AC')['mois'] == [])
                ->where('peutSaisir', true));
    }

    public function test_la_liste_des_ecritures_se_filtre_par_mois(): void
    {
        $this->saisir('VE', '2026-03-10');
        $this->saisir('VE', '2026-04-02');

        $this->actingAs($this->user)->get(route('ecritures.index', ['mois' => '2026-03']))->assertOk()
            ->assertInertia(fn ($page) => $page->has('ecritures.data', 1)
                ->where('ecritures.data.0.date', '2026-03-10')
                ->where('filtres.mois', '2026-03'));

        // Un mois mal formé est ignoré.
        $this->actingAs($this->user)->get(route('ecritures.index', ['mois' => '2026-13']))->assertOk()
            ->assertInertia(fn ($page) => $page->has('ecritures.data', 2)->where('filtres.mois', null));
    }
}
