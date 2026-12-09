<?php

namespace Tests\Feature\Comptabilite;

use App\Actions\Comptabilite\ChargerPlanComptable;
use App\Actions\Comptabilite\CreerExercice;
use App\Actions\Comptabilite\CreerJournauxParDefaut;
use App\Actions\Comptabilite\CreerTaxesParDefaut;
use App\Actions\Comptabilite\ValiderEcriture;
use App\Models\Ecriture;
use App\Models\Exercice;
use App\Models\Organisation;
use App\Models\Periode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class TvaTest extends TestCase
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

    private function vente(string $date, int $ht, string $taxe, int $taux): Ecriture
    {
        $tva = intdiv($ht * $taux, 100);

        return $this->saisir('VE', $date, [
            ['compte_id' => $this->compte('4111'), 'debit' => $ht + $tva],
            ['compte_id' => $this->compte('7011'), 'credit' => $ht],
            ['compte_id' => $this->compte('4431'), 'credit' => $tva, 'taxe_id' => $this->taxe($taxe), 'base_taxe' => $ht],
        ]);
    }

    private function achat(string $date, int $ht): Ecriture
    {
        $tva = intdiv($ht * 19, 100);

        return $this->saisir('AC', $date, [
            ['compte_id' => $this->compte('6011'), 'debit' => $ht],
            ['compte_id' => $this->compte('4452'), 'debit' => $tva, 'taxe_id' => $this->taxe('TVA19'), 'base_taxe' => $ht],
            ['compte_id' => $this->compte('4011'), 'credit' => $ht + $tva],
        ]);
    }

    public function test_les_codes_tva_par_defaut(): void
    {
        $this->assertSame(['EXO', 'TVA10', 'TVA19'], $this->organisation->taxes()->orderBy('code')->pluck('code')->all());
        // Le taux réduit n'est pas actif tant que son champ n'est pas confirmé.
        $this->assertFalse($this->organisation->taxes()->where('code', 'TVA10')->value('actif'));
        $this->assertSame('exonere', $this->organisation->taxes()->where('code', 'EXO')->value('categorie'));
        $this->assertSame($this->compte('4431'), $this->organisation->taxes()->where('code', 'TVA19')->value('compte_collecte_id'));
    }

    public function test_la_declaration_du_mois(): void
    {
        $this->organisation->taxes()->where('code', 'TVA10')->update(['actif' => true]);
        $this->vente('2026-11-10', 100000, 'TVA19', 19);
        $this->vente('2026-11-15', 10000, 'TVA10', 10);
        $this->achat('2026-11-12', 50000);
        $this->vente('2026-12-02', 999999, 'TVA19', 19);

        $this->actingAs($this->user)->get(route('tva.index', ['periode' => $this->mois(11)->id]))->assertOk()
            ->assertInertia(fn ($page) => $page->component('tva/Index')
                ->where('declaration.total_collectee', 20000)
                ->where('declaration.total_deductible', 9500)
                ->where('declaration.a_payer', 10500)
                ->where('declaration.credit_a_reporter', 0)
                ->where('declaration.non_ventile', 0)
                ->where('declaration.par_taux.0.code', 'TVA10')
                ->where('declaration.par_taux.0.base', 10000)
                ->where('declaration.par_taux.1.base', 100000)
                ->where('declaration.par_taux.1.montant', 19000));
    }

    public function test_liquider_puis_reporter_le_credit(): void
    {
        // Octobre : achats seuls, crédit de TVA.
        $this->achat('2026-10-05', 50000);
        $this->actingAs($this->user)->post(route('tva.liquider', $this->mois(10)))->assertSessionHasNoErrors();
        $octobre = $this->organisation->ecritures()->where('cle_nature', '2026-10')->firstOrFail();
        $this->assertSame('2026-10-31', $octobre->date->toDateString());
        app(ValiderEcriture::class)->handle($octobre, $this->user);

        $this->assertSame(
            [['4452', '0.00', '9500.00'], ['4449', '9500.00', '0.00']],
            $octobre->lignes()->with('compte')->get()->map(fn ($l) => [$l->compte->numero, $l->debit, $l->credit])->all(),
        );

        // Novembre : le crédit d'octobre vient en déduction.
        $this->vente('2026-11-10', 100000, 'TVA19', 19);
        $this->achat('2026-11-12', 50000);

        $this->actingAs($this->user)->get(route('tva.index', ['periode' => $this->mois(11)->id]))
            ->assertInertia(fn ($page) => $page
                ->where('declaration.credit_anterieur', 9500)
                ->where('declaration.a_payer', 0)
                ->where('declaration.credit_a_reporter', 0));

        $this->actingAs($this->user)->post(route('tva.liquider', $this->mois(11)))->assertSessionHasNoErrors();
        $novembre = $this->organisation->ecritures()->where('cle_nature', '2026-11')->firstOrFail();
        app(ValiderEcriture::class)->handle($novembre, $this->user);

        $this->assertSame(
            [['4431', '19000.00', '0.00'], ['4452', '0.00', '9500.00'], ['4449', '0.00', '9500.00']],
            $novembre->lignes()->with('compte')->get()->map(fn ($l) => [$l->compte->numero, $l->debit, $l->credit])->all(),
        );

        // La liquidation validée ne fausse pas la déclaration du mois.
        $this->actingAs($this->user)->get(route('tva.index', ['periode' => $this->mois(11)->id]))
            ->assertInertia(fn ($page) => $page
                ->where('declaration.total_collectee', 19000)
                ->where('liquidation.numero', 'OD-00002'));

        $this->actingAs($this->user)->post(route('tva.liquider', $this->mois(11)))
            ->assertSessionHasErrors(['liquidation' => 'La TVA de ce mois est déjà liquidée.']);
    }

    public function test_rien_a_liquider(): void
    {
        $this->actingAs($this->user)->post(route('tva.liquider', $this->mois(11)))
            ->assertSessionHasErrors(['liquidation' => 'Aucune TVA à liquider sur ce mois.']);
    }

    public function test_une_ligne_de_tva_est_controlee(): void
    {
        $base = [
            'journal_id' => $this->organisation->journaux()->where('code', 'VE')->value('id'),
            'date' => '2026-11-10',
            'libelle' => 'Vente',
        ];

        $this->actingAs($this->user)->post(route('ecritures.store'), [...$base, 'lignes' => [
            ['compte_id' => $this->compte('4111'), 'debit' => 119000],
            ['compte_id' => $this->compte('7011'), 'credit' => 119000, 'taxe_id' => $this->taxe('TVA19'), 'base_taxe' => 100000],
        ]])->assertSessionHasErrors(['lignes.1.taxe_id' => 'La TVA se saisit sur le compte de TVA de ce code.']);

        $this->actingAs($this->user)->post(route('ecritures.store'), [...$base, 'lignes' => [
            ['compte_id' => $this->compte('4111'), 'debit' => 19000],
            ['compte_id' => $this->compte('4431'), 'credit' => 19000, 'taxe_id' => $this->taxe('TVA19')],
        ]])->assertSessionHasErrors(['lignes.1.taxe_id' => 'Indiquez la base hors taxe de cette TVA.']);
    }

    public function test_la_contre_passation_annule_aussi_la_base(): void
    {
        $vente = $this->vente('2026-11-10', 100000, 'TVA19', 19);
        $this->actingAs($this->user)->post(route('ecritures.contrepasser', $vente), ['date' => '2026-11-20']);
        app(ValiderEcriture::class)->handle($vente->fresh()->contrepassation, $this->user);

        $this->actingAs($this->user)->get(route('tva.index', ['periode' => $this->mois(11)->id]))
            ->assertInertia(fn ($page) => $page
                ->where('declaration.total_collectee', 0)
                ->where('declaration.par_taux.0.base', 0));
    }

    public function test_modifier_un_code_tva(): void
    {
        $taxe = $this->organisation->taxes()->where('code', 'TVA10')->firstOrFail();

        $this->actingAs($this->user)->put(route('taxes.update', $taxe), [
            'code' => 'TVA10', 'libelle' => 'TVA réduite', 'taux' => '10,5', 'categorie' => 'reduit',
            'date_debut' => '2026-01-01', 'reference_legale' => 'Loi de finances 2026',
            'compte_collecte_id' => $this->compte('4432'), 'compte_deductible_id' => $this->compte('4452'),
        ])->assertSessionHasNoErrors();

        $this->assertSame('10.50', $taxe->fresh()->taux);
        $this->assertSame('2026-01-01', $taxe->fresh()->date_debut->toDateString());

        // Exonéré : taux nul obligatoire.
        $this->actingAs($this->user)->post(route('taxes.store'), [
            'code' => 'EXO2', 'libelle' => 'Exonération', 'taux' => '5', 'categorie' => 'exonere',
            'compte_collecte_id' => $this->compte('4431'), 'compte_deductible_id' => $this->compte('4452'),
        ])->assertSessionHasErrors('taux');

        $this->actingAs($this->user)->post(route('taxes.store'), [
            'code' => 'TVA5', 'libelle' => 'TVA 5 %', 'taux' => '5', 'categorie' => 'reduit',
            'compte_collecte_id' => $this->compte('7011'), 'compte_deductible_id' => $this->compte('4452'),
        ])->assertSessionHasErrors('compte_collecte_id');
    }

    public function test_une_organisation_non_assujettie_n_a_pas_de_tva(): void
    {
        $this->organisation->update(['assujetti_tva' => false]);

        $this->actingAs($this->user)->get(route('tva.index'))
            ->assertInertia(fn ($page) => $page->where('assujetti', false)->where('declaration', null));
        $this->actingAs($this->user)->get(route('ecritures.create'))
            ->assertInertia(fn ($page) => $page->where('taxes', []));
    }

    public function test_un_code_ne_s_applique_que_pendant_sa_periode(): void
    {
        $this->organisation->taxes()->where('code', 'TVA19')->update(['date_fin' => '2026-06-30']);

        $this->actingAs($this->user)->post(route('ecritures.store'), [
            'journal_id' => $this->organisation->journaux()->where('code', 'VE')->value('id'),
            'date' => '2026-07-01',
            'libelle' => 'Vente',
            'lignes' => [
                ['compte_id' => $this->compte('4111'), 'debit' => 119],
                ['compte_id' => $this->compte('7011'), 'credit' => 100],
                ['compte_id' => $this->compte('4431'), 'credit' => 19, 'taxe_id' => $this->taxe('TVA19'), 'base_taxe' => 100],
            ],
        ])->assertSessionHasErrors('lignes.2.taxe_id');
    }

    public function test_les_operations_exonerees_sont_declarees_sans_tva(): void
    {
        $this->saisir('VE', '2026-11-05', [
            ['compte_id' => $this->compte('4111'), 'debit' => 50000],
            ['compte_id' => $this->compte('7011'), 'credit' => 50000, 'taxe_id' => $this->taxe('EXO'), 'base_taxe' => 50000],
        ]);

        // La base exonérée est le montant de la ligne hors taxe.
        $this->actingAs($this->user)->post(route('ecritures.store'), [
            'journal_id' => $this->organisation->journaux()->where('code', 'VE')->value('id'),
            'date' => '2026-11-06',
            'libelle' => 'Vente',
            'lignes' => [
                ['compte_id' => $this->compte('4111'), 'debit' => 100, 'taxe_id' => $this->taxe('EXO'), 'base_taxe' => 100],
                ['compte_id' => $this->compte('7011'), 'credit' => 100, 'taxe_id' => $this->taxe('EXO'), 'base_taxe' => 90],
            ],
        ])->assertSessionHasErrors(['lignes.0.taxe_id', 'lignes.1.taxe_id']);

        $this->actingAs($this->user)->get(route('tva.index', ['periode' => $this->mois(11)->id]))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('declaration.exonerees.0.code', 'EXO')
                ->where('declaration.exonerees.0.ventes', 50000)
                ->where('declaration.total_collectee', 0)
                ->where('declaration.par_taux', []));
    }
}
