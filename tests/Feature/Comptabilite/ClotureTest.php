<?php

namespace Tests\Feature\Comptabilite;

use App\Actions\Comptabilite\ChargerPlanComptable;
use App\Actions\Comptabilite\CreerExercice;
use App\Actions\Comptabilite\CreerJournauxParDefaut;
use App\Actions\Comptabilite\EnregistrerEcriture;
use App\Actions\Comptabilite\ValiderEcriture;
use App\Enums\RoleOrganisation;
use App\Enums\StatutExercice;
use App\Enums\StatutPeriode;
use App\Models\Ecriture;
use App\Models\Exercice;
use App\Models\Organisation;
use App\Models\Tiers;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ClotureTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Organisation $organisation;

    private Exercice $exercice;

    private Tiers $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->organisation = Organisation::factory()->avecMembre($this->user)->create();
        app(ChargerPlanComptable::class)->handle($this->organisation);
        app(CreerJournauxParDefaut::class)->handle($this->organisation);
        $this->exercice = app(CreerExercice::class)->handle($this->organisation, '2026', Carbon::parse('2026-01-01'), Carbon::parse('2026-12-31'));
        $this->client = $this->organisation->tiers()->create([
            'type' => 'client', 'code' => 'CLI0001', 'nom' => 'Boutique Kaocen', 'compte_id' => $this->compte('4111'),
        ]);

        $this->ecriture('AN', '2026-01-01', [['1013', 0, 1000000], ['5711', 1000000, 0]]);
        $this->ecriture('VE', '2026-03-10', [['4111', 119000, 0, true], ['7011', 0, 100000], ['4431', 0, 19000]]);
        $this->ecriture('AC', '2026-03-12', [['6011', 40000, 0], ['5711', 0, 40000]]);
    }

    private function compte(string $numero): int
    {
        return $this->organisation->comptes()->where('numero', $numero)->value('id');
    }

    private function ecriture(string $journal, string $date, array $lignes, bool $valider = true): Ecriture
    {
        $ecriture = app(EnregistrerEcriture::class)->handle($this->organisation, $this->user, [
            'journal_id' => $this->organisation->journaux()->where('code', $journal)->value('id'),
            'date' => Carbon::parse($date),
            'reference' => null,
            'libelle' => "Écriture du $date",
        ], array_map(fn ($l) => [
            'compte_id' => $this->compte($l[0]),
            'tiers_id' => ($l[3] ?? false) ? $this->client->id : null,
            'libelle' => null,
            'debit' => $l[1] * 100,
            'credit' => $l[2] * 100,
        ], $lignes));

        return $valider ? app(ValiderEcriture::class)->handle($ecriture, $this->user) : $ecriture;
    }

    private function cloturer(): TestResponse
    {
        return $this->actingAs($this->user)->post(route('exercices.cloturer', $this->exercice), ['confirmation' => true]);
    }

    public function test_la_cloture_reporte_les_soldes_et_le_resultat(): void
    {
        $this->actingAs($this->user)->get(route('exercices.cloture', $this->exercice))
            ->assertInertia(fn ($page) => $page->component('exercices/Cloture')
                ->where('resultat', 60000)->where('peutCloturer', true)->where('suivant', null));

        $this->cloturer()->assertSessionHasNoErrors();
        $suivant = $this->organisation->exercices()->where('libelle', '2027')->firstOrFail();
        $this->assertSame('2027-01-01', $suivant->date_debut->toDateString());
        $this->assertSame(12, $suivant->periodes()->count());

        $this->exercice->refresh();
        $this->assertSame(StatutExercice::Cloture, $this->exercice->statut);
        $this->assertSame(0, $this->exercice->periodes()->where('statut', StatutPeriode::Ouverte->value)->count());

        $an = Ecriture::where('exercice_id', $suivant->id)->where('nature', Ecriture::NATURE_A_NOUVEAUX)->firstOrFail();
        $this->assertTrue($an->estValidee());
        $this->assertSame('2027-01-01', $an->date->toDateString());

        $soldes = $an->lignes()->with('compte')->get()
            ->mapWithKeys(fn ($l) => [$l->compte->numero => (float) $l->debit - (float) $l->credit]);
        $this->assertEquals([
            '1013' => -1000000.0, '1301' => -60000.0, '4111' => 119000.0, '4431' => -19000.0, '5711' => 960000.0,
        ], $soldes->sortKeys()->all());
        $this->assertSame($this->client->id, $an->lignes()->where('compte_id', $this->compte('4111'))->value('tiers_id'));

        // Plus aucune saisie sur l'exercice clôturé.
        $this->expectException(ValidationException::class);
        $this->ecriture('OD', '2026-12-31', [['6011', 100, 0], ['5711', 0, 100]]);
    }

    public function test_une_perte_va_en_1309(): void
    {
        $this->ecriture('OD', '2026-12-31', [['6813', 200000, 0], ['2844', 0, 200000]]);

        $this->cloturer()->assertSessionHasNoErrors();

        $ligne = Ecriture::where('nature', Ecriture::NATURE_A_NOUVEAUX)->firstOrFail()
            ->lignes()->where('compte_id', $this->compte('1309'))->firstOrFail();
        $this->assertEquals(140000, (float) $ligne->debit);
    }

    public function test_un_brouillard_bloque_la_cloture(): void
    {
        $this->ecriture('OD', '2026-06-30', [['6011', 100, 0], ['5711', 0, 100]], valider: false);

        $this->cloturer()->assertSessionHasErrors('cloture');
        $this->assertSame(StatutExercice::Ouvert, $this->exercice->refresh()->statut);
        $this->assertSame(0, Ecriture::where('nature', Ecriture::NATURE_A_NOUVEAUX)->count());
    }

    public function test_les_exercices_se_cloturent_dans_l_ordre(): void
    {
        $suivant = app(CreerExercice::class)->handle($this->organisation, '2027', Carbon::parse('2027-01-01'), Carbon::parse('2027-12-31'));

        $this->actingAs($this->user)->post(route('exercices.cloturer', $suivant), ['confirmation' => true])
            ->assertSessionHasErrors('cloture');

        // L'exercice suivant existant est réutilisé.
        $this->cloturer()->assertSessionHasNoErrors()->assertRedirect(route('exercices.show', $suivant));
        $this->assertSame(1, Ecriture::where('exercice_id', $suivant->id)->count());
    }

    public function test_des_a_nouveaux_deja_saisis_bloquent_la_cloture(): void
    {
        app(CreerExercice::class)->handle($this->organisation, '2027', Carbon::parse('2027-01-01'), Carbon::parse('2027-12-31'));
        $this->ecriture('AN', '2027-01-01', [['1013', 0, 100], ['5711', 100, 0]]);

        $this->cloturer()->assertSessionHasErrors('cloture');
    }

    public function test_la_confirmation_est_obligatoire(): void
    {
        $this->actingAs($this->user)->post(route('exercices.cloturer', $this->exercice), [])
            ->assertSessionHasErrors('confirmation');
    }

    public function test_un_lecteur_ne_peut_pas_cloturer(): void
    {
        $lecteur = User::factory()->create();
        $this->organisation->users()->attach($lecteur->id, ['role' => RoleOrganisation::Lecteur->value]);
        $lecteur->switchOrganisation($this->organisation);

        $this->actingAs($lecteur)->post(route('exercices.cloturer', $this->exercice), ['confirmation' => true])
            ->assertForbidden();
    }
}
