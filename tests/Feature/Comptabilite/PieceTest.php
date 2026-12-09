<?php

namespace Tests\Feature\Comptabilite;

use App\Actions\Comptabilite\ChargerPlanComptable;
use App\Actions\Comptabilite\CreerExercice;
use App\Actions\Comptabilite\CreerJournauxParDefaut;
use App\Actions\Comptabilite\CreerTaxesParDefaut;
use App\Actions\Comptabilite\ProposerEcriture;
use App\Models\Organisation;
use App\Models\PieceJustificative;
use App\Models\Tiers;
use App\Models\User;
use App\Services\Pieces\AnalyseurPiece;
use App\Services\Pieces\ExtracteurTexte;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PieceTest extends TestCase
{
    use RefreshDatabase;

    private const FACTURE = <<<'TXT'
        SONIBAT SARL
        NIF : 12345/R
        Niamey, le 12/03/2026
        FACTURE N° FA-2026-041
        Client : Entreprise Test
        Ciment 50 kg     20     5 000    100 000
        Total HT                         100 000
        TVA 19 %                          19 000
        Net à payer                      119 000 FCFA
        TXT;

    private User $user;

    private Organisation $organisation;

    private Tiers $fournisseur;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->user = User::factory()->create();
        $this->organisation = Organisation::factory()->avecMembre($this->user)->create(['nom' => 'Entreprise Test']);
        app(ChargerPlanComptable::class)->handle($this->organisation);
        app(CreerJournauxParDefaut::class)->handle($this->organisation);
        app(CreerTaxesParDefaut::class)->handle($this->organisation);
        app(CreerExercice::class)->handle($this->organisation, '2026', Carbon::parse('2026-01-01'), Carbon::parse('2026-12-31'));
        $this->fournisseur = $this->organisation->tiers()->create([
            'type' => 'fournisseur', 'code' => 'FOU0001', 'nom' => 'Sonibat SARL', 'nif' => '12345/R', 'compte_id' => $this->compte('4011'),
        ]);
    }

    private function compte(string $numero): int
    {
        return $this->organisation->comptes()->where('numero', $numero)->value('id');
    }

    /** PDF minimal d'une page contenant le texte donné. */
    private function pdf(string $texte): string
    {
        $flux = "BT /F1 10 Tf 14 TL 40 800 Td\n";
        foreach (explode("\n", $texte) as $ligne) {
            $flux .= '('.addcslashes(mb_convert_encoding(trim($ligne), 'Windows-1252', 'UTF-8'), '()\\').") '\n";
        }
        $flux .= 'ET';

        $objets = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($flux)." >>\nstream\n$flux\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
        ];

        $pdf = "%PDF-1.4\n";
        $positions = [];
        foreach ($objets as $i => $objet) {
            $positions[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n$objet\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objets) + 1)."\n0000000000 65535 f \n";
        foreach ($positions as $p) {
            $pdf .= sprintf("%010d 00000 n \n", $p);
        }

        return $pdf."trailer\n<< /Size ".(count($objets) + 1)." /Root 1 0 R >>\nstartxref\n$xref\n%%EOF";
    }

    public function test_l_analyse_lit_date_numero_tiers_et_montants(): void
    {
        $analyse = app(AnalyseurPiece::class)->analyser(self::FACTURE, $this->organisation);

        $this->assertSame('achat', $analyse['type']);
        $this->assertSame('2026-03-12', $analyse['date']);
        $this->assertSame('FA-2026-041', $analyse['numero']);
        $this->assertSame($this->fournisseur->id, $analyse['tiers_id']);
        $this->assertSame(10_000_000, $analyse['ht']);
        $this->assertSame(1_900_000, $analyse['tva']);
        $this->assertSame(11_900_000, $analyse['ttc']);
        $this->assertEquals(19, $analyse['taux']);
    }

    public function test_le_sens_sans_tiers_connu(): void
    {
        $analyseur = app(AnalyseurPiece::class);

        $this->assertSame('achat', $analyseur->analyser("Garage Inconnu\nFacture 12\nClient : Entreprise Test\nNet à payer 10 000", $this->organisation)['type']);
        $this->assertSame('vente', $analyseur->analyser("ENTREPRISE TEST\nNiamey\nFacture 12\nDoit : Garage Inconnu\nNet à payer 10 000", $this->organisation)['type']);
    }

    public function test_les_formats_de_montants_et_de_dates(): void
    {
        $this->assertSame(123_456_750, AnalyseurPiece::enCentimes('1 234 567,50'));
        $this->assertSame(123_456_700, AnalyseurPiece::enCentimes('1.234.567'));
        $this->assertSame(11_900_000, AnalyseurPiece::enCentimes('119000.00'));

        $analyseur = app(AnalyseurPiece::class);
        $this->assertSame('2026-03-05', $analyseur->date(['Facture du 5 mars 2026']));
        $this->assertSame('2026-11-30', $analyseur->date(['Échéance 31/12/2026', 'Date : 2026-11-30']));
    }

    public function test_le_ttc_seul_avec_un_taux_donne_le_ht_et_la_tva(): void
    {
        $montants = app(AnalyseurPiece::class)->montants(['TVA 19 % incluse', 'Net à payer : 119 000']);

        $this->assertSame(['ht' => 10_000_000, 'tva' => 1_900_000, 'ttc' => 11_900_000, 'taux' => 19.0], $montants);
    }

    public function test_la_proposition_d_achat_porte_le_fournisseur_la_charge_et_la_tva_deductible(): void
    {
        // Dernier achat du fournisseur : sa charge est reprise.
        $this->actingAs($this->user)->post(route('ecritures.store'), [
            'journal_id' => $this->organisation->journaux()->where('code', 'AC')->value('id'),
            'date' => '2026-02-01',
            'libelle' => 'Achat précédent',
            'lignes' => [
                ['compte_id' => $this->compte('6041'), 'debit' => 50_000],
                ['compte_id' => $this->compte('4011'), 'tiers_id' => $this->fournisseur->id, 'credit' => 50_000],
            ],
        ])->assertSessionHasNoErrors();

        $analyse = app(AnalyseurPiece::class)->analyser(self::FACTURE, $this->organisation);
        ['valeurs' => $valeurs, 'remarques' => $remarques] = app(ProposerEcriture::class)->handle($this->organisation, $analyse);

        $this->assertSame($this->organisation->journaux()->where('code', 'AC')->value('id'), $valeurs['journal_id']);
        $this->assertSame('2026-03-12', $valeurs['date']);
        $this->assertSame('FA-2026-041', $valeurs['reference']);
        $lignes = collect($valeurs['lignes'])->map(fn ($l) => [$l['compte_id'], $l['debit'], $l['credit']])->all();
        $this->assertSame([
            [$this->compte('4011'), '', '119000.00'],
            [$this->compte('6041'), '100000.00', ''],
            [$this->compte('4452'), '19000.00', ''],
        ], $lignes);
        $this->assertSame($this->fournisseur->id, $valeurs['lignes'][0]['tiers_id']);
        $this->assertSame('ht', $valeurs['lignes'][2]['source']);
        $this->assertNotContains('Choisissez le compte de charge ou d\'immobilisation.', $remarques);
    }

    public function test_un_pdf_texte_est_lu_sans_ocr(): void
    {
        $chemin = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($chemin, $this->pdf(self::FACTURE));

        $texte = app(ExtracteurTexte::class)->extraire($chemin, 'application/pdf');
        unlink($chemin);

        $this->assertStringContainsString('FA-2026-041', $texte);
        $this->assertStringContainsString('119 000', $texte);
    }

    public function test_le_depot_d_une_piece_propose_une_ecriture_puis_la_lie(): void
    {
        $fichier = UploadedFile::fake()->createWithContent('facture.pdf', $this->pdf(self::FACTURE));

        $reponse = $this->actingAs($this->user)->post(route('pieces.store'), ['fichier' => $fichier]);

        $piece = PieceJustificative::firstOrFail();
        $reponse->assertRedirect(route('ecritures.create', ['piece' => $piece->id]));
        Storage::disk('local')->assertExists($piece->chemin);
        $this->assertSame(11_900_000, $piece->analyse['ttc']);

        $this->get(route('ecritures.create', ['piece' => $piece->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->component('ecritures/Create')
                ->where('piece.id', $piece->id)
                ->where('valeurs.reference', 'FA-2026-041')
                ->has('valeurs.lignes', 3));

        $this->post(route('ecritures.store'), [
            'journal_id' => $this->organisation->journaux()->where('code', 'AC')->value('id'),
            'date' => '2026-03-12',
            'libelle' => 'Sonibat - facture FA-2026-041',
            'piece_id' => $piece->id,
            'lignes' => [
                ['cle' => 'a', 'compte_id' => $this->compte('4011'), 'tiers_id' => $this->fournisseur->id, 'credit' => 119_000],
                ['cle' => 'ht', 'compte_id' => $this->compte('6041'), 'debit' => 100_000],
                ['source' => 'ht', 'compte_id' => $this->compte('4452'), 'taxe_id' => $this->organisation->taxes()->where('code', 'TVA19')->value('id'), 'base_taxe' => 100_000, 'debit' => 19_000],
            ],
        ])->assertSessionHasNoErrors();

        $ecriture = $this->organisation->ecritures()->latest('id')->firstOrFail();
        $this->assertSame($ecriture->id, $piece->fresh()->ecriture_id);

        $this->get(route('ecritures.show', $ecriture))
            ->assertInertia(fn (Assert $page) => $page->where('ecriture.pieces.0.nom', 'facture.pdf'));
        $this->get(route('pieces.fichier', $piece))->assertOk();
    }

    public function test_un_fichier_illisible_est_refuse(): void
    {
        $fichier = UploadedFile::fake()->createWithContent('vide.pdf', $this->pdf(''));

        $this->actingAs($this->user)->post(route('pieces.store'), ['fichier' => $fichier])
            ->assertSessionHasErrors('fichier');

        $this->assertSame(0, PieceJustificative::count());
    }

    public function test_la_piece_d_une_autre_organisation_est_introuvable(): void
    {
        $autre = Organisation::factory()->create();
        $piece = $autre->pieces()->create([
            'chemin' => 'pieces/x.pdf', 'nom_original' => 'x.pdf', 'mime' => 'application/pdf', 'taille' => 10,
        ]);

        $this->actingAs($this->user)->get(route('pieces.fichier', $piece))->assertNotFound();
        $this->get(route('ecritures.create', ['piece' => $piece->id]))->assertNotFound();
        $this->post(route('ecritures.store'), ['piece_id' => $piece->id])->assertSessionHasErrors('piece_id');
    }

    public function test_la_page_de_depot_s_affiche(): void
    {
        $this->actingAs($this->user)->get(route('pieces.create'))
            ->assertInertia(fn (Assert $page) => $page->component('pieces/Create')->has('ocrDisponible'));
    }
}
