<?php

namespace Tests\Feature\Comptabilite;

use App\Actions\Comptabilite\ChargerPlanComptable;
use App\Actions\Comptabilite\CreerExercice;
use App\Actions\Comptabilite\CreerJournauxParDefaut;
use App\Actions\Comptabilite\EnregistrerEcriture;
use App\Actions\Comptabilite\ValiderEcriture;
use App\Enums\Referentiel;
use App\Models\Compte;
use App\Models\Ecriture;
use App\Models\LigneEcriture;
use App\Models\LigneReleve;
use App\Models\Organisation;
use App\Models\Rapprochement;
use App\Models\Releve;
use App\Models\User;
use App\Queries\RapprochementBancaire;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RapprochementTest extends TestCase
{
    use RefreshDatabase;

    private const RELEVE = <<<'CSV'
        Date opération;Libellé;Référence;Débit;Crédit;Solde
        ;Solde au 01/03/2026;;;;1 500 000
        03/03/2026;VIR RECU BOUTIQUE KAOCEN;VIR123;;119 000;1 619 000
        07/03/2026;CHQ 0045 SONIBAT;0045;250 000;;1 369 000
        31/03/2026;FRAIS TENUE DE COMPTE;;5 000;;1 364 000
        CSV;

    /** Contreparties propres à chaque plan de comptes. */
    private const COMPTES = [
        'syscohada' => ['capital' => '1013', 'client' => '4111', 'produit' => '7011'],
        'sycebnl' => ['capital' => '1011', 'client' => '412', 'produit' => '701'],
    ];

    private User $user;

    /** @var array<string, string> */
    private array $comptes;

    private Organisation $organisation;

    private Compte $banque;

    protected function setUp(): void
    {
        parent::setUp();

        $this->preparer(Referentiel::Syscohada);
    }

    private function preparer(Referentiel $referentiel): void
    {
        $this->user = User::factory()->create();
        $this->organisation = Organisation::factory()->avecMembre($this->user)->create(['referentiel' => $referentiel]);
        app(ChargerPlanComptable::class)->handle($this->organisation);
        app(CreerJournauxParDefaut::class)->handle($this->organisation);
        app(CreerExercice::class)->handle($this->organisation, '2026', Carbon::parse('2026-01-01'), Carbon::parse('2026-12-31'));
        $this->comptes = self::COMPTES[$referentiel->value];
        $this->banque = $this->organisation->comptes()->where('numero', '5211')->firstOrFail();

        // À-nouveau, encaissement client, chèque fournisseur, un brouillard.
        $this->ecriture('2026-01-01', 'Reprise', [['5211', 1500000, 0], ['capital', 0, 1500000]], 'AN');
        $this->ecriture('2026-03-02', 'Règlement Kaocen VIR123', [['5211', 119000, 0], ['client', 0, 119000]]);
        $this->ecriture('2026-03-04', 'Chèque 0045 Sonibat', [['4011', 250000, 0], ['5211', 0, 250000]]);
        $this->ecriture('2026-03-04', 'Chèque 0046 non débité', [['4011', 40000, 0], ['5211', 0, 40000]]);
        $this->ecriture('2026-03-10', 'Brouillard', [['5211', 1000, 0], ['produit', 0, 1000]], valider: false);
    }

    private function compte(string $numero): int
    {
        $numero = $this->comptes[$numero] ?? $numero;

        return $this->organisation->comptes()->where('numero', $numero)->value('id');
    }

    /**
     * @param  list<array{0: string, 1: int, 2: int}>  $lignes  compte, débit, crédit (unités)
     */
    private function ecriture(string $date, string $libelle, array $lignes, string $journal = 'BQ', bool $valider = true): Ecriture
    {
        $ecriture = app(EnregistrerEcriture::class)->handle($this->organisation, $this->user, [
            'journal_id' => $this->organisation->journaux()->where('code', $journal)->value('id'),
            'date' => Carbon::parse($date),
            'reference' => null,
            'libelle' => $libelle,
        ], array_map(fn ($l) => [
            'compte_id' => $this->compte($l[0]),
            'tiers_id' => null,
            'libelle' => null,
            'debit' => $l[1] * 100,
            'credit' => $l[2] * 100,
        ], $lignes));

        return $valider ? app(ValiderEcriture::class)->handle($ecriture, $this->user) : $ecriture;
    }

    private function ligneBanque(string $libelle): LigneEcriture
    {
        return LigneEcriture::where('compte_id', $this->banque->id)
            ->whereHas('ecriture', fn ($q) => $q->where('libelle', $libelle))
            ->firstOrFail();
    }

    private function importer(string $contenu = self::RELEVE, ?string $solde = '1 364 000'): TestResponse
    {
        return $this->actingAs($this->user)->post(route('rapprochement.importer'), [
            'compte_id' => $this->banque->id,
            'fichier' => UploadedFile::fake()->createWithContent('releve-mars.csv', $contenu),
            'solde_final' => $solde,
        ]);
    }

    public function test_importer_un_releve_sans_doublon(): void
    {
        $this->importer()->assertRedirect(route('rapprochement.index', ['compte' => $this->banque->id]))->assertSessionHasNoErrors();

        $releve = Releve::sole();
        $this->assertSame('2026-03-03', $releve->date_debut->toDateString());
        $this->assertSame('2026-03-31', $releve->date_fin->toDateString());
        $this->assertSame('1364000.00', $releve->solde_final);
        $this->assertSame(3, $releve->nombre_lignes);
        $this->assertSame(['119000.00', '-250000.00', '-5000.00'], LigneReleve::orderBy('date')->pluck('montant')->all());

        // Réimporter le même relevé n'ajoute rien.
        $this->importer();
        $this->assertSame(3, LigneReleve::count());
        $this->assertSame(3, Releve::latest('id')->first()->nombre_doublons);
    }

    public function test_un_releve_illisible_ou_un_compte_hors_tresorerie_est_refuse(): void
    {
        $this->importer("Nom;Prénom\nA;B\n")->assertSessionHasErrors('fichier');

        $this->actingAs($this->user)->post(route('rapprochement.importer'), [
            'compte_id' => $this->compte('client'),
            'fichier' => UploadedFile::fake()->createWithContent('releve.csv', self::RELEVE),
        ])->assertSessionHasErrors('compte_id');

        $this->assertSame(0, LigneReleve::count());
    }

    public function test_propositions_par_montant_et_date(): void
    {
        $this->importer();

        $propositions = app(RapprochementBancaire::class)->propositions($this->banque);

        $this->assertCount(2, $propositions);
        $paires = collect($propositions)->mapWithKeys(fn ($p) => [LigneReleve::find($p['ligne_releve_id'])->libelle => $p['ligne_ecriture_id']]);
        $this->assertSame($this->ligneBanque('Règlement Kaocen VIR123')->id, $paires['VIR RECU BOUTIQUE KAOCEN']);
        $this->assertSame($this->ligneBanque('Chèque 0045 Sonibat')->id, $paires['CHQ 0045 SONIBAT']);

        // Au-delà de la tolérance, rien n'est proposé.
        $this->assertSame([], app(RapprochementBancaire::class)->propositions($this->banque, toleranceJours: 0));
    }

    public function test_accepter_les_propositions_et_etat_de_rapprochement(): void
    {
        $this->importer();
        $paires = app(RapprochementBancaire::class)->propositions($this->banque);

        $this->actingAs($this->user)->post(route('rapprochement.accepter'), ['paires' => $paires])->assertSessionHasNoErrors();

        $this->assertSame(2, Rapprochement::where('automatique', true)->count());
        $this->assertSame([], app(RapprochementBancaire::class)->propositions($this->banque));

        // Solde comptable 1 329 000 ; chèque 0046 non débité (-40 000) et
        // frais non comptabilisés (-5 000) : 1 329 000 + 40 000 - 5 000 = 1 364 000.
        $etat = app(RapprochementBancaire::class)->etat($this->banque, CarbonImmutable::parse('2026-03-31'), 136400000);
        $this->assertSame(132900000, $etat['solde_comptable']);
        $this->assertSame(-4000000, $etat['suspens_comptables']);
        $this->assertSame(-500000, $etat['suspens_bancaires']);
        $this->assertSame(0, $etat['ecart']);

        $this->actingAs($this->user)->get(route('rapprochement.index'))
            ->assertInertia(fn (Assert $page) => $page->component('rapprochement/Index')
                ->where('compte', $this->banque->id)
                ->has('lignesReleve', 1)
                ->has('lignesEcriture', 1)
                ->has('rapproches', 2)
                ->where('etat.ecart', 0)
                ->where('etat.solde_comptable', 1329000));
    }

    public function test_rapprochement_manuel_de_plusieurs_lignes(): void
    {
        $this->ecriture('2026-03-31', 'Frais février', [['6311', 2000, 0], ['5211', 0, 2000]]);
        $this->ecriture('2026-03-31', 'Frais mars', [['6311', 3000, 0], ['5211', 0, 3000]]);
        $this->importer();
        $frais = LigneReleve::where('libelle', 'FRAIS TENUE DE COMPTE')->sole();
        $ecritures = [$this->ligneBanque('Frais février')->id, $this->ligneBanque('Frais mars')->id];

        // Montants qui ne concordent pas.
        $this->actingAs($this->user)->post(route('rapprochement.store'), [
            'lignes_releve' => [$frais->id], 'lignes_ecriture' => [$ecritures[0]],
        ])->assertSessionHasErrors('rapprochement');

        $this->actingAs($this->user)->post(route('rapprochement.store'), [
            'lignes_releve' => [$frais->id], 'lignes_ecriture' => $ecritures,
        ])->assertSessionHasNoErrors();

        $rapprochement = Rapprochement::sole();
        $this->assertSame($rapprochement->id, $frais->fresh()->rapprochement_id);
        $this->assertCount(2, $rapprochement->lignesEcriture);

        // Une ligne ne se rapproche pas deux fois ; on peut défaire.
        $this->actingAs($this->user)->post(route('rapprochement.store'), [
            'lignes_releve' => [LigneReleve::where('libelle', 'CHQ 0045 SONIBAT')->value('id')], 'lignes_ecriture' => [$ecritures[0]],
        ])->assertSessionHasErrors('rapprochement');

        $this->actingAs($this->user)->delete(route('rapprochement.destroy', $rapprochement))->assertSessionHasNoErrors();
        $this->assertNull($frais->fresh()->rapprochement_id);
        $this->assertDatabaseCount('rapprochement_ligne_ecriture', 0);
    }

    public function test_un_brouillard_ou_un_autre_compte_ne_se_rapproche_pas(): void
    {
        $this->importer();
        $ligne = LigneReleve::where('libelle', 'VIR RECU BOUTIQUE KAOCEN')->sole();
        $brouillard = LigneEcriture::where('compte_id', $this->banque->id)->whereHas('ecriture', fn ($q) => $q->where('libelle', 'Brouillard'))->sole();
        $client = LigneEcriture::where('compte_id', $this->compte('client'))->sole();

        foreach ([$brouillard, $client] as $ecriture) {
            $this->actingAs($this->user)->post(route('rapprochement.store'), [
                'lignes_releve' => [$ligne->id], 'lignes_ecriture' => [$ecriture->id],
            ])->assertSessionHasErrors('rapprochement');
        }
    }

    public function test_le_rapprochement_ne_touche_pas_l_intangibilite(): void
    {
        $this->expectException(QueryException::class);

        $this->ligneBanque('Chèque 0045 Sonibat')->update(['libelle' => 'Modifié']);
    }

    public function test_supprimer_un_releve_defait_ses_rapprochements(): void
    {
        $this->importer();
        $this->actingAs($this->user)->post(route('rapprochement.accepter'), ['paires' => app(RapprochementBancaire::class)->propositions($this->banque)]);

        $this->actingAs($this->user)->delete(route('rapprochement.releves.destroy', Releve::sole()))->assertSessionHasNoErrors();

        $this->assertSame(0, LigneReleve::count());
        $this->assertSame(0, Rapprochement::count());
        $this->assertDatabaseCount('rapprochement_ligne_ecriture', 0);
    }

    public function test_un_autre_utilisateur_n_accede_pas_a_mes_releves(): void
    {
        $this->importer();
        $this->actingAs($this->user)->post(route('rapprochement.accepter'), ['paires' => app(RapprochementBancaire::class)->propositions($this->banque)]);

        $autre = User::factory()->create();
        Organisation::factory()->avecMembre($autre)->create();

        $this->actingAs($autre)->delete(route('rapprochement.releves.destroy', Releve::sole()))->assertNotFound();
        $this->actingAs($autre)->delete(route('rapprochement.destroy', Rapprochement::first()))->assertNotFound();
        $this->actingAs($autre)->post(route('rapprochement.importer'), [
            'compte_id' => $this->banque->id,
            'fichier' => UploadedFile::fake()->createWithContent('releve.csv', self::RELEVE),
        ])->assertNotFound();
        $this->actingAs($autre)->post(route('rapprochement.store'), [
            'lignes_releve' => LigneReleve::pluck('id')->all(), 'lignes_ecriture' => [$this->ligneBanque('Chèque 0046 non débité')->id],
        ])->assertSessionHasErrors('rapprochement');
    }

    public function test_sycebnl(): void
    {
        $this->preparer(Referentiel::Sycebnl);
        $this->importer();

        $this->assertCount(2, app(RapprochementBancaire::class)->propositions($this->banque));
    }
}
