<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Calcul exact des montants en centimes (entiers), sans passer par les
 * flottants : 0,1 + 0,2 doit faire 0,3 en comptabilité.
 */
final class Montant
{
    /**
     * Accepte « 150000 », « 150 000 », « 1500,5 » ou « 1500.50 ».
     */
    public static function estValide(mixed $valeur): bool
    {
        if ($valeur === null || $valeur === '') {
            return true;
        }

        return (is_string($valeur) || is_int($valeur) || is_float($valeur))
            && preg_match('/^\d{1,16}([.,]\d{1,2})?$/', self::nettoyer((string) $valeur)) === 1;
    }

    public static function enCentimes(mixed $valeur): int
    {
        if ($valeur === null || $valeur === '') {
            return 0;
        }

        if (! self::estValide($valeur)) {
            throw new InvalidArgumentException("Montant invalide : {$valeur}");
        }

        [$entier, $decimales] = array_pad(explode('.', str_replace(',', '.', self::nettoyer((string) $valeur))), 2, '');

        return (int) $entier * 100 + (int) str_pad($decimales, 2, '0');
    }

    public static function versDecimal(int $centimes): string
    {
        return intdiv($centimes, 100).'.'.str_pad((string) ($centimes % 100), 2, '0', STR_PAD_LEFT);
    }

    private static function nettoyer(string $valeur): string
    {
        return preg_replace('/[\s\x{00A0}\x{202F}]/u', '', trim($valeur)) ?? '';
    }
}
