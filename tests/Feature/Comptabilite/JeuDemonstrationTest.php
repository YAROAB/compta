<?php

namespace Tests\Feature\Comptabilite;

use App\Actions\Comptabilite\ChargerPlanComptable;
use App\Actions\Comptabilite\CreerJournauxParDefaut;
use App\Actions\Comptabilite\CreerTaxesParDefaut;
use App\Enums\StatutExercice;
use App\Enums\StatutPiece;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class JeuDemonstrationTest extends TestCase
{
    use RefreshDatabase;

    private Organisation $organisation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organisation = Organisation::factory()->avecMembre(User::factory()->create())->create();
        app(ChargerPlanComptable::class)->handle($this->organisation);
        app(CreerJournauxParDefaut::class)->handle($this->organisation);
        app(CreerTaxesParDefaut::class)->handle($this->organisation);
    }

    public function test_le_jeu_de_demonstration_se_charge_et_reste_equilibre(): void
    {
        $this->artisan('compta:jeu-demo', ['organisation' => $this->organisation->id, '--jusqu-au' => '2026-12-09'])
            ->assertSuccessful();

        $totaux = DB::table('lignes_ecriture')->selectRaw('sum(debit) as debit, sum(credit) as credit')->first();
        $this->assertSame($totaux->debit, $totaux->credit);

        $this->assertSame(StatutExercice::Cloture, $this->organisation->exercices()->where('libelle', '2025')->first()->statut);
        $this->assertSame(StatutExercice::Ouvert, $this->organisation->exercices()->where('libelle', '2026')->first()->statut);
        $this->assertSame(1, $this->organisation->ecritures()->where('statut', StatutPiece::Brouillard)->count());

        // La banque et la caisse ne passent jamais en négatif.
        $minimum = DB::selectOne("
            select min(s) as solde from (
                select sum(l.debit - l.credit) over (partition by l.compte_id order by e.date, e.id, l.id) as s
                from lignes_ecriture l
                join ecritures e on e.id = l.ecriture_id
                join comptes c on c.id = l.compte_id
                where c.numero in ('5211', '5711') and e.statut = 'validee' and e.nature is distinct from 'a_nouveaux'
            ) x
        ");
        $this->assertGreaterThan(0, (float) $minimum->solde);
    }

    public function test_le_jeu_refuse_une_organisation_qui_a_deja_des_donnees(): void
    {
        $this->artisan('compta:jeu-demo', ['organisation' => $this->organisation->id, '--jusqu-au' => '2026-12-09'])->assertSuccessful();
        $this->artisan('compta:jeu-demo', ['organisation' => $this->organisation->id, '--jusqu-au' => '2026-12-09'])->assertFailed();
    }
}
