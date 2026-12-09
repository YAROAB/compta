<?php

namespace Tests\Feature\Comptabilite;

use App\Actions\Comptabilite\ChargerPlanComptable;
use App\Actions\Comptabilite\CreerExercice;
use App\Actions\Comptabilite\CreerJournauxParDefaut;
use App\Actions\Comptabilite\EnregistrerEcriture;
use App\Actions\Comptabilite\ValiderEcriture;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class NotesAnnexesTest extends TestCase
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

    private function note(string $code): array
    {
        $notes = $this->actingAs($this->user)->get(route('etats.notes'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('etats/Notes'))
            ->viewData('page')['props']['notes'];

        return collect($notes)->firstWhere('code', $code);
    }

    private function ligne(array $note, string $libelle): array
    {
        $lignes = $note['type'] === 'mouvements' ? $note['lignes'] : collect($note['groupes'])->pluck('lignes')->flatten(1)->all();

        return collect($lignes)->firstWhere('libelle', $libelle);
    }

    public function test_les_notes_chiffrees_sont_calculees_depuis_la_balance(): void
    {
        $immobilisations = $this->note('3A');
        $this->assertSame(['libelle' => 'Matériel, mobilier et actifs biologiques', 'ouverture' => 400000, 'augmentation' => 0, 'diminution' => 0, 'cloture' => 400000],
            $this->ligne($immobilisations, 'Matériel, mobilier et actifs biologiques'));

        $amortissements = $this->note('3C');
        $this->assertEquals(50000, $this->ligne($amortissements, 'Matériel, mobilier, transport et actifs biologiques')['augmentation']);
        $this->assertEquals(50000, $amortissements['total']['cloture']);

        $this->assertEquals(119000, $this->ligne($this->note('7'), 'Clients')['n']);
        $this->assertEquals(19000, $this->ligne($this->note('18'), 'État, TVA')['n']);

        $ventes = $this->note('21');
        $this->assertTrue($ventes['avec_n1']);
        $this->assertEquals(['n' => 100000, 'n1' => 5000], $ventes['groupes'][0]['total']);

        $this->assertEquals(40000, $this->ligne($this->note('22'), 'Achats de marchandises')['n']);
        $this->assertSame([], $this->note('6')['groupes'][0]['lignes']);
    }

    public function test_les_notes_redigees_sont_enregistrees_par_exercice(): void
    {
        $exercice = $this->organisation->exercices()->where('libelle', '2026')->first();

        $this->actingAs($this->user)
            ->put(route('etats.notes.update', [$exercice, '2']), ['contenu' => "  Comptes établis selon le SYSCOHADA révisé.  "])
            ->assertSessionHasNoErrors();
        $this->assertSame('Comptes établis selon le SYSCOHADA révisé.', $this->note('2')['contenu']);

        $this->actingAs($this->user)->put(route('etats.notes.update', [$exercice, '2']), ['contenu' => '']);
        $this->assertSame('', $this->note('2')['contenu']);

        // Une note chiffrée ne se rédige pas.
        $this->actingAs($this->user)->put(route('etats.notes.update', [$exercice, '3A']), ['contenu' => 'x'])->assertNotFound();

        // Exercice d'une autre organisation.
        $autre = User::factory()->create();
        Organisation::factory()->avecMembre($autre)->create();
        $this->actingAs($autre)->put(route('etats.notes.update', [$exercice, '2']), ['contenu' => 'x'])->assertNotFound();
    }

    public function test_les_notes_sycebnl_suivent_les_fonds_affectes(): void
    {
        $user = User::factory()->create();
        $organisation = Organisation::factory()->sycebnl()->avecMembre($user)->create();
        app(ChargerPlanComptable::class)->handle($organisation);
        app(CreerJournauxParDefaut::class)->handle($organisation);
        app(CreerExercice::class)->handle($organisation, '2026', Carbon::parse('2026-01-01'), Carbon::parse('2026-12-31'));
        $this->user = $user;
        $this->organisation = $organisation;

        $this->ecriture('BQ', '2026-02-01', [['5211', 1000000, 0], ['7041', 0, 1000000]]);
        $this->ecriture('OD', '2026-12-31', [['692', 400000, 0], ['165', 0, 400000]]);

        $fonds = $this->note('9');
        $this->assertSame('Fonds affectés et fonds reportés', $fonds['titre']);
        $this->assertEquals(400000, $fonds['total']['cloture']);
        $this->assertSame('texte', $this->note('1')['type']);
    }
}
