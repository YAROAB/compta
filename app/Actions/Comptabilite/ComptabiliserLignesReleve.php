<?php

namespace App\Actions\Comptabilite;

use App\Enums\TypeJournal;
use App\Models\Compte;
use App\Models\Ecriture;
use App\Models\Journal;
use App\Models\LigneReleve;
use App\Models\Organisation;
use App\Models\Tiers;
use App\Models\User;
use App\Queries\Mouvements;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Génère au brouillard une écriture par ligne de relevé (mobile money) :
 * le compte de trésorerie du journal contre la contrepartie choisie (compte
 * ou tiers). L'écriture reste à vérifier et valider ; une fois validée, elle
 * est rapprochée de sa ligne par RapprocherLignesComptabilisees.
 */
class ComptabiliserLignesReleve
{
    public function __construct(private EnregistrerEcriture $enregistrer) {}

    /**
     * @param  array<int, array{compte_id?: int|null, tiers_id?: int|null}>  $imputations  id de ligne de relevé => contrepartie
     * @return list<Ecriture>
     *
     * @throws ValidationException
     */
    public function handle(Organisation $organisation, User $auteur, Journal $journal, array $imputations): array
    {
        if ($journal->organisation_id !== $organisation->id || $journal->type !== TypeJournal::Tresorerie || ! $journal->actif || $journal->compte_id === null) {
            throw ValidationException::withMessages(['journal_id' => 'Choisissez un journal de trésorerie actif rattaché à un compte.']);
        }

        if ($imputations === []) {
            throw ValidationException::withMessages(['lignes' => 'Sélectionnez au moins une opération.']);
        }

        return DB::transaction(function () use ($organisation, $auteur, $journal, $imputations) {
            $lignes = LigneReleve::whereIn('id', array_keys($imputations))->lockForUpdate()->get()->keyBy('id');
            $comptes = $organisation->comptes()->whereIn('id', array_filter(array_column($imputations, 'compte_id')))->get()->keyBy('id');
            $tiers = $organisation->tiers()->whereIn('id', array_filter(array_column($imputations, 'tiers_id')))->get()->keyBy('id');
            $ecritures = [];

            foreach ($imputations as $id => $imputation) {
                $ligne = $lignes->get($id);
                $champ = "lignes.{$id}";

                if ($ligne === null || $ligne->organisation_id !== $organisation->id) {
                    throw ValidationException::withMessages([$champ => 'Opération introuvable.']);
                }

                if ($ligne->compte_id !== $journal->compte_id) {
                    throw ValidationException::withMessages(['journal_id' => 'Le journal doit être celui du compte du relevé.']);
                }

                if ($ligne->ecriture_id !== null || $ligne->rapprochement_id !== null) {
                    throw ValidationException::withMessages([$champ => "« {$ligne->libelle} » est déjà comptabilisée."]);
                }

                [$compte, $tiersId] = $this->contrepartie($imputation, $comptes->all(), $tiers->all(), $champ);

                if ($compte->id === $journal->compte_id) {
                    throw ValidationException::withMessages([$champ => 'La contrepartie doit être un autre compte que celui du relevé.']);
                }

                $montant = Mouvements::centimesSignes((string) $ligne->montant);
                $absolu = abs($montant);

                $ecriture = $this->enregistrer->handle($organisation, $auteur, [
                    'journal_id' => $journal->id,
                    'date' => $ligne->date,
                    'reference' => $ligne->reference !== null ? mb_substr($ligne->reference, 0, 50) : null,
                    'libelle' => $ligne->libelle,
                ], [
                    [
                        'compte_id' => $journal->compte_id, 'tiers_id' => null, 'libelle' => $ligne->libelle,
                        'debit' => $montant > 0 ? $absolu : 0, 'credit' => $montant < 0 ? $absolu : 0,
                    ],
                    [
                        'compte_id' => $compte->id, 'tiers_id' => $tiersId, 'libelle' => $ligne->libelle,
                        'debit' => $montant < 0 ? $absolu : 0, 'credit' => $montant > 0 ? $absolu : 0,
                    ],
                ]);

                $ligne->update(['ecriture_id' => $ecriture->id]);
                $ecritures[] = $ecriture;
            }

            return $ecritures;
        });
    }

    /**
     * Compte de contrepartie : celui du tiers s'il est donné, sinon le compte
     * choisi (de détail et actif).
     *
     * @param  array{compte_id?: int|null, tiers_id?: int|null}  $imputation
     * @param  array<int, Compte>  $comptes
     * @param  array<int, Tiers>  $tiers
     * @return array{0: Compte, 1: int|null}
     */
    private function contrepartie(array $imputation, array $comptes, array $tiers, string $champ): array
    {
        if (! empty($imputation['tiers_id'])) {
            $t = $tiers[(int) $imputation['tiers_id']] ?? null;
            $compte = $t?->compte_id !== null ? Compte::find($t->compte_id) : null;

            if ($t === null || ! $t->actif || $compte === null) {
                throw ValidationException::withMessages([$champ => 'Ce tiers est introuvable, inactif ou sans compte collectif.']);
            }

            return [$compte, $t->id];
        }

        $compte = $comptes[(int) ($imputation['compte_id'] ?? 0)] ?? null;

        if ($compte === null || $compte->regroupement || ! $compte->actif) {
            throw ValidationException::withMessages([$champ => 'Choisissez un compte de contrepartie (compte de détail actif).']);
        }

        return [$compte, null];
    }
}
