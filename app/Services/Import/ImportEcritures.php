<?php

namespace App\Services\Import;

use App\Actions\Comptabilite\EnregistrerEcriture;
use App\Actions\Comptabilite\TrouverPeriodeOuverte;
use App\Enums\TypeJournal;
use App\Models\Exercice;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Importe des écritures (fichier des écritures comptables exporté par Sage,
 * Ciel ou un tableur). Les lignes sont regroupées par journal et numéro de
 * pièce ; chaque écriture est créée au brouillard, à valider ensuite.
 */
class ImportEcritures extends ImportLignesComptables
{
    public function __construct(
        private EnregistrerEcriture $enregistrer,
        private TrouverPeriodeOuverte $periodes,
    ) {}

    public function champs(): array
    {
        return [
            'journal' => ['journal', 'journalcode', 'codejournal', 'jnl', 'cj', 'codejnl', 'journaux'],
            'journalLibelle' => ['journallib', 'libellejournal', 'intitulejournal', 'intituledujournal', 'libelledujournal'],
            'date' => ['date', 'ecrituredate', 'dateecriture', 'datepiece', 'datedecriture', 'dateoperation', 'jour', 'datedepiece'],
            'piece' => ['ecriturenum', 'numeroecriture', 'necriture', 'noecriture', 'numecriture', 'numeropiece', 'npiece', 'nopiece', 'piece', 'numerodepiece', 'numeromouvement', 'mouvement'],
            'reference' => ['pieceref', 'reference', 'ref', 'referencepiece', 'refpiece', 'numerofacture', 'nfacture', 'facture'],
            'libelle' => ['ecriturelib', 'libelle', 'libelleecriture', 'intitule', 'designation', 'libellemouvement', 'libelleoperation'],
            'compte' => self::ALIAS_COMPTE,
            'tiers' => ['compauxnum', 'tiers', 'codetiers', 'compteauxiliaire', 'auxiliaire', 'comptetiers', 'numerotiers', 'ncomptetiers', 'numerocomptetiers', 'nocomptetiers'],
            ...$this->champsMontants(),
        ];
    }

    protected function requis(): array
    {
        return [
            'journal' => 'Journal',
            'date' => 'Date',
            'piece|reference' => 'N° de pièce ou Référence',
            'compte' => 'Compte',
            'debit|credit|montant' => 'Débit et Crédit, ou Montant et Sens',
        ];
    }

    protected function analyserLignes(Organisation $organisation, Tableau $tableau, ?Exercice $exercice, Analyse $analyse): void
    {
        $this->preparer($organisation);
        $journaux = $organisation->journaux()->get(['id', 'code', 'actif'])->keyBy(fn ($j) => strtoupper($j->code));
        $groupes = [];
        // Journaux du fichier absents du dossier (codes Sage : ACH, VTE, BQ1…).
        $nouveaux = [];

        foreach ($tableau->lignes() as $ligne => $v) {
            $code = strtoupper((string) Valeurs::texte($v['journal']));
            $piece = Valeurs::texte($v['piece'] ?? null);
            $reference = Valeurs::texte($v['reference'] ?? null);
            $date = Valeurs::date($v['date']);

            if ($date === null) {
                $analyse->erreur($ligne, "Date illisible : « {$v['date']} » (JJ/MM/AAAA, AAAA-MM-JJ ou AAAAMMJJ).");

                continue;
            }

            $journal = $journaux->get($code);
            if ($journal !== null && ! $journal->actif) {
                $analyse->erreur($ligne, "Journal « {$code} » inactif : réactivez-le dans les codes journaux.");

                continue;
            }

            if ($journal === null) {
                if (preg_match('/^[A-Z0-9]{1,6}$/', $code) !== 1) {
                    $analyse->erreur($ligne, "Journal « {$code} » introuvable, et son code ne peut pas être repris (6 lettres ou chiffres au plus) : créez-le dans les codes journaux.");

                    continue;
                }

                $nouveaux[$code] ??= Valeurs::texte($v['journalLibelle'] ?? null);
            }

            $cle = $code.'|'.($piece ?? $date->toDateString().'|'.$reference);

            if (($piece ?? $reference) === null) {
                $analyse->erreur($ligne, 'N° de pièce ou référence manquant : impossible de regrouper la ligne en écriture.');

                continue;
            }

            $compte = $this->compteDeLigne($ligne, $v['compte'], Valeurs::texte($v['tiers'] ?? null), $analyse);
            $montant = $this->montantDeLigne($ligne, $v, $tableau, $analyse);

            if ($compte === null || $montant === null) {
                continue;
            }

            $groupes[$cle] ??= [
                'premiere' => $ligne,
                'journal_id' => $journal?->id,
                'journal' => $journal->code ?? $code,
                'date' => $date,
                'reference' => mb_substr((string) ($reference ?? $piece), 0, 50),
                'libelle' => null,
                'lignes' => [],
            ];
            $groupe = &$groupes[$cle];

            if (! $groupe['date']->equalTo($date)) {
                $analyse->erreur($ligne, "Pièce {$code} {$piece} : toutes ses lignes doivent avoir la même date (ligne {$groupe['premiere']} au {$groupe['date']->format('d/m/Y')}).");
                unset($groupe);

                continue;
            }

            $libelle = Valeurs::texte($v['libelle'] ?? null);
            $groupe['libelle'] ??= $libelle;

            if ($montant === 0) {
                $analyse->avertissement($ligne, 'Ligne à montant nul ignorée.');
                unset($groupe);

                continue;
            }

            $groupe['lignes'][] = [
                'compte_id' => $compte['compte_id'],
                'tiers_id' => $compte['tiers_id'],
                'libelle' => $libelle === null ? null : mb_substr($libelle, 0, 255),
                'debit' => max($montant, 0),
                'credit' => max(-$montant, 0),
            ];
            unset($groupe);
        }

        $creations = $this->journauxACreer($nouveaux, $groupes, $analyse);
        $periodes = [];
        $total = 0;
        $nombreLignes = 0;

        foreach ($groupes as $groupe) {
            $ligne = $groupe['premiere'];
            $nom = "Pièce {$groupe['journal']} {$groupe['reference']}";
            $debit = array_sum(array_column($groupe['lignes'], 'debit'));
            $credit = array_sum(array_column($groupe['lignes'], 'credit'));
            $mois = $groupe['date']->format('Y-m');

            if (! array_key_exists($mois, $periodes)) {
                try {
                    $this->periodes->handle($organisation, $groupe['date']);
                    $periodes[$mois] = null;
                } catch (ValidationException $e) {
                    $periodes[$mois] = (string) collect($e->errors())->flatten()->first();
                }
            }

            if ($periodes[$mois] !== null) {
                $analyse->erreur($ligne, "{$nom} du {$groupe['date']->format('d/m/Y')} : {$periodes[$mois]}");

                continue;
            }

            if (count($groupe['lignes']) < 2) {
                $analyse->erreur($ligne, "{$nom} : une écriture a au moins deux lignes non nulles.");

                continue;
            }

            if ($debit !== $credit) {
                $analyse->erreur($ligne, "{$nom} déséquilibrée : débit ".self::formater($debit).', crédit '.self::formater($credit).'.');

                continue;
            }

            if ($groupe['journal_id'] !== null && $organisation->ecritures()->where('journal_id', $groupe['journal_id'])->whereDate('date', $groupe['date'])->where('reference', $groupe['reference'])->exists()) {
                $analyse->avertissement($ligne, "{$nom} du {$groupe['date']->format('d/m/Y')} existe peut-être déjà (même journal, date et référence).");
            }

            $libelle = mb_substr($groupe['libelle'] ?? "Import {$groupe['reference']}", 0, 255);
            $analyse->operations[] = [
                'journal_id' => $groupe['journal_id'],
                'journal' => $creations[$groupe['journal']] ?? null,
                'date' => $groupe['date']->toDateString(),
                'reference' => $groupe['reference'],
                'libelle' => $libelle,
                'lignes' => $groupe['lignes'],
            ];
            $analyse->apercevoir([
                'ligne' => $ligne,
                'journal' => $groupe['journal'],
                'date' => $groupe['date']->format('d/m/Y'),
                'reference' => $groupe['reference'],
                'libelle' => $libelle,
                'lignes' => count($groupe['lignes']),
                'montant' => self::formater($debit),
            ]);
            $total += $debit;
            $nombreLignes += count($groupe['lignes']);
        }

        $analyse->colonnesApercu = [
            ['cle' => 'journal', 'libelle' => 'Journal'],
            ['cle' => 'date', 'libelle' => 'Date'],
            ['cle' => 'reference', 'libelle' => 'Pièce'],
            ['cle' => 'libelle', 'libelle' => 'Libellé'],
            ['cle' => 'lignes', 'libelle' => 'Lignes'],
            ['cle' => 'montant', 'libelle' => 'Montant'],
        ];
        $analyse->resume = [
            'Écritures à créer' => self::nombre(count($analyse->operations)),
            ...($creations === [] ? [] : ['Journaux à créer' => implode(', ', array_keys($creations))]),
            'Lignes' => self::nombre($nombreLignes),
            'Total débit' => self::formater($total),
        ];
    }

    /**
     * Journaux absents du dossier, avec le type déduit de leurs écritures :
     * un même compte de classe 5 dans chaque pièce désigne un journal de
     * trésorerie, des fournisseurs un journal d'achats, des clients un
     * journal de ventes ; à défaut, opérations diverses.
     *
     * @param  array<string, string|null>  $nouveaux  code => libellé du fichier
     * @param  array<string, array<string, mixed>>  $groupes
     * @return array<string, array{code: string, libelle: string, type: string, compte_id: int|null}>
     */
    private function journauxACreer(array $nouveaux, array $groupes, Analyse $analyse): array
    {
        $creations = [];

        foreach ($nouveaux as $code => $libelle) {
            $pieces = array_filter($groupes, fn (array $g) => $g['journal'] === $code && $g['lignes'] !== []);
            $numeros = fn (array $piece) => array_map(fn (array $l) => $this->numeros[$l['compte_id']] ?? '', $piece['lignes']);
            $tous = array_merge([], ...array_map($numeros, array_values($pieces)));
            $commence = fn (string $prefixe) => array_filter($tous, fn (string $n) => str_starts_with($n, $prefixe)) !== [];

            // Comptes de trésorerie présents dans toutes les pièces du journal.
            $tresorerie = null;
            foreach ($pieces as $piece) {
                $classe5 = array_values(array_unique(array_filter($numeros($piece), fn (string $n) => str_starts_with($n, '5'))));
                $tresorerie = $tresorerie === null ? $classe5 : array_values(array_intersect($tresorerie, $classe5));
            }

            $type = match (true) {
                in_array($code, ['AN', 'RAN', 'ANO', 'ANV'], true) || str_contains(Valeurs::cle((string) $libelle), 'nouveau') => TypeJournal::ANouveaux,
                $tresorerie !== null && count($tresorerie) === 1 => TypeJournal::Tresorerie,
                $commence('40') && ! $commence('41') => TypeJournal::Achats,
                $commence('41') && ! $commence('40') => TypeJournal::Ventes,
                default => TypeJournal::OperationsDiverses,
            };

            $creations[$code] = [
                'code' => $code,
                'libelle' => mb_substr($libelle ?? "Journal {$code}", 0, 100),
                'type' => $type->value,
                'compte_id' => $type === TypeJournal::Tresorerie ? array_search($tresorerie[0], $this->numeros, true) : null,
            ];

            $analyse->avertissement(null, "Le journal « {$code} » n'existe pas dans ce dossier : il sera créé avec le type « {$type->label()} », à vérifier ensuite dans les codes journaux.");
        }

        return $creations;
    }

    public function importer(Organisation $organisation, User $auteur, Analyse $analyse, ?Exercice $exercice): array
    {
        $aCreer = collect($analyse->operations)->pluck('journal')->filter()->keyBy('code');

        if ($aCreer->isNotEmpty() && Gate::forUser($auteur)->denies('parametrer', $organisation)) {
            throw ValidationException::withMessages([
                'import' => 'Ce fichier contient des journaux absents du dossier ('.$aCreer->keys()->implode(', ').') : demandez à un administrateur de les créer, ou de faire cet import.',
            ]);
        }

        DB::transaction(function () use ($organisation, $auteur, $analyse, $aCreer) {
            $crees = $aCreer->map(fn (array $j) => $organisation->journaux()->create($j)->id);

            foreach ($analyse->operations as $operation) {
                $this->enregistrer->handle($organisation, $auteur, [
                    'journal_id' => $operation['journal_id'] ?? $crees[$operation['journal']['code']],
                    'date' => Carbon::parse($operation['date']),
                    'reference' => $operation['reference'],
                    'libelle' => $operation['libelle'],
                ], $operation['lignes']);
            }
        });

        return [
            'message' => count($analyse->operations).' écriture(s) importée(s) au brouillard : vérifiez-les puis validez-les.',
            'url' => route('ecritures.index'),
        ];
    }
}
