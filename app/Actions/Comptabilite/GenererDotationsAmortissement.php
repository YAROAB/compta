<?php

namespace App\Actions\Comptabilite;

use App\Enums\StatutExercice;
use App\Enums\TypeJournal;
use App\Models\Ecriture;
use App\Models\Exercice;
use App\Models\Organisation;
use App\Models\User;
use App\Queries\RegistreImmobilisations;
use App\Support\Montant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Passe au brouillard, à la date de clôture, les dotations aux amortissements
 * de l'exercice qui ne sont pas encore comptabilisées : D 681x / C 28x, une
 * ligne par couple de comptes. Relancée après un ajout au registre, elle ne
 * passe que le complément.
 */
class GenererDotationsAmortissement
{
    public function __construct(
        private RegistreImmobilisations $registre,
        private EnregistrerEcriture $enregistrer,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(Organisation $organisation, Exercice $exercice, User $auteur): Ecriture
    {
        if ($exercice->statut === StatutExercice::Cloture) {
            throw ValidationException::withMessages(['dotations' => "L'exercice {$exercice->libelle} est clôturé."]);
        }

        $lignes = array_filter($this->registre->handle($organisation, $exercice)['lignes'], fn ($l) => $l['a_comptabiliser'] > 0);

        if ($lignes === []) {
            throw ValidationException::withMessages(['dotations' => 'Aucune dotation à comptabiliser sur cet exercice.']);
        }

        $sansCompte = array_filter($lignes, fn ($l) => $l['immobilisation']->compte_amortissement_id === null || $l['immobilisation']->compte_dotation_id === null);

        if ($sansCompte !== []) {
            $codes = implode(', ', array_map(fn ($l) => $l['immobilisation']->code, $sansCompte));

            throw ValidationException::withMessages(['dotations' => "Renseignez les comptes d'amortissement et de dotation de : {$codes}."]);
        }

        $journal = $organisation->journaux()->where('actif', true)
            ->where('type', TypeJournal::OperationsDiverses)->orderBy('code')->value('id')
            ?? throw ValidationException::withMessages(['dotations' => "Créez d'abord un journal d'opérations diverses."]);

        // Une ligne au débit et une au crédit par couple de comptes.
        $groupes = [];

        foreach ($lignes as $l) {
            $i = $l['immobilisation'];
            $cle = $i->compte_dotation_id.'-'.$i->compte_amortissement_id;
            $groupes[$cle] ??= ['dotation' => $i->compte_dotation_id, 'amortissement' => $i->compte_amortissement_id, 'montant' => 0];
            $groupes[$cle]['montant'] += $l['a_comptabiliser'];
        }

        $ecritureLignes = [];

        foreach ($groupes as $g) {
            $ecritureLignes[] = ['compte_id' => $g['dotation'], 'tiers_id' => null, 'libelle' => 'Dotations aux amortissements', 'debit' => $g['montant'], 'credit' => 0];
            $ecritureLignes[] = ['compte_id' => $g['amortissement'], 'tiers_id' => null, 'libelle' => 'Amortissements cumulés', 'debit' => 0, 'credit' => $g['montant']];
        }

        $rang = $organisation->ecritures()->where('nature', Ecriture::NATURE_DOTATIONS_AMORTISSEMENTS)
            ->where('cle_nature', 'like', $exercice->id.'-%')->count() + 1;

        return DB::transaction(function () use ($organisation, $exercice, $auteur, $journal, $ecritureLignes, $lignes, $rang) {
            $ecriture = $this->enregistrer->handle($organisation, $auteur, [
                'journal_id' => $journal,
                'date' => $exercice->date_fin->toImmutable(),
                'reference' => 'AMORT '.$exercice->libelle,
                'libelle' => 'Dotations aux amortissements de l\'exercice '.$exercice->libelle,
                'nature' => Ecriture::NATURE_DOTATIONS_AMORTISSEMENTS,
                'cle_nature' => $exercice->id.'-'.$rang,
            ], $ecritureLignes);

            foreach ($lignes as $l) {
                $l['immobilisation']->dotations()->create([
                    'ecriture_id' => $ecriture->id,
                    'exercice_id' => $exercice->id,
                    'montant' => Montant::versDecimal($l['a_comptabiliser']),
                ]);
            }

            return $ecriture;
        });
    }
}
