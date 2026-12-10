<?php

namespace App\Actions\Comptabilite;

use App\Models\Budget;
use App\Models\Compte;
use App\Models\Exercice;
use App\Queries\SuiviBudgetaire;
use App\Support\Montant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Enregistre le budget mensuel d'un compte de charge ou de produit pour un
 * exercice, en remplaçant le précédent. Un compte et l'un de ses sous-comptes
 * (ou comptes parents) ne peuvent pas être budgétés tous deux : le réalisé
 * serait compté deux fois.
 */
class EnregistrerBudget
{
    /**
     * @param  array<int, int>  $montants  centimes par identifiant de période
     */
    public function handle(Exercice $exercice, Compte $compte, array $montants): void
    {
        if ($compte->organisation_id !== $exercice->organisation_id) {
            throw ValidationException::withMessages(['compte_id' => 'Compte inconnu.']);
        }

        if (! in_array((int) $compte->classe, SuiviBudgetaire::CLASSES, true)) {
            throw ValidationException::withMessages(['compte_id' => 'Seuls les comptes de charges (classe 6) et de produits (classe 7) se budgètent.']);
        }

        $chevauchement = Budget::where('budgets.exercice_id', $exercice->id)
            ->join('comptes', 'comptes.id', '=', 'budgets.compte_id')
            ->where('comptes.id', '<>', $compte->id)
            ->where(fn ($q) => $q
                ->whereRaw('comptes.numero like ?', [$compte->numero.'%'])
                ->orWhereRaw('? like comptes.numero || \'%\'', [$compte->numero]))
            ->value('comptes.numero');

        if ($chevauchement !== null) {
            throw ValidationException::withMessages(['compte_id' => "Le compte {$chevauchement} est déjà budgété : budgétez l'un ou l'autre, pas les deux."]);
        }

        $periodes = $exercice->periodes()->pluck('id')->all();
        if (array_diff(array_keys($montants), $periodes) !== []) {
            throw ValidationException::withMessages(['montants' => 'Mois hors de l\'exercice.']);
        }

        DB::transaction(function () use ($exercice, $compte, $montants) {
            Budget::where('exercice_id', $exercice->id)->where('compte_id', $compte->id)->delete();

            foreach ($montants as $periode => $centimes) {
                if ($centimes > 0) {
                    Budget::create([
                        'organisation_id' => $exercice->organisation_id,
                        'exercice_id' => $exercice->id,
                        'periode_id' => $periode,
                        'compte_id' => $compte->id,
                        'montant' => Montant::versDecimal($centimes),
                    ]);
                }
            }
        });
    }
}
