<?php

namespace App\Actions\Comptabilite;

use App\Models\ModeleEcriture;
use App\Models\Organisation;
use App\Models\User;
use App\Support\Montant;
use Illuminate\Support\Facades\DB;

/**
 * Crée un modèle d'écriture ou remplace ses lignes. Les lignes ont déjà été
 * contrôlées comme une écriture (EcritureRequest) ou viennent d'une écriture
 * existante.
 */
class EnregistrerModeleEcriture
{
    /**
     * @param  array{journal_id: int, libelle: string, reference: string|null, nom?: string}  $entete
     * @param  list<array{compte_id: int, tiers_id: int|null, taxe_id?: int|null, projet_id?: int|null, ligne_budgetaire_id?: int|null, base_taxe?: int|null, libelle: string|null, debit: int, credit: int}>  $lignes  montants en centimes
     * @param  array<string, mixed>  $planning  périodicité, jour, échéances, actif
     */
    public function handle(Organisation $organisation, User $auteur, array $entete, array $lignes, array $planning = [], ?ModeleEcriture $modele = null): ModeleEcriture
    {
        return DB::transaction(function () use ($organisation, $auteur, $entete, $lignes, $planning, $modele) {
            $donnees = [...$entete, ...$planning];

            if ($modele === null) {
                $modele = new ModeleEcriture([...$donnees, 'cree_par' => $auteur->id]);
                $modele->organisation_id = $organisation->id;
                $modele->save();
            } else {
                $modele->update($donnees);
                $modele->lignes()->delete();
            }

            $modele->lignes()->createMany(array_map(fn (array $l, int $i) => [
                'ordre' => $i + 1,
                'compte_id' => $l['compte_id'],
                'tiers_id' => $l['tiers_id'] ?? null,
                'taxe_id' => $l['taxe_id'] ?? null,
                'projet_id' => $l['projet_id'] ?? null,
                'ligne_budgetaire_id' => $l['ligne_budgetaire_id'] ?? null,
                'base_taxe' => isset($l['base_taxe']) ? Montant::versDecimal($l['base_taxe']) : null,
                'libelle' => $l['libelle'] ?? null,
                'debit' => Montant::versDecimal($l['debit']),
                'credit' => Montant::versDecimal($l['credit']),
            ], $lignes, array_keys($lignes)));

            return $modele;
        });
    }
}
