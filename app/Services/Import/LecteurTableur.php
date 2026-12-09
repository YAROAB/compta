<?php

namespace App\Services\Import;

use XMLReader;
use ZipArchive;

/**
 * Lit un fichier CSV, TXT (FEC) ou XLSX et renvoie ses lignes sous forme de
 * texte, sans dépendance externe. Pour un classeur Excel, seule la première
 * feuille est lue.
 */
class LecteurTableur
{
    public const LIGNES_MAX = 20000;

    /**
     * @return list<list<string>>
     *
     * @throws FichierIllisible
     */
    public function lire(string $chemin, string $extension): array
    {
        $lignes = match (strtolower($extension)) {
            'xlsx' => $this->lireXlsx($chemin),
            'csv', 'txt', 'tsv' => $this->lireTexte((string) file_get_contents($chemin)),
            default => throw new FichierIllisible('Format non reconnu : déposez un fichier .xlsx, .csv ou .txt.'),
        };

        // Lignes vides ignorées ; espaces superflus retirés.
        $lignes = array_values(array_filter(
            array_map(fn (array $l) => array_map(fn ($v) => trim((string) $v), $l), $lignes),
            fn (array $l) => implode('', $l) !== '',
        ));

        if ($lignes === []) {
            throw new FichierIllisible('Le fichier est vide.');
        }

        if (count($lignes) > self::LIGNES_MAX + 1) {
            throw new FichierIllisible('Le fichier dépasse '.number_format(self::LIGNES_MAX, 0, ',', ' ').' lignes : découpez-le.');
        }

        return $lignes;
    }

    /**
     * CSV ou FEC : encodage (UTF-8 ou Windows-1252) et séparateur détectés.
     *
     * @return list<list<string>>
     */
    public function lireTexte(string $contenu): array
    {
        $contenu = preg_replace('/^\xEF\xBB\xBF/', '', $contenu) ?? '';

        if (! mb_check_encoding($contenu, 'UTF-8')) {
            // Exports Sage et Ciel sous Windows.
            $contenu = mb_convert_encoding($contenu, 'UTF-8', 'Windows-1252');
        }

        $contenu = str_replace(["\r\n", "\r"], "\n", $contenu);
        $separateur = $this->separateur($contenu);

        $flux = fopen('php://temp', 'r+');
        fwrite($flux, $contenu);
        rewind($flux);

        $lignes = [];
        while (($ligne = fgetcsv($flux, null, $separateur, '"', '')) !== false) {
            $lignes[] = array_map(fn ($v) => (string) $v, $ligne);
        }
        fclose($flux);

        return $lignes;
    }

    private function separateur(string $contenu): string
    {
        $entete = strtok($contenu, "\n") ?: '';
        $candidats = [';' => 0, "\t" => 0, '|' => 0, ',' => 0];

        foreach (array_keys($candidats) as $s) {
            $candidats[$s] = substr_count($entete, $s);
        }

        arsort($candidats);

        return (string) array_key_first($candidats);
    }

    /**
     * @return list<list<string>>
     */
    private function lireXlsx(string $chemin): array
    {
        $zip = new ZipArchive;

        if ($zip->open($chemin) !== true) {
            throw new FichierIllisible('Ce classeur Excel est illisible. Enregistrez-le au format .xlsx ou .csv.');
        }

        try {
            $partages = $this->chainesPartagees($zip);
            $feuille = $this->premiereFeuille($zip);
            $xml = $zip->getFromName($feuille);

            if ($xml === false) {
                throw new FichierIllisible('Aucune feuille trouvée dans le classeur.');
            }

            $dates = $this->stylesDate($zip);
        } finally {
            $zip->close();
        }

        $lecteur = XMLReader::XML($xml, null, LIBXML_NONET | LIBXML_COMPACT);
        $lignes = [];
        $ligne = [];
        $index = 0;

        while ($lecteur->read()) {
            if ($lecteur->nodeType === XMLReader::ELEMENT && $lecteur->localName === 'row') {
                $ligne = [];
                $index = 0;

                if ($lecteur->isEmptyElement) {
                    $lignes[] = [];
                }
            } elseif ($lecteur->nodeType === XMLReader::END_ELEMENT && $lecteur->localName === 'row') {
                $lignes[] = $ligne;

                if (count($lignes) > self::LIGNES_MAX + 1) {
                    break;
                }
            } elseif ($lecteur->nodeType === XMLReader::ELEMENT && $lecteur->localName === 'c') {
                $reference = (string) $lecteur->getAttribute('r');
                $colonne = $reference !== '' ? $this->colonne($reference) : $index;
                $type = (string) $lecteur->getAttribute('t');
                $style = (int) $lecteur->getAttribute('s');
                $cellule = $lecteur->isEmptyElement ? '' : $lecteur->readOuterXml();
                $valeur = $this->valeurCellule($cellule, $type, $partages, in_array($style, $dates, true));

                for ($i = count($ligne); $i < $colonne; $i++) {
                    $ligne[$i] = '';
                }
                $ligne[$colonne] = $valeur;
                $index = $colonne + 1;
            }
        }

        $lecteur->close();

        return $lignes;
    }

    /**
     * @param  list<string>  $partages
     */
    private function valeurCellule(string $xml, string $type, array $partages, bool $estDate): string
    {
        if ($xml === '') {
            return '';
        }

        $cellule = simplexml_load_string($xml, options: LIBXML_NONET);

        if ($cellule === false) {
            return '';
        }

        $cellule->registerXPathNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

        if ($type === 'inlineStr') {
            return implode('', array_map('strval', $cellule->xpath('.//x:t') ?: []));
        }

        $v = (string) ($cellule->xpath('x:v')[0] ?? '');

        return match (true) {
            $type === 's' => $partages[(int) $v] ?? '',
            $type === 'b' => $v === '1' ? 'VRAI' : 'FAUX',
            $estDate && is_numeric($v) => $this->dateExcel((float) $v),
            default => $v,
        };
    }

    private function dateExcel(float $serie): string
    {
        // Calendrier 1900 d'Excel : le jour 25569 est le 1er janvier 1970.
        return gmdate('Y-m-d', (int) round(($serie - 25569) * 86400));
    }

    private function colonne(string $reference): int
    {
        $lettres = preg_replace('/\d/', '', $reference) ?? 'A';
        $n = 0;

        foreach (str_split(strtoupper($lettres)) as $lettre) {
            $n = $n * 26 + (ord($lettre) - 64);
        }

        return $n - 1;
    }

    /**
     * @return list<string>
     */
    private function chainesPartagees(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/sharedStrings.xml');

        if ($xml === false) {
            return [];
        }

        $doc = simplexml_load_string($xml, options: LIBXML_NONET | LIBXML_COMPACT);

        if ($doc === false) {
            return [];
        }

        $chaines = [];
        foreach ($doc->si as $si) {
            $si->registerXPathNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $chaines[] = implode('', array_map('strval', $si->xpath('.//x:t') ?: []));
        }

        return $chaines;
    }

    private function premiereFeuille(ZipArchive $zip): string
    {
        $classeur = $zip->getFromName('xl/workbook.xml');
        $liens = $zip->getFromName('xl/_rels/workbook.xml.rels');

        if ($classeur !== false && $liens !== false) {
            $wb = simplexml_load_string($classeur, options: LIBXML_NONET);
            $rels = simplexml_load_string($liens, options: LIBXML_NONET);

            if ($wb !== false && $rels !== false && isset($wb->sheets->sheet[0])) {
                $id = (string) $wb->sheets->sheet[0]->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];

                foreach ($rels->Relationship as $rel) {
                    if ((string) $rel['Id'] === $id) {
                        $cible = ltrim((string) $rel['Target'], '/');

                        return str_starts_with($cible, 'xl/') ? $cible : 'xl/'.$cible;
                    }
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    /**
     * Index des styles de cellule qui affichent une date.
     *
     * @return list<int>
     */
    private function stylesDate(ZipArchive $zip): array
    {
        $xml = $zip->getFromName('xl/styles.xml');

        if ($xml === false) {
            return [];
        }

        $styles = simplexml_load_string($xml, options: LIBXML_NONET);

        if ($styles === false || ! isset($styles->cellXfs)) {
            return [];
        }

        $formatsDate = [14, 15, 16, 17, 22, 27, 30, 36, 50, 57];

        foreach ($styles->numFmts->numFmt ?? [] as $format) {
            $code = strtolower(preg_replace('/"[^"]*"|\[[^\]]*\]/', '', (string) $format['formatCode']) ?? '');

            if (preg_match('/[dy]/', $code) === 1) {
                $formatsDate[] = (int) $format['numFmtId'];
            }
        }

        $dates = [];
        $n = 0;
        foreach ($styles->cellXfs->xf as $xf) {
            if (in_array((int) $xf['numFmtId'], $formatsDate, true)) {
                $dates[] = $n;
            }
            $n++;
        }

        return $dates;
    }
}
