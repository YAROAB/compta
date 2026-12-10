<?php

namespace Tests\Feature\Comptabilite;

use App\Actions\Comptabilite\ChargerPlanComptable;
use App\Actions\Comptabilite\CreerExercice;
use App\Actions\Comptabilite\CreerJournauxParDefaut;
use App\Actions\Comptabilite\EnregistrerEcriture;
use App\Actions\Comptabilite\Lettrer;
use App\Actions\Comptabilite\ValiderEcriture;
use App\Models\Ecriture;
use App\Models\LigneEcriture;
use App\Models\Organisation;
use App\Models\Tiers;
use App\Models\User;
use App\Queries\BalanceAgee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class BalanceAgeeTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Organisation $organisation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    private function organisation(bool $sycebnl = false): Organisation
    {
        $factory = Organisation::factory()->avecMembre($this->user);
        $this->organisation = ($sycebnl ? $factory->sycebnl() : $factory)->create(['ville' => 'Niamey', 'telephone' => '20 73 00 00']);
        app(ChargerPlanComptable::class)->handle($this->organisation);
        app(CreerJournauxParDefaut::class)->handle($this->organisation);
        app(CreerExercice::class)->handle($this->organisation, '2026', Carbon::parse('2026-01-01'), Carbon::parse('2026-12-31'));

        return $this->organisation;
    }

    private function compte(string $numero): int
    {
        return $this->organisation->comptes()->where('numero', $numero)->value('id');
    }

    private function tiers(string $type, string $code, string $nom, string $compte): Tiers
    {
        return $this->organisation->tiers()->create([
            'type' => $type, 'code' => $code, 'nom' => $nom, 'compte_id' => $this->compte($compte), 'telephone' => '96 00 00 00',
        ]);
    }

    /**
     * @param  list<array{0: string, 1: int, 2: int, 3?: Tiers}>  $lignes  compte, débit, crédit (unités), tiers
     */
    private function ecriture(string $journal, string $date, string $reference, array $lignes, bool $valider = true): Ecriture
    {
        $ecriture = app(EnregistrerEcriture::class)->handle($this->organisation, $this->user, [
            'journal_id' => $this->organisation->journaux()->where('code', $journal)->value('id'),
            'date' => Carbon::parse($date),
            'reference' => $reference,
            'libelle' => "Pièce $reference",
        ], array_map(fn ($l) => [
            'compte_id' => $this->compte($l[0]),
            'tiers_id' => isset($l[3]) ? $l[3]->id : null,
            'libelle' => null,
            'debit' => $l[1] * 100,
            'credit' => $l[2] * 100,
        ], $lignes));

        return $valider ? app(ValiderEcriture::class)->handle($ecriture, $this->user) : $ecriture;
    }

    private function ligneTiers(Ecriture $ecriture): LigneEcriture
    {
        return $ecriture->lignes()->whereNotNull('tiers_id')->firstOrFail();
    }

    /**
     * Client A : deux factures et un acompte non lettré ; client B : une
     * facture réglée et lettrée, et une récente ; un fournisseur ; un brouillard.
     *
     * @return array{0: Tiers, 1: Tiers, 2: Tiers}
     */
    private function jeuSyscohada(): array
    {
        $this->organisation();
        $a = $this->tiers('client', 'CLI0001', 'Boutique Kaocen', '4111');
        $b = $this->tiers('client', 'CLI0002', 'Pharmacie du Plateau', '4111');
        $f = $this->tiers('fournisseur', 'FRS0001', 'SONIDEP', '4011');

        $this->ecriture('VE', '2026-01-10', 'FA-001', [['4111', 100000, 0, $a], ['7011', 0, 100000]]);
        $this->ecriture('VE', '2026-05-20', 'FA-002', [['4111', 50000, 0, $a], ['7011', 0, 50000]]);
        $this->ecriture('CA', '2026-06-10', 'RG-001', [['5711', 30000, 0], ['4111', 0, 30000, $a]]);

        $facture = $this->ecriture('VE', '2026-02-01', 'FA-003', [['4111', 20000, 0, $b], ['7011', 0, 20000]]);
        $reglement = $this->ecriture('CA', '2026-03-01', 'RG-002', [['5711', 20000, 0], ['4111', 0, 20000, $b]]);
        app(Lettrer::class)->handle($this->organisation, [$this->ligneTiers($facture)->id, $this->ligneTiers($reglement)->id]);
        $this->ecriture('VE', '2026-06-25', 'FA-004', [['4111', 10000, 0, $b], ['7011', 0, 10000]]);

        $this->ecriture('AC', '2026-04-01', 'FF-001', [['6011', 80000, 0], ['4011', 0, 80000, $f]]);
        $this->ecriture('VE', '2026-06-28', 'FA-005', [['4111', 999000, 0, $a], ['7011', 0, 999000]], valider: false);

        return [$a, $b, $f];
    }

    public function test_les_creances_clients_par_anciennete_avec_imputation_des_reglements(): void
    {
        [$a, $b] = $this->jeuSyscohada();

        $this->actingAs($this->user)->get(route('balance-agee.index', ['arrete' => '2026-06-30']))->assertOk()
            ->assertInertia(fn ($page) => $page->component('consultation/BalanceAgee')
                ->where('filtres.nature', 'clients')
                ->has('tiers', 2)
                ->where('tiers.0.tiers_id', $a->id)
                ->where('tiers.0.total', 120000)
                // FA-001 (171 j) réduite de l'acompte à 70 000, FA-002 (41 j) intacte.
                ->where('tiers.0.tranches', [0, 50000, 0, 70000, 0])
                ->where('tiers.1.tiers_id', $b->id)
                ->where('tiers.1.tranches', [10000, 0, 0, 0, 0])
                ->where('totaux.total', 130000)
                ->where('totaux.tranches', [10000, 50000, 0, 70000, 0]));
    }

    public function test_les_dettes_fournisseurs(): void
    {
        [, , $f] = $this->jeuSyscohada();

        $this->actingAs($this->user)->get(route('balance-agee.index', ['nature' => 'fournisseurs', 'arrete' => '2026-06-30']))
            ->assertInertia(fn ($page) => $page
                ->has('tiers', 1)
                ->where('tiers.0.tiers_id', $f->id)
                ->where('tiers.0.tranches', [0, 0, 80000, 0, 0])
                ->where('totaux.total', 80000));
    }

    public function test_l_arrete_ignore_les_pieces_posterieures_et_les_lettrages_posterieurs(): void
    {
        [$a, $b] = $this->jeuSyscohada();

        // Au 15 février : FA-001 seule pour A ; FA-003 encore due pour B (lettrée plus tard).
        $this->actingAs($this->user)->get(route('balance-agee.index', ['arrete' => '2026-02-15']))
            ->assertInertia(fn ($page) => $page
                ->has('tiers', 2)
                ->where('tiers.0.tiers_id', $a->id)
                ->where('tiers.0.tranches', [0, 100000, 0, 0, 0])
                ->where('tiers.1.tiers_id', $b->id)
                ->where('tiers.1.tranches', [20000, 0, 0, 0, 0]));
    }

    public function test_les_tranches(): void
    {
        $this->assertSame(0, BalanceAgee::tranche(0));
        $this->assertSame(0, BalanceAgee::tranche(30));
        $this->assertSame(1, BalanceAgee::tranche(31));
        $this->assertSame(3, BalanceAgee::tranche(180));
        $this->assertSame(4, BalanceAgee::tranche(181));
        $this->assertSame(['0–30 j', '31–60 j', '61–90 j', '91–180 j', '+ de 180 j'], BalanceAgee::libellesTranches());
    }

    public function test_la_relance_d_un_client(): void
    {
        [$a] = $this->jeuSyscohada();

        $this->actingAs($this->user)->get(route('relances.show', [$a, 'arrete' => '2026-06-30']))->assertOk()
            ->assertInertia(fn ($page) => $page->component('consultation/Relance')
                ->where('total', 120000)
                ->where('niveau', 3)
                ->has('pieces', 2)
                ->where('pieces.0.reference', 'FA-001')
                ->where('pieces.0.reste', 70000)
                ->where('lettre.objet', 'Mise en demeure de payer')
                ->where('message', fn (string $m) => str_contains($m, 'Boutique Kaocen')
                    && str_contains($m, '120 000 FCFA')
                    && str_contains($m, 'FA-001 : 70 000 FCFA')
                    && str_contains($m, 'Contact : 20 73 00 00')));

        $this->actingAs($this->user)->get(route('relances.show', [$a, 'arrete' => '2026-06-30', 'niveau' => 1]))
            ->assertInertia(fn ($page) => $page->where('niveau', 1)->where('lettre.objet', 'Rappel de factures à régler'));
    }

    public function test_un_client_solde_n_a_pas_de_relance(): void
    {
        [, $b] = $this->jeuSyscohada();

        $this->actingAs($this->user)->get(route('relances.show', [$b, 'arrete' => '2026-03-31']))
            ->assertInertia(fn ($page) => $page->where('total', 0)->where('lettre', null)->where('message', null));
    }

    public function test_on_ne_relance_pas_le_client_d_une_autre_organisation(): void
    {
        [$a] = $this->jeuSyscohada();
        $autre = User::factory()->create();
        Organisation::factory()->avecMembre($autre)->create();

        $this->actingAs($autre)->get(route('relances.show', $a))->assertNotFound();
        $this->actingAs($autre)->get(route('balance-agee.index', ['arrete' => '2026-06-30']))
            ->assertInertia(fn ($page) => $page->has('tiers', 0));
    }

    public function test_sycebnl_les_creances_sur_usagers(): void
    {
        $this->organisation(sycebnl: true);
        $usager = $this->tiers('client', 'CLI0001', 'Centre de santé de Tillabéri', '412');

        $this->ecriture('VE', '2026-03-01', 'FA-001', [['412', 40000, 0, $usager], ['701', 0, 40000]]);
        $this->ecriture('CA', '2026-03-15', 'RG-001', [['571', 15000, 0], ['412', 0, 15000, $usager]]);

        $this->actingAs($this->user)->get(route('balance-agee.index', ['arrete' => '2026-06-30']))
            ->assertInertia(fn ($page) => $page
                ->has('tiers', 1)
                ->where('tiers.0.tiers_id', $usager->id)
                ->where('tiers.0.tranches', [0, 0, 0, 25000, 0]));
    }
}
