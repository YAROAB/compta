<?php

namespace App\Queries;

use App\Enums\TypeJournal;
use App\Models\Exercice;
use Illuminate\Support\Facades\DB;

/**
 * Éligibilité au système minimal de trésorerie (SYCEBNL, art. 6) : une
 * petite entité y est assujettie si aucune des cinq catégories de
 * ressources ne dépasse 30 millions FCFA, y compris en cumul sur deux
 * exercices. Montants en centimes.
 *
 * À confirmer avec l'expert-comptable : le rattachement des comptes à
 * chaque catégorie, et la lecture du cumul (par catégorie, exercice et
 * exercice précédent).
 */
class EligibiliteSmt
{
    public const SEUIL = 30_000_000_00;

    /**
     * Catégories de l'article 6 : comptes de bilan comptés au crédit
     * (ressources reçues), comptes de produits au solde.
     *
     * @return array<string, array{libelle: string, credit: list<string>, solde: list<string>}>
     */
    public static function categories(): array
    {
        return [
            'subventions' => ['libelle' => 'Subventions', 'credit' => ['14'], 'solde' => ['71', '88']],
            'cotisations' => ['libelle' => 'Cotisations et autres revenus', 'credit' => [], 'solde' => ['701', '705', '706', '707', '708', '77']],
            'dons' => ['libelle' => 'Dons et legs', 'credit' => ['167'], 'solde' => ['704']],
            'projet' => ['libelle' => 'Ressources du projet de développement', 'credit' => ['162', '163', '164', '165', '168'], 'solde' => ['702']],
            'autres' => ['libelle' => 'Autres ressources', 'credit' => [], 'solde' => ['703', '75', '82', '84']],
        ];
    }

    /**
     * @return array{
     *     seuil: int,
     *     precedent: string|null,
     *     categories: list<array{cle: string, libelle: string, n: int, n1: int|null, cumul: int, depasse: bool}>,
     *     eligible: bool,
     *     motifs: list<string>
     * }
     */
    public function handle(Exercice $exercice, bool $brouillard = false): array
    {
        $precedent = $exercice->organisation->exercices()
            ->whereDate('date_fin', '<', $exercice->date_debut)
            ->reorder('date_fin', 'desc')
            ->first();

        $categories = [];
        $motifs = [];

        foreach (self::categories() as $cle => $c) {
            $n = $this->montant($exercice, $c, $brouillard);
            $n1 = $precedent ? $this->montant($precedent, $c, false) : null;
            $cumul = $n + ($n1 ?? 0);
            $depasse = $n > self::SEUIL || $cumul > self::SEUIL;

            if ($n > self::SEUIL) {
                $motifs[] = "{$c['libelle']} de l'exercice au-dessus du seuil";
            } elseif ($cumul > self::SEUIL) {
                $motifs[] = "{$c['libelle']} cumulées sur deux exercices au-dessus du seuil";
            }

            $categories[] = ['cle' => $cle, 'libelle' => $c['libelle'], 'n' => $n, 'n1' => $n1, 'cumul' => $cumul, 'depasse' => $depasse];
        }

        return [
            'seuil' => self::SEUIL,
            'precedent' => $precedent?->libelle,
            'categories' => $categories,
            'eligible' => $motifs === [],
            'motifs' => $motifs,
        ];
    }

    /**
     * @param  array{credit: list<string>, solde: list<string>}  $categorie
     */
    private function montant(Exercice $exercice, array $categorie, bool $brouillard): int
    {
        $like = fn (array $prefixes) => $prefixes === []
            ? 'false'
            : '('.implode(' or ', array_map(fn (string $p) => "c.numero like '{$p}%'", $prefixes)).')';

        $montant = DB::table('lignes_ecriture as l')
            ->join('ecritures as e', 'e.id', '=', 'l.ecriture_id')
            ->join('journaux as j', 'j.id', '=', 'e.journal_id')
            ->join('comptes as c', 'c.id', '=', 'l.compte_id')
            ->where('e.exercice_id', $exercice->id)
            ->where('j.type', '<>', TypeJournal::ANouveaux->value)
            ->when(! $brouillard, fn ($q) => $q->where('e.statut', 'validee'))
            ->selectRaw('coalesce(sum(case when '.$like($categorie['credit']).' then l.credit when '.$like($categorie['solde']).' then l.credit - l.debit else 0 end), 0)::text as montant')
            ->value('montant');

        return max(Mouvements::centimesSignes((string) $montant), 0);
    }
}
