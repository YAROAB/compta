<?php

namespace App\Http\Controllers\Comptabilite;

use App\Http\Controllers\Controller;
use App\Models\Compte;
use App\Models\Exercice;
use App\Models\Organisation;
use App\Queries\Mouvements;
use App\Queries\PeriodeConsultation;
use App\Queries\RecettesDepenses;
use App\Support\Montant;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ConsultationController extends Controller
{
    /** Au-delà, le grand livre d'un compte s'exporte plutôt qu'il ne s'affiche. */
    public const LIGNES_MAX = 2000;

    public function __construct(private Mouvements $mouvements) {}

    public function balance(Request $request): Response
    {
        $organisation = $this->organisation($request);
        $periode = PeriodeConsultation::depuis($request, $organisation);
        $soldes = $periode ? $this->mouvements->balance($periode) : collect();

        return Inertia::render('consultation/Balance', [
            ...$this->contexte($organisation, $periode),
            'classes' => $soldes->groupBy('classe')->map(fn (Collection $comptes, int $classe) => [
                'classe' => $classe,
                'comptes' => $comptes->map(fn (array $c) => $this->ligneBalance($c))->values(),
                'total' => $this->ligneBalance($this->total($comptes)),
            ])->values(),
            'total' => $this->ligneBalance($this->total($soldes)),
        ]);
    }

    public function recettesDepenses(Request $request, RecettesDepenses $etat): Response
    {
        $organisation = $this->organisation($request);
        $periode = PeriodeConsultation::depuis($request, $organisation);
        $unites = fn (array $lignes) => array_map(fn (array $l) => array_map(fn ($v) => is_int($v) ? $v / 100 : $v, $l), $lignes);
        $r = $periode ? $etat->handle($periode) : null;

        return Inertia::render('consultation/RecettesDepenses', [
            ...$this->contexte($organisation, $periode),
            'etat' => $r ? [
                'recettes' => $unites($r['recettes']),
                'depenses' => $unites($r['depenses']),
                'tresorerie' => $unites($r['tresorerie']),
                'total_recettes' => $r['total_recettes'] / 100,
                'total_depenses' => $r['total_depenses'] / 100,
                'ouverture' => $r['ouverture'] / 100,
                'cloture' => $r['cloture'] / 100,
                'smt' => $r['smt'] ? [
                    ...$r['smt'],
                    'seuil' => $r['smt']['seuil'] / 100,
                    'categories' => array_map(fn (array $c) => [
                        ...$c,
                        'n' => $c['n'] / 100,
                        'n1' => $c['n1'] === null ? null : $c['n1'] / 100,
                        'cumul' => $c['cumul'] / 100,
                    ], $r['smt']['categories']),
                ] : null,
            ] : null,
        ]);
    }

    public function exporterRecettesDepenses(Request $request, RecettesDepenses $etat): StreamedResponse
    {
        $organisation = $this->organisation($request);
        $periode = PeriodeConsultation::depuis($request, $organisation);
        abort_if($periode === null, 404);
        $r = $etat->handle($periode);

        return $this->csv("recettes-depenses-{$periode->du->toDateString()}-{$periode->au->toDateString()}.csv", function ($sortie) use ($r) {
            fputcsv($sortie, ['Rubrique', 'Libellé', 'Recettes', 'Dépenses'], ';');
            fputcsv($sortie, ['', 'Trésorerie au début de la période', $this->nombre($r['ouverture']), ''], ';');

            foreach ($r['recettes'] as $l) {
                fputcsv($sortie, [$l['rubrique'], $l['libelle'], $this->nombre($l['montant']), ''], ';');
            }

            foreach ($r['depenses'] as $l) {
                fputcsv($sortie, [$l['rubrique'], $l['libelle'], '', $this->nombre($l['montant'])], ';');
            }

            fputcsv($sortie, ['TOTAL', '', $this->nombre($r['total_recettes']), $this->nombre($r['total_depenses'])], ';');
            fputcsv($sortie, ['', 'Trésorerie à la fin de la période', $this->nombre($r['cloture']), ''], ';');
        });
    }

    public function grandLivre(Request $request): Response
    {
        $organisation = $this->organisation($request);
        $periode = PeriodeConsultation::depuis($request, $organisation);

        $compte = $organisation->comptes()->find((int) $request->query('compte'));

        if ($compte === null && $periode !== null) {
            $premier = $this->mouvements->balance($periode)->first();
            $compte = $premier ? $organisation->comptes()->find($premier['compte_id']) : null;
        }

        return Inertia::render('consultation/GrandLivre', [
            ...$this->contexte($organisation, $periode),
            'comptes' => $organisation->comptes()->imputables()->orderBy('numero')
                ->get(['id', 'numero', 'libelle'])
                ->map(fn (Compte $c) => [$c->id, $c->numero, $c->libelle]),
            'compte' => $compte?->only(['id', 'numero', 'libelle', 'lettrable']),
            'releve' => $compte && $periode ? $this->releve($periode, $compte) : null,
        ]);
    }

    public function exporterBalance(Request $request): StreamedResponse
    {
        $organisation = $this->organisation($request);
        $periode = PeriodeConsultation::depuis($request, $organisation);
        abort_if($periode === null, 404);

        $soldes = $this->mouvements->balance($periode);

        return $this->csv("balance-{$periode->du->toDateString()}-{$periode->au->toDateString()}.csv", function ($sortie) use ($soldes) {
            fputcsv($sortie, ['Compte', 'Libellé', 'Ouverture débit', 'Ouverture crédit', 'Mouvements débit', 'Mouvements crédit', 'Solde débit', 'Solde crédit'], ';');

            foreach ($soldes as $c) {
                fputcsv($sortie, [
                    $c['numero'], $c['libelle'],
                    ...$this->colonnes($c['ouverture']),
                    $this->nombre($c['debit']), $this->nombre($c['credit']),
                    ...$this->colonnes($c['solde']),
                ], ';');
            }

            $t = $this->total($soldes);
            fputcsv($sortie, [
                'TOTAL', '',
                ...$this->colonnes($t['ouverture_debit'], $t['ouverture_credit']),
                $this->nombre($t['debit']), $this->nombre($t['credit']),
                ...$this->colonnes($t['solde_debit'], $t['solde_credit']),
            ], ';');
        });
    }

    public function exporterGrandLivre(Request $request): StreamedResponse
    {
        $organisation = $this->organisation($request);
        $periode = PeriodeConsultation::depuis($request, $organisation);
        abort_if($periode === null, 404);

        $seul = $organisation->comptes()->find((int) $request->query('compte'));
        $comptes = $seul
            ? collect([$seul])
            : $organisation->comptes()->whereIn('id', $this->mouvements->balance($periode)->pluck('compte_id'))->orderBy('numero')->get();

        $nom = $seul ? "grand-livre-{$seul->numero}" : 'grand-livre';

        return $this->csv("{$nom}-{$periode->du->toDateString()}-{$periode->au->toDateString()}.csv", function ($sortie) use ($comptes, $periode) {
            fputcsv($sortie, ['Compte', 'Libellé du compte', 'Date', 'Journal', 'N° écriture', 'Pièce', 'Libellé', 'Tiers', 'Débit', 'Crédit', 'Solde', 'Lettrage'], ';');

            foreach ($comptes as $compte) {
                $solde = $this->mouvements->soldeOuverture($periode, $compte->id);
                fputcsv($sortie, [$compte->numero, $compte->libelle, $periode->du->format('d/m/Y'), '', '', '', 'Solde à nouveau', '', '', '', $this->nombre($solde), ''], ';');

                foreach ($this->mouvements->lignesDuCompte($periode, $compte->id)->cursor() as $l) {
                    $debit = Montant::enCentimes($l->debit);
                    $credit = Montant::enCentimes($l->credit);
                    $solde += $debit - $credit;

                    fputcsv($sortie, [
                        $compte->numero, $compte->libelle,
                        date('d/m/Y', strtotime($l->date)), $l->journal,
                        $l->numero ? $l->journal.'-'.str_pad((string) $l->numero, 5, '0', STR_PAD_LEFT) : 'Brouillard',
                        $l->reference, $l->libelle_ligne ?? $l->libelle, $l->tiers,
                        $debit ? $this->nombre($debit) : '', $credit ? $this->nombre($credit) : '',
                        $this->nombre($solde), $l->lettrage,
                    ], ';');
                }
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function releve(PeriodeConsultation $periode, Compte $compte): array
    {
        $ouverture = $this->mouvements->soldeOuverture($periode, $compte->id);
        $lignes = $this->mouvements->lignesDuCompte($periode, $compte->id)->limit(self::LIGNES_MAX + 1)->get();
        $tronque = $lignes->count() > self::LIGNES_MAX;

        $solde = $ouverture;
        $debit = 0;
        $credit = 0;

        $rows = $lignes->take(self::LIGNES_MAX)->map(function ($l) use (&$solde, &$debit, &$credit) {
            $d = Montant::enCentimes($l->debit);
            $c = Montant::enCentimes($l->credit);
            $solde += $d - $c;
            $debit += $d;
            $credit += $c;

            return [
                'id' => $l->id,
                'ecriture_id' => $l->ecriture_id,
                'date' => $l->date,
                'journal' => $l->journal,
                'numero' => $l->numero ? $l->journal.'-'.str_pad((string) $l->numero, 5, '0', STR_PAD_LEFT) : null,
                'reference' => $l->reference,
                'libelle' => $l->libelle_ligne ?? $l->libelle,
                'tiers' => $l->tiers,
                'debit' => $d / 100,
                'credit' => $c / 100,
                'solde' => $solde / 100,
                'lettrage' => $l->lettrage,
            ];
        });

        return [
            'ouverture' => $ouverture / 100,
            'lignes' => $rows,
            'debit' => $debit / 100,
            'credit' => $credit / 100,
            'solde' => $solde / 100,
            'tronque' => $tronque,
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $soldes
     * @return array<string, int>
     */
    private function total(Collection $soldes): array
    {
        return [
            'ouverture_debit' => $soldes->sum(fn ($c) => max($c['ouverture'], 0)),
            'ouverture_credit' => $soldes->sum(fn ($c) => max(-$c['ouverture'], 0)),
            'debit' => $soldes->sum('debit'),
            'credit' => $soldes->sum('credit'),
            'solde_debit' => $soldes->sum(fn ($c) => max($c['solde'], 0)),
            'solde_credit' => $soldes->sum(fn ($c) => max(-$c['solde'], 0)),
        ];
    }

    /**
     * Ligne de balance à six colonnes, en unités monétaires.
     *
     * @param  array<string, mixed>  $c
     * @return array<string, mixed>
     */
    private function ligneBalance(array $c): array
    {
        $ouvertureDebit = $c['ouverture_debit'] ?? max($c['ouverture'], 0);
        $ouvertureCredit = $c['ouverture_credit'] ?? max(-$c['ouverture'], 0);
        $soldeDebit = $c['solde_debit'] ?? max($c['solde'], 0);
        $soldeCredit = $c['solde_credit'] ?? max(-$c['solde'], 0);

        return [
            ...(isset($c['compte_id']) ? ['compte_id' => $c['compte_id'], 'numero' => $c['numero'], 'libelle' => $c['libelle']] : []),
            'ouverture_debit' => $ouvertureDebit / 100,
            'ouverture_credit' => $ouvertureCredit / 100,
            'debit' => $c['debit'] / 100,
            'credit' => $c['credit'] / 100,
            'solde_debit' => $soldeDebit / 100,
            'solde_credit' => $soldeCredit / 100,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function contexte(Organisation $organisation, ?PeriodeConsultation $periode): array
    {
        return [
            'exercices' => $organisation->exercices()->get()->map(fn (Exercice $e) => [
                'value' => (string) $e->id,
                'label' => $e->libelle,
                'date_debut' => $e->date_debut->toDateString(),
                'date_fin' => $e->date_fin->toDateString(),
            ]),
            'filtres' => $periode?->filtres(),
            'query' => $periode?->query() ?? [],
        ];
    }

    /**
     * Débit et crédit d'un solde signé (positif au débit).
     *
     * @return array{0: string, 1: string}
     */
    private function colonnes(int $soldeOuDebit, ?int $credit = null): array
    {
        if ($credit !== null) {
            return [$this->nombre($soldeOuDebit), $this->nombre($credit)];
        }

        return $soldeOuDebit >= 0
            ? [$soldeOuDebit ? $this->nombre($soldeOuDebit) : '', '']
            : ['', $this->nombre(-$soldeOuDebit)];
    }

    /**
     * Nombre lisible par un tableur en français : virgule décimale.
     */
    private function nombre(int $centimes): string
    {
        $texte = Montant::versDecimal(abs($centimes));
        $texte = str_ends_with($texte, '.00') ? substr($texte, 0, -3) : $texte;

        return ($centimes < 0 ? '-' : '').str_replace('.', ',', $texte);
    }

    /**
     * @param  callable(resource): void  $ecrire
     */
    private function csv(string $fichier, callable $ecrire): StreamedResponse
    {
        return response()->streamDownload(function () use ($ecrire) {
            $sortie = fopen('php://output', 'w');
            // BOM : Excel reconnaît alors l'UTF-8 et les accents.
            fwrite($sortie, "\xEF\xBB\xBF");
            $ecrire($sortie);
            fclose($sortie);
        }, $fichier, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function organisation(Request $request): Organisation
    {
        return $request->user()->currentOrganisation;
    }
}
