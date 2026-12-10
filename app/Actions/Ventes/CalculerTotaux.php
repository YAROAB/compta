<?php

namespace App\Actions\Ventes;

use App\Models\Taxe;

/**
 * Montants d'un devis ou d'une facture, en centimes : hors taxe par ligne
 * (quantité × prix unitaire, arrondi au centime), TVA par code calculée sur
 * le total hors taxe du code (arrondie au franc le plus proche).
 */
class CalculerTotaux
{
    /**
     * @param  list<array{quantite: string, prix_unitaire: int, taxe: Taxe|null}>  $lignes
     * @return array{lignes: list<int>, tva: array<int, array{taxe: Taxe, base: int, montant: int}>, ht: int, total_tva: int, ttc: int}
     */
    public function handle(array $lignes): array
    {
        $montants = [];
        $tva = [];

        foreach ($lignes as $ligne) {
            $ht = self::montantLigne($ligne['quantite'], $ligne['prix_unitaire']);
            $montants[] = $ht;

            if ($ligne['taxe'] !== null) {
                $tva[$ligne['taxe']->id] ??= ['taxe' => $ligne['taxe'], 'base' => 0, 'montant' => 0];
                $tva[$ligne['taxe']->id]['base'] += $ht;
            }
        }

        foreach ($tva as $id => $taxe) {
            $tva[$id]['montant'] = self::tva($taxe['base'], (string) $taxe['taxe']->taux);
        }

        $ht = array_sum($montants);
        $totalTva = array_sum(array_column($tva, 'montant'));

        return ['lignes' => $montants, 'tva' => $tva, 'ht' => $ht, 'total_tva' => $totalTva, 'ttc' => $ht + $totalTva];
    }

    /**
     * Quantité (jusqu'à trois décimales) × prix unitaire en centimes.
     */
    public static function montantLigne(string $quantite, int $prixUnitaire): int
    {
        $milliemes = self::milliemes($quantite);

        return intdiv($milliemes * $prixUnitaire + 500, 1000);
    }

    /**
     * TVA d'une base en centimes, au taux « 19.00 », arrondie au franc le
     * plus proche comme à la saisie des écritures (pas de centimes en XOF).
     * Arrondi par code et par facture : à confirmer.
     */
    public static function tva(int $base, string $taux): int
    {
        [$entier, $decimales] = array_pad(explode('.', $taux), 2, '');
        $centiemes = (int) $entier * 100 + (int) str_pad(substr($decimales, 0, 2), 2, '0');

        return intdiv($base * $centiemes + 500_000, 1_000_000) * 100;
    }

    public static function quantiteValide(mixed $valeur): bool
    {
        return (is_string($valeur) || is_int($valeur) || is_float($valeur))
            && preg_match('/^\d{1,9}([.,]\d{1,3})?$/', str_replace(' ', '', (string) $valeur)) === 1
            && self::milliemes((string) $valeur) > 0;
    }

    /**
     * « 2,5 » → « 2.500 », pour la base.
     */
    public static function quantiteDecimale(string $quantite): string
    {
        $milliemes = self::milliemes($quantite);

        return intdiv($milliemes, 1000).'.'.str_pad((string) ($milliemes % 1000), 3, '0', STR_PAD_LEFT);
    }

    private static function milliemes(string $quantite): int
    {
        [$entier, $decimales] = array_pad(explode('.', str_replace([',', ' '], ['.', ''], trim($quantite))), 2, '');

        return (int) $entier * 1000 + (int) str_pad(substr($decimales, 0, 3), 3, '0');
    }
}
