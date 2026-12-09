<?php

namespace App\Actions\Comptabilite;

use App\Enums\StatutPiece;
use App\Models\Ecriture;
use App\Models\Journal;
use App\Models\User;
use App\Support\Montant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Valide une écriture du brouillard : elle reçoit le numéro suivant de son
 * journal dans l'exercice et devient définitive.
 */
class ValiderEcriture
{
    public function __construct(private TrouverPeriodeOuverte $periodes) {}

    /**
     * @throws ValidationException
     */
    public function handle(Ecriture $ecriture, User $validateur): Ecriture
    {
        if ($ecriture->estValidee()) {
            return $ecriture;
        }

        // La période a pu être verrouillée depuis la saisie.
        $this->periodes->handle($ecriture->organisation, $ecriture->date, 'ecriture');

        return DB::transaction(function () use ($ecriture, $validateur) {
            // Verrou sur le journal : deux validations simultanées ne
            // peuvent pas obtenir le même numéro.
            Journal::whereKey($ecriture->journal_id)->lockForUpdate()->first();

            $ecriture->refresh();
            $this->verifierEquilibre($ecriture);

            $dernier = Ecriture::where('journal_id', $ecriture->journal_id)
                ->where('exercice_id', $ecriture->exercice_id)
                ->max('numero');

            $ecriture->update([
                'statut' => StatutPiece::Validee,
                'numero' => ((int) $dernier) + 1,
                'validee_par' => $validateur->id,
                'validee_le' => now(),
            ]);

            return $ecriture;
        });
    }

    private function verifierEquilibre(Ecriture $ecriture): void
    {
        $lignes = $ecriture->lignes()->get(['debit', 'credit']);
        $debit = $lignes->sum(fn ($l) => Montant::enCentimes($l->debit));
        $credit = $lignes->sum(fn ($l) => Montant::enCentimes($l->credit));

        if ($lignes->count() < 2 || $debit !== $credit || $debit === 0) {
            throw ValidationException::withMessages(['ecriture' => 'Écriture déséquilibrée : impossible de la valider.']);
        }
    }
}
