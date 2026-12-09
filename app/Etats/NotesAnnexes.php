<?php

namespace App\Etats;

use App\Enums\Referentiel;
use App\Etats\Notes\NotesSycebnl;
use App\Etats\Notes\NotesSyscohada;
use App\Queries\Mouvements;
use App\Queries\PeriodeConsultation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Notes annexes : tableaux chiffrés calculés depuis la balance (mouvements
 * de l'exercice ou comparaison N / N-1) et notes rédigées. Montants en
 * centimes.
 */
class NotesAnnexes
{
    public function __construct(private Mouvements $mouvements) {}

    /**
     * @return list<array<string, mixed>>
     */
    public static function definitions(Referentiel $referentiel): array
    {
        return $referentiel === Referentiel::Sycebnl ? NotesSycebnl::notes() : NotesSyscohada::notes();
    }

    /**
     * @param  array<string, string>  $textes  contenu des notes rédigées, par code
     * @return list<array<string, mixed>>
     */
    public function handle(PeriodeConsultation $periode, ?PeriodeConsultation $precedente, array $textes = []): array
    {
        $organisation = $periode->exercice->organisation;
        $balance = $this->mouvements->balance($periode);
        $balanceN1 = $precedente ? $this->mouvements->balance($precedente) : collect();
        $libelles = DB::table('comptes')
            ->where('organisation_id', $organisation->id)
            ->whereRaw('length(numero) = 3')
            ->pluck('libelle', 'numero');

        return array_map(fn (array $note) => match ($note['type']) {
            'texte' => [
                'code' => $note['code'],
                'titre' => $note['titre'],
                'type' => 'texte',
                'aide' => $note['aide'] ?? null,
                'contenu' => $textes[$note['code']] ?? '',
            ],
            'mouvements' => $this->mouvements($note, $balance),
            default => $this->comparatif($note, $balance, $balanceN1, $precedente !== null, $libelles),
        }, self::definitions($organisation->referentiel));
    }

    /**
     * Tableau de mouvements : ouverture, augmentations, diminutions, clôture.
     *
     * @param  array<string, mixed>  $note
     * @param  Collection<int, array<string, mixed>>  $balance
     * @return array<string, mixed>
     */
    private function mouvements(array $note, Collection $balance): array
    {
        $debiteur = $note['sens'] === 'D';
        $lignes = [];

        foreach ($note['rubriques'] as $r) {
            $comptes = $this->comptes($balance, $r);
            $ouverture = $comptes->sum('ouverture');
            $debit = $comptes->sum('debit');
            $credit = $comptes->sum('credit');
            $ligne = [
                'libelle' => $r['l'],
                'ouverture' => $debiteur ? $ouverture : -$ouverture,
                'augmentation' => $debiteur ? $debit : $credit,
                'diminution' => $debiteur ? $credit : $debit,
                'cloture' => $debiteur ? $ouverture + $debit - $credit : $credit - $debit - $ouverture,
            ];

            if ($ligne['ouverture'] !== 0 || $ligne['augmentation'] !== 0 || $ligne['diminution'] !== 0) {
                $lignes[] = $ligne;
            }
        }

        $total = ['libelle' => 'Total'];

        foreach (['ouverture', 'augmentation', 'diminution', 'cloture'] as $champ) {
            $total[$champ] = array_sum(array_column($lignes, $champ));
        }

        return [
            'code' => $note['code'],
            'titre' => $note['titre'],
            'type' => 'mouvements',
            'aide' => $note['aide'] ?? null,
            'colonnes' => $note['colonnes'] ?? ['Augmentations', 'Diminutions'],
            'lignes' => $lignes,
            'total' => $total,
        ];
    }

    /**
     * Comparaison des soldes N et N-1, par rubrique ou par compte à 3 chiffres.
     *
     * @param  array<string, mixed>  $note
     * @param  Collection<int, array<string, mixed>>  $balance
     * @param  Collection<int, array<string, mixed>>  $balanceN1
     * @param  Collection<string, string>  $libelles
     * @return array<string, mixed>
     */
    private function comparatif(array $note, Collection $balance, Collection $balanceN1, bool $avecN1, Collection $libelles): array
    {
        $groupes = [];

        if (isset($note['detail'])) {
            foreach ($note['detail'] as $i => $prefixes) {
                $sens = $note['sens_detail'][$i] ?? $note['sens'];
                $titre = isset($note['sens_detail'])
                    ? ($note['titres_detail'][$i] ?? ($sens === 'D' ? 'Charges' : 'Produits'))
                    : null;
                $rubriques = $this->comptes($balance->merge($balanceN1), ['c' => $prefixes])
                    ->map(fn (array $c) => substr($c['numero'], 0, 3))
                    ->unique()
                    ->sort()
                    ->map(fn (string $n) => ['l' => $libelles[$n] ?? $n, 'c' => [$n], 'numero' => $n, 's' => $sens])
                    ->values()
                    ->all();
                $groupes[] = $this->groupe($titre, $sens, $rubriques, $balance, $balanceN1);
            }
        } else {
            $groupes[] = $this->groupe(null, $note['sens'] ?? null, $note['rubriques'], $balance, $balanceN1);
        }

        return [
            'code' => $note['code'],
            'titre' => $note['titre'],
            'type' => 'comparatif',
            'aide' => $note['aide'] ?? null,
            'avec_n1' => $avecN1,
            'groupes' => $groupes,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rubriques
     * @param  Collection<int, array<string, mixed>>  $balance
     * @param  Collection<int, array<string, mixed>>  $balanceN1
     * @return array<string, mixed>
     */
    private function groupe(?string $titre, ?string $sens, array $rubriques, Collection $balance, Collection $balanceN1): array
    {
        $lignes = [];
        $total = 0;
        $totalN1 = 0;

        foreach ($rubriques as $r) {
            $s = $r['s'] ?? $sens;
            $n = $this->solde($this->comptes($balance, $r), $s);
            $n1 = $this->solde($this->comptes($balanceN1, $r), $s);

            if ($n === 0 && $n1 === 0) {
                continue;
            }

            $lignes[] = ['numero' => $r['numero'] ?? null, 'libelle' => $r['l'], 'n' => $n, 'n1' => $n1, 'deduire' => $sens !== null && $s !== $sens];
            $signe = $sens !== null && $s !== $sens ? -1 : 1;
            $total += $signe * $n;
            $totalN1 += $signe * $n1;
        }

        return [
            'titre' => $titre,
            'lignes' => $lignes,
            'total' => $sens === null ? null : ['n' => $total, 'n1' => $totalN1],
        ];
    }

    /**
     * Comptes de la balance retenus par une rubrique.
     *
     * @param  Collection<int, array<string, mixed>>  $balance
     * @param  array<string, mixed>  $rubrique
     * @return Collection<int, array<string, mixed>>
     */
    private function comptes(Collection $balance, array $rubrique): Collection
    {
        $commencePar = fn (string $numero, array $prefixes) => collect($prefixes)->contains(fn (string $p) => str_starts_with($numero, $p));

        return $balance->filter(fn (array $c) => $commencePar($c['numero'], $rubrique['c'])
            && ! $commencePar($c['numero'], $rubrique['x'] ?? [])
            && match ($rubrique['si'] ?? null) {
                'D' => $c['solde'] > 0,
                'C' => $c['solde'] < 0,
                default => true,
            });
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $comptes
     */
    private function solde(Collection $comptes, ?string $sens): int
    {
        $solde = (int) $comptes->sum('solde');

        return $sens === 'C' ? -$solde : $solde;
    }
}
