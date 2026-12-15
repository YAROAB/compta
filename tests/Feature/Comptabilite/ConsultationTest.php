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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ConsultationTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Organisation $organisation;

    private Tiers $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->organisation = Organisation::factory()->avecMembre($this->user)->create();
        app(ChargerPlanComptable::class)->handle($this->organisation);
        app(CreerJournauxParDefaut::class)->handle($this->organisation);
        app(CreerExercice::class)->handle($this->organisation, '2026', Carbon::parse('2026-01-01'), Carbon::parse('2026-12-31'));

        $this->client = $this->organisation->tiers()->create([
            'type' => 'client', 'code' => 'CLI0001', 'nom' => 'Boutique Kaocen', 'compte_id' => $this->compte('4111'),
        ]);

        // À-nouveaux, vente à crédit, encaissement, et un brouillard.
        $this->ecriture('AN', '2026-01-01', [['1013', 0, 500000], ['5711', 500000, 0]]);
        $this->ecriture('VE', '2026-02-10', [['4111', 119000, 0, true], ['7011', 0, 100000], ['4431', 0, 19000]]);
        $this->ecriture('CA', '2026-03-05', [['5711', 119000, 0], ['4111', 0, 119000, true]]);
        $this->ecriture('CA', '2026-03-20', [['5711', 1000, 0], ['7011', 0, 1000]], valider: false);
    }

    private function compte(string $numero): int
    {
        return $this->organisation->comptes()->where('numero', $numero)->value('id');
    }

    /**
     * @param  list<array{0: string, 1: int, 2: int, 3?: bool}>  $lignes  compte, débit, crédit (unités), tiers client
     */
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

    private function ligne(string $compte, string $date): LigneEcriture
    {
        return LigneEcriture::where('compte_id', $this->compte($compte))
            ->whereHas('ecriture', fn ($q) => $q->whereDate('date', $date))
            ->firstOrFail();
    }

    public function test_la_balance_sur_l_exercice(): void
    {
        $this->actingAs($this->user)->get(route('balance'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('consultation/Balance')
                ->where('total.ouverture_debit', 500000)
                ->where('total.ouverture_credit', 500000)
                ->where('total.debit', 238000)
                ->where('total.credit', 238000)
                ->where('total.solde_debit', 619000)
                ->where('total.solde_credit', 619000)
                ->where('classes.0.classe', 1)
                ->where('classes.2.comptes.0.numero', '5711')
                ->where('classes.2.comptes.0.solde_debit', 619000));
    }

    public function test_la_balance_d_une_periode_reporte_les_mois_anterieurs_en_ouverture(): void
    {
        $this->actingAs($this->user)->get(route('balance', ['du' => '2026-03-01', 'au' => '2026-03-31']))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('filtres.du', '2026-03-01')
                ->where('classes.1.comptes.0.numero', '4111')
                ->where('classes.1.comptes.0.ouverture_debit', 119000)
                ->where('classes.1.comptes.0.credit', 119000)
                ->where('classes.1.comptes.0.solde_debit', 0));
    }

    public function test_le_brouillard_n_est_inclus_que_sur_demande(): void
    {
        $this->actingAs($this->user)->get(route('balance', ['brouillard' => 1]))
            ->assertInertia(fn ($page) => $page->where('total.debit', 239000));
    }

    public function test_le_grand_livre_d_un_compte_avec_solde_progressif(): void
    {
        $this->actingAs($this->user)->get(route('grand-livre', ['compte' => $this->compte('5711')]))->assertOk()
            ->assertInertia(fn ($page) => $page->component('consultation/GrandLivre')
                ->where('compte.numero', '5711')
                ->where('releve.ouverture', 500000)
                ->has('releve.lignes', 1)
                ->where('releve.lignes.0.numero', 'CA-00001')
                ->where('releve.lignes.0.solde', 619000)
                ->where('releve.solde', 619000));
    }

    public function test_les_exports_csv(): void
    {
        $balance = $this->actingAs($this->user)->get(route('balance.export'))->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $balance);
        $this->assertStringContainsString('5711;"Caisse en monnaie nationale";500000;;119000;0;619000;', $balance);
        $this->assertStringContainsString('TOTAL;;500000;500000;238000;238000;619000;619000', $balance);

        $grandLivre = $this->actingAs($this->user)->get(route('grand-livre.export', ['compte' => $this->compte('4111')]))->assertOk()->streamedContent();
        $this->assertStringContainsString('VE-00001', $grandLivre);
        $this->assertStringContainsString('CLI0001', $grandLivre);
    }

    public function test_lettrer_une_facture_et_son_reglement(): void
    {
        $facture = $this->ligne('4111', '2026-02-10');
        $reglement = $this->ligne('4111', '2026-03-05');

        $this->actingAs($this->user)->get(route('lettrage.index'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('consultation/Lettrage')
                ->where('filtres.compte', $this->compte('4111'))
                ->has('lignes', 2));

        $this->actingAs($this->user)->post(route('lettrage.store'), ['lignes' => [$facture->id, $reglement->id]])->assertSessionHasNoErrors();

        $this->assertSame('AA', $facture->fresh()->lettrage);
        $this->assertSame('AA', $reglement->fresh()->lettrage);

        $this->actingAs($this->user)->get(route('lettrage.index'))
            ->assertInertia(fn ($page) => $page->has('lignes', 0));

        $this->actingAs($this->user)->delete(route('lettrage.destroy', [$this->compte('4111'), 'AA']))->assertSessionHasNoErrors();
        $this->assertNull($facture->fresh()->lettrage);
    }

    public function test_interroger_un_compte_non_lettrable(): void
    {
        $facture = $this->ligne('4111', '2026-02-10');
        $reglement = $this->ligne('4111', '2026-03-05');
        $this->actingAs($this->user)->post(route('lettrage.store'), ['lignes' => [$facture->id, $reglement->id]]);

        // La caisse se consulte, avec ses totaux, mais ne se lettre pas.
        $this->actingAs($this->user)->get(route('lettrage.index', ['compte' => $this->compte('5711')]))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('compte.numero', '5711')
                ->where('compte.lettrable', false)
                ->where('peutLettrer', false)
                ->where('tronque', false)
                ->where('totaux.debit', fn ($debit) => $debit > 0)
                ->has('lignes.0.debit')
                ->has('lignes.0.credit'));

        // Les trois vues d'un compte lettré.
        $vue = fn (?string $etat) => $this->actingAs($this->user)
            ->get(route('lettrage.index', array_filter(['compte' => $this->compte('4111'), 'etat' => $etat])));

        $vue(null)->assertInertia(fn ($page) => $page->has('lignes', 0)->where('filtres.etat', 'non')->where('peutLettrer', true));
        $vue('toutes')->assertInertia(fn ($page) => $page->has('lignes', 2)->where('totaux.debit', 119000)->where('totaux.credit', 119000));
        $vue('lettrees')->assertInertia(fn ($page) => $page->has('lignes', 2)->where('lignes.0.lettrage', 'AA'));
    }

    public function test_un_lettrage_desequilibre_ou_sur_brouillard_est_refuse(): void
    {
        $this->ecriture('CA', '2026-04-05', [['5711', 50000, 0], ['4111', 0, 50000, true]]);
        $facture = $this->ligne('4111', '2026-02-10');
        $acompte = $this->ligne('4111', '2026-04-05');

        $this->actingAs($this->user)->post(route('lettrage.store'), ['lignes' => [$facture->id, $acompte->id]])
            ->assertSessionHasErrors(['lignes' => 'Les lignes ne se soldent pas : écart de 69 000,00.']);

        $brouillard = $this->ligne('5711', '2026-03-20');
        $this->actingAs($this->user)->post(route('lettrage.store'), ['lignes' => [$facture->id, $brouillard->id]])
            ->assertSessionHasErrors('lignes');
    }

    public function test_le_lettrage_ne_touche_pas_l_intangibilite(): void
    {
        $ids = [$this->ligne('4111', '2026-02-10')->id, $this->ligne('4111', '2026-03-05')->id];

        $this->assertSame('AA', app(Lettrer::class)->handle($this->organisation, $ids));
    }

    public function test_les_codes_de_lettrage_se_suivent(): void
    {
        $this->assertSame('AA', Lettrer::versCode(0));
        $this->assertSame('AB', Lettrer::versCode(1));
        $this->assertSame('ZZ', Lettrer::versCode(675));
        $this->assertSame('AAA', Lettrer::versCode(676));

        foreach ([0, 25, 26, 675, 676, 1000, 18251] as $n) {
            $this->assertSame($n, Lettrer::versNombre(Lettrer::versCode($n)));
        }
    }

    public function test_un_autre_utilisateur_ne_lettre_pas_mes_lignes(): void
    {
        $autre = User::factory()->create();
        Organisation::factory()->avecMembre($autre)->create();
        $ids = [$this->ligne('4111', '2026-02-10')->id, $this->ligne('4111', '2026-03-05')->id];

        $this->actingAs($autre)->post(route('lettrage.store'), ['lignes' => $ids])->assertSessionHasErrors('lignes');
        $this->actingAs($autre)->delete(route('lettrage.destroy', [$this->compte('4111'), 'AA']))->assertNotFound();
    }

    public function test_le_lettrage_se_parametre_par_compte_de_detail(): void
    {
        $compte = $this->organisation->comptes()->where('numero', '4111')->firstOrFail();
        $facture = $this->ligne('4111', '2026-02-10');
        $reglement = $this->ligne('4111', '2026-03-05');
        $this->actingAs($this->user)->post(route('lettrage.store'), ['lignes' => [$facture->id, $reglement->id]]);

        // Retirer le lettrage d'un compte qui a des lignes lettrées est refusé.
        $this->actingAs($this->user)->put(route('comptes.update', $compte), ['libelle' => $compte->libelle, 'lettrable' => false])
            ->assertSessionHasErrors('lettrable');

        // Un compte de regroupement n'est pas lettrable.
        $regroupement = $this->organisation->comptes()->where('numero', '411')->firstOrFail();
        $this->actingAs($this->user)->put(route('comptes.update', $regroupement), ['libelle' => $regroupement->libelle, 'lettrable' => true])
            ->assertSessionHasErrors('lettrable');

        // Un compte de détail se rend lettrable : il apparaît dans le lettrage.
        $divers = $this->organisation->comptes()->where('numero', '4721')->firstOrFail();
        $this->assertFalse($divers->lettrable);
        $this->actingAs($this->user)->put(route('comptes.update', $divers), ['libelle' => $divers->libelle, 'lettrable' => true])
            ->assertSessionHasNoErrors();
        $this->assertTrue($divers->fresh()->lettrable);
    }
}
