<?php

namespace App\Http\Controllers\Comptabilite;

use App\Enums\StatutExercice;
use App\Enums\TypeImport;
use App\Http\Controllers\Controller;
use App\Models\Exercice;
use App\Models\Organisation;
use App\Services\Import\Analyse;
use App\Services\Import\FichierIllisible;
use App\Services\Import\Importateur;
use App\Services\Import\LecteurTableur;
use App\Services\Import\Tableau;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reprise de données depuis Excel, CSV ou FEC : dépôt du fichier, aperçu
 * avec rapport d'erreurs, puis import si le fichier est sans erreur.
 * Le fichier est conservé entre l'aperçu et l'import, puis supprimé.
 */
class ImportController extends Controller
{
    public function index(Request $request): Response
    {
        $organisation = $this->organisation($request);
        Gate::authorize('view', $organisation);

        return Inertia::render('imports/Index', [
            'types' => collect(TypeImport::cases())->map(fn (TypeImport $t) => [
                'value' => $t->value,
                'label' => $t->label(),
                'description' => $t->description(),
                'colonnes' => $t->modele()[0],
                'demandeExercice' => $t->demandeExercice(),
                'demandeDate' => $t->demandeDate(),
                'autorise' => $request->user()->can($t->droit(), $organisation),
            ]),
            'exercices' => $organisation->exercices()
                ->where('statut', StatutExercice::Ouvert)
                ->orderBy('date_debut')
                ->get(['id', 'libelle'])
                ->map(fn (Exercice $e) => ['value' => (string) $e->id, 'label' => $e->libelle]),
            'typeInitial' => TypeImport::tryFrom((string) $request->query('type'))?->value ?? TypeImport::PlanComptable->value,
        ]);
    }

    public function store(Request $request, LecteurTableur $lecteur): RedirectResponse
    {
        $organisation = $this->organisation($request);
        $type = TypeImport::tryFrom((string) $request->input('type'));

        $donnees = $request->validate([
            'type' => ['required', Rule::enum(TypeImport::class)],
            'fichier' => ['required', 'file', 'max:10240', 'extensions:xlsx,csv,txt,tsv'],
            'exercice_id' => [
                Rule::requiredIf($type?->demandeExercice() ?? false),
                'nullable',
                Rule::exists('exercices', 'id')->where('organisation_id', $organisation->id)->where('statut', StatutExercice::Ouvert->value),
            ],
            'date' => [Rule::requiredIf($type?->demandeDate() ?? false), 'nullable', 'date_format:Y-m-d'],
        ], [
            'date.required' => 'Indiquez la date d\'arrêté de la balance.',
            'date.date_format' => 'Date invalide.',
            'fichier.required' => 'Choisissez un fichier.',
            'fichier.max' => 'Le fichier dépasse 10 Mo.',
            'fichier.extensions' => 'Déposez un classeur Excel (.xlsx) ou un fichier texte (.csv, .txt).',
            'exercice_id.required' => 'Choisissez l\'exercice.',
            'exercice_id.exists' => 'Choisissez un exercice ouvert.',
        ]);

        Gate::authorize($type->droit(), $organisation);

        $this->nettoyer($organisation);

        $fichier = $request->file('fichier');
        $extension = strtolower($fichier->getClientOriginalExtension());
        $jeton = (string) Str::uuid();
        $dossier = $this->dossier($organisation);

        try {
            $lecteur->lire((string) $fichier->getRealPath(), $extension);
        } catch (FichierIllisible $e) {
            throw ValidationException::withMessages(['fichier' => $e->getMessage()]);
        }

        $fichier->storeAs($dossier, "{$jeton}.{$extension}", 'local');
        Storage::disk('local')->put("{$dossier}/{$jeton}.json", (string) json_encode([
            'type' => $type->value,
            'extension' => $extension,
            'nom' => mb_substr($fichier->getClientOriginalName(), 0, 255),
            'exercice_id' => isset($donnees['exercice_id']) ? (int) $donnees['exercice_id'] : null,
            'date' => $type->demandeDate() ? $donnees['date'] : null,
            'user_id' => $request->user()->id,
        ]));

        return to_route('imports.show', $jeton);
    }

    public function show(Request $request, string $import, LecteurTableur $lecteur): Response
    {
        $organisation = $this->organisation($request);
        $meta = $this->meta($organisation, $import);
        $type = TypeImport::from($meta['type']);
        Gate::authorize($type->droit(), $organisation);

        [$tableau, $analyse, $exercice] = $this->analyser($organisation, $import, $meta, $lecteur);

        return Inertia::render('imports/Apercu', [
            'jeton' => $import,
            'type' => ['value' => $type->value, 'label' => $type->label()],
            'fichier' => $meta['nom'],
            'exercice' => $exercice?->libelle,
            'lignes' => $tableau->nombreLignes(),
            'colonnesReconnues' => collect($tableau->entetes)->map(fn (string $entete, string $champ) => $entete)->values(),
            'colonnesIgnorees' => $tableau->ignorees,
            'analyse' => $analyse->versTableau(),
        ]);
    }

    public function importer(Request $request, string $import, LecteurTableur $lecteur): RedirectResponse
    {
        $organisation = $this->organisation($request);
        $meta = $this->meta($organisation, $import);
        $type = TypeImport::from($meta['type']);
        Gate::authorize($type->droit(), $organisation);

        [, $analyse, $exercice] = $this->analyser($organisation, $import, $meta, $lecteur);

        if (! $analyse->peutImporter()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Le fichier contient des erreurs : corrigez-les avant d\'importer.']);

            return to_route('imports.show', $import);
        }

        $resultat = $this->importateur($type, $meta)->importer($organisation, $request->user(), $analyse, $exercice);

        $this->supprimer($organisation, $import, $meta['extension']);
        Inertia::flash('toast', ['type' => 'success', 'message' => $resultat['message']]);

        return redirect($resultat['url']);
    }

    public function destroy(Request $request, string $import): RedirectResponse
    {
        $organisation = $this->organisation($request);
        $meta = $this->meta($organisation, $import);
        Gate::authorize(TypeImport::from($meta['type'])->droit(), $organisation);
        $this->supprimer($organisation, $import, $meta['extension']);

        return to_route('imports.index', ['type' => $meta['type']]);
    }

    public function modele(Request $request, string $type): StreamedResponse
    {
        $type = TypeImport::tryFrom($type) ?? abort(404);
        Gate::authorize('view', $this->organisation($request));

        return response()->streamDownload(function () use ($type) {
            $flux = fopen('php://output', 'w');
            fwrite($flux, "\xEF\xBB\xBF");
            foreach ($type->modele() as $ligne) {
                fputcsv($flux, $ligne, ';', '"', '');
            }
            fclose($flux);
        }, "modele-import-{$type->value}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @param  array{type: string, extension: string, nom: string, exercice_id: int|null}  $meta
     * @return array{0: Tableau, 1: Analyse, 2: Exercice|null}
     */
    private function analyser(Organisation $organisation, string $jeton, array $meta, LecteurTableur $lecteur): array
    {
        $type = TypeImport::from($meta['type']);
        $importateur = $this->importateur($type, $meta);
        $chemin = Storage::disk('local')->path($this->dossier($organisation)."/{$jeton}.{$meta['extension']}");
        $exercice = $meta['exercice_id'] ? $organisation->exercices()->find($meta['exercice_id']) : null;

        try {
            $tableau = Tableau::depuis($lecteur->lire($chemin, $meta['extension']), $importateur->champs());
        } catch (FichierIllisible) {
            abort(404);
        }

        return [$tableau, $importateur->analyser($organisation, $tableau, $exercice), $exercice];
    }

    /**
     * @param  array{date?: string|null}  $meta
     */
    private function importateur(TypeImport $type, array $meta): Importateur
    {
        $importateur = app($type->importateur());
        $importateur->date = empty($meta['date']) ? null : CarbonImmutable::parse($meta['date']);

        return $importateur;
    }

    /**
     * @return array{type: string, extension: string, nom: string, exercice_id: int|null}
     */
    private function meta(Organisation $organisation, string $jeton): array
    {
        abort_unless(Str::isUuid($jeton), 404);
        $chemin = $this->dossier($organisation)."/{$jeton}.json";
        abort_unless(Storage::disk('local')->exists($chemin), 404);

        return json_decode((string) Storage::disk('local')->get($chemin), true);
    }

    private function supprimer(Organisation $organisation, string $jeton, string $extension): void
    {
        $dossier = $this->dossier($organisation);
        Storage::disk('local')->delete(["{$dossier}/{$jeton}.json", "{$dossier}/{$jeton}.{$extension}"]);
    }

    /**
     * Fichiers déposés il y a plus d'un jour et jamais importés.
     */
    private function nettoyer(Organisation $organisation): void
    {
        $disque = Storage::disk('local');

        foreach ($disque->files($this->dossier($organisation)) as $fichier) {
            if ($disque->lastModified($fichier) < now()->subDay()->getTimestamp()) {
                $disque->delete($fichier);
            }
        }
    }

    /**
     * Les fichiers d'une organisation sont rangés à part : un jeton d'une
     * autre organisation n'y est jamais trouvé.
     */
    private function dossier(Organisation $organisation): string
    {
        return "imports/{$organisation->id}";
    }

    private function organisation(Request $request): Organisation
    {
        return $request->user()->currentOrganisation;
    }
}
