<?php

namespace Tests\Feature\Comptabilite;

use App\Actions\Comptabilite\ChargerPlanComptable;
use App\Actions\Comptabilite\CreerExercice;
use App\Actions\Comptabilite\CreerJournauxParDefaut;
use App\Actions\Comptabilite\EnregistrerEcriture;
use App\Actions\Comptabilite\ValiderEcriture;
use App\Etats\EtatsFinanciers;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class EtatsFinanciersTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Organisation $organisation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->organisation = Organisation::factory()->avecMembre($this->user)->create();
        app(ChargerPlanComptable::class)->handle($this->organisation);
        app(CreerJournauxParDefaut::class)->handle($this->organisation);
        app(CreerExercice::class)->handle($this->organisation, '2025', Carbon::parse('2025-01-01'), Carbon::parse('2025-12-31'));
        app(CreerExercice::class)->handle($this->organisation, '2026', Carbon::parse('2026-01-01'), Carbon::parse('2026-12-31'));

        // 2025 : une seule vente au comptant.
        $this->ecriture('VE', '2025-06-01', [['5711', 5000, 0], ['7011', 0, 5000]]);

        // 2026 : apports, vente à crédit, achat, amortissement, découvert.
        $this->ecriture('AN', '2026-01-01', [['1013', 0, 1000000], ['5711', 600000, 0], ['2441', 400000, 0]]);
        $this->ecriture('VE', '2026-03-10', [['4111', 119000, 0], ['7011', 0, 100000], ['4431', 0, 19000]]);
        $this->ecriture('AC', '2026-03-12', [['6011', 40000, 0], ['4011', 0, 40000]]);
        $this->ecriture('OD', '2026-12-31', [['6813', 50000, 0], ['2844', 0, 50000]]);
        $this->ecriture('BQ', '2026-04-01', [['5711', 30000, 0], ['5211', 0, 30000]]);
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
     * Valeur d'un poste dans un état.
     */
    private function poste(array $lignes, string $ref, string $champ = 'net'): float|int|null
    {
        return collect($lignes)->firstWhere('ref', $ref)[$champ];
    }

    private function etats(): array
    {
        $reponse = $this->actingAs($this->user)->get(route('etats.index', ['exercice' => $this->organisation->exercices()->where('libelle', '2026')->value('id')]));
        $reponse->assertOk()->assertInertia(fn ($page) => $page->component('etats/Index')->where('exercicePrecedent', '2025'));

        return $reponse->viewData('page')['props']['etats'];
    }

    public function test_le_compte_de_resultat(): void
    {
        $r = $this->etats()['resultat'];

        $this->assertEquals(100000, $this->poste($r, 'TA'));
        $this->assertEquals(40000, $this->poste($r, 'RA'));
        $this->assertEquals(60000, $this->poste($r, 'XA'));
        $this->assertEquals(100000, $this->poste($r, 'XB'));
        $this->assertEquals(50000, $this->poste($r, 'RL'));
        $this->assertEquals(10000, $this->poste($r, 'XE'));
        $this->assertEquals(10000, $this->poste($r, 'XI'));
        $this->assertEquals(5000, $this->poste($r, 'XI', 'net_n1'));
    }

    public function test_le_bilan_est_equilibre(): void
    {
        $e = $this->etats();

        $this->assertEquals(400000, $this->poste($e['actif'], 'AM', 'brut'));
        $this->assertEquals(50000, $this->poste($e['actif'], 'AM', 'amort'));
        $this->assertEquals(350000, $this->poste($e['actif'], 'AZ'));
        $this->assertEquals(119000, $this->poste($e['actif'], 'BI'));
        $this->assertEquals(630000, $this->poste($e['actif'], 'BS'));
        $this->assertEquals(1099000, $this->poste($e['actif'], 'BZ'));

        $this->assertEquals(1000000, $this->poste($e['passif'], 'CA'));
        $this->assertEquals(10000, $this->poste($e['passif'], 'CJ'));
        $this->assertEquals(40000, $this->poste($e['passif'], 'DJ'));
        $this->assertEquals(19000, $this->poste($e['passif'], 'DK'));
        $this->assertEquals(30000, $this->poste($e['passif'], 'DR'));
        $this->assertEquals(1099000, $this->poste($e['passif'], 'DZ'));

        $this->assertSame([], $e['non_classes']);
    }

    public function test_chaque_compte_du_plan_trouve_son_poste(): void
    {
        // Un solde débiteur ou créditeur sur n'importe quel compte imputable
        // des classes 1 à 8 doit être classé (sauf virements internes 58).
        $etats = app(EtatsFinanciers::class);
        $methode = new \ReflectionMethod($etats, 'classer');
        $cibles = (new \ReflectionMethod($etats, 'cibles'))->invoke($etats);

        $orphelins = $this->organisation->comptes()->imputables()
            ->where('classe', '<=', 8)
            ->where('numero', 'not like', '58%')
            ->pluck('numero')
            ->filter(fn ($n) => $methode->invoke($etats, $n, 1, $cibles) === null && $methode->invoke($etats, $n, -1, $cibles) === null)
            ->values()
            ->all();

        $this->assertSame([], $orphelins);
    }

    public function test_le_tableau_des_flux_de_tresorerie(): void
    {
        $t = $this->etats()['tft'];

        $this->assertEquals(600000, $this->poste($t, 'ZA'));
        // CAFG : résultat 10 000 + dotation 50 000.
        $this->assertEquals(60000, $this->poste($t, 'FA'));
        $this->assertEquals(-119000, $this->poste($t, 'FD'));
        $this->assertEquals(59000, $this->poste($t, 'FE'));
        $this->assertEquals(0, $this->poste($t, 'ZB'));
        $this->assertEquals(0, $this->poste($t, 'FR'));
        $this->assertEquals(0, $this->poste($t, 'ZG'));
        $this->assertEquals(600000, $this->poste($t, 'ZH'));
        $this->assertEquals(600000, $this->poste($t, 'ZZ'));
        $this->assertEquals(5000, $this->poste($t, 'ZG', 'net_n1'));
    }
}
