<?php

namespace App\Services\Pieces;

use Smalot\PdfParser\Parser;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Lit le texte d'une pièce, sans service externe : texte d'un PDF, ou OCR
 * Tesseract (français) pour une photo ou un PDF scanné.
 */
class ExtracteurTexte
{
    /** En deçà, un PDF est considéré comme scanné (sans couche texte). */
    private const TEXTE_MINIMAL = 20;

    public function extraire(string $chemin, string $mime): string
    {
        $texte = match (true) {
            $mime === 'application/pdf' => $this->pdf($chemin),
            str_starts_with($mime, 'image/') => $this->ocr($chemin),
            default => throw new PieceIlisible('Format non pris en charge : déposez un PDF ou une photo (JPEG, PNG, WebP).'),
        };

        // Une page blanche ou une photo floue passe l'OCR sans erreur mais ne donne rien.
        if (trim($texte) === '') {
            throw new PieceIlisible('Aucun texte lisible dans cette pièce : vérifiez qu\'elle n\'est pas vide ou floue.');
        }

        return $texte;
    }

    private function pdf(string $chemin): string
    {
        $texte = $this->textePdf($chemin);

        return mb_strlen(trim($texte)) >= self::TEXTE_MINIMAL ? $texte : $this->ocrPdf($chemin);
    }

    public function ocrDisponible(): bool
    {
        return $this->binaire('tesseract') !== null;
    }

    private function textePdf(string $chemin): string
    {
        try {
            return (new Parser)->parseFile($chemin)->getText();
        } catch (Throwable) {
            return '';
        }
    }

    private function ocrPdf(string $chemin): string
    {
        $pdftoppm = $this->binaire('pdftoppm');

        if ($pdftoppm === null || ! $this->ocrDisponible()) {
            throw new PieceIlisible('Ce PDF est une image scannée et la reconnaissance de caractères (Tesseract) n\'est pas installée sur le serveur.');
        }

        $dossier = sys_get_temp_dir().'/piece-'.bin2hex(random_bytes(6));
        mkdir($dossier);

        try {
            // Les deux premières pages suffisent pour une facture ou un reçu.
            $process = new Process([$pdftoppm, '-r', '300', '-gray', '-png', '-f', '1', '-l', '2', $chemin, $dossier.'/page']);
            $process->setTimeout(60)->run();

            $pages = glob($dossier.'/page*.png') ?: [];
            sort($pages);

            return implode("\n", array_map(fn (string $page) => $this->ocr($page), $pages));
        } finally {
            array_map('unlink', glob($dossier.'/*') ?: []);
            rmdir($dossier);
        }
    }

    private function ocr(string $chemin): string
    {
        $tesseract = $this->binaire('tesseract');

        if ($tesseract === null) {
            throw new PieceIlisible('La lecture des photos demande la reconnaissance de caractères (Tesseract), qui n\'est pas installée sur le serveur. Déposez un PDF.');
        }

        $process = new Process([$tesseract, $chemin, 'stdout', '-l', config('services.ocr.langues', 'fra'), '--psm', '4']);
        $process->setTimeout(90)->run();

        if (! $process->isSuccessful()) {
            throw new PieceIlisible('La reconnaissance de caractères a échoué sur cette pièce.');
        }

        return $process->getOutput();
    }

    private function binaire(string $nom): ?string
    {
        $configure = config("services.ocr.$nom");

        return is_string($configure) && $configure !== '' ? $configure : (new ExecutableFinder)->find($nom);
    }
}
