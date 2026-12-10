<?php

namespace App\Services\Releves;

use Carbon\CarbonImmutable;
use Throwable;
use ZipArchive;

/**
 * Lit un relevé CSV ou Excel (.xlsx) et en extrait les mouvements. Moteur
 * commun à tous les relevés (banque, mobile money…) : seul le FormatReleve
 * change. Les lignes sans date lisible (soldes, totaux, pieds de page) sont
 * ignorées, comme celles dont le libellé commence par un mot de
 * FormatReleve::$lignesIgnorees.
 */
class LecteurReleve
{
    /** En-tête cherché parmi les premières lignes (logos, coordonnées…). */
    private const LIGNES_ENTETE_MAX = 30;

    private const LIGNES_MAX = 20000;

    /**
     * @param  string|null  $extension  csv, txt ou xlsx ; déduite du chemin si null
     * @return list<LigneLue>
     *
     * @throws ReleveIllisible
     */
    public function lire(string $chemin, ?FormatReleve $format = null, ?string $extension = null): array
    {
        $format ??= FormatReleve::predefini('banque');
        $extension = strtolower($extension ?? pathinfo($chemin, PATHINFO_EXTENSION));

        $lignes = match ($extension) {
            'xlsx' => $this->lignesXlsx($chemin),
            'csv', 'txt', 'tsv' => $this->lignesCsv($chemin, $format->separateur),
            'xls' => throw new ReleveIllisible('Ancien format Excel (.xls) : enregistrez le relevé en .xlsx ou en CSV.'),
            default => throw new ReleveIllisible('Format de fichier non pris en charge : déposez un CSV ou un fichier Excel (.xlsx).'),
        };

        return $this->extraire($lignes, $format);
    }

    /**
     * @param  list<list<string|null>>  $lignes
     * @return list<LigneLue>
     */
    public function extraire(array $lignes, FormatReleve $format): array
    {
        [$debut, $colonnes] = $this->entete($lignes, $format);
        $resultat = [];

        for ($i = $debut; $i < count($lignes); $i++) {
            $ligne = $lignes[$i];
            $date = $this->date($ligne[$colonnes['date']] ?? null, $format->formatDate);

            if ($date === null) {
                continue;
            }

            $cellule = fn (string $champ): string => trim((string) preg_replace('/\s+/u', ' ', (string) ($ligne[$colonnes[$champ] ?? -1] ?? '')));
            $libelle = $cellule('libelle');
            $sens = $cellule('sens');

            if ($this->ignoree($libelle, $format) || $format->statutIgnore($cellule('statut'))) {
                continue;
            }

            $montant = isset($colonnes['montant'])
                ? ($this->montant($ligne[$colonnes['montant']] ?? null, $format->separateurDecimal) ?? 0) * ($format->inverserSigne ? -1 : 1)
                : abs($this->montant($ligne[$colonnes['credit'] ?? -1] ?? null, $format->separateurDecimal) ?? 0)
                    - abs($this->montant($ligne[$colonnes['debit'] ?? -1] ?? null, $format->separateurDecimal) ?? 0);

            // Montant positif accompagné d'un type d'opération (envoi, retrait…).
            if (($signe = $format->signeDuSens($sens)) !== null) {
                $montant = abs($montant) * $signe;
            }

            $frais = abs($this->montant($ligne[$colonnes['frais'] ?? -1] ?? null, $format->separateurDecimal) ?? 0);

            if ($montant === 0 && $frais === 0) {
                continue;
            }

            $reference = $cellule('reference');
            $libelle = $libelle !== '' ? $libelle : ($sens !== '' ? $sens : ($reference !== '' ? $reference : 'Opération'));
            $libelle = $this->avecContrepartie($libelle, $cellule('contrepartie'));
            $reference = $reference !== '' ? mb_substr($reference, 0, 100) : null;

            if ($montant !== 0) {
                $resultat[] = new LigneLue(
                    date: $date,
                    libelle: mb_substr($libelle, 0, 255),
                    reference: $reference,
                    montant: $montant,
                    rang: $i + 1,
                );
            }

            // Frais de la transaction : une sortie distincte, à imputer en charge.
            if ($frais !== 0) {
                $resultat[] = new LigneLue(
                    date: $date,
                    libelle: mb_substr('Frais : '.$libelle, 0, 255),
                    reference: $reference !== null ? mb_substr($reference, 0, 94).'-FRAIS' : null,
                    montant: -$frais,
                    rang: $i + 1,
                    frais: true,
                );
            }
        }

        if ($resultat === []) {
            throw new ReleveIllisible('Aucune opération datée avec un montant n\'a été trouvée dans ce relevé.');
        }

        return $resultat;
    }

    /**
     * Ligne de début des données et colonnes du relevé.
     *
     * @param  list<list<string|null>>  $lignes
     * @return array{0: int, 1: array<string, int>}
     */
    private function entete(array $lignes, FormatReleve $format): array
    {
        // Colonnes toutes imposées par index : un éventuel en-tête sera
        // écarté faute de date lisible.
        if (($colonnes = $format->colonnesParIndex()) !== null) {
            return [0, $colonnes];
        }

        foreach (array_slice($lignes, 0, self::LIGNES_ENTETE_MAX) as $i => $ligne) {
            if (($colonnes = $format->resoudre($ligne)) !== null) {
                return [$i + 1, $colonnes];
            }
        }

        throw new ReleveIllisible('Colonnes introuvables : le relevé doit avoir une colonne « Date » et une colonne « Montant » ou « Débit » / « Crédit ».');
    }

    private function avecContrepartie(string $libelle, string $contrepartie): string
    {
        return $contrepartie === '' || str_contains(FormatReleve::normaliser($libelle), FormatReleve::normaliser($contrepartie))
            ? $libelle
            : $libelle.' · '.$contrepartie;
    }

    private function ignoree(string $libelle, FormatReleve $format): bool
    {
        $normalise = FormatReleve::normaliser($libelle);

        foreach ($format->lignesIgnorees as $mot) {
            if (str_starts_with($normalise, FormatReleve::normaliser($mot))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Date d'une cellule : format imposé, sinon jj/mm/aaaa, aaaa-mm-jj (avec
     * heure éventuelle) ou numéro de série Excel.
     */
    public function date(?string $valeur, ?string $format = null): ?CarbonImmutable
    {
        $valeur = trim((string) $valeur);

        if ($valeur === '') {
            return null;
        }

        if ($format !== null) {
            try {
                $date = CarbonImmutable::createFromFormat('!'.$format, $valeur);

                return $date?->format($format) === $valeur ? $date->startOfDay() : null;
            } catch (Throwable) {
                return null;
            }
        }

        if (preg_match('/^\d{5}(\.\d+)?$/', $valeur) === 1 && (float) $valeur > 20000 && (float) $valeur < 80000) {
            return CarbonImmutable::create(1899, 12, 30)?->addDays((int) $valeur);
        }

        if (preg_match('/^(\d{4})[\/.\-](\d{1,2})[\/.\-](\d{1,2})(?:$|[\sT])/', $valeur, $m) === 1) {
            [$a, $mois, $j] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{4}|\d{2})(?:$|\s)/', $valeur, $m) === 1) {
            [$j, $mois, $a] = [(int) $m[1], (int) $m[2], (int) $m[3]];
            $a += $a < 100 ? 2000 : 0;
        } else {
            return null;
        }

        return checkdate($mois, $j, $a) ? CarbonImmutable::create($a, $mois, $j) : null;
    }

    /**
     * Montant d'une cellule en centimes signés, sans passer par les flottants.
     * Accepte « 1 234 567 », « -1.234,50 », « 1,234.50 », « (500) », « 500- »,
     * « 25 000 FCFA ». Null si la cellule est vide ou illisible.
     */
    public function montant(?string $valeur, ?string $separateurDecimal = null): ?int
    {
        $texte = trim((string) $valeur);

        if ($texte === '') {
            return null;
        }

        if (preg_match('/^-?\d+(\.\d+)?E[+-]?\d+$/i', $texte) === 1) {
            return (int) round((float) $texte * 100);
        }

        $negatif = str_starts_with($texte, '-') || str_ends_with($texte, '-')
            || (str_starts_with($texte, '(') && str_ends_with($texte, ')'));
        $texte = (string) preg_replace('/[^\d.,]/u', '', $texte);

        if ($texte === '' || preg_match('/\d/', $texte) !== 1) {
            return null;
        }

        $decimal = $separateurDecimal ?? $this->separateurDecimal($texte);
        $milliers = $decimal === ',' ? '.' : ',';
        $texte = str_replace($milliers, '', $texte);
        [$entier, $fraction] = array_pad(explode($decimal ?? '#', $texte, 2), 2, '');

        if (preg_match('/^\d*$/', $entier) !== 1 || preg_match('/^\d*$/', $fraction) !== 1 || strlen($entier) > 16) {
            return null;
        }

        $centimes = (int) $entier * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');

        if (strlen($fraction) > 2 && (int) $fraction[2] >= 5) {
            $centimes++;
        }

        return $negatif ? -$centimes : $centimes;
    }

    /**
     * Séparateur décimal probable : le dernier des deux s'ils sont présents,
     * sinon un séparateur unique suivi d'un ou deux chiffres (ou plus de
     * trois, comme les nombres bruts d'Excel). « 1,000 » est un millier.
     */
    private function separateurDecimal(string $texte): ?string
    {
        $virgule = strrpos($texte, ',');
        $point = strrpos($texte, '.');

        if ($virgule !== false && $point !== false) {
            return $virgule > $point ? ',' : '.';
        }

        foreach ([',', '.'] as $separateur) {
            if (substr_count($texte, $separateur) === 1) {
                $decimales = strlen($texte) - strrpos($texte, $separateur) - 1;

                return $decimales === 3 ? null : $separateur;
            }
        }

        return null;
    }

    /**
     * @return list<list<string|null>>
     */
    private function lignesCsv(string $chemin, ?string $separateur): array
    {
        $contenu = @file_get_contents($chemin);

        if ($contenu === false || trim($contenu) === '') {
            throw new ReleveIllisible('Le fichier est vide.');
        }

        $contenu = (string) preg_replace('/^\xEF\xBB\xBF/', '', $contenu);

        if (str_starts_with($contenu, "\xFF\xFE") || str_starts_with($contenu, "\xFE\xFF")) {
            $contenu = (string) mb_convert_encoding($contenu, 'UTF-8', 'UTF-16');
        } elseif (! mb_check_encoding($contenu, 'UTF-8')) {
            $contenu = (string) mb_convert_encoding($contenu, 'UTF-8', 'Windows-1252');
        }

        $separateur ??= $this->separateurCsv($contenu);
        $flux = fopen('php://temp', 'r+');
        fwrite($flux, $contenu);
        rewind($flux);

        $lignes = [];

        while (($ligne = fgetcsv($flux, null, $separateur, '"', '')) !== false && count($lignes) < self::LIGNES_MAX) {
            $lignes[] = array_map(fn ($v) => $v === null ? null : (string) $v, $ligne);
        }

        fclose($flux);

        return $lignes;
    }

    private function separateurCsv(string $contenu): string
    {
        $extrait = implode("\n", array_slice(preg_split('/\R/', $contenu) ?: [], 0, 40));
        $comptes = [];

        foreach ([';', "\t", ',', '|'] as $candidat) {
            $comptes[$candidat] = substr_count($extrait, $candidat);
        }

        arsort($comptes);

        return (string) array_key_first($comptes);
    }

    /**
     * Première feuille d'un classeur .xlsx, lue directement dans l'archive
     * (cellules en texte brut ; les dates sont des numéros de série).
     *
     * @return list<list<string|null>>
     */
    private function lignesXlsx(string $chemin): array
    {
        $zip = new ZipArchive;

        if ($zip->open($chemin) !== true) {
            throw new ReleveIllisible('Fichier Excel illisible.');
        }

        try {
            $partages = $this->chainesPartagees($zip->getFromName('xl/sharedStrings.xml') ?: null);
            $feuille = $zip->getFromName($this->cheminPremiereFeuille($zip));

            if ($feuille === false) {
                throw new ReleveIllisible('Le classeur Excel ne contient aucune feuille.');
            }

            $xml = @simplexml_load_string($feuille, options: LIBXML_NONET);

            if ($xml === false) {
                throw new ReleveIllisible('Fichier Excel illisible.');
            }

            $lignes = [];

            foreach ($xml->sheetData->row ?? [] as $row) {
                $ligne = [];

                foreach ($row->c as $cellule) {
                    $index = $this->indexColonne((string) $cellule['r']) ?? count($ligne);
                    $type = (string) $cellule['t'];
                    $valeur = match ($type) {
                        's' => $partages[(int) $cellule->v] ?? null,
                        'inlineStr' => $this->texteRiche($cellule->is),
                        default => isset($cellule->v) ? (string) $cellule->v : null,
                    };
                    $ligne += array_fill(0, $index, null);
                    $ligne[$index] = $valeur;
                }

                ksort($ligne);
                $lignes[] = array_values($ligne);

                if (count($lignes) >= self::LIGNES_MAX) {
                    break;
                }
            }

            return $lignes;
        } finally {
            $zip->close();
        }
    }

    private function cheminPremiereFeuille(ZipArchive $zip): string
    {
        $classeur = @simplexml_load_string((string) $zip->getFromName('xl/workbook.xml'), options: LIBXML_NONET);
        $liens = @simplexml_load_string((string) $zip->getFromName('xl/_rels/workbook.xml.rels'), options: LIBXML_NONET);

        if ($classeur !== false && $liens !== false) {
            $id = (string) ($classeur->sheets->sheet[0]?->attributes('r', true)['id'] ?? '');

            foreach ($liens->Relationship as $lien) {
                if ((string) $lien['Id'] === $id) {
                    $cible = ltrim((string) $lien['Target'], '/');

                    return str_starts_with($cible, 'xl/') ? $cible : 'xl/'.$cible;
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    /**
     * @return list<string>
     */
    private function chainesPartagees(?string $xml): array
    {
        if ($xml === null || ($document = @simplexml_load_string($xml, options: LIBXML_NONET)) === false) {
            return [];
        }

        $chaines = [];

        foreach ($document->si as $si) {
            $chaines[] = $this->texteRiche($si);
        }

        return $chaines;
    }

    private function texteRiche(?\SimpleXMLElement $element): string
    {
        if ($element === null) {
            return '';
        }

        if (isset($element->t)) {
            return (string) $element->t;
        }

        $texte = '';

        foreach ($element->r as $morceau) {
            $texte .= (string) $morceau->t;
        }

        return $texte;
    }

    private function indexColonne(string $reference): ?int
    {
        if (preg_match('/^([A-Z]+)\d*$/', $reference, $m) !== 1) {
            return null;
        }

        $index = 0;

        foreach (str_split($m[1]) as $lettre) {
            $index = $index * 26 + (ord($lettre) - 64);
        }

        return $index - 1;
    }
}
