<?php

namespace App\Exports;

use Carbon\CarbonImmutable;
use RuntimeException;
use ZipArchive;

/**
 * Écrit un document au format Excel (.xlsx, SpreadsheetML) : une feuille par
 * section, l'en-tête de l'organisation en haut, les montants en vrais nombres
 * (formatés, additionnables), les dates en vraies dates, la ligne de titres
 * figée. Aucune dépendance : l'archive est assemblée avec ZipArchive.
 */
class ClasseurXlsx
{
    private const STYLE_GRAS = 1;

    private const STYLE_TITRE = 2;

    private const STYLE_ENTETE = 3;

    private const STYLE_MONTANT = 4;

    private const STYLE_MONTANT_TOTAL = 5;

    private const STYLE_DATE = 6;

    private const STYLE_TOTAL = 7;

    private const STYLE_DISCRET = 8;

    private const STYLE_INTERTITRE = 9;

    public function contenu(Document $document): string
    {
        $chemin = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive;

        if ($chemin === false || $zip->open($chemin, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Impossible de créer le classeur Excel.');
        }

        $noms = $this->nomsDeFeuilles($document);

        $zip->addFromString('[Content_Types].xml', $this->typesDeContenu(count($noms)));
        $zip->addFromString('_rels/.rels', $this->relationsRacine());
        $zip->addFromString('docProps/core.xml', $this->proprietes($document));
        $zip->addFromString('xl/workbook.xml', $this->classeur($noms));
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->relationsClasseur(count($noms)));
        $zip->addFromString('xl/styles.xml', $this->styles($document));

        foreach ($document->sections() as $i => $section) {
            $zip->addFromString('xl/worksheets/sheet'.($i + 1).'.xml', $this->feuille($document, $section));
        }

        $zip->close();
        $contenu = (string) file_get_contents($chemin);
        @unlink($chemin);

        return $contenu;
    }

    private function feuille(Document $document, Section $section): string
    {
        $largeurColonnes = count($section->colonnes);
        $lignes = [];
        $n = 0;

        $ajouter = function (array $cellules) use (&$lignes, &$n) {
            $n++;
            $xml = '';

            foreach ($cellules as $i => [$valeur, $type, $style]) {
                $xml .= $this->cellule($this->reference($i, $n), $valeur, $type, $style);
            }

            $lignes[] = '<row r="'.$n.'">'.$xml.'</row>';
        };

        $ajouter([[$document->organisation->nom, 'texte', self::STYLE_TITRE]]);

        foreach ($document->identification() as $texte) {
            $ajouter([[$texte, 'texte', self::STYLE_DISCRET]]);
        }

        $ajouter([]);
        $plusieurs = count($document->sections()) > 1;
        $ajouter([[$document->titre.($plusieurs ? ' · '.$section->titre : ''), 'texte', self::STYLE_GRAS]]);
        $ajouter([[$document->sousTitre, 'texte', 0]]);
        $ajouter([['Édité le '.$document->genereLe->format('d/m/Y à H:i'), 'texte', self::STYLE_DISCRET]]);
        $ajouter([]);

        $ajouter(array_map(fn (Colonne $c) => [$c->libelle, 'texte', self::STYLE_ENTETE], $section->colonnes));
        $ligneEntete = $n;
        $fusions = [];

        foreach ($section->lignes() as $ligne) {
            if ($ligne['style'] === Section::INTERTITRE) {
                $ajouter([[$ligne['cellules'][0] ?? '', 'texte', self::STYLE_INTERTITRE]]);
                $fusions[] = 'A'.$n.':'.$this->reference($largeurColonnes - 1, $n);

                continue;
            }

            $total = $ligne['style'] === Section::TOTAL;
            $cellules = [];

            foreach ($section->colonnes as $i => $colonne) {
                $valeur = $ligne['cellules'][$i] ?? null;
                $cellules[] = match ($colonne->type) {
                    Colonne::MONTANT => [$valeur, 'montant', $total ? self::STYLE_MONTANT_TOTAL : self::STYLE_MONTANT],
                    Colonne::DATE => [$valeur, 'date', $total ? self::STYLE_TOTAL : self::STYLE_DATE],
                    default => [$valeur, 'texte', $total ? self::STYLE_TOTAL : 0],
                };
            }

            $ajouter($cellules);
        }

        $colonnes = '';

        foreach ($section->colonnes as $i => $c) {
            $colonnes .= sprintf('<col min="%d" max="%d" width="%d" customWidth="1"/>', $i + 1, $i + 1, $c->largeur);
        }

        $fusionsXml = $fusions === [] ? '' : '<mergeCells count="'.count($fusions).'">'
            .implode('', array_map(fn ($f) => '<mergeCell ref="'.$f.'"/>', $fusions)).'</mergeCells>';

        $orientation = $document->paysage ? 'landscape' : 'portrait';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
            .'<sheetViews><sheetView workbookViewId="0">'
            .'<pane ySplit="'.$ligneEntete.'" topLeftCell="A'.($ligneEntete + 1).'" activePane="bottomLeft" state="frozen"/>'
            .'</sheetView></sheetViews>'
            .'<cols>'.$colonnes.'</cols>'
            .'<sheetData>'.implode('', $lignes).'</sheetData>'
            .$fusionsXml
            .'<pageMargins left="0.5" right="0.5" top="0.6" bottom="0.6" header="0.3" footer="0.3"/>'
            .'<pageSetup paperSize="9" orientation="'.$orientation.'" fitToWidth="1" fitToHeight="0"/>'
            .'<headerFooter><oddFooter>&amp;L'.$this->xml($document->organisation->nom).'&amp;RPage &amp;P / &amp;N</oddFooter></headerFooter>'
            .'</worksheet>';
    }

    private function cellule(string $reference, mixed $valeur, string $type, int $style): string
    {
        $s = $style ? ' s="'.$style.'"' : '';

        if ($valeur === null || $valeur === '') {
            return $style ? '<c r="'.$reference.'"'.$s.'/>' : '';
        }

        if ($type === 'montant' && is_int($valeur)) {
            return '<c r="'.$reference.'"'.$s.'><v>'.$this->decimal($valeur).'</v></c>';
        }

        if ($type === 'date' && is_string($valeur) && preg_match('/^\d{4}-\d{2}-\d{2}/', $valeur) === 1) {
            $jours = (int) CarbonImmutable::parse('1899-12-30')->diffInDays(CarbonImmutable::parse(substr($valeur, 0, 10)));

            return '<c r="'.$reference.'"'.$s.'><v>'.$jours.'</v></c>';
        }

        return '<c r="'.$reference.'"'.$s.' t="inlineStr"><is><t xml:space="preserve">'.$this->xml((string) $valeur).'</t></is></c>';
    }

    /**
     * Centimes signés vers nombre décimal avec point.
     */
    private function decimal(int $centimes): string
    {
        $absolu = abs($centimes);

        return ($centimes < 0 ? '-' : '').intdiv($absolu, 100).'.'.str_pad((string) ($absolu % 100), 2, '0', STR_PAD_LEFT);
    }

    private function reference(int $colonne, int $ligne): string
    {
        $lettres = '';
        $colonne++;

        while ($colonne > 0) {
            $reste = ($colonne - 1) % 26;
            $lettres = chr(65 + $reste).$lettres;
            $colonne = intdiv($colonne - 1, 26);
        }

        return $lettres.$ligne;
    }

    /**
     * Noms de feuilles valides pour Excel : 31 caractères, sans []:*?/\, uniques.
     *
     * @return list<string>
     */
    private function nomsDeFeuilles(Document $document): array
    {
        $noms = [];

        foreach ($document->sections() as $section) {
            $base = mb_substr(trim(str_replace(['[', ']', ':', '*', '?', '/', '\\'], ' ', $section->titre)) ?: 'Feuille', 0, 28);
            $nom = $base;
            $i = 2;

            while (in_array(mb_strtolower($nom), array_map('mb_strtolower', $noms), true)) {
                $nom = $base.' '.$i++;
            }

            $noms[] = $nom;
        }

        return $noms ?: ['Feuille'];
    }

    private function xml(string $texte): string
    {
        // Retire les caractères de contrôle interdits en XML.
        $texte = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $texte);

        return htmlspecialchars($texte, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function typesDeContenu(int $feuilles): string
    {
        $overrides = '';

        for ($i = 1; $i <= $feuilles; $i++) {
            $overrides .= '<Override PartName="/xl/worksheets/sheet'.$i.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            .$overrides
            .'</Types>';
    }

    private function relationsRacine(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            .'</Relationships>';
    }

    private function proprietes(Document $document): string
    {
        $date = $document->genereLe->utc()->format('Y-m-d\TH:i:s\Z');

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            .'<dc:title>'.$this->xml($document->titre).'</dc:title>'
            .'<dc:creator>'.$this->xml($document->organisation->nom).'</dc:creator>'
            .'<dcterms:created xsi:type="dcterms:W3CDTF">'.$date.'</dcterms:created>'
            .'</cp:coreProperties>';
    }

    /**
     * @param  list<string>  $noms
     */
    private function classeur(array $noms): string
    {
        $feuilles = '';

        foreach ($noms as $i => $nom) {
            $feuilles .= '<sheet name="'.$this->xml($nom).'" sheetId="'.($i + 1).'" r:id="rId'.($i + 1).'"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets>'.$feuilles.'</sheets>'
            .'</workbook>';
    }

    private function relationsClasseur(int $feuilles): string
    {
        $relations = '';

        for ($i = 1; $i <= $feuilles; $i++) {
            $relations .= '<Relationship Id="rId'.$i.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$i.'.xml"/>';
        }

        $relations .= '<Relationship Id="rId'.($feuilles + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$relations.'</Relationships>';
    }

    private function styles(Document $document): string
    {
        $format = $document->decimales() === 0 ? '#,##0' : '#,##0.00';
        $format = $this->xml($format.';-'.$format);

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<numFmts count="2"><numFmt numFmtId="164" formatCode="'.$format.'"/><numFmt numFmtId="165" formatCode="dd/mm/yyyy"/></numFmts>'
            .'<fonts count="4">'
            .'<font><sz val="10"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="10"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="14"/><name val="Calibri"/></font>'
            .'<font><sz val="9"/><color rgb="FF595959"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="4">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFD9E1F2"/><bgColor indexed="64"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFF2F2F2"/><bgColor indexed="64"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="3">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border><left/><right/><top/><bottom style="thin"><color auto="1"/></bottom><diagonal/></border>'
            .'<border><left/><right/><top style="thin"><color auto="1"/></top><bottom/><diagonal/></border>'
            .'</borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="10">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment wrapText="1" vertical="center"/></xf>'
            .'<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'<xf numFmtId="164" fontId="1" fillId="0" borderId="2" xfId="0" applyNumberFormat="1" applyFont="1" applyBorder="1"/>'
            .'<xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            .'<xf numFmtId="0" fontId="1" fillId="0" borderId="2" xfId="0" applyFont="1" applyBorder="1"/>'
            .'<xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            .'<xf numFmtId="0" fontId="1" fillId="3" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            .'</cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>';
    }
}
