<?php

namespace App\Actions\Comptabilite;

use App\Models\Ecriture;
use App\Models\User;
use App\Support\Montant;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Annule une écriture validée par une écriture inverse (débits et crédits
 * permutés), créée au brouillard dans le même journal.
 */
class ContrePasserEcriture
{
    public function __construct(private EnregistrerEcriture $enregistrer) {}

    /**
     * @throws ValidationException
     */
    public function handle(Ecriture $origine, User $auteur, Carbon $date): Ecriture
    {
        if (! $origine->estValidee()) {
            throw ValidationException::withMessages(['ecriture' => 'Seule une écriture validée se contre-passe. Modifiez ou supprimez le brouillard.']);
        }

        if ($origine->contrepassation()->exists()) {
            throw ValidationException::withMessages(['ecriture' => 'Cette écriture est déjà contre-passée.']);
        }

        if ($date->lt($origine->date)) {
            throw ValidationException::withMessages(['date' => 'La contre-passation ne peut pas précéder l\'écriture annulée.']);
        }

        $lignes = $origine->lignes->load('ventilations')->map(fn ($l) => [
            'compte_id' => $l->compte_id,
            'tiers_id' => $l->tiers_id,
            'taxe_id' => $l->taxe_id,
            'projet_id' => $l->projet_id,
            'ligne_budgetaire_id' => $l->ligne_budgetaire_id,
            // Base négative impossible : la contre-passation garde la base et inverse les sens.
            'base_taxe' => $l->base_taxe !== null ? Montant::enCentimes($l->base_taxe) : null,
            'libelle' => $l->libelle,
            'debit' => Montant::enCentimes($l->credit),
            'credit' => Montant::enCentimes($l->debit),
            // Même ventilation analytique, dans le sens inverse comme la ligne.
            'ventilations' => $l->ventilations->map(fn ($v) => [
                'section_id' => $v->section_analytique_id,
                'montant' => Montant::enCentimes($v->montant),
            ])->all(),
        ])->all();

        return $this->enregistrer->handle($origine->organisation, $auteur, [
            'journal_id' => $origine->journal_id,
            'date' => $date,
            'reference' => $origine->numeroComplet(),
            'libelle' => mb_substr('Contre-passation : '.$origine->libelle, 0, 255),
            'contrepassation_de_id' => $origine->id,
        ], $lignes);
    }
}
