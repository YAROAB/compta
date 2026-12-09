<?php

namespace App\Actions\Comptabilite;

use App\Models\Organisation;

/**
 * Crée les codes de TVA du Niger : taux normal de 19 % et un taux réduit,
 * modifiables. Sans effet si l'organisation a déjà des codes.
 */
class CreerTaxesParDefaut
{
    private const TAXES = [
        ['TVA19', 'TVA 19 %', '19.00', '4431', '4452'],
        ['TVA10', 'TVA taux réduit 10 %', '10.00', '4431', '4452'],
    ];

    public function handle(Organisation $organisation): int
    {
        if ($organisation->taxes()->exists()) {
            return 0;
        }

        $comptes = $organisation->comptes()->whereIn('numero', ['4431', '4452'])->pluck('id', 'numero');

        foreach (self::TAXES as [$code, $libelle, $taux, $collecte, $deductible]) {
            $organisation->taxes()->create([
                'code' => $code,
                'libelle' => $libelle,
                'taux' => $taux,
                'compte_collecte_id' => $comptes->get($collecte),
                'compte_deductible_id' => $comptes->get($deductible),
            ]);
        }

        return count(self::TAXES);
    }
}
