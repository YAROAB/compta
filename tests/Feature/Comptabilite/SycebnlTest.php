<?php

namespace Tests\Feature\Comptabilite;

use App\Actions\Comptabilite\ChargerPlanComptable;
use App\Actions\Comptabilite\CreerExercice;
use App\Actions\Comptabilite\CreerJournauxParDefaut;
use App\Actions\Comptabilite\EnregistrerEcriture;
use App\Actions\Comptabilite\ValiderEcriture;
use App\Etats\EtatsFinanciers;
use App\Etats\TablePassageSycebnl;
use App\Models\Ecriture;
use App\Models\Exercice;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class SycebnlTest extends TestCase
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

    /**
     * Dotation, cotisations, don, subvention d'un bailleur, mission,
     * achat de matériel et amortissement.
     */
    private function activite(): void
    {
        $this->ecriture('AN', '2026-01-01', [['1011', 0, 5000000], ['5211', 5000000, 0]]);
        $this->ecriture('OD', '2026-02-01', [['411', 200000, 0], ['701', 0, 200000]]);
        $this->ecriture('BQ', '2026-02-10', [['5211', 1000000, 0], ['7041', 0, 1000000]]);
        $this->ecriture('BQ', '2026-03-01', [['5211', 3000000, 0], ['713', 0, 3000000]]);
        $this->ecriture('BQ', '2026-04-01', [['6384', 500000, 0], ['5211', 0, 500000]]);
        $this->ecriture('BQ', '2026-05-01', [['2441', 1000000, 0], ['5211', 0, 1000000]]);
        $this->ecriture('OD', '2026-12-31', [['6813', 100000, 0], ['2844', 0, 100000]]);
    }

    private function poste(array $lignes, string $ref, string $champ = 'net'): float|int|null
    {
        return collect($lignes)->firstWhere('ref', $ref)[$champ];
    }

    public function test_le_plan_sycebnl_est_charge(): void
    {
        $comptes = $this->organisation->comptes()->pluck('libelle', 'numero');

        $this->assertGreaterThan(800, $comptes->count());
        $this->assertSame('Cotisations des adhérents', $comptes['701']);
        $this->assertSame('Dons', $comptes['7041']);
        $this->assertSame("Résultat net en instance d'affectation", $comptes['128']);
        $this->assertSame('Fonds affectés à un projet spécifique', $comptes['165']);
        $this->assertSame('Bénévolat', $comptes['914']);
        // Nomenclature du texte officiel (JO OHADA 2023).
        $this->assertSame('Secours en nature', $comptes['900']);
        $this->assertSame('Bailleurs - projet de développement, fonds d\'administration', $comptes['462']);
        $this->assertSame('Fondateurs, dirigeants, comptes courants', $comptes['4525']);
        $this->assertFalse($comptes->has('461'));
        $this->assertTrue($this->organisation->comptes()->where('numero', '411')->value('lettrable'));
        $this->assertFalse($comptes->has('54'));
        $this->assertSame(6, $this->organisation->journaux()->count());
    }

    public function test_chaque_compte_du_plan_trouve_son_poste(): void
    {
        $etats = app(EtatsFinanciers::class);
        $methode = new \ReflectionMethod($etats, 'classer');
        $cibles = (new \ReflectionMethod($etats, 'cibles'))->invoke($etats, TablePassageSycebnl::class);

        $orphelins = $this->organisation->comptes()->imputables()
            ->where('classe', '<=', 8)
            ->where('numero', 'not like', '58%')
            ->pluck('numero')
            ->filter(fn ($n) => $methode->invoke($etats, $n, 1, $cibles) === null && $methode->invoke($etats, $n, -1, $cibles) === null)
            ->values()
            ->all();

        $this->assertSame([], $orphelins);
    }

    public function test_les_etats_financiers_sycebnl(): void
    {
        $this->activite();

        $reponse = $this->actingAs($this->user)->get(route('etats.index'));
        $reponse->assertInertia(fn ($page) => $page->component('etats/Index')->where('referentiel', 'sycebnl'));
        $e = $reponse->viewData('page')['props']['etats'];

        $this->assertEquals(200000, $this->poste($e['resultat'], 'TA'));
        $this->assertEquals(1000000, $this->poste($e['resultat'], 'TB'));
        $this->assertEquals(1200000, $this->poste($e['resultat'], 'XB'));
        $this->assertEquals(3000000, $this->poste($e['resultat'], 'TF'));
        $this->assertEquals(500000, $this->poste($e['resultat'], 'RH'));
        $this->assertEquals(100000, $this->poste($e['resultat'], 'RL'));
        $this->assertEquals(3600000, $this->poste($e['resultat'], 'XI'));

        $this->assertEquals(1000000, $this->poste($e['actif'], 'AM', 'brut'));
        $this->assertEquals(100000, $this->poste($e['actif'], 'AM', 'amort'));
        $this->assertEquals(200000, $this->poste($e['actif'], 'BI'));
        $this->assertEquals(7500000, $this->poste($e['actif'], 'BS'));
        $this->assertEquals(8600000, $this->poste($e['actif'], 'BZ'));

        $this->assertEquals(5000000, $this->poste($e['passif'], 'CA'));
        $this->assertEquals(3600000, $this->poste($e['passif'], 'CJ'));
        $this->assertEquals(8600000, $this->poste($e['passif'], 'DZ'));
        $this->assertSame([], $e['non_classes']);

        $t = $e['tft'];
        $this->assertEquals(5000000, $this->poste($t, 'ZA'));
        $this->assertEquals(3700000, $this->poste($t, 'FA'));
        $this->assertEquals(-200000, $this->poste($t, 'FD'));
        $this->assertEquals(-1000000, $this->poste($t, 'FG'));
        $this->assertEquals(0, $this->poste($t, 'FR'));
        $this->assertEquals(2500000, $this->poste($t, 'ZG'));
        $this->assertEquals(7500000, $this->poste($t, 'ZH'));
    }

    public function test_la_cloture_porte_le_resultat_en_128(): void
    {
        $this->activite();

        $this->actingAs($this->user)->get(route('exercices.cloture', $this->exercice))
            ->assertInertia(fn ($page) => $page->where('comptesResultat', ['131', '139'])->where('peutCloturer', true));

        $this->actingAs($this->user)->post(route('exercices.cloturer', $this->exercice), ['confirmation' => true])
            ->assertSessionHasNoErrors();

        $ligne = Ecriture::where('nature', Ecriture::NATURE_A_NOUVEAUX)->firstOrFail()
            ->lignes()->where('compte_id', $this->organisation->comptes()->where('numero', '131')->value('id'))->firstOrFail();
        $this->assertEquals(3600000, (float) $ligne->credit);
    }
}
