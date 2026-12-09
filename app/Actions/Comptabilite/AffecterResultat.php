<?php

namespace App\Actions\Comptabilite;

use App\Enums\Referentiel;
use App\Enums\StatutExercice;
use App\Enums\TypeJournal;
use App\Models\Ecriture;
use App\Models\EvenementExercice;
use App\Models\Exercice;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Affectation du résultat d'un exercice clôturé, sur décision de l'organe
 * compétent (assemblée, conseil d'administration…) : écriture d'opérations
 * diverses dans l'exercice suivant qui solde 131 ou 139 vers les comptes
 * choisis (réserves, report à nouveau, dividendes…).
 */
class AffecterResultat
{
    public function __construct(
        private CloturerExercice $cloturer,
        private EnregistrerEcriture $enregistrer,
        private ValiderEcriture $valider,
    ) {}

    /**
     * Préfixes des comptes de destination autorisés.
     *
     * @return list<string>
     */
    public static function destinations(Referentiel $referentiel): array
    {
        return match ($referentiel) {
            // Réserves, report à nouveau, dividendes à payer.
            Referentiel::Syscohada => ['11', '12', '465'],
            // Réserves, report à nouveau, résultat en instance d'affectation (128).
            Referentiel::Sycebnl => ['11', '12'],
        };
    }

    public static function dejaAffecte(Exercice $exercice): ?Ecriture
    {
        return $exercice->organisation->ecritures()
            ->where('nature', Ecriture::NATURE_AFFECTATION_RESULTAT)
            ->where('cle_nature', (string) $exercice->id)
            ->first();
    }

    /**
     * @param  list<array{compte_id: int, montant: int}>  $repartition  montants en centimes
     *
     * @throws ValidationException
     */
    public function handle(Exercice $exercice, User $auteur, Carbon $date, string $decision, array $repartition): ?Ecriture
    {
        $organisation = $exercice->organisation;
        $erreur = fn (string $champ, string $message) => throw ValidationException::withMessages([$champ => $message]);

        if ($exercice->statut !== StatutExercice::Cloture) {
            $erreur('affectation', "L'exercice doit être clôturé avant d'affecter son résultat.");
        }

        if (self::dejaAffecte($exercice)) {
            $erreur('affectation', 'Le résultat de cet exercice est déjà affecté.');
        }

        $resultat = $this->cloturer->resultat($exercice);

        if ($resultat === 0) {
            $erreur('affectation', 'Résultat nul : rien à affecter.');
        }

        if ($date->lt($exercice->date_fin)) {
            $erreur('date', 'La décision est postérieure à la clôture de l\'exercice.');
        }

        $prefixes = self::destinations($organisation->referentiel);
        $comptes = $organisation->comptes()->where('regroupement', false)
            ->whereIn('id', array_column($repartition, 'compte_id'))->get()->keyBy('id');

        foreach ($repartition as $i => $r) {
            $compte = $comptes->get($r['compte_id']);

            if ($compte === null || ! collect($prefixes)->contains(fn (string $p) => str_starts_with($compte->numero, $p))) {
                $erreur("repartition.{$i}.compte_id", 'Compte non autorisé pour une affectation ('.implode(', ', $prefixes).').');
            }

            if ($r['montant'] <= 0) {
                $erreur("repartition.{$i}.montant", 'Montant positif attendu.');
            }
        }

        if (array_sum(array_column($repartition, 'montant')) !== abs($resultat)) {
            $erreur('repartition', 'La répartition doit égaler le résultat à affecter.');
        }

        [$benefice, $perte] = CloturerExercice::comptesResultat($organisation->referentiel);
        $excedent = $resultat > 0;

        $lignes = [[
            'compte_id' => $organisation->comptes()->where('numero', $excedent ? $benefice : $perte)->value('id'),
            'tiers_id' => null,
            'libelle' => "Résultat net {$exercice->libelle}",
            'debit' => $excedent ? $resultat : 0,
            'credit' => $excedent ? 0 : -$resultat,
        ]];

        foreach ($repartition as $r) {
            $lignes[] = [
                'compte_id' => $r['compte_id'],
                'tiers_id' => null,
                'libelle' => null,
                'debit' => $excedent ? 0 : $r['montant'],
                'credit' => $excedent ? $r['montant'] : 0,
            ];
        }

        $journal = $organisation->journaux()->where('actif', true)
            ->where('type', TypeJournal::OperationsDiverses)->orderBy('code')->value('id')
            ?? $erreur('affectation', "Aucun journal d'opérations diverses actif.");

        return DB::transaction(function () use ($organisation, $auteur, $exercice, $journal, $date, $decision, $lignes) {
            $ecriture = $this->enregistrer->handle($organisation, $auteur, [
                'journal_id' => $journal,
                'date' => $date,
                'reference' => mb_substr($decision, 0, 50),
                'libelle' => "Affectation du résultat {$exercice->libelle}",
                'nature' => Ecriture::NATURE_AFFECTATION_RESULTAT,
                'cle_nature' => (string) $exercice->id,
            ], $lignes);

            $this->valider->handle($ecriture, $auteur);

            $exercice->evenements()->create([
                'user_id' => $auteur->id,
                'action' => EvenementExercice::AFFECTATION,
                'motif' => $decision,
                'ecriture_id' => $ecriture->id,
            ]);

            return $ecriture;
        });
    }
}
