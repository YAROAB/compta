<?php

namespace Tests\Feature\Comptabilite;

use App\Actions\Comptabilite\ChargerPlanComptable;
use App\Actions\Comptabilite\CreerExercice;
use App\Actions\Comptabilite\CreerJournauxParDefaut;
use App\Actions\Comptabilite\CreerTaxesParDefaut;
use App\Actions\Comptabilite\ValiderEcriture;
use App\Enums\RegimeFiscal;
use App\Models\Ecriture;
use App\Models\Exercice;
use App\Models\Organisation;
use App\Models\Periode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class DeclarationsMensuellesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Organisation $organisation;

    private Exercice $exercice;

    private function preparer(bool $sycebnl = false): void
    {
        $this->user = User::factory()->create();
        $fabrique = Organisation::factory()->avecMembre($this->user);
        $this->organisation = ($sycebnl ? $fabrique->sycebnl() : $fabrique)->create();
        app(ChargerPlanComptable::class)->handle($this->organisation);
        app(CreerJournauxParDefaut::class)->handle($this->organisation);
        app(CreerTaxesParDefaut::class)->handle($this->organisation);
        $this->exercice = app(CreerExercice::class)->handle($this->organisation, '2026', Carbon::parse('2026-01-01'), Carbon::parse('2026-12-31'));
    }

    private function compte(string $numero): int
    {
        return $this->organisation->comptes()->where('numero', $numero)->value('id');
    }

    private function taxe(string $code): int
    {
        return $this->organisation->taxes()->where('code', $code)->value('id');
    }

    private function mois(int $numero): Periode
    {
        return $this->exercice->periodes()->where('numero', $numero)->firstOrFail();
    }

    private function saisir(string $journal, string $date, array $lignes, bool $valider = true): Ecriture
    {
        $this->actingAs($this->user)->post(route('ecritures.store'), [
            'journal_id' => $this->organisation->journaux()->where('code', $journal)->value('id'),
            'date' => $date,
            'libelle' => "Pièce du $date",
            'lignes' => $lignes,
        ])->assertSessionHasNoErrors();

        $ecriture = $this->organisation->ecritures()->latest('id')->firstOrFail();

        return $valider ? app(ValiderEcriture::class)->handle($ecriture, $this->user) : $ecriture;
    }

    private function vente(string $date, int $ht, bool $valider = true): void
    {
        $tva = intdiv($ht * 19, 100);

        $this->saisir('VE', $date, [
            ['compte_id' => $this->compte('4111'), 'debit' => $ht + $tva],
            ['compte_id' => $this->compte('7011'), 'credit' => $ht],
            ['compte_id' => $this->compte('4431'), 'credit' => $tva, 'taxe_id' => $this->taxe('TVA19'), 'base_taxe' => $ht],
        ], $valider);
    }

    private function achat(string $date, int $ht): void
    {
        $tva = intdiv($ht * 19, 100);

        $this->saisir('AC', $date, [
            ['compte_id' => $this->compte('6011'), 'debit' => $ht],
            ['compte_id' => $this->compte('4452'), 'debit' => $tva, 'taxe_id' => $this->taxe('TVA19'), 'base_taxe' => $ht],
            ['compte_id' => $this->compte('4011'), 'credit' => $ht + $tva],
        ]);
    }

    /**
     * Salaire brut avec impôt retenu (4472) à reverser.
     */
    private function salaire(string $date, int $brut, int $retenue): void
    {
        $this->saisir('OD', $date, [
            ['compte_id' => $this->compte('6611'), 'debit' => $brut],
            ['compte_id' => $this->compte('422'), 'credit' => $brut - $retenue],
            ['compte_id' => $this->compte('4472'), 'credit' => $retenue],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function declarations(int $mois): array
    {
        $reponse = $this->actingAs($this->user)->get(route('declarations.index', ['periode' => $this->mois($mois)->id]))->assertOk();
        $reponse->assertInertia(fn ($page) => $page->component('declarations/Index'));
        $resultat = $reponse->viewData('page')['props']['resultat'];

        return [
            'total' => $resultat['total'],
            'echeance' => $resultat['echeance'],
            ...collect($resultat['declarations'])->keyBy('code')->all(),
        ];
    }

    public function test_les_declarations_du_mois_syscohada(): void
    {
        $this->preparer();
        $this->vente('2026-02-10', 1000000);
        $this->achat('2026-02-12', 200000);
        $this->salaire('2026-02-28', 500000, 40000);
        // Reversement de la retenue de janvier : ne réduit pas les retenues du mois.
        $this->saisir('BQ', '2026-02-14', [
            ['compte_id' => $this->compte('4472'), 'debit' => 30000],
            ['compte_id' => $this->compte('5211'), 'credit' => 30000],
        ]);
        // Hors du mois ou au brouillard : ignorés.
        $this->vente('2026-01-20', 300000);
        $this->vente('2026-02-25', 700000, valider: false);

        $d = $this->declarations(2);

        $this->assertSame('2026-03-15', $d['echeance']);

        $this->assertTrue($d['tva']['applicable']);
        $this->assertEquals(152000, $d['tva']['a_payer']);
        $this->assertEquals(1000000, $d['tva']['lignes'][0]['base']);

        $this->assertEquals(40000, $d['retenues']['a_payer']);
        $this->assertSame('4472', $d['retenues']['lignes'][0]['compte']);

        $this->assertTrue($d['isb']['applicable']);
        $this->assertEquals(1000000, $d['isb']['lignes'][0]['base']);
        $this->assertEquals(10000, $d['isb']['a_payer']);
        $this->assertNotEmpty($d['isb']['a_confirmer']);

        $this->assertEquals(202000, $d['total']);
    }

    public function test_le_taux_d_acompte_est_parametrable(): void
    {
        $this->preparer();
        config(['fiscalite.isb.taux_acompte' => '0.50']);
        $this->vente('2026-03-10', 333333);

        // 333 333 × 0,5 % = 1 666,665, arrondi au franc.
        $this->assertEquals(1667, $this->declarations(3)['isb']['a_payer']);
    }

    public function test_le_credit_de_tva_ne_se_paie_pas(): void
    {
        $this->preparer();
        $this->achat('2026-04-05', 100000);

        $tva = $this->declarations(4)['tva'];

        $this->assertEquals(0, $tva['a_payer']);
        $this->assertContains('Crédit de TVA à reporter', array_column($tva['lignes'], 'libelle'));
    }

    public function test_pas_d_acompte_au_regime_synthetique_ni_de_tva_sans_assujettissement(): void
    {
        $this->preparer();
        $this->organisation->update(['regime_fiscal' => RegimeFiscal::Synthetique, 'assujetti_tva' => false]);
        $this->vente('2026-05-10', 100000);

        $d = $this->declarations(5);

        $this->assertFalse($d['isb']['applicable']);
        $this->assertFalse($d['tva']['applicable']);
        $this->assertEquals(0, $d['total']);
    }

    public function test_une_association_sycebnl_declare_ses_retenues(): void
    {
        $this->preparer(sycebnl: true);
        $this->salaire('2026-06-30', 300000, 15000);

        $d = $this->declarations(6);

        $this->assertFalse($d['tva']['applicable']);
        $this->assertFalse($d['isb']['applicable']);
        $this->assertEquals(15000, $d['retenues']['a_payer']);
        $this->assertEquals(15000, $d['total']);
    }

    public function test_le_mois_d_une_autre_organisation_est_ignore(): void
    {
        $this->preparer();
        $autre = Organisation::factory()->create();
        $exercice = app(CreerExercice::class)->handle($autre, '2026', Carbon::parse('2026-01-01'), Carbon::parse('2026-12-31'));
        $periode = $exercice->periodes()->firstOrFail();

        $this->actingAs($this->user)->get(route('declarations.index', ['periode' => $periode->id]))->assertOk()
            ->assertInertia(fn ($page) => $page->component('declarations/Index')
                ->where('periode.id', fn ($id) => $id !== $periode->id));
    }
}
