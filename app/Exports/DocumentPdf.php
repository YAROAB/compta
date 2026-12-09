<?php

namespace App\Exports;

use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Met un document en page au format PDF (A4) avec dompdf : en-tête de
 * l'organisation, tableaux, numéros de page en pied.
 */
class DocumentPdf
{
    /** Au-delà, la mise en page devient trop lente : l'export Excel s'impose. */
    public const LIGNES_MAX = 4000;

    public function contenu(Document $document): string
    {
        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setDefaultFont('DejaVu Sans');
        $options->setChroot(resource_path('views/exports'));

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml(view('exports.document', ['document' => $document])->render(), 'UTF-8');
        $dompdf->setPaper('A4', $document->paysage ? 'landscape' : 'portrait');
        $dompdf->render();

        $canvas = $dompdf->getCanvas();
        $police = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $pied = $document->organisation->nom.' · '.$document->titre.' · édité le '.$document->genereLe->format('d/m/Y');
        $canvas->page_text(28, $canvas->get_height() - 24, $pied, $police, 7, [0.35, 0.35, 0.35]);
        $canvas->page_text($canvas->get_width() - 90, $canvas->get_height() - 24, 'Page {PAGE_NUM} / {PAGE_COUNT}', $police, 7, [0.35, 0.35, 0.35]);

        return (string) $dompdf->output();
    }
}
