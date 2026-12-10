<?php

namespace App\Actions\Comptabilite;

use App\Enums\MotifSortie;
use App\Enums\TypeJournal;
use App\Models\Ecriture;
use App\Models\Immobilisation;
use App\Models\User;
use App\Queries\ComptesImmobilisation;
use App\Queries\RegistreImmobilisations;
use App\Support\Montant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sortie d'actif (cession ou mise au rebut), en une écriture au brouillard :
 *
 * 1. dotation complémentaire jusqu'à la date de sortie : D 681x / C 28x ;
 * 2. annulation du bien : D 28x (cumul) + D 811/812 (valeur nette) / C 2x (valeur d'origine) ;
 * 3. prix de cession : D 4851/4852 / C 821/822.
 *
 * À confirmer : cessions en HAO (81/82) plutôt qu'en activité ordinaire
 * (654/754, SYSCOHADA révisé) pour les cessions courantes.
 */
class SortirImmobilisation
{
    public function __construct(
        private TrouverPeriodeOuverte $periodes,
        private EnregistrerEcriture $enregistrer,
        private ComptesImmobilisation $comptes,
    ) {}

    /**
     * @param  int  $prix  prix de cession en centimes (0 pour une mise au rebut)
     *
     * @throws ValidationException
     */
    public function handle(Immobilisation $immobilisation, User $auteur, CarbonImmutable $date, MotifSortie $motif, int $prix): Ecriture
    {
        $organisation = $immobilisation->organisation;

        $erreur = match (true) {
            $immobilisation->estSortie() => 'Ce bien est déjà sorti du patrimoine.',
            $date->lt($immobilisation->date_mise_en_service) => 'La sortie ne peut pas précéder la mise en service.',
            $motif === MotifSortie::MiseAuRebut && $prix > 0 => 'Une mise au rebut se fait sans prix : choisissez « Cession ».',
            default => null,
        };

        if ($erreur !== null) {
            throw ValidationException::withMessages(['date_sortie' => $erreur]);
        }

        $periode = $this->periodes->handle($organisation, $date, 'date_sortie');
        $exercice = $periode->exercice;
        $comptes = $this->comptes->sortie($organisation, $immobilisation->compte->numero);

        $plan = $immobilisation->plan(RegistreImmobilisations::moisCloture($organisation));
        $cumul = $plan->cumulAu($date);
        $dejaPasse = Montant::enCentimes($immobilisation->dotations()->where('exercice_id', $exercice->id)->sum('montant'));
        $complement = $plan->dotationEntre($exercice->date_debut->toImmutable(), $date) - $dejaPasse;
        $valeurOrigine = Montant::enCentimes($immobilisation->valeur_origine);

        if ($complement < 0) {
            throw ValidationException::withMessages(['date_sortie' => 'Les dotations déjà passées dépassent l\'amortissement à cette date : contre-passez la dotation de l\'exercice avant la sortie.']);
        }

        if ($cumul > 0 && ($immobilisation->compte_amortissement_id === null || $immobilisation->compte_dotation_id === null)) {
            throw ValidationException::withMessages(['date_sortie' => "Renseignez les comptes d'amortissement et de dotation du bien."]);
        }

        $lignes = [];
        $ajouter = function (?int $compte, int $debit, int $credit, string $libelle) use (&$lignes) {
            if ($debit > 0 || $credit > 0) {
                $lignes[] = ['compte_id' => $compte, 'tiers_id' => null, 'libelle' => $libelle, 'debit' => $debit, 'credit' => $credit];
            }
        };

        if ($complement > 0) {
            $ajouter($immobilisation->compte_dotation_id, $complement, 0, 'Dotation complémentaire');
            $ajouter($immobilisation->compte_amortissement_id, 0, $complement, 'Dotation complémentaire');
        }

        $ajouter($immobilisation->compte_amortissement_id, $cumul, 0, 'Reprise des amortissements');
        $ajouter($comptes['vnc'], $valeurOrigine - $cumul, 0, 'Valeur comptable cédée');
        $ajouter($immobilisation->compte_id, 0, $valeurOrigine, 'Sortie du bien');

        if ($motif === MotifSortie::Cession) {
            $ajouter($comptes['creance'], $prix, 0, 'Prix de cession');
            $ajouter($comptes['produit'], 0, $prix, 'Produit de cession');
        }

        $journal = $organisation->journaux()->where('actif', true)
            ->where('type', TypeJournal::OperationsDiverses)->orderBy('code')->value('id')
            ?? throw ValidationException::withMessages(['date_sortie' => "Créez d'abord un journal d'opérations diverses."]);

        $rang = $organisation->ecritures()->where('nature', Ecriture::NATURE_SORTIE_IMMOBILISATION)
            ->where('cle_nature', 'like', $immobilisation->id.'-%')->count() + 1;

        return DB::transaction(function () use ($immobilisation, $organisation, $auteur, $date, $motif, $prix, $journal, $lignes, $rang, $complement, $exercice) {
            $ecriture = $this->enregistrer->handle($organisation, $auteur, [
                'journal_id' => $journal,
                'date' => $date,
                'reference' => $immobilisation->code,
                'libelle' => mb_substr(($motif === MotifSortie::Cession ? 'Cession : ' : 'Mise au rebut : ').$immobilisation->libelle, 0, 255),
                'nature' => Ecriture::NATURE_SORTIE_IMMOBILISATION,
                'cle_nature' => $immobilisation->id.'-'.$rang,
            ], $lignes);

            if ($complement > 0) {
                $immobilisation->dotations()->create([
                    'ecriture_id' => $ecriture->id,
                    'exercice_id' => $exercice->id,
                    'montant' => Montant::versDecimal($complement),
                ]);
            }

            $immobilisation->update([
                'date_sortie' => $date->toDateString(),
                'motif_sortie' => $motif,
                'prix_cession' => $motif === MotifSortie::Cession ? Montant::versDecimal($prix) : null,
                'ecriture_sortie_id' => $ecriture->id,
            ]);

            return $ecriture;
        });
    }
}
