<?php

namespace App\Services\Import;

use App\Actions\Comptabilite\EnregistrerEcriture;
use App\Actions\Comptabilite\TrouverPeriodeOuverte;
use App\Models\Exercice;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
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
            'date' => ['date', 'ecrituredate', 'dateecriture', 'datepiece', 'datedecriture', 'dateoperation', 'jour', 'datedepiece'],
            'piece' => ['ecriturenum', 'numeroecriture', 'necriture', 'noecriture', 'numecriture', 'numeropiece', 'npiece', 'nopiece', 'piece', 'numerodepiece', 'numeromouvement', 'mouvement'],
            'reference' => ['pieceref', 'reference', 'ref', 'referencepiece', 'refpiece', 'numerofacture', 'nfacture', 'facture'],
            'libelle' => ['ecriturelib', 'libelle', 'libelleecriture', 'intitule', 'designation', 'libellemouvement', 'libelleoperation'],
            'compte' => self::ALIAS_COMPTE,
            'tiers' => ['compauxnum', 'tiers', 'codetiers', 'compteauxiliaire', 'auxiliaire', 'comptetiers', 'numerotiers'],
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
            if ($journal === null || ! $journal->actif) {
                $analyse->erreur($ligne, "Journal « {$code} » introuvable ou inactif : créez-le dans Journaux.");

                continue;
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
                'journal_id' => $journal->id,
                'journal' => $journal->code,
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

            if ($organisation->ecritures()->where('journal_id', $groupe['journal_id'])->whereDate('date', $groupe['date'])->where('reference', $groupe['reference'])->exists()) {
                $analyse->avertissement($ligne, "{$nom} du {$groupe['date']->format('d/m/Y')} existe peut-être déjà (même journal, date et référence).");
            }

            $libelle = mb_substr($groupe['libelle'] ?? "Import {$groupe['reference']}", 0, 255);
            $analyse->operations[] = [
                'journal_id' => $groupe['journal_id'],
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
            'Lignes' => self::nombre($nombreLignes),
            'Total débit' => self::formater($total),
        ];
    }

    public function importer(Organisation $organisation, User $auteur, Analyse $analyse, ?Exercice $exercice): array
    {
        DB::transaction(function () use ($organisation, $auteur, $analyse) {
            foreach ($analyse->operations as $operation) {
                $this->enregistrer->handle($organisation, $auteur, [
                    'journal_id' => $operation['journal_id'],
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
