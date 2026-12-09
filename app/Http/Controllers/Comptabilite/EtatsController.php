<?php

namespace App\Http\Controllers\Comptabilite;

use App\Etats\EtatsFinanciers;
use App\Etats\NotesAnnexes;
use App\Etats\TableauFluxTresorerie;
use App\Http\Controllers\Controller;
use App\Models\Exercice;
use App\Models\Organisation;
use App\Queries\PeriodeConsultation;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class EtatsController extends Controller
{
    public function __construct(private EtatsFinanciers $etats, private TableauFluxTresorerie $tft) {}

    public function index(Request $request): Response
    {
        $organisation = $request->user()->currentOrganisation;
        $periode = PeriodeConsultation::depuis($request, $organisation);
        $n = $periode ? $this->etats->handle($periode) : null;
        $tft = $periode ? $this->tft->handle($periode) : null;
        $precedent = $periode ? $this->precedent($organisation, $periode->exercice) : null;
        $periodeN1 = $precedent ? new PeriodeConsultation(
            $precedent,
            CarbonImmutable::parse($precedent->date_debut),
            CarbonImmutable::parse($precedent->date_fin),
            false,
        ) : null;
        $n1 = $periodeN1 ? $this->etats->handle($periodeN1) : null;
        $tftN1 = $periodeN1 ? $this->tft->handle($periodeN1) : null;
        $enLignes = fn (?array $t) => $t === null ? null : array_map(
            fn (array $l) => [...$l, 'brut' => $l['valeur'], 'amort' => 0, 'net' => $l['valeur']],
            $t,
        );

        return Inertia::render('etats/Index', [
            'referentiel' => $organisation->referentiel->value,
            'exercices' => $organisation->exercices()->get()->map(fn (Exercice $e) => [
                'value' => (string) $e->id,
                'label' => $e->libelle,
                'date_debut' => $e->date_debut->toDateString(),
                'date_fin' => $e->date_fin->toDateString(),
            ]),
            'filtres' => $periode?->filtres(),
            'exercicePrecedent' => $precedent?->libelle,
            'etats' => $n ? [
                'actif' => $this->fusionner($n['actif'], $n1['actif'] ?? null),
                'passif' => $this->fusionner($n['passif'], $n1['passif'] ?? null),
                'resultat' => $this->fusionner($n['resultat'], $n1['resultat'] ?? null),
                'tft' => $this->fusionner($enLignes($tft), $enLignes($tftN1)),
                'non_classes' => array_map(fn ($c) => [...$c, 'solde' => $c['solde'] / 100], $n['non_classes']),
            ] : null,
        ]);
    }

    public function notes(Request $request, NotesAnnexes $notes): Response
    {
        $organisation = $request->user()->currentOrganisation;
        $periode = PeriodeConsultation::depuis($request, $organisation);
        $precedent = $periode ? $this->precedent($organisation, $periode->exercice) : null;
        $periodeN1 = $precedent ? new PeriodeConsultation(
            $precedent,
            CarbonImmutable::parse($precedent->date_debut),
            CarbonImmutable::parse($precedent->date_fin),
            false,
        ) : null;
        $textes = $periode ? $periode->exercice->notesAnnexes()->pluck('contenu', 'code')->all() : [];

        return Inertia::render('etats/Notes', [
            'referentiel' => $organisation->referentiel->value,
            'exercices' => $organisation->exercices()->get()->map(fn (Exercice $e) => [
                'value' => (string) $e->id,
                'label' => $e->libelle,
                'date_debut' => $e->date_debut->toDateString(),
                'date_fin' => $e->date_fin->toDateString(),
            ]),
            'filtres' => $periode?->filtres(),
            'exercice' => $periode?->exercice->id,
            'exercicePrecedent' => $precedent?->libelle,
            'peutRediger' => $request->user()->can('gererExercices', $organisation),
            'notes' => $periode ? $this->enUnites($notes->handle($periode, $periodeN1, $textes)) : null,
        ]);
    }

    public function enregistrerNote(Request $request, Exercice $exercice, string $code): RedirectResponse
    {
        $organisation = $request->user()->currentOrganisation;
        abort_unless($exercice->organisation_id === $organisation->id, 404);
        Gate::authorize('gererExercices', $organisation);

        $redigees = collect(NotesAnnexes::definitions($organisation->referentiel))
            ->where('type', 'texte')
            ->pluck('code');
        abort_unless($redigees->contains($code), 404);

        $contenu = trim((string) $request->validate(['contenu' => ['nullable', 'string', 'max:20000']])['contenu']);

        if ($contenu === '') {
            $exercice->notesAnnexes()->where('code', $code)->delete();
        } else {
            $exercice->notesAnnexes()->updateOrCreate(['code' => $code], ['contenu' => $contenu]);
        }

        return back();
    }

    /**
     * Convertit les montants des notes (centimes) en unités.
     */
    private function enUnites(mixed $valeur, ?string $cle = null): mixed
    {
        if (is_array($valeur)) {
            $resultat = [];

            foreach ($valeur as $k => $v) {
                $resultat[$k] = $this->enUnites($v, is_string($k) ? $k : null);
            }

            return $resultat;
        }

        return is_int($valeur) && in_array($cle, ['ouverture', 'augmentation', 'diminution', 'cloture', 'n', 'n1'], true)
            ? $valeur / 100
            : $valeur;
    }

    /**
     * Lignes de l'exercice en unités, avec le net de l'exercice précédent.
     *
     * @param  list<array<string, mixed>>  $n
     * @param  list<array<string, mixed>>|null  $n1
     * @return list<array<string, mixed>>
     */
    private function fusionner(array $n, ?array $n1): array
    {
        $precedent = collect($n1 ?? [])->keyBy('ref');

        return array_map(fn (array $l) => [
            'ref' => $l['ref'],
            'libelle' => $l['libelle'],
            'total' => $l['total'],
            'brut' => $l['brut'] / 100,
            'amort' => $l['amort'] / 100,
            'net' => $l['net'] / 100,
            'net_n1' => $n1 === null ? null : ($precedent->get($l['ref'])['net'] ?? 0) / 100,
        ], $n);
    }

    private function precedent(Organisation $organisation, Exercice $exercice): ?Exercice
    {
        return $organisation->exercices()
            ->whereDate('date_fin', '<', $exercice->date_debut)
            ->reorder('date_fin', 'desc')
            ->first();
    }
}
