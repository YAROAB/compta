<?php

namespace App\Http\Controllers\Comptabilite;

use App\Exports\ClasseurXlsx;
use App\Exports\Document;
use App\Exports\DocumentPdf;
use App\Exports\EtatsExportables;
use App\Http\Controllers\Controller;
use App\Models\Organisation;
use App\Models\Projet;
use App\Queries\PeriodeConsultation;
use App\Support\Montant;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Exports Excel (.xlsx) et PDF des états, avec l'en-tête de l'organisation.
 * Mêmes filtres que la consultation (exercice, du, au, brouillard).
 */
class ExportController extends Controller
{
    public function __construct(private EtatsExportables $etats) {}

    public function balance(Request $request, string $format): Response
    {
        return $this->telecharger($this->etats->balance($this->periode($request)), $format);
    }

    public function grandLivre(Request $request, string $format): Response
    {
        $compte = (int) $request->query('compte') ?: null;

        return $this->telecharger($this->etats->grandLivre($this->periode($request), $compte), $format);
    }

    public function journal(Request $request, string $format): Response
    {
        $journal = (int) $request->query('journal') ?: null;

        return $this->telecharger($this->etats->journal($this->periode($request), $journal), $format);
    }

    public function etatsFinanciers(Request $request, string $format): Response
    {
        return $this->telecharger($this->etats->etatsFinanciers($this->periode($request)), $format);
    }

    public function recettesDepenses(Request $request, string $format): Response
    {
        return $this->telecharger($this->etats->recettesDepenses($this->periode($request)), $format);
    }

    public function projet(Request $request, Projet $projet, string $format): Response
    {
        abort_unless($projet->organisation_id === $this->organisation($request)->id, 404);

        $date = fn (string $champ) => is_string($request->query($champ)) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->query($champ))
            ? CarbonImmutable::parse($request->query($champ))
            : null;
        $debut = CarbonImmutable::parse($projet->date_debut);
        $au = $date('au') ?? CarbonImmutable::today()->min(CarbonImmutable::parse($projet->date_fin))->max($debut);
        $du = $date('du') ?? $debut;
        $du = $du->gt($au) ? $au : $du;

        $releve = $request->query('releve');
        $negatif = is_string($releve) && str_starts_with(trim($releve), '-');
        $releve = is_string($releve) ? ltrim(trim($releve), '-') : null;
        $releve = $releve !== null && $releve !== '' && Montant::estValide($releve)
            ? ($negatif ? -1 : 1) * Montant::enCentimes($releve)
            : null;

        return $this->telecharger($this->etats->projet($projet, $du, $au, $request->boolean('brouillard'), $releve), $format);
    }

    private function telecharger(Document $document, string $format): Response
    {
        if ($format === 'pdf') {
            abort_if(
                $document->nombreDeLignes() > DocumentPdf::LIGNES_MAX,
                422,
                'État trop volumineux pour un PDF ('.$document->nombreDeLignes().' lignes) : exportez-le en Excel ou réduisez la période.',
            );

            return response(app(DocumentPdf::class)->contenu($document), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="'.$document->nomFichier.'.pdf"',
            ]);
        }

        return response(app(ClasseurXlsx::class)->contenu($document), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$document->nomFichier.'.xlsx"',
        ]);
    }

    private function periode(Request $request): PeriodeConsultation
    {
        $periode = PeriodeConsultation::depuis($request, $this->organisation($request));
        abort_if($periode === null, 404);

        return $periode;
    }

    private function organisation(Request $request): Organisation
    {
        return $request->user()->currentOrganisation;
    }
}
