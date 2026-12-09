<?php

namespace App\Actions\Comptabilite;

use App\Models\Organisation;

/**
 * Crée les codes de TVA du Niger, modifiables : taux normal de 19 %, taux
 * réduit (inactif : son champ d'application et son taux dépendent de la loi
 * de finances en vigueur, à confirmer) et opérations exonérées. Sans effet
 * si l'organisation a déjà des codes.
 */
class CreerTaxesParDefaut
{
    private const TAXES = [
        ['TVA19', 'TVA 19 %', '19.00', 'normal', true, 'CGI, taux normal', '4431', '4452'],
        ['TVA10', 'TVA taux réduit 10 % (à confirmer)', '10.00', 'reduit', false, 'Loi de finances : opérations éligibles à vérifier', '4431', '4452'],
        ['EXO', 'Opérations exonérées', '0.00', 'exonere', true, 'Exonération : article du CGI à préciser', '4431', '4452'],
    ];

    public function handle(Organisation $organisation): int
    {
        if ($organisation->taxes()->exists()) {
            return 0;
        }

        $comptes = $organisation->comptes()->whereIn('numero', ['4431', '4452'])->pluck('id', 'numero');

        foreach (self::TAXES as [$code, $libelle, $taux, $categorie, $actif, $reference, $collecte, $deductible]) {
            $organisation->taxes()->create([
                'code' => $code,
                'libelle' => $libelle,
                'taux' => $taux,
                'categorie' => $categorie,
                'actif' => $actif,
                'reference_legale' => $reference,
                'compte_collecte_id' => $comptes->get($collecte),
                'compte_deductible_id' => $comptes->get($deductible),
            ]);
        }

        return count(self::TAXES);
    }
}
