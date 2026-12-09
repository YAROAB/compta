<?php

namespace Tests\Feature\Comptabilite;

use App\Services\Releves\FormatReleve;
use App\Services\Releves\LecteurReleve;
use App\Services\Releves\LigneLue;
use App\Services\Releves\ReleveIllisible;
use Tests\TestCase;
use ZipArchive;

class LecteurReleveTest extends TestCase
{
    private LecteurReleve $lecteur;

    protected function setUp(): void
    {
        parent::setUp();

        $this->lecteur = new LecteurReleve;
    }

    private function fichier(string $contenu, string $extension = 'csv'): string
    {
        $chemin = tempnam(sys_get_temp_dir(), 'releve').".{$extension}";
        file_put_contents($chemin, $contenu);

        return $chemin;
    }

    /**
     * Classeur .xlsx minimal : chaînes partagées et une feuille.
     *
     * @param  list<list<string|int|float|null>>  $lignes
     */
    private function xlsx(array $lignes): string
    {
        $chemin = tempnam(sys_get_temp_dir(), 'releve').'.xlsx';
        $chaines = [];
        $xml = '';

        foreach ($lignes as $r => $ligne) {
            $xml .= '<row r="'.($r + 1).'">';

            foreach ($ligne as $c => $valeur) {
                $ref = chr(65 + $c).($r + 1);

                if ($valeur === null) {
                    continue;
                }

                if (is_string($valeur)) {
                    $chaines[] = htmlspecialchars($valeur);
                    $xml .= "<c r=\"{$ref}\" t=\"s\"><v>".(count($chaines) - 1).'</v></c>';
                } else {
                    $xml .= "<c r=\"{$ref}\"><v>{$valeur}</v></c>";
                }
            }

            $xml .= '</row>';
        }

        $zip = new ZipArchive;
        $zip->open($chemin, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('xl/workbook.xml', '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Relevé" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/feuille.xml"/></Relationships>');
        $zip->addFromString('xl/sharedStrings.xml', '<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'.implode('', array_map(fn ($s) => "<si><t>{$s}</t></si>", $chaines)).'</sst>');
        $zip->addFromString('xl/worksheets/feuille.xml', '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$xml.'</sheetData></worksheet>');
        $zip->close();

        return $chemin;
    }

    /**
     * @param  list<LigneLue>  $lignes
     * @return list<array{0: string, 1: string, 2: string|null, 3: int}>
     */
    private function resume(array $lignes): array
    {
        return array_map(fn (LigneLue $l) => [$l->date->toDateString(), $l->libelle, $l->reference, $l->montant], $lignes);
    }

    public function test_csv_bancaire_avec_debit_et_credit(): void
    {
        $csv = mb_convert_encoding(<<<'CSV'
            BANQUE ATLANTIQUE NIGER
            Relevé de compte n° 00123 du 01/03/2026 au 31/03/2026
            Date opération;Date valeur;Libellé;Référence;Débit;Crédit;Solde
            ;;Solde au 01/03/2026;;;;1 500 000
            02/03/2026;03/03/2026;VIR RECU BOUTIQUE KAOCEN;VIR123;;119 000;1 619 000
            05/03/2026;05/03/2026;CHQ 0045 SONIBAT;0045;250 000,00;;1 369 000
            31/03/2026;31/03/2026;FRAIS TENUE DE COMPTE;;5 000;;1 364 000
            ;;Total des mouvements;;255 000;119 000;
            CSV, 'Windows-1252', 'UTF-8');

        $lignes = $this->lecteur->lire($this->fichier($csv));

        $this->assertSame([
            ['2026-03-02', 'VIR RECU BOUTIQUE KAOCEN', 'VIR123', 11900000],
            ['2026-03-05', 'CHQ 0045 SONIBAT', '0045', -25000000],
            ['2026-03-31', 'FRAIS TENUE DE COMPTE', null, -500000],
        ], $this->resume($lignes));
    }

    public function test_csv_avec_montant_signe_et_virgule(): void
    {
        $csv = "\xEF\xBB\xBFDate,Description,Amount\n2026-03-02,\"Dépôt, guichet\",\"1,250,000.50\"\n2026-03-04T10:22:00Z,Retrait DAB,-200000\n";

        $this->assertSame([
            ['2026-03-02', 'Dépôt, guichet', null, 125000050],
            ['2026-03-04', 'Retrait DAB', null, -20000000],
        ], $this->resume($this->lecteur->lire($this->fichier($csv))));
    }

    public function test_xlsx_avec_dates_en_numero_de_serie(): void
    {
        $chemin = $this->xlsx([
            ['Relevé Ecobank'],
            [],
            ['Date', 'Libellé', 'Débit', 'Crédit'],
            [46083, 'Versement espèces', null, 300000],
            [46084, 'Frais SMS', 1500.5, null],
            ['05/03/2026', 'Remise chèques', null, '75 000'],
        ]);

        $this->assertSame([
            ['2026-03-02', 'Versement espèces', null, 30000000],
            ['2026-03-03', 'Frais SMS', null, -150050],
            ['2026-03-05', 'Remise chèques', null, 7500000],
        ], $this->resume($this->lecteur->lire($chemin)));
    }

    public function test_format_impose_par_index_sans_en_tete(): void
    {
        // Export mobile money : sorties en positif, séparateur imposé.
        $format = new FormatReleve(
            colonnes: ['date' => 0, 'reference' => 1, 'libelle' => 2, 'montant' => 3],
            separateur: '|', formatDate: 'd/m/Y', inverserSigne: true,
        );
        $csv = "12/03/2026|TX001|Paiement marchand|5000\n13/03/2026|TX002|Dépôt|-20000\n";

        $this->assertSame([
            ['2026-03-12', 'Paiement marchand', 'TX001', -500000],
            ['2026-03-13', 'Dépôt', 'TX002', 2000000],
        ], $this->resume($this->lecteur->lire($this->fichier($csv), $format)));
    }

    public function test_montants_et_dates(): void
    {
        $this->assertSame(123456700, $this->lecteur->montant('1 234 567'));
        $this->assertSame(-123450, $this->lecteur->montant('-1.234,50'));
        $this->assertSame(100000, $this->lecteur->montant('1,000'));
        $this->assertSame(-50000, $this->lecteur->montant('(500)'));
        $this->assertSame(-50000, $this->lecteur->montant('500-'));
        $this->assertSame(2500000, $this->lecteur->montant('25 000 FCFA'));
        $this->assertSame(10000000, $this->lecteur->montant('1E5'));
        $this->assertNull($this->lecteur->montant(''));
        $this->assertNull($this->lecteur->date('31/02/2026'));
        $this->assertSame('2026-01-05', $this->lecteur->date('05/01/26')?->toDateString());
    }

    public function test_fichiers_illisibles(): void
    {
        foreach ([
            [$this->fichier("Nom;Prénom\nA;B\n"), 'Colonnes introuvables'],
            [$this->fichier("Date;Libellé;Montant\nSolde;;100\n"), 'Aucune opération'],
            [$this->fichier('x', 'xls'), '.xlsx'],
            [$this->fichier('pas un zip', 'xlsx'), 'illisible'],
        ] as [$chemin, $message]) {
            try {
                $this->lecteur->lire($chemin);
                $this->fail("Exception attendue pour {$chemin}");
            } catch (ReleveIllisible $e) {
                $this->assertStringContainsString($message, $e->getMessage());
            }
        }
    }
}
