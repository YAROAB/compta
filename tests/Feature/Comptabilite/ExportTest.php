<?php

namespace Tests\Feature\Comptabilite;

use App\Actions\Comptabilite\ChargerPlanComptable;
use App\Actions\Comptabilite\CreerExercice;
use App\Actions\Comptabilite\CreerJournauxParDefaut;
use App\Actions\Comptabilite\EnregistrerEcriture;
use App\Actions\Comptabilite\ValiderEcriture;
use App\Exports\ClasseurXlsx;
use App\Exports\Colonne;
use App\Exports\Document;
use App\Exports\Section;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Smalot\PdfParser\Parser;
use Tests\TestCase;
use ZipArchive;

class ExportTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Organisation $organisation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->organisation = $this->organisation();
    }

    private function organisation(bool $sycebnl = false): Organisation
    {
        $fabrique = Organisation::factory();
        $organisation = ($sycebnl ? $fabrique->sycebnl() : $fabrique)->avecMembre($this->user)->create([
            'nom' => $sycebnl ? 'Association Tamtam' : 'Société Sahel & Fils',
            'nif' => '123456/P',
            'rccm' => 'NI-NIA-2020-B-1234',
            'ville' => 'Niamey',
        ]);
        app(ChargerPlanComptable::class)->handle($organisation);
        app(CreerJournauxParDefaut::class)->handle($organisation);
        app(CreerExercice::class)->handle($organisation, '2026', Carbon::parse('2026-01-01'), Carbon::parse('2026-12-31'));

        return $organisation;
    }

    /**
     * @param  list<array{0: string, 1: int, 2: int}>  $lignes  compte, débit, crédit (unités)
     */
    private function ecriture(string $journal, string $date, array $lignes, bool $valider = true): void
    {
        $o = $this->user->refresh()->currentOrganisation;
        $ecriture = app(EnregistrerEcriture::class)->handle($o, $this->user, [
            'journal_id' => $o->journaux()->where('code', $journal)->value('id'),
            'date' => Carbon::parse($date),
            'reference' => 'P-'.substr($date, 5),
            'libelle' => "Opération du $date",
        ], array_map(fn ($l) => [
            'compte_id' => $o->comptes()->where('numero', $l[0])->value('id'),
            'tiers_id' => null,
            'libelle' => null,
            'debit' => $l[1] * 100,
            'credit' => $l[2] * 100,
        ], $lignes));

        if ($valider) {
            app(ValiderEcriture::class)->handle($ecriture, $this->user);
        }
    }

    private function activite(): void
    {
        $this->ecriture('AN', '2026-01-01', [['1013', 0, 500000], ['5711', 500000, 0]]);
        $this->ecriture('VE', '2026-02-10', [['4111', 119000, 0], ['7011', 0, 100000], ['4431', 0, 19000]]);
        $this->ecriture('CA', '2026-03-05', [['5711', 119000, 0], ['4111', 0, 119000]]);
        $this->ecriture('CA', '2026-03-20', [['5711', 1000, 0], ['7011', 0, 1000]], valider: false);
    }

    /**
     * Cellules de chaque feuille du classeur, en texte, ligne par ligne.
     *
     * @return array<string, list<list<string>>>
     */
    private function lireXlsx(TestResponse $reponse): array
    {
        $chemin = tempnam(sys_get_temp_dir(), 'test');
        file_put_contents($chemin, $reponse->getContent());
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($chemin) === true, 'Archive .xlsx illisible');

        $classeur = simplexml_load_string($zip->getFromName('xl/workbook.xml'));
        $feuilles = [];

        foreach ($classeur->sheets->sheet as $i => $feuille) {
            $xml = $zip->getFromName('xl/worksheets/sheet'.(count($feuilles) + 1).'.xml');
            $this->assertNotFalse($xml);
            $this->assertNotFalse(simplexml_load_string($xml), 'Feuille XML invalide');
            $lignes = [];

            foreach (simplexml_load_string($xml)->sheetData->row as $row) {
                $cellules = [];

                foreach ($row->c as $c) {
                    // Position d'après la référence (A, B…), les cellules vides étant omises.
                    $colonne = ord(preg_replace('/\d+/', '', (string) $c['r'])) - 65;
                    $cellules = array_pad($cellules, $colonne, '');
                    $cellules[$colonne] = isset($c->is) ? (string) $c->is->t : (string) $c->v;
                }

                $lignes[] = $cellules;
            }

            $feuilles[(string) $feuille['name']] = $lignes;
        }

        $zip->close();
        unlink($chemin);

        return $feuilles;
    }

    private function textePdf(TestResponse $reponse): string
    {
        $this->assertStringStartsWith('%PDF', $reponse->getContent());

        return (new Parser)->parseContent($reponse->getContent())->getText();
    }

    /**
     * @param  list<list<string>>  $lignes
     * @return list<string>|null
     */
    private function ligne(array $lignes, string $premiere, int $colonne = 0): ?array
    {
        foreach ($lignes as $l) {
            if (($l[$colonne] ?? null) === $premiere) {
                return $l;
            }
        }

        return null;
    }

    public function test_la_balance_en_excel(): void
    {
        $this->activite();

        $reponse = $this->actingAs($this->user)->get(route('exports.balance', ['format' => 'xlsx']));
        $reponse->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringContainsString('balance-2026-01-01-2026-12-31.xlsx', $reponse->headers->get('Content-Disposition'));

        $lignes = $this->lireXlsx($reponse)['Balance'];

        // En-tête de l'organisation.
        $this->assertSame('Société Sahel & Fils', $lignes[0][0]);
        $this->assertStringContainsString('NIF 123456/P', implode(' ', array_merge(...$lignes)));
        $this->assertContains('Balance générale', array_merge(...$lignes));

        // Montants numériques, brouillard exclu.
        $caisse = $this->ligne($lignes, '5711');
        $this->assertSame(['500000.00', '', '119000.00', '', '619000.00', ''], array_slice($caisse, 2, 6));
    }

    public function test_les_exports_suivent_les_filtres(): void
    {
        $this->activite();

        $lignes = $this->lireXlsx($this->actingAs($this->user)->get(route('exports.balance', [
            'format' => 'xlsx', 'du' => '2026-03-01', 'brouillard' => 1,
        ])))['Balance'];

        $this->assertContains('Exercice 2026 · du 01/03/2026 au 31/12/2026 · brouillard inclus', array_merge(...$lignes));
        $total = $this->ligne($lignes, 'TOTAL GÉNÉRAL');
        // Ouverture : à-nouveaux et vente de février ; mouvements de mars avec le brouillard.
        $this->assertSame(['619000.00', '619000.00', '120000.00', '120000.00'], array_slice($total, 2, 4));
    }

    public function test_le_grand_livre_d_un_compte_en_pdf(): void
    {
        $this->activite();
        $compte = $this->organisation->comptes()->where('numero', '5711')->value('id');

        $reponse = $this->actingAs($this->user)->get(route('exports.grand-livre', ['format' => 'pdf', 'compte' => $compte]));
        $reponse->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('grand-livre-5711-', $reponse->headers->get('Content-Disposition'));

        $texte = $this->textePdf($reponse);
        $this->assertStringContainsString('Société Sahel & Fils', $texte);
        $this->assertStringContainsString('RCCM NI-NIA-2020-B-1234', $texte);
        $this->assertStringContainsString('Grand livre du compte 5711', $texte);
        $this->assertStringContainsString('Solde à nouveau', $texte);
        $this->assertMatchesRegularExpression('/619\D000/u', $texte);
        $this->assertStringNotContainsString('Opération du 2026-03-20', $texte);
    }

    public function test_le_grand_livre_complet_en_excel(): void
    {
        $this->activite();

        $lignes = $this->lireXlsx($this->actingAs($this->user)->get(route('exports.grand-livre', ['format' => 'xlsx'])))['Grand livre'];

        $total = $this->ligne($lignes, 'TOTAL GÉNÉRAL', 4);
        $this->assertNotNull($total);
        $this->assertSame(['238000.00', '238000.00'], array_slice($total, 6, 2));
        // Les dates sont de vraies dates Excel (numéro de série).
        $vente = $this->ligne($lignes, 'Opération du 2026-02-10', 4);
        $this->assertSame((string) (int) Carbon::parse('1899-12-30')->diffInDays('2026-02-10'), $vente[0]);
    }

    public function test_le_journal_en_excel_et_en_pdf(): void
    {
        $this->activite();
        $caisse = $this->organisation->journaux()->where('code', 'CA')->value('id');

        $lignes = $this->lireXlsx($this->actingAs($this->user)->get(route('exports.journal', ['format' => 'xlsx'])))['Journal'];
        $total = $this->ligne($lignes, 'TOTAL GÉNÉRAL', 4);
        $this->assertSame(['738000.00', '738000.00'], array_slice($total, 6, 2));
        $this->assertNotNull($this->ligne($lignes, 'Total journal VE', 4));

        $texte = $this->textePdf($this->actingAs($this->user)->get(route('exports.journal', ['format' => 'pdf', 'journal' => $caisse, 'brouillard' => 1])));
        $this->assertStringContainsString('Journal CA', $texte);
        $this->assertStringContainsString('Brouillard', $texte);
        $this->assertStringNotContainsString('Total journal VE', $texte);
    }

    public function test_les_etats_financiers_syscohada(): void
    {
        $this->activite();

        $feuilles = $this->lireXlsx($this->actingAs($this->user)->get(route('exports.etats-financiers', ['format' => 'xlsx'])));
        $this->assertSame(['Bilan actif', 'Bilan passif', 'Compte de résultat', 'Flux de trésorerie'], array_keys($feuilles));
        $this->assertSame('500000.00', $this->ligne($feuilles['Bilan passif'], 'CA')[2] ?? null);
        $this->assertSame('619000.00', $this->ligne($feuilles['Bilan actif'], 'BZ')[4] ?? null);

        $texte = $this->textePdf($this->actingAs($this->user)->get(route('exports.etats-financiers', ['format' => 'pdf'])));
        $this->assertStringContainsString('États financiers · SYSCOHADA révisé', $texte);
        $this->assertStringContainsString('Compte de résultat', $texte);
    }

    public function test_les_etats_financiers_sycebnl(): void
    {
        $this->organisation = $this->organisation(sycebnl: true);
        $this->ecriture('AN', '2026-01-01', [['1011', 0, 5000000], ['5211', 5000000, 0]]);
        $this->ecriture('BQ', '2026-03-01', [['5211', 3000000, 0], ['713', 0, 3000000]]);

        $feuilles = $this->lireXlsx($this->actingAs($this->user)->get(route('exports.etats-financiers', ['format' => 'xlsx'])));
        $this->assertContains('Association Tamtam', $feuilles['Bilan actif'][0]);
        $this->assertStringContainsString('SYCEBNL', implode(' ', array_merge(...$feuilles['Bilan actif'])));

        $texte = $this->textePdf($this->actingAs($this->user)->get(route('exports.etats-financiers', ['format' => 'pdf'])));
        $this->assertStringContainsString('États financiers · SYCEBNL', $texte);
    }

    public function test_les_recettes_et_depenses(): void
    {
        $this->activite();

        $reponse = $this->actingAs($this->user)->get(route('exports.recettes-depenses', ['format' => 'pdf']));
        $this->assertStringContainsString('Recettes et dépenses', $this->textePdf($reponse));

        $lignes = $this->lireXlsx($this->actingAs($this->user)->get(route('exports.recettes-depenses', ['format' => 'xlsx'])))['Recettes et dépenses'];
        $this->assertNotNull($this->ligne($lignes, 'TOTAL'));
    }

    public function test_le_rapport_financier_d_un_projet(): void
    {
        $this->organisation = $this->organisation(sycebnl: true);
        $this->actingAs($this->user)->post(route('projets.store'), [
            'code' => 'EAU-26', 'intitule' => 'Accès à l\'eau potable', 'bailleur' => 'Union européenne',
            'convention' => 'UE-2026-014', 'date_debut' => '2026-01-01', 'date_fin' => '2027-12-31',
        ])->assertSessionHasNoErrors();
        $projet = $this->organisation->projets()->firstOrFail();
        $this->actingAs($this->user)->post(route('projets.lignes.store', $projet), ['code' => 'L1', 'libelle' => 'Formation', 'montant' => '500000'])
            ->assertSessionHasNoErrors();

        $feuilles = $this->lireXlsx($this->actingAs($this->user)->get(route('exports.projet', ['projet' => $projet, 'format' => 'xlsx', 'au' => '2026-12-31'])));
        $this->assertSame(['Exécution budgétaire', 'Ressources et emplois'], array_keys($feuilles));
        $this->assertSame('500000.00', $this->ligne($feuilles['Exécution budgétaire'], 'L1')[2]);

        $texte = $this->textePdf($this->actingAs($this->user)->get(route('exports.projet', ['projet' => $projet, 'format' => 'pdf'])));
        $this->assertStringContainsString('Rapport financier du projet EAU-26', $texte);
    }

    public function test_le_projet_d_une_autre_organisation_est_introuvable(): void
    {
        $this->actingAs($this->user)->post(route('projets.store'), [
            'code' => 'X1', 'intitule' => 'Autre', 'date_debut' => '2026-01-01', 'date_fin' => '2026-12-31',
        ])->assertSessionHasNoErrors();
        $projet = $this->organisation->projets()->firstOrFail();

        $intrus = User::factory()->create();
        Organisation::factory()->avecMembre($intrus)->create();

        $this->actingAs($intrus)->get(route('exports.projet', ['projet' => $projet, 'format' => 'pdf']))->assertNotFound();
    }

    public function test_format_inconnu_et_invite(): void
    {
        $this->get(route('exports.balance', ['format' => 'xlsx']))->assertRedirect(route('login'));
        $this->actingAs($this->user)->get('/exports/balance.docx')->assertNotFound();
    }

    public function test_le_classeur_echappe_et_nomme_les_feuilles(): void
    {
        $document = new Document($this->organisation, 'Essai <&>', 'Période', 'essai');
        $document->ajouter(new Section('A/B:C', [Colonne::texte('Texte'), Colonne::montant('Montant')]))
            ->ligne(['<b>"x"</b> & y', -12345]);
        $document->ajouter(new Section('A B C', [Colonne::texte('Texte')]));

        $chemin = tempnam(sys_get_temp_dir(), 'test');
        file_put_contents($chemin, app(ClasseurXlsx::class)->contenu($document));
        $zip = new ZipArchive;
        $zip->open($chemin);
        $classeur = simplexml_load_string($zip->getFromName('xl/workbook.xml'));
        $feuille = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        unlink($chemin);

        $this->assertSame(['A B C', 'A B C 2'], array_map('strval', array_map(fn ($s) => $s['name'], iterator_to_array($classeur->sheets->sheet, false))));
        $this->assertStringContainsString('&lt;b&gt;&quot;x&quot;&lt;/b&gt; &amp; y', $feuille);
        $this->assertStringContainsString('<v>-123.45</v>', $feuille);
    }
}
