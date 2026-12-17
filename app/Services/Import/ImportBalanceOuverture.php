<?php

namespace App\Services\Import;

use App\Actions\Comptabilite\EnregistrerEcriture;
use App\Actions\Comptabilite\TrouverPeriodeOuverte;
use App\Enums\TypeJournal;
use App\Models\Exercice;
use App\Models\Journal;
use App\Models\Organisation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Reprend les soldes d'ouverture d'un dossier tenu ailleurs : une écriture
 * d'à-nouveaux, au brouillard, datée du premier jour de l'exercice. Elle se
 * vérifie et se valide comme toute écriture.
 */
class ImportBalanceOuverture extends ImportLignesComptables
{
    public function __construct(
        protected EnregistrerEcriture $enregistrer,
        protected TrouverPeriodeOuverte $periodes,
    ) {}

    /**
     * Date de l'écriture de reprise, ou null après avoir noté l'erreur.
     */
    protected function dateReprise(Organisation $organisation, ?Exercice $exercice, Analyse $analyse): ?CarbonImmutable
    {
        if ($exercice === null) {
            $analyse->erreur(null, 'Choisissez l\'exercice qui reçoit la balance d\'ouverture.');

            return null;
        }

        return CarbonImmutable::parse($exercice->date_debut->toDateString());
    }

    protected function typeJournal(): TypeJournal
    {
        return TypeJournal::ANouveaux;
    }

    /**
     * Classes de comptes reprises, et message pour les autres.
     *
     * @return array{0: list<int>, 1: string}
     */
    protected function classes(): array
    {
        return [[1, 2, 3, 4, 5], 'seuls les comptes de bilan (classes 1 à 5) se reprennent en à-nouveaux.'];
    }

    protected function signalerDoublon(Organisation $organisation, Journal $journal, CarbonImmutable $date, ?Exercice $exercice, Analyse $analyse): void
    {
        if ($exercice !== null && $organisation->ecritures()->where('exercice_id', $exercice->id)->where('journal_id', $journal->id)->exists()) {
            $analyse->avertissement(null, "L'exercice {$exercice->libelle} a déjà des écritures d'à-nouveaux : vérifiez qu'il ne s'agit pas d'un doublon.");
        }
    }

    /**
     * @return array{reference: string, libelle: string, message: string}
     */
    protected function intitules(CarbonImmutable $date): array
    {
        return ['reference' => 'IMPORT', 'libelle' => "Balance d'ouverture importée", 'message' => "Balance d'ouverture"];
    }

    public function champs(): array
    {
        return [
            'compte' => [...self::ALIAS_COMPTE, 'numero'],
            'libelle' => ['libelle', 'intitule', 'comptelib', 'intitulecompte', 'libellecompte', 'designation'],
            'tiers' => ['tiers', 'codetiers', 'compauxnum', 'compteauxiliaire', 'auxiliaire', 'comptetiers'],
            ...$this->champsMontants(),
        ];
    }

    protected function requis(): array
    {
        return ['compte' => 'Compte', 'soldeDebit|soldeCredit|debit|credit|montant' => 'Débit et Crédit, ou Solde'];
    }

    protected function analyserLignes(Organisation $organisation, Tableau $tableau, ?Exercice $exercice, Analyse $analyse): void
    {
        $date = $this->dateReprise($organisation, $exercice, $analyse);

        if ($date === null) {
            return;
        }

        $type = $this->typeJournal();
        $journal = $organisation->journaux()->where('type', $type)->where('actif', true)->orderBy('code')->first();

        if ($journal === null) {
            $analyse->erreur(null, 'Aucun journal « '.$type->label().' » actif : créez-en un dans les codes journaux.');
        }

        try {
            $this->periodes->handle($organisation, Carbon::parse($date->toDateString()));
        } catch (ValidationException $e) {
            $analyse->erreur(null, collect($e->errors())->flatten()->first());
        }

        if ($journal !== null) {
            $this->signalerDoublon($organisation, $journal, $date, $exercice, $analyse);
        }

        [$classes, $refus] = $this->classes();

        $this->preparer($organisation);
        $lignes = [];
        $debit = 0;
        $credit = 0;
        $nuls = 0;

        foreach ($tableau->lignes() as $ligne => $v) {
            // Lignes de total ou de sous-total des balances exportées.
            if (Valeurs::texte($v['compte']) === null || preg_match('/^(total|sous-?total|classe)/i', $v['compte']) === 1) {
                continue;
            }

            $compte = $this->compteDeLigne($ligne, $v['compte'], Valeurs::texte($v['tiers'] ?? null), $analyse);
            $montant = $this->montantDeLigne($ligne, $v, $tableau, $analyse);

            if ($compte === null || $montant === null) {
                continue;
            }

            if ($montant === 0) {
                $nuls++;

                continue;
            }

            if (! in_array($compte['classe'], $classes, true)) {
                $analyse->erreur($ligne, "Compte {$compte['numero']} : {$refus}");

                continue;
            }

            $lignes[] = [
                'compte_id' => $compte['compte_id'],
                'tiers_id' => $compte['tiers_id'],
                'libelle' => null,
                'debit' => max($montant, 0),
                'credit' => max(-$montant, 0),
            ];
            $debit += max($montant, 0);
            $credit += max(-$montant, 0);

            $analyse->apercevoir([
                'ligne' => $ligne,
                'compte' => $compte['numero'],
                'libelle' => Valeurs::texte($v['libelle'] ?? null),
                'debit' => $montant > 0 ? self::formater($montant) : '',
                'credit' => $montant < 0 ? self::formater(-$montant) : '',
            ]);
        }

        if ($analyse->erreurs === [] && count($lignes) < 2) {
            $analyse->erreur(null, 'Il faut au moins deux soldes non nuls.');
        }

        if ($analyse->erreurs === [] && $debit !== $credit) {
            $analyse->erreur(null, 'La balance n\'est pas équilibrée : débit '.self::formater($debit).', crédit '.self::formater($credit).', écart '.self::formater(abs($debit - $credit)).'.');
        }

        if ($analyse->erreurs === [] && $journal !== null) {
            $analyse->operations[] = [
                'journal_id' => $journal->id,
                'date' => $date->toDateString(),
                'lignes' => $lignes,
            ];
        }

        $analyse->colonnesApercu = [
            ['cle' => 'compte', 'libelle' => 'Compte'],
            ['cle' => 'libelle', 'libelle' => 'Libellé'],
            ['cle' => 'debit', 'libelle' => 'Débit'],
            ['cle' => 'credit', 'libelle' => 'Crédit'],
        ];
        $analyse->resume = [
            'Soldes repris' => self::nombre(count($lignes)),
            'Soldes nuls (ignorés)' => self::nombre($nuls),
            'Total débit' => self::formater($debit),
            'Total crédit' => self::formater($credit),
            'Date de l\'écriture' => $date->format('d/m/Y'),
        ];
    }

    public function importer(Organisation $organisation, User $auteur, Analyse $analyse, ?Exercice $exercice): array
    {
        $operation = $analyse->operations[0];
        $intitules = $this->intitules(CarbonImmutable::parse($operation['date']));

        $ecriture = $this->enregistrer->handle($organisation, $auteur, [
            'journal_id' => $operation['journal_id'],
            'date' => Carbon::parse($operation['date']),
            'reference' => $intitules['reference'],
            'libelle' => $intitules['libelle'],
        ], $operation['lignes']);

        return [
            'message' => "{$intitules['message']} enregistrée au brouillard (".count($operation['lignes']).' lignes) : vérifiez-la puis validez-la.',
            'url' => route('ecritures.show', $ecriture),
        ];
    }
}
