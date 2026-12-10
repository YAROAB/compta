<?php

namespace Tests\Feature\Comptabilite;

use App\Actions\Comptabilite\ChargerPlanComptable;
use App\Actions\Comptabilite\CreerExercice;
use App\Actions\Comptabilite\CreerJournauxParDefaut;
use App\Actions\Comptabilite\EnregistrerEcriture;
use App\Actions\Comptabilite\ValiderEcriture;
use App\Enums\Referentiel;
use App\Enums\RoleOrganisation;
use App\Models\Budget;
use App\Models\Exercice;
use App\Models\Organisation;
use App\Models\User;
use App\Queries\SuiviBudgetaire;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BudgetTest extends TestCase
{
    use RefreshDatabase;

    /** Comptes propres à chaque plan. */
    private const COMPTES = [
        'syscohada' => ['produit' => '7011'],
        'sycebnl' => ['produit' => '701'],
    ];

    private User $user;

    private Organisation $organisation;

    private Exercice $exercice;

    /** @var array<string, string> */
    private array $comptes;

    private function preparer(Referentiel $referentiel = Referentiel::Syscohada): void
    {
        $this->user = User::factory()->create();
        $this->organisation = Organisation::factory()->avecMembre($this->user)->create(['referentiel' => $referentiel]);
        app(ChargerPlanComptable::class)->handle($this->organisation);
        app(CreerJournauxParDefaut::class)->handle($this->organisation);
        $this->exercice = app(CreerExercice::class)->handle($this->organisation, '2026', Carbon::parse('2026-01-01'), Carbon::parse('2026-12-31'));
        $this->comptes = self::COMPTES[$referentiel->value];
    }

    private function compteId(string $numero): int
    {
        return $this->organisation->comptes()->where('numero', $this->comptes[$numero] ?? $numero)->value('id');
    }

    /**
     * @param  list<array{0: string, 1: int, 2: int}>  $lignes  compte, débit, crédit (unités)
     */
    private function ecriture(string $date, array $lignes, bool $valider = true): void
    {
        $ecriture = app(EnregistrerEcriture::class)->handle($this->organisation, $this->user, [
            'journal_id' => $this->organisation->journaux()->where('code', 'BQ')->value('id'),
            'date' => Carbon::parse($date),
            'reference' => null,
            'libelle' => 'Opération',
        ], array_map(fn ($l) => [
            'compte_id' => $this->compteId($l[0]),
            'tiers_id' => null,
            'libelle' => null,
            'debit' => $l[1] * 100,
            'credit' => $l[2] * 100,
        ], $lignes));

        if ($valider) {
            app(ValiderEcriture::class)->handle($ecriture, $this->user);
        }
    }

    /**
     * @param  array<int, string>  $parMois  montant par numéro de mois
     */
    private function budgeter(string $compte, array $parMois): TestResponse
    {
        $periodes = $this->exercice->periodes()->pluck('id', 'numero');

        return $this->actingAs($this->user)->post(route('budget.store'), [
            'exercice_id' => $this->exercice->id,
            'compte_id' => $this->compteId($compte),
            'montants' => collect($parMois)->mapWithKeys(fn ($m, $n) => [$periodes[$n] => $m])->all(),
        ]);
    }

    /**
     * @return array<string, array{Referentiel}>
     */
    public static function referentiels(): array
    {
        return ['SYSCOHADA' => [Referentiel::Syscohada], 'SYCEBNL' => [Referentiel::Sycebnl]];
    }

    #[DataProvider('referentiels')]
    public function test_suivi_realise_et_budget_par_compte_et_par_mois(Referentiel $referentiel): void
    {
        $this->preparer($referentiel);

        // Budget sur le regroupement 605 (eau, électricité) et sur le produit.
        $this->budgeter('605', [1 => '100 000', 2 => '100 000', 3 => '100 000'])->assertSessionHasNoErrors();
        $this->budgeter('produit', [1 => '500 000', 2 => '500 000'])->assertSessionHasNoErrors();

        $this->ecriture('2026-01-10', [['6051', 40000, 0], ['5211', 0, 40000]]);
        $this->ecriture('2026-01-20', [['6052', 70000, 0], ['5211', 0, 70000]]);
        $this->ecriture('2026-02-05', [['5211', 450000, 0], ['produit', 0, 450000]]);
        $this->ecriture('2026-02-06', [['6222', 80000, 0], ['5211', 0, 80000]]);
        // Avoir sur charge : vient en moins.
        $this->ecriture('2026-02-10', [['5211', 5000, 0], ['6051', 0, 5000]]);
        // Brouillard : ignoré par défaut.
        $this->ecriture('2026-03-01', [['6051', 99000, 0], ['5211', 0, 99000]], valider: false);

        $suivi = app(SuiviBudgetaire::class)->handle($this->exercice, aujourdhui: CarbonImmutable::parse('2026-02-15'));

        $charges = collect($suivi['lignes'])->firstWhere('numero', '605');
        $this->assertSame([10000000, 10000000, 10000000], array_slice($charges['budget'], 0, 3));
        $this->assertSame([11000000, -500000, 0], array_slice($charges['realise'], 0, 3));
        $this->assertSame(30000000, $charges['total_budget']);
        $this->assertSame(10500000, $charges['total_realise']);
        // Janvier et février sont entamés au 15 février.
        $this->assertSame(20000000, $charges['budget_a_date']);
        $this->assertSame('2026-02-28', $suivi['a_date']);

        $produit = collect($suivi['lignes'])->firstWhere('classe', 7);
        $this->assertSame(45000000, $produit['total_realise']);
        $this->assertSame(100000000, $suivi['totaux'][7]['budget']);

        // Le loyer (6222) n'est pas budgété.
        $this->assertSame(8000000, $suivi['hors_budget'][6]);

        $avecBrouillard = app(SuiviBudgetaire::class)->handle($this->exercice, brouillard: true);
        $this->assertSame(9900000, collect($avecBrouillard['lignes'])->firstWhere('numero', '605')['realise'][2]);
    }

    public function test_la_page_affiche_le_suivi_en_unites(): void
    {
        $this->preparer();
        $this->budgeter('6222', [1 => '150 000'])->assertRedirect(route('budget.index', ['exercice' => $this->exercice->id]));
        $this->ecriture('2026-01-03', [['6222', 150000, 0], ['5211', 0, 150000]]);

        $this->actingAs($this->user)->get(route('budget.index'))
            ->assertInertia(fn (Assert $page) => $page->component('budget/Index')
                ->where('exercice', $this->exercice->id)
                ->has('suivi.periodes', 12)
                ->where('suivi.lignes.0.numero', '6222')
                ->where('suivi.lignes.0.classe', 6)
                ->where('suivi.lignes.0.compte_id', $this->compteId('6222'))
                ->where('suivi.lignes.0.total_budget', 150000)
                ->where('suivi.lignes.0.realise.0', 150000)
                ->where('suivi.totaux.6.budget', 150000)
                ->where('peutModifier', true));
    }

    public function test_enregistrer_remplace_le_budget_et_ignore_les_mois_vides(): void
    {
        $this->preparer();
        $this->budgeter('6222', [1 => '100 000', 2 => '100 000']);
        $this->budgeter('6222', [1 => '120 000', 2 => '', 3 => '0']);

        $this->assertSame(['120000.00'], Budget::pluck('montant')->all());
    }

    public function test_comptes_refuses(): void
    {
        $this->preparer();
        $this->budgeter('5211', [1 => '1 000'])->assertSessionHasErrors('compte_id');

        $this->budgeter('62', [1 => '1 000'])->assertSessionHasNoErrors();
        // 6222 est couvert par 62 : le réalisé serait compté deux fois.
        $this->budgeter('6222', [1 => '1 000'])->assertSessionHasErrors('compte_id');
        $this->budgeter('6', [1 => '1 000'])->assertSessionHasErrors('compte_id');

        $this->budgeter('6222', [1 => 'abc'])->assertSessionHasErrors('montants.*');

        // Mois d'un autre exercice.
        $autre = app(CreerExercice::class)->handle($this->organisation, '2027', Carbon::parse('2027-01-01'), Carbon::parse('2027-12-31'));
        $this->actingAs($this->user)->post(route('budget.store'), [
            'exercice_id' => $this->exercice->id,
            'compte_id' => $this->compteId('6051'),
            'montants' => [$autre->periodes()->value('id') => '1 000'],
        ])->assertSessionHasErrors('montants');

        $this->assertSame(1, Budget::count());
    }

    public function test_supprimer_le_budget_d_un_compte(): void
    {
        $this->preparer();
        $this->budgeter('6222', [1 => '100 000', 2 => '100 000']);

        $this->actingAs($this->user)
            ->delete(route('budget.destroy', [$this->exercice, $this->compteId('6222')]))
            ->assertRedirect();

        $this->assertSame(0, Budget::count());
    }

    public function test_reprendre_le_realise_precedent_avec_variation(): void
    {
        $this->preparer();
        $this->ecriture('2026-03-15', [['6222', 100000, 0], ['5211', 0, 100000]]);
        $this->ecriture('2026-04-15', [['5211', 300000, 0], ['produit', 0, 300000]]);
        $suivant = app(CreerExercice::class)->handle($this->organisation, '2027', Carbon::parse('2027-01-01'), Carbon::parse('2027-12-31'));

        $this->actingAs($this->user)->post(route('budget.reprendre', $suivant), ['variation' => 10])->assertSessionHasNoErrors();

        $budgets = Budget::with('periode', 'compte')->get();
        $this->assertCount(2, $budgets);
        $loyer = $budgets->firstWhere('compte.numero', '6222');
        $this->assertSame('110000.00', $loyer->montant);
        $this->assertSame(3, $loyer->periode->numero);
        $this->assertSame($suivant->id, $loyer->exercice_id);
        $this->assertSame('330000.00', $budgets->firstWhere('compte.numero', '7011')->montant);

        // Pas d'exercice précédent pour 2026.
        $this->actingAs($this->user)->post(route('budget.reprendre', $this->exercice))->assertSessionHasErrors('exercice');
    }

    public function test_droits_et_cloisonnement(): void
    {
        $this->preparer();
        $this->budgeter('6222', [1 => '100 000']);

        $lecteur = User::factory()->create();
        $this->organisation->users()->attach($lecteur, ['role' => RoleOrganisation::Lecteur->value]);
        $lecteur->switchOrganisation($this->organisation);

        $this->actingAs($lecteur)->get(route('budget.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('peutModifier', false));
        $this->actingAs($lecteur)->delete(route('budget.destroy', [$this->exercice, $this->compteId('6222')]))->assertForbidden();

        $intrus = User::factory()->create();
        Organisation::factory()->avecMembre($intrus)->create();
        $this->actingAs($intrus)->delete(route('budget.destroy', [$this->exercice, $this->compteId('6222')]))->assertNotFound();
        $this->actingAs($intrus)->post(route('budget.reprendre', $this->exercice))->assertNotFound();

        $this->assertSame(1, Budget::count());
    }
}
