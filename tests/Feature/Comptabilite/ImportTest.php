<?php

namespace Tests\Feature\Comptabilite;

use App\Actions\Comptabilite\ChargerPlanComptable;
use App\Actions\Comptabilite\CreerExercice;
use App\Actions\Comptabilite\CreerJournauxParDefaut;
use App\Enums\ModeAmortissement;
use App\Enums\RoleOrganisation;
use App\Enums\StatutPeriode;
use App\Enums\StatutPiece;
use App\Enums\TypeJournal;
use App\Models\Exercice;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use ZipArchive;

class ImportTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Organisation $organisation;

    private Exercice $exercice;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->user = User::factory()->create();
        $this->organiser(Organisation::factory()->avecMembre($this->user)->create());
    }

    private function organiser(Organisation $organisation): void
    {
        $this->organisation = $organisation;
        app(ChargerPlanComptable::class)->handle($organisation);
        app(CreerJournauxParDefaut::class)->handle($organisation);
        $this->exercice = app(CreerExercice::class)->handle($organisation, '2026', Carbon::parse('2026-01-01'), Carbon::parse('2026-12-31'));
        $this->user->forceFill(['current_organisation_id' => $organisation->id])->save();
    }

    private function compte(string $numero): ?int
    {
        return $this->organisation->comptes()->where('numero', $numero)->value('id');
    }

    /**
     * Dépose le fichier et renvoie le jeton de l'aperçu.
     *
     * @param  list<list<string>>|string  $lignes
     */
    private function deposer(string $type, array|string $lignes, string $nom = 'import.csv', array $donnees = []): string
    {
        $contenu = is_string($lignes) ? $lignes : implode("\n", array_map(fn ($l) => implode(';', $l), $lignes));

        $reponse = $this->actingAs($this->user)->post(route('imports.store'), [
            'type' => $type,
            'fichier' => UploadedFile::fake()->createWithContent($nom, $contenu),
            ...$donnees,
        ])->assertSessionHasNoErrors();

        return basename(parse_url($reponse->headers->get('Location'), PHP_URL_PATH));
    }

    private function apercu(string $jeton): TestResponse
    {
        return $this->actingAs($this->user)->get(route('imports.show', $jeton))->assertOk();
    }

    private function importer(string $jeton): TestResponse
    {
        return $this->actingAs($this->user)->post(route('imports.importer', $jeton));
    }

    public function test_la_page_d_import_s_affiche(): void
    {
        $this->actingAs($this->user)->get(route('imports.index'))
            ->assertInertia(fn ($page) => $page->component('imports/Index')->has('types', 6)->has('exercices', 1));
    }

    public function test_le_modele_se_telecharge(): void
    {
        $reponse = $this->actingAs($this->user)->get(route('imports.modele', 'ecritures'))->assertOk();

        $this->assertStringContainsString('Journal;Date;Pièce;Compte', $reponse->streamedContent());
    }

    public function test_plan_de_comptes_apercu_puis_import(): void
    {
        $jeton = $this->deposer('plan', [
            ['N° compte', 'Intitulé', 'Solde'],
            ['521101', 'Banque principale', '0'],
            ['52110101', 'Banque principale, sous-compte', ''],
            ['5211', 'Banque A', ''],
        ]);

        $this->apercu($jeton)->assertInertia(fn ($page) => $page
            ->component('imports/Apercu')
            ->where('analyse.peutImporter', true)
            ->where('colonnesIgnorees', ['Solde'])
            ->where('analyse.resume.0.valeur', '2')
            ->where('analyse.resume.1.valeur', '1'));

        $this->assertNull($this->compte('521101'), 'L\'aperçu n\'écrit rien.');

        $this->importer($jeton)->assertRedirect(route('comptes.index'));

        $this->assertNotNull($this->compte('52110101'));
        $this->assertSame($this->compte('521101'), $this->organisation->comptes()->where('numero', '52110101')->value('parent_id'));
        $this->assertTrue((bool) $this->organisation->comptes()->where('numero', '5211')->value('regroupement'));
        Storage::disk('local')->assertMissing("imports/{$this->organisation->id}/{$jeton}.json");
    }

    public function test_un_fichier_en_erreur_ne_s_importe_pas(): void
    {
        $jeton = $this->deposer('plan', [
            ['Numéro', 'Libellé'],
            ['521101', 'Banque principale'],
            ['00123', 'Numéro invalide'],
            ['521101', 'Doublon'],
        ]);

        $this->apercu($jeton)->assertInertia(fn ($page) => $page
            ->where('analyse.peutImporter', false)
            ->where('analyse.nombreErreurs', 2)
            ->where('analyse.erreurs.0.ligne', 3)
            ->where('analyse.erreurs.1.ligne', 4));

        $this->importer($jeton)->assertRedirect(route('imports.show', $jeton));
        $this->assertNull($this->compte('521101'));
    }

    public function test_une_colonne_obligatoire_manquante_est_signalee(): void
    {
        $jeton = $this->deposer('plan', [['Compte', 'Montant'], ['521101', '10']]);

        $this->apercu($jeton)->assertInertia(fn ($page) => $page
            ->where('analyse.erreurs.0.message', 'Colonne « Libellé » introuvable dans l\'en-tête du fichier.'));
    }

    public function test_tiers_types_deduits_et_codes_generes(): void
    {
        $jeton = $this->deposer('tiers', [
            ['Code', 'Raison sociale', 'Compte collectif', 'Type', 'Téléphone', 'Email'],
            ['', 'Boutique Kaocen', '411', '', '+227 90 00 00 00', 'kaocen@exemple.ne'],
            ['sonidep', 'SONIDEP', '40100000', '', '', 'pas-un-email'],
            ['SAL01', 'Moussa Issa', '', 'Salarié', '', ''],
        ]);

        $this->apercu($jeton)->assertInertia(fn ($page) => $page
            ->where('analyse.peutImporter', true)
            ->where('analyse.nombreAvertissements', 1));

        $this->importer($jeton)->assertRedirect(route('tiers.index'));

        $tiers = $this->organisation->tiers()->with('compte')->orderBy('nom')->get()->keyBy('nom');
        $this->assertSame(['client', '4111', 'CLI0001'], [$tiers['Boutique Kaocen']->type->value, $tiers['Boutique Kaocen']->compte->numero, $tiers['Boutique Kaocen']->code]);
        $this->assertSame(['fournisseur', '4011', 'SONIDEP', null], [$tiers['SONIDEP']->type->value, $tiers['SONIDEP']->compte->numero, $tiers['SONIDEP']->code, $tiers['SONIDEP']->email]);
        $this->assertSame(['salarie', '422'], [$tiers['Moussa Issa']->type->value, $tiers['Moussa Issa']->compte->numero]);
    }

    public function test_tiers_existants_ignores(): void
    {
        $this->organisation->tiers()->create(['type' => 'client', 'code' => 'CLI0001', 'nom' => 'Ancien', 'compte_id' => $this->compte('4111')]);

        $jeton = $this->deposer('tiers', [['Code', 'Nom'], ['CLI0001', 'Nouveau nom'], ['CLI0002', 'Autre client']]);
        $this->importer($jeton);

        $this->assertSame(['Ancien', 'Autre client'], $this->organisation->tiers()->orderBy('code')->pluck('nom')->all());
    }

    public function test_tiers_sycebnl_sur_le_compte_adherents(): void
    {
        $this->organiser(Organisation::factory()->sycebnl()->avecMembre($this->user)->create());

        $jeton = $this->deposer('tiers', [['Nom', 'Type'], ['Association des femmes de Tahoua', 'Client']]);
        $this->importer($jeton);

        $this->assertSame('411', $this->organisation->tiers()->first()->compte->numero);
    }

    public function test_balance_d_ouverture_au_brouillard_dans_le_journal_d_a_nouveaux(): void
    {
        $this->organisation->tiers()->create(['type' => 'client', 'code' => 'CLI0001', 'nom' => 'Client', 'compte_id' => $this->compte('4111')]);

        $jeton = $this->deposer('balance', [
            ['Compte', 'Intitulé', 'Tiers', 'Solde débiteur', 'Solde créditeur'],
            ['10130000', 'Capital', '', '', '1 000 000'],
            ['521100', 'Banque', '', '700 000', ''],
            ['411', 'Clients', 'CLI0001', '300 000', ''],
            ['5711', 'Caisse', '', '0', '0'],
            ['Total', '', '', '1 000 000', '1 000 000'],
        ], donnees: ['exercice_id' => $this->exercice->id]);

        $this->apercu($jeton)->assertInertia(fn ($page) => $page
            ->where('exercice', '2026')
            ->where('analyse.peutImporter', true)
            ->where('analyse.resume.0.valeur', '3')
            ->where('analyse.resume.1.valeur', '1'));

        $this->importer($jeton)->assertRedirect();

        $ecriture = $this->organisation->ecritures()->with('lignes', 'journal')->sole();
        $this->assertSame(TypeJournal::ANouveaux, $ecriture->journal->type);
        $this->assertSame(StatutPiece::Brouillard, $ecriture->statut);
        $this->assertSame('2026-01-01', $ecriture->date->toDateString());
        $this->assertSame(['1013', '5211', '4111'], $ecriture->lignes->sortBy('ordre')->map(fn ($l) => $l->compte->numero)->values()->all());
        $this->assertSame('1000000.00', $ecriture->montant);
    }

    public function test_balance_desequilibree_ou_avec_charges_refusee(): void
    {
        $jeton = $this->deposer('balance', [
            ['Compte', 'Solde'],
            ['1013', '-1000000'],
            ['5211', '900000'],
            ['6011', '50000'],
        ], donnees: ['exercice_id' => $this->exercice->id]);

        $this->apercu($jeton)->assertInertia(fn ($page) => $page
            ->where('analyse.peutImporter', false)
            ->where('analyse.erreurs.0.ligne', 4));

        $jeton = $this->deposer('balance', [['Compte', 'Solde'], ['1013', '-1000000'], ['5211', '900000']], donnees: ['exercice_id' => $this->exercice->id]);

        $this->apercu($jeton)->assertInertia(fn ($page) => $page
            ->where('analyse.erreurs.0.message', fn ($m) => str_contains($m, 'pas équilibrée')));
    }

    public function test_balance_generale_a_une_date_avec_charges_et_produits(): void
    {
        $jeton = $this->deposer('balance_generale', [
            ['N° compte général', 'Intitulé', 'Mouvements débit', 'Mouvements crédit', 'Soldes débit', 'Soldes crédit'],
            ['10130000', 'Capital', '', '1 000 000', '', '1 000 000'],
            ['52110000', 'Banque', '2 500 000', '1 100 000', '1 400 000', ''],
            ['60110000', 'Achats', '600 000', '', '600 000', ''],
            ['70610000', 'Services vendus', '', '1 000 000', '', '1 000 000'],
            ['Total', '', '3 100 000', '3 100 000', '2 000 000', '2 000 000'],
        ], donnees: ['date' => '2026-06-30']);

        $this->apercu($jeton)->assertInertia(fn ($page) => $page
            ->where('analyse.peutImporter', true)
            ->where('analyse.nombreAvertissements', 0)
            ->where('analyse.resume.0.valeur', '4')
            ->where('analyse.resume.4.valeur', '30/06/2026'));

        $this->importer($jeton)->assertRedirect();

        $ecriture = $this->organisation->ecritures()->with('lignes.compte', 'journal')->sole();
        $this->assertSame(TypeJournal::OperationsDiverses, $ecriture->journal->type);
        $this->assertSame(StatutPiece::Brouillard, $ecriture->statut);
        $this->assertSame('2026-06-30', $ecriture->date->toDateString());
        $this->assertSame('BALANCE', $ecriture->reference);
        $this->assertSame('2000000.00', $ecriture->montant);
        $this->assertSame('600000.00', $ecriture->lignes->firstWhere('compte.numero', '6011')->debit);
        $this->assertSame('1000000.00', $ecriture->lignes->firstWhere('compte.numero', '7061')->credit);

        // Une seconde balance sur le même exercice est signalée.
        $jeton = $this->deposer('balance_generale', [['Compte', 'Solde'], ['5211', '500'], ['7061', '-500']], donnees: ['date' => '2026-09-30']);
        $this->apercu($jeton)->assertInertia(fn ($page) => $page
            ->where('analyse.peutImporter', true)
            ->where('analyse.avertissements.0.message', fn ($m) => str_contains($m, 'contient déjà')));
    }

    public function test_la_balance_generale_exige_une_date_dans_un_exercice_ouvert(): void
    {
        $this->actingAs($this->user)->post(route('imports.store'), [
            'type' => 'balance_generale',
            'fichier' => UploadedFile::fake()->createWithContent('b.csv', "Compte;Solde\n5211;10"),
        ])->assertSessionHasErrors('date');

        $jeton = $this->deposer('balance_generale', [['Compte', 'Solde'], ['5211', '500'], ['7061', '-500']], donnees: ['date' => '2031-06-30']);

        $this->apercu($jeton)->assertInertia(fn ($page) => $page
            ->where('analyse.peutImporter', false)
            ->where('analyse.nombreErreurs', 1));
    }

    public function test_immobilisations_comptes_proposes_et_duree_deduite_du_taux(): void
    {
        $this->organisation->immobilisations()->create([
            'code' => 'ORD-001', 'libelle' => 'Ordinateur', 'compte_id' => $this->compte('2441'),
            'compte_amortissement_id' => $this->compte('2844'), 'compte_dotation_id' => $this->compte('6813'),
            'mode' => 'lineaire', 'duree' => 3, 'date_acquisition' => '2025-01-10', 'date_mise_en_service' => '2025-01-10',
            'valeur_origine' => '900000.00', 'valeur_residuelle' => '0.00',
        ]);

        $jeton = $this->deposer('immobilisations', [
            ['Code', 'Désignation', 'Compte', 'Date d\'acquisition', 'Date de mise en service', 'Valeur d\'origine', 'Mode', 'Durée', 'Taux', 'Localisation'],
            ['VEH-001', 'Véhicule de liaison', '24510000', '20/06/2024', '01/07/2024', '12 000 000', 'Linéaire', '5', '', 'Siège'],
            ['', 'Mobilier de bureau', '2441', '15/02/2025', '', '1 500 000', '', '', '10 %', ''],
            ['TER-001', 'Terrain du siège', '2221', '15/03/2020', '', '8 000 000', 'Non amortissable', '', '', ''],
            ['ORD-001', 'Ordinateur', '2441', '10/01/2025', '', '900 000', 'L', '3', '', ''],
        ]);

        $this->apercu($jeton)->assertInertia(fn ($page) => $page
            ->where('analyse.peutImporter', true)
            ->where('analyse.nombreErreurs', 0)
            ->where('analyse.resume.0.valeur', '3')
            ->where('analyse.resume.1.valeur', '1'));

        $this->importer($jeton)->assertRedirect(route('immobilisations.index'));

        $fiches = $this->organisation->immobilisations()->get()->keyBy('code');
        $this->assertCount(4, $fiches);
        $this->assertSame($this->compte('2845'), $fiches['VEH-001']->compte_amortissement_id);
        $this->assertSame($this->compte('6813'), $fiches['VEH-001']->compte_dotation_id);
        $this->assertSame('2024-07-01', $fiches['VEH-001']->date_mise_en_service->toDateString());
        $this->assertSame('12000000.00', $fiches['VEH-001']->valeur_origine);
        $this->assertSame(10, $fiches['IMM0001']->duree);
        $this->assertSame(ModeAmortissement::Lineaire, $fiches['IMM0001']->mode);
        $this->assertSame('2025-02-15', $fiches['IMM0001']->date_mise_en_service->toDateString());
        $this->assertSame(ModeAmortissement::NonAmortissable, $fiches['TER-001']->mode);
        $this->assertNull($fiches['TER-001']->compte_amortissement_id);
        $this->assertSame(0, $this->organisation->ecritures()->count());
    }

    public function test_immobilisations_en_erreur(): void
    {
        $jeton = $this->deposer('immobilisations', [
            ['Code', 'Libellé', 'Compte', 'Date d\'acquisition', 'Date de mise en service', 'Valeur d\'origine', 'Mode', 'Durée'],
            ['A1', 'Stock classé par erreur', '6011', '01/01/2025', '', '1000', 'Linéaire', '5'],
            ['A2', 'Sans durée', '2451', '01/01/2025', '', '1000', 'Linéaire', ''],
            ['A3', 'Dégressif trop court', '2451', '01/01/2025', '', '1000', 'Dégressif', '2'],
            ['A4', 'Service avant achat', '2451', '01/02/2025', '01/01/2025', '1000', 'Linéaire', '5'],
            ['A5', 'Valeur nulle', '2451', '01/01/2025', '', '0', 'Linéaire', '5'],
            ['A5', 'Doublon', '2451', '01/01/2025', '', '1000', 'Linéaire', '5'],
        ]);

        $this->apercu($jeton)->assertInertia(fn ($page) => $page
            ->where('analyse.peutImporter', false)
            ->where('analyse.erreurs', fn ($erreurs) => collect($erreurs)->pluck('ligne')->all() === [2, 3, 4, 5, 6, 7]));

        $this->importer($jeton);
        $this->assertSame(0, $this->organisation->immobilisations()->count());
    }

    public function test_la_balance_exige_un_exercice(): void
    {
        $this->actingAs($this->user)->post(route('imports.store'), [
            'type' => 'balance',
            'fichier' => UploadedFile::fake()->createWithContent('b.csv', "Compte;Solde\n5211;10"),
        ])->assertSessionHasErrors('exercice_id');
    }

    public function test_fec_exporte_par_sage_regroupe_par_piece(): void
    {
        $this->organisation->tiers()->create(['type' => 'client', 'code' => 'CKAOCEN', 'nom' => 'Kaocen', 'compte_id' => $this->compte('4111')]);

        $fec = implode("\n", [
            "JournalCode\tJournalLib\tEcritureNum\tEcritureDate\tCompteNum\tCompteLib\tCompAuxNum\tCompAuxLib\tPieceRef\tPieceDate\tEcritureLib\tDebit\tCredit\tEcritureLet\tDateLet\tValidDate\tMontantdevise\tIdevise",
            "VE\tVentes\t1\t20260115\t41100000\tClients\tCKAOCEN\tKaocen\tF001\t20260115\tFacture F001\t119000,00\t0,00\t\t\t\t\t",
            "VE\tVentes\t1\t20260115\t70610000\tServices\t\t\tF001\t20260115\tFacture F001\t0,00\t100000,00\t\t\t\t\t",
            "VE\tVentes\t1\t20260115\t44310000\tTVA\t\t\tF001\t20260115\tFacture F001\t0,00\t19000,00\t\t\t\t\t",
            "BQ\tBanque\t2\t20260131\t52110000\tBanque\t\t\tR001\t20260131\tRèglement Kaocen\t119000,00\t0,00\t\t\t\t\t",
            "BQ\tBanque\t2\t20260131\t41100000\tClients\tCKAOCEN\tKaocen\tR001\t20260131\tRèglement Kaocen\t0,00\t119000,00\t\t\t\t\t",
        ]);

        $jeton = $this->deposer('ecritures', $fec, 'FEC20261231.txt');

        $this->apercu($jeton)->assertInertia(fn ($page) => $page
            ->where('analyse.peutImporter', true)
            ->where('analyse.resume.0.valeur', '2')
            ->where('analyse.resume.1.valeur', '5'));

        $this->importer($jeton)->assertRedirect(route('ecritures.index'));

        $ecritures = $this->organisation->ecritures()->with('lignes.compte')->orderBy('date')->get();
        $this->assertCount(2, $ecritures);
        $this->assertSame('F001', $ecritures[0]->reference);
        $this->assertSame('Facture F001', $ecritures[0]->libelle);
        $this->assertSame(['4111', '7061', '4431'], $ecritures[0]->lignes->sortBy('ordre')->map(fn ($l) => $l->compte->numero)->values()->all());
        $this->assertNotNull($ecritures[0]->lignes->firstWhere('compte.numero', '4111')->tiers_id);
        $this->assertTrue($ecritures->every(fn ($e) => $e->statut === StatutPiece::Brouillard));
    }

    public function test_export_sage_avec_ses_en_tetes_et_ses_journaux(): void
    {
        $this->organisation->tiers()->create(['type' => 'fournisseur', 'code' => 'FSONITEL', 'nom' => 'Sonitel', 'compte_id' => $this->compte('4011')]);

        $jeton = $this->deposer('ecritures', [
            ['Code journal', 'Date', 'N° pièce', 'N° compte général', 'N° compte tiers', 'Libellé écriture', 'Montant débit', 'Montant crédit'],
            ['ACH', '12/01/2026', 'FA12', '60110000', '', 'Achat marchandises', '100000', ''],
            ['ACH', '12/01/2026', 'FA12', '44520000', '', 'Achat marchandises', '19000', ''],
            ['ACH', '12/01/2026', 'FA12', '40110000', 'FSONITEL', 'Achat marchandises', '', '119000'],
            ['BQ1', '20/01/2026', 'CH001', '40110000', 'FSONITEL', 'Règlement Sonitel', '119000', ''],
            ['BQ1', '20/01/2026', 'CH001', '52110000', '', 'Règlement Sonitel', '', '119000'],
        ]);

        $this->apercu($jeton)->assertInertia(fn ($page) => $page
            ->where('analyse.peutImporter', true)
            ->where('analyse.nombreErreurs', 0)
            ->where('analyse.nombreAvertissements', 2)
            ->where('analyse.resume.1', ['libelle' => 'Journaux à créer', 'valeur' => 'ACH, BQ1']));

        $this->importer($jeton)->assertRedirect(route('ecritures.index'));

        $achats = $this->organisation->journaux()->where('code', 'ACH')->firstOrFail();
        $banque = $this->organisation->journaux()->where('code', 'BQ1')->firstOrFail();
        $this->assertSame(TypeJournal::Achats, $achats->type);
        $this->assertSame(TypeJournal::Tresorerie, $banque->type);
        $this->assertSame($this->compte('5211'), $banque->compte_id);
        $this->assertSame(1, $achats->ecritures()->count());
        $this->assertNotNull($achats->ecritures()->firstOrFail()->lignes()->where('compte_id', $this->compte('4011'))->firstOrFail()->tiers_id);
    }

    public function test_sans_droit_de_parametrage_les_journaux_ne_sont_pas_crees(): void
    {
        $this->organisation->users()->updateExistingPivot($this->user->id, ['role' => 'aide_comptable']);

        $jeton = $this->deposer('ecritures', [
            ['Journal', 'Date', 'Pièce', 'Compte', 'Libellé', 'Débit', 'Crédit'],
            ['ACH', '12/01/2026', 'FA12', '6011', 'Achat', '1000', ''],
            ['ACH', '12/01/2026', 'FA12', '5711', 'Achat', '', '1000'],
        ]);

        $this->importer($jeton)->assertSessionHasErrors('import');
        $this->assertDatabaseMissing('journaux', ['organisation_id' => $this->organisation->id, 'code' => 'ACH']);
        $this->assertSame(0, $this->organisation->ecritures()->count());
    }

    public function test_ecritures_desequilibrees_periode_verrouillee_et_journal_inconnu(): void
    {
        $this->exercice->periodes()->whereMonth('date_debut', 2)->update(['statut' => StatutPeriode::Verrouillee]);

        $jeton = $this->deposer('ecritures', [
            ['Journal', 'Date', 'Pièce', 'Compte', 'Libellé', 'Montant', 'Sens'],
            ['OD', '10/01/2026', 'P1', '6011', 'Achat', '1000', 'D'],
            ['OD', '10/01/2026', 'P1', '5711', 'Achat', '900', 'C'],
            ['OD', '10/02/2026', 'P2', '6011', 'Achat', '1000', 'D'],
            ['OD', '10/02/2026', 'P2', '5711', 'Achat', '1000', 'C'],
            ['XX', '10/01/2026', 'P3', '6011', 'Achat', '1000', 'D'],
        ]);

        $this->apercu($jeton)->assertInertia(fn ($page) => $page
            ->where('analyse.peutImporter', false)
            ->where('analyse.nombreErreurs', 3)
            ->where('analyse.erreurs', fn ($erreurs) => collect($erreurs)->pluck('ligne')->sort()->values()->all() === [2, 4, 6]));
    }

    public function test_classeur_excel(): void
    {
        $chemin = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive;
        $zip->open($chemin, ZipArchive::OVERWRITE);
        $zip->addFromString('xl/workbook.xml', '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Plan" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Target="worksheets/sheet1.xml"/></Relationships>');
        $zip->addFromString('xl/sharedStrings.xml', '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>Numéro</t></si><si><t>Libellé</t></si><si><r><t>Banque </t></r><r><t>principale</t></r></si></sst>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            .'<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c></row>'
            .'<row r="2"><c r="A2"><v>521101</v></c><c r="B2" t="s"><v>2</v></c></row>'
            .'<row r="3"><c r="A3"><v>521102</v></c><c r="B3" t="inlineStr"><is><t>Banque projet</t></is></c></row>'
            .'</sheetData></worksheet>');
        $zip->close();

        $jeton = $this->deposer('plan', (string) file_get_contents($chemin), 'plan.xlsx');
        unlink($chemin);

        $this->importer($jeton);

        $this->assertSame('Banque principale', $this->organisation->comptes()->where('numero', '521101')->value('libelle'));
        $this->assertSame('Banque projet', $this->organisation->comptes()->where('numero', '521102')->value('libelle'));
    }

    public function test_un_lecteur_ne_peut_pas_importer(): void
    {
        $lecteur = User::factory()->create();
        $this->organisation->users()->attach($lecteur, ['role' => RoleOrganisation::Lecteur->value]);
        $lecteur->forceFill(['current_organisation_id' => $this->organisation->id])->save();

        $this->actingAs($lecteur)->post(route('imports.store'), [
            'type' => 'plan',
            'fichier' => UploadedFile::fake()->createWithContent('p.csv', "Numéro;Libellé\n521101;Banque"),
        ])->assertForbidden();
    }

    public function test_le_fichier_d_une_autre_organisation_est_introuvable(): void
    {
        $jeton = $this->deposer('plan', [['Numéro', 'Libellé'], ['521101', 'Banque']]);

        $autre = User::factory()->create();
        $organisation = Organisation::factory()->avecMembre($autre)->create();
        $autre->forceFill(['current_organisation_id' => $organisation->id])->save();

        $this->actingAs($autre)->get(route('imports.show', $jeton))->assertNotFound();
        $this->actingAs($autre)->post(route('imports.importer', $jeton))->assertNotFound();
    }
}
