<?php

namespace App\Actions\Comptabilite;

use App\Enums\StatutExercice;
use App\Enums\StatutPeriode;
use App\Models\Ecriture;
use App\Models\EvenementExercice;
use App\Models\Exercice;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Réouverture d'un exercice clôturé, réservée aux administrateurs et
 * motivée : contre-passe l'affectation du résultat et les à-nouveaux
 * reportés sur l'exercice suivant (rien n'est supprimé), rouvre les mois et
 * trace l'opération. L'exercice pourra être clôturé à nouveau.
 */
class RouvrirExercice
{
    public function __construct(private ContrePasserEcriture $contrePasser, private ValiderEcriture $valider) {}

    /**
     * @throws ValidationException
     */
    public function handle(Exercice $exercice, User $auteur, string $motif): void
    {
        $organisation = $exercice->organisation;

        if ($exercice->statut !== StatutExercice::Cloture) {
            throw ValidationException::withMessages(['reouverture' => "L'exercice n'est pas clôturé."]);
        }

        $posterieurClos = $organisation->exercices()
            ->whereDate('date_debut', '>', $exercice->date_fin)
            ->where('statut', StatutExercice::Cloture)
            ->exists();

        if ($posterieurClos) {
            throw ValidationException::withMessages(['reouverture' => "Rouvrez d'abord l'exercice suivant, déjà clôturé."]);
        }

        DB::transaction(function () use ($organisation, $exercice, $auteur, $motif) {
            $aAnnuler = [
                AffecterResultat::dejaAffecte($exercice),
                $organisation->ecritures()
                    ->where('nature', Ecriture::NATURE_A_NOUVEAUX)
                    ->where('cle_nature', (string) $exercice->id)
                    ->first(),
            ];

            foreach (array_filter($aAnnuler) as $ecriture) {
                $inverse = $this->contrePasser->handle($ecriture, $auteur, Carbon::parse($ecriture->date->toDateString()));
                $this->valider->handle($inverse, $auteur);
                // Libère la clé pour une nouvelle clôture ou affectation ;
                // l'écriture annulée garde sa nature pour l'historique.
                $ecriture->update(['cle_nature' => null]);
            }

            $exercice->periodes()->update(['statut' => StatutPeriode::Ouverte]);
            $exercice->update(['statut' => StatutExercice::Ouvert]);
            $exercice->evenements()->create([
                'user_id' => $auteur->id,
                'action' => EvenementExercice::REOUVERTURE,
                'motif' => $motif,
            ]);
        });
    }
}
