<?php

namespace Tests\Feature\Comptabilite;

use App\Actions\Comptabilite\ChargerPlanComptable;
use App\Actions\Comptabilite\CreerExercice;
use App\Actions\Comptabilite\CreerJournauxParDefaut;
use App\Actions\Comptabilite\ValiderEcriture;
use App\Enums\StatutPiece;
use App\Enums\TypeJournal;
use App\Models\Ecriture;
use App\Models\Journal;
use App\Models\LigneReleve;
use App\Models\Organisation;
use App\Models\User;
use App\Services\Releves\FormatReleve;
use App\Services\Releves\LecteurReleve;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MobileMoneyTest extends TestCase
{
    use RefreshDatabase;

    /** Export type d'un opérateur : montants positifs, type, frais, statut. */
    private const RELEVE = <<<'CSV'
        Relevé de compte Airtel Money
        ID Transaction;Date;Type;Destinataire/Expéditeur;Montant;Frais;Statut;Solde
        TX001;02/03/2026 09:15;Dépôt;Agent 4521;100 000;0;Succès;100 000
        TX002;05/03/2026 14:02;Transfert envoyé;227 96 11 22 33;25 000;250;Succès;74 750
        TX003;06/03/2026 10:00;Paiement marchand;NIGELEC;15 000;0;Échoué;74 750
        TX004;07/03/2026 18:30;Paiement reçu;227 90 00 00 01;40 000;0;Succès;114 750
        Total;;;;;;;
        CSV;

    private User $user;

    private Organisation $organisation;

    private Journal $journal;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->organisation = Organisation::factory()->avecMembre($this->user)->create();
        $this->preparer($this->organisation);
    }

    private function preparer(Organisation $organisation): void
    {
        app(ChargerPlanComptable::class)->handle($organisation);
        app(CreerJournauxParDefaut::class)->handle($organisation);
        app(CreerExercice::class)->handle($organisation, '2026', Carbon::parse('2026-01-01'), Carbon::parse('2026-12-31'));
        $this->journal = $organisation->journaux()->create([
            'code' => 'MM', 'libelle' => 'Airtel Money', 'type' => TypeJournal::Tresorerie,
            'compte_id' => $organisation->comptes()->where('numero', '552')->value('id'),
        ]);
    }

    private function compte(string $numero, ?Organisation $organisation = null): int
    {
        return ($organisation ?? $this->organisation)->comptes()->where('numero', $numero)->value('id');
    }

    private function fichier(string $contenu = self::RELEVE): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('releve-airtel.csv', $contenu);
    }

    private function importer(): void
    {
        $this->actingAs($this->user)
            ->post(route('releves.mobile-money.store'), [
                'operateur' => 'airtel_money', 'journal_id' => $this->journal->id, 'fichier' => $this->fichier(),
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('releves.mobile-money', ['journal' => $this->journal->id]));
    }

    private function ligne(string $reference): LigneReleve
    {
        return LigneReleve::where('reference', $reference)->firstOrFail();
    }

    public function test_lecture_d_un_releve_mobile_money(): void
    {
        $chemin = tempnam(sys_get_temp_dir(), 'mm').'.csv';
        file_put_contents($chemin, self::RELEVE);

        $lignes = (new LecteurReleve)->lire($chemin, FormatReleve::predefini('airtel_money'));

        $this->assertSame(
            [['TX001', 10000000, false], ['TX002', -2500000, false], ['TX002-FRAIS', -25000, true], ['TX004', 4000000, false]],
            array_map(fn ($l) => [$l->reference, $l->montant, $l->frais], $lignes),
        );
        $this->assertSame('2026-03-05', $lignes[1]->date->toDateString());
        $this->assertSame('Transfert envoyé · 227 96 11 22 33', $lignes[1]->libelle);
        $this->assertSame('Frais : Transfert envoyé · 227 96 11 22 33', $lignes[2]->libelle);
    }

    public function test_le_sens_le_plus_precis_l_emporte(): void
    {
        $format = FormatReleve::predefini('moov_money');

        $this->assertSame(1, $format->signeDuSens('Paiement reçu'));
        $this->assertSame(-1, $format->signeDuSens('Paiement facture'));
        $this->assertSame(-1, $format->signeDuSens('Retrait'));
        $this->assertSame(1, $format->signeDuSens('Cash In'));
        $this->assertNull($format->signeDuSens('Divers'));
        $this->assertTrue($format->statutIgnore('Échouée'));
        $this->assertFalse($format->statutIgnore('Réussie'));
    }

    public function test_import_sans_doublon(): void
    {
        $this->importer();
        $this->importer();

        $this->assertSame(4, LigneReleve::count());
        $this->assertTrue($this->ligne('TX002-FRAIS')->frais);
        $this->assertSame('-25000.00', $this->ligne('TX002')->montant);
        $this->assertSame(['airtel_money'], DB::table('releves')->distinct()->pluck('source')->all());
    }

    public function test_import_refuse_un_journal_sans_compte(): void
    {
        $od = $this->organisation->journaux()->where('code', 'OD')->value('id');

        $this->actingAs($this->user)
            ->post(route('releves.mobile-money.store'), ['operateur' => 'nita', 'journal_id' => $od, 'fichier' => $this->fichier()])
            ->assertSessionHasErrors('journal_id');

        $this->actingAs($this->user)
            ->post(route('releves.mobile-money.store'), [
                'operateur' => 'nita', 'journal_id' => $this->journal->id,
                'fichier' => $this->fichier("Date;Montant\nrien;rien\n"),
            ])
            ->assertSessionHasErrors('fichier');

        $this->assertSame(0, LigneReleve::count());
    }

    public function test_la_page_propose_frais_et_tiers(): void
    {
        $this->organisation->tiers()->create([
            'type' => 'fournisseur', 'code' => 'FOU0001', 'nom' => 'Moussa', 'telephone' => '+227 96 11 22 33',
            'compte_id' => $this->compte('4011'),
        ]);
        $this->importer();

        $this->actingAs($this->user)
            ->get(route('releves.mobile-money'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('releves/MobileMoney')
                ->where('journal', $this->journal->id)
                ->where('aucunCompteMobileMoney', false)
                ->has('operateurs', 5)
                ->has('lignes', 4)
                ->where('lignes.2.frais', true)
                ->where('lignes.2.compte_id', $this->compte('6317'))
                ->where('lignes.1.tiers_id', (string) $this->organisation->tiers()->value('id'))
                ->where('lignes.0.tiers_id', null)
            );
    }

    public function test_comptabiliser_puis_rapprocher_apres_validation(): void
    {
        $fournisseur = $this->organisation->tiers()->create([
            'type' => 'fournisseur', 'code' => 'FOU0001', 'nom' => 'Moussa', 'compte_id' => $this->compte('4011'),
        ]);
        $this->importer();
        [$depot, $envoi, $frais] = [$this->ligne('TX001'), $this->ligne('TX002'), $this->ligne('TX002-FRAIS')];

        $this->actingAs($this->user)
            ->post(route('releves.mobile-money.comptabiliser'), [
                'journal_id' => $this->journal->id,
                'lignes' => [
                    ['id' => $depot->id, 'compte_id' => $this->compte('5711')],
                    ['id' => $envoi->id, 'tiers_id' => $fournisseur->id],
                    ['id' => $frais->id, 'compte_id' => $this->compte('6317')],
                ],
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame(3, Ecriture::where('statut', StatutPiece::Brouillard)->count());

        $ecriture = $envoi->fresh()->ecriture;
        $this->assertSame('TX002', $ecriture->reference);
        $this->assertSame($this->journal->id, $ecriture->journal_id);
        $this->assertSame(
            [[$this->compte('552'), null, '0.00', '25000.00'], [$this->compte('4011'), $fournisseur->id, '25000.00', '0.00']],
            $ecriture->lignes()->orderBy('ordre')->get()->map(fn ($l) => [$l->compte_id, $l->tiers_id, $l->debit, $l->credit])->all(),
        );
        $this->assertSame('100000.00', $depot->fresh()->ecriture->lignes()->where('compte_id', $this->compte('552'))->value('debit'));

        // Une ligne déjà comptabilisée ne l'est pas deux fois.
        $this->actingAs($this->user)
            ->post(route('releves.mobile-money.comptabiliser'), [
                'journal_id' => $this->journal->id,
                'lignes' => [['id' => $depot->id, 'compte_id' => $this->compte('5711')]],
            ])
            ->assertSessionHasErrors("lignes.{$depot->id}");

        // Plus proposée à l'écran.
        $this->actingAs($this->user)
            ->get(route('releves.mobile-money', ['journal' => $this->journal->id]))
            ->assertInertia(fn (Assert $page) => $page->has('lignes', 1));

        // Après validation, la ligne est rapprochée de son écriture.
        app(ValiderEcriture::class)->handle($ecriture, $this->user);
        $this->actingAs($this->user)
            ->post(route('releves.mobile-money.comptabiliser'), [
                'journal_id' => $this->journal->id,
                'lignes' => [['id' => $this->ligne('TX004')->id, 'compte_id' => $this->compte('7011')]],
            ])
            ->assertSessionHasNoErrors();

        $this->assertNotNull($envoi->fresh()->rapprochement_id);
        $this->assertTrue($envoi->fresh()->rapprochement->automatique);
        $this->assertNull($depot->fresh()->rapprochement_id);
    }

    public function test_comptabiliser_refuse_contrepartie_manquante_ou_autre_journal(): void
    {
        $this->importer();
        $depot = $this->ligne('TX001');

        $this->actingAs($this->user)
            ->post(route('releves.mobile-money.comptabiliser'), [
                'journal_id' => $this->journal->id, 'lignes' => [['id' => $depot->id]],
            ])
            ->assertSessionHasErrors("lignes.{$depot->id}");

        $this->actingAs($this->user)
            ->post(route('releves.mobile-money.comptabiliser'), [
                'journal_id' => $this->organisation->journaux()->where('code', 'CA')->value('id'),
                'lignes' => [['id' => $depot->id, 'compte_id' => $this->compte('7011')]],
            ])
            ->assertSessionHasErrors('journal_id');

        $this->assertSame(0, Ecriture::count());
    }

    public function test_une_autre_organisation_ne_voit_pas_les_lignes(): void
    {
        $this->importer();
        $intrus = User::factory()->create();
        $autre = Organisation::factory()->avecMembre($intrus)->create();
        $this->preparer($autre); // $this->journal devient le journal MM de l'autre organisation.

        $this->actingAs($intrus)
            ->post(route('releves.mobile-money.comptabiliser'), [
                'journal_id' => $this->journal->id,
                'lignes' => [['id' => $this->ligne('TX001')->id, 'compte_id' => $this->compte('5711', $autre)]],
            ])
            ->assertSessionHasErrors("lignes.{$this->ligne('TX001')->id}");

        $this->actingAs($intrus)
            ->get(route('releves.mobile-money'))
            ->assertInertia(fn (Assert $page) => $page->has('lignes', 0));
    }

    public function test_sycebnl_propose_les_memes_comptes(): void
    {
        $this->organisation = Organisation::factory()->sycebnl()->avecMembre($this->user)->create();
        $this->preparer($this->organisation);
        $this->importer();

        $this->actingAs($this->user)
            ->get(route('releves.mobile-money'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('lignes', 4)
                ->where('lignes.2.compte_id', $this->compte('6317'))
            );
    }
}
