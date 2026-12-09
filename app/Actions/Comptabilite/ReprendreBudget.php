<?php

namespace App\Actions\Comptabilite;

use App\Enums\StatutPiece;
use App\Models\Budget;
use App\Models\Exercice;
use App\Queries\Mouvements;
use App\Queries\SuiviBudgetaire;
use App\Support\Montant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Prépare le budget d'un exercice à partir du réalisé de l'exercice
 * précédent, mois par mois et compte par compte, avec une variation en
 * pourcentage (ex. +5 %). Le budget existant de l'exercice est remplacé.
 */
class ReprendreBudget
{
    public function __construct(private SuiviBudgetaire $suivi) {}

    /**
     * @return int nombre de comptes budgétés
     */
    public function handle(Exercice $exercice, int $variation = 0): int
    {
        $precedent = Exercice::where('organisation_id', $exercice->organisation_id)
            ->where('date_fin', '<', $exercice->date_debut)
            ->orderByDesc('date_fin')
            ->first();

        if ($precedent === null) {
            throw ValidationException::withMessages(['exercice' => 'Aucun exercice précédent dont reprendre le réalisé.']);
        }

        $periodes = $exercice->periodes()->pluck('id', 'numero');
        $periodesPrecedentes = $precedent->periodes()->pluck('numero', 'id');

        // Réalisé N-1 par compte de détail mouvementé et par rang de mois.
        $realise = DB::table('lignes_ecriture as l')
            ->join('ecritures as e', 'e.id', '=', 'l.ecriture_id')
            ->join('comptes as c', 'c.id', '=', 'l.compte_id')
            ->where('e.exercice_id', $precedent->id)
            ->where('e.statut', StatutPiece::Validee->value)
            ->whereIn('c.classe', SuiviBudgetaire::CLASSES)
            ->groupBy('c.id', 'c.classe', 'e.periode_id')
            ->select('c.id as compte_id', 'c.classe', 'e.periode_id')
            ->selectRaw('sum(l.debit - l.credit)::text as solde')
            ->get();

        return DB::transaction(function () use ($exercice, $realise, $periodes, $periodesPrecedentes, $variation) {
            Budget::where('exercice_id', $exercice->id)->delete();

            $comptes = [];
            foreach ($realise as $r) {
                $periode = $periodes[$periodesPrecedentes[$r->periode_id] ?? 0] ?? null;
                $centimes = Mouvements::centimesSignes($r->solde);
                $centimes = (int) $r->classe === 6 ? $centimes : -$centimes;
                // Arrondi à l'unité : un budget ne se prévoit pas au centime.
                $centimes = (int) round($centimes * (100 + $variation) / 100 / 100) * 100;

                if ($periode === null || $centimes <= 0) {
                    continue;
                }

                Budget::create([
                    'organisation_id' => $exercice->organisation_id,
                    'exercice_id' => $exercice->id,
                    'periode_id' => $periode,
                    'compte_id' => $r->compte_id,
                    'montant' => Montant::versDecimal($centimes),
                ]);
                $comptes[$r->compte_id] = true;
            }

            return count($comptes);
        });
    }
}
