<?php

namespace App\Actions\Comptabilite;

use App\Enums\StatutPiece;
use App\Models\LigneEcriture;
use App\Models\LigneReleve;
use App\Models\Organisation;
use App\Models\Rapprochement;
use App\Models\User;
use App\Queries\Mouvements;
use App\Support\Montant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pointe des lignes de relevé avec des lignes d'écriture validées du même
 * compte de trésorerie, de même total (une remise de chèques sur le relevé
 * peut correspondre à plusieurs encaissements en comptabilité, et inversement).
 */
class Rapprocher
{
    /**
     * @param  list<int>  $lignesReleve
     * @param  list<int>  $lignesEcriture
     *
     * @throws ValidationException
     */
    public function handle(Organisation $organisation, array $lignesReleve, array $lignesEcriture, ?User $auteur = null, bool $automatique = false): Rapprochement
    {
        return DB::transaction(function () use ($organisation, $lignesReleve, $lignesEcriture, $auteur, $automatique) {
            $releve = LigneReleve::whereIn('id', $lignesReleve)->lockForUpdate()->get();
            $ecriture = LigneEcriture::with('ecriture:id,organisation_id,statut')
                ->whereIn('id', $lignesEcriture)
                ->lockForUpdate()
                ->get();

            $this->verifier($organisation, $releve, $ecriture, count(array_unique($lignesReleve)), count(array_unique($lignesEcriture)));

            $rapprochement = Rapprochement::create([
                'organisation_id' => $organisation->id,
                'compte_id' => $releve->first()->compte_id,
                'user_id' => $auteur?->id,
                'automatique' => $automatique,
            ]);

            LigneReleve::whereIn('id', $releve->pluck('id'))->update(['rapprochement_id' => $rapprochement->id]);
            $rapprochement->lignesEcriture()->attach($ecriture->pluck('id'));

            return $rapprochement;
        });
    }

    /**
     * @param  Collection<int, LigneReleve>  $releve
     * @param  Collection<int, LigneEcriture>  $ecriture
     */
    private function verifier(Organisation $organisation, Collection $releve, Collection $ecriture, int $attenduReleve, int $attenduEcriture): void
    {
        $compte = $releve->first()?->compte_id;

        $erreur = match (true) {
            $releve->isEmpty() || $ecriture->isEmpty() => 'Sélectionnez au moins une ligne du relevé et une ligne de la comptabilité.',
            $releve->count() !== $attenduReleve || $ecriture->count() !== $attenduEcriture => 'Lignes introuvables.',
            $releve->contains(fn (LigneReleve $l) => $l->organisation_id !== $organisation->id),
            $ecriture->contains(fn (LigneEcriture $l) => $l->ecriture->organisation_id !== $organisation->id) => 'Lignes introuvables.',
            $releve->pluck('compte_id')->unique()->count() > 1,
            $ecriture->contains(fn (LigneEcriture $l) => $l->compte_id !== $compte) => 'Les lignes doivent porter sur le même compte de trésorerie.',
            $ecriture->contains(fn (LigneEcriture $l) => $l->ecriture->statut !== StatutPiece::Validee) => 'Seules les écritures validées se rapprochent.',
            $releve->contains(fn (LigneReleve $l) => $l->rapprochement_id !== null),
            DB::table('rapprochement_ligne_ecriture')->whereIn('ligne_ecriture_id', $ecriture->pluck('id'))->exists() => 'Une des lignes est déjà rapprochée.',
            default => null,
        };

        if ($erreur === null) {
            $ecart = $releve->sum(fn (LigneReleve $l) => Mouvements::centimesSignes((string) $l->montant))
                - $ecriture->sum(fn (LigneEcriture $l) => Montant::enCentimes($l->debit) - Montant::enCentimes($l->credit));

            if ($ecart !== 0) {
                $erreur = 'Les montants ne concordent pas : écart de '.number_format(abs($ecart) / 100, 2, ',', ' ').'.';
            }
        }

        if ($erreur !== null) {
            throw ValidationException::withMessages(['rapprochement' => $erreur]);
        }
    }
}
