<?php

namespace App\Actions\Comptabilite;

use App\Enums\TypeJournal;
use App\Models\Ecriture;
use App\Models\Organisation;
use App\Models\Periode;
use App\Models\User;
use App\Queries\DeclarationTva;
use Illuminate\Validation\ValidationException;

/**
 * Solde les comptes de TVA du mois dans une OD au brouillard : la TVA nette
 * va en 4441 (à payer) ou en 4449 (crédit à reporter).
 */
class GenererLiquidationTva
{
    public function __construct(
        private DeclarationTva $declaration,
        private EnregistrerEcriture $enregistrer,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(Organisation $organisation, Periode $periode, User $auteur): Ecriture
    {
        $cle = $periode->date_debut->format('Y-m');

        if ($organisation->ecritures()->where('nature', Ecriture::NATURE_LIQUIDATION_TVA)->where('cle_nature', $cle)->exists()) {
            throw ValidationException::withMessages(['liquidation' => 'La TVA de ce mois est déjà liquidée.']);
        }

        $d = $this->declaration->handle($organisation, $periode);

        $journal = $organisation->journaux()->where('actif', true)
            ->where('type', TypeJournal::OperationsDiverses)->orderBy('code')->value('id');
        $comptes = $organisation->comptes()->whereIn('numero', [DeclarationTva::COMPTE_DUE, DeclarationTva::COMPTE_CREDIT])
            ->where('regroupement', false)->pluck('id', 'numero');

        $erreur = match (true) {
            $d['total_collectee'] === 0 && $d['total_deductible'] === 0 => 'Aucune TVA à liquider sur ce mois.',
            $journal === null => "Créez d'abord un journal d'opérations diverses.",
            $comptes->count() < 2 => 'Les comptes 4441 et 4449 doivent être ouverts à la saisie.',
            default => null,
        };

        if ($erreur !== null) {
            throw ValidationException::withMessages(['liquidation' => $erreur]);
        }

        $lignes = [];
        $ajouter = function (int $compte, int $montant, string $libelle) use (&$lignes) {
            if ($montant !== 0) {
                $lignes[] = [
                    'compte_id' => $compte,
                    'tiers_id' => null,
                    'libelle' => $libelle,
                    'debit' => max($montant, 0),
                    'credit' => max(-$montant, 0),
                ];
            }
        };

        // Montants signés : positif au débit.
        foreach ($d['collectee'] as $c) {
            $ajouter($c['compte_id'], $c['montant'], 'TVA facturée');
        }

        foreach ($d['deductible'] as $c) {
            $ajouter($c['compte_id'], -$c['montant'], 'TVA récupérable');
        }

        $ajouter($comptes[DeclarationTva::COMPTE_CREDIT], -$d['credit_anterieur'], 'Imputation du crédit antérieur');
        $ajouter($comptes[DeclarationTva::COMPTE_DUE], -$d['a_payer'], 'TVA due');
        $ajouter($comptes[DeclarationTva::COMPTE_CREDIT], $d['credit_a_reporter'], 'Crédit de TVA à reporter');

        return $this->enregistrer->handle($organisation, $auteur, [
            'journal_id' => $journal,
            'date' => $periode->date_fin->toImmutable(),
            'reference' => "TVA {$cle}",
            'libelle' => 'Liquidation de la TVA de '.$periode->date_debut->locale('fr')->translatedFormat('F Y'),
            'nature' => Ecriture::NATURE_LIQUIDATION_TVA,
            'cle_nature' => $cle,
        ], $lignes);
    }
}
