<?php

namespace App\Services\Import;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Throwable;

/**
 * Conversion des cellules d'un tableur (texte libre) en valeurs typées.
 */
final class Valeurs
{
    /**
     * En-tête réduit à ses lettres et chiffres, sans accent : « N° compte » → « ncompte ».
     */
    public static function cle(string $entete): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower(Str::ascii($entete))) ?? '';
    }

    public static function texte(?string $valeur): ?string
    {
        $valeur = trim((string) $valeur);

        return $valeur === '' ? null : $valeur;
    }

    /**
     * Numéro de compte : chiffres seuls (espaces et points retirés), ou null.
     */
    public static function numeroCompte(?string $valeur): ?string
    {
        $numero = preg_replace('/[\s.\-]/', '', (string) $valeur) ?? '';

        return preg_match('/^[1-9]\d{1,11}$/', $numero) === 1 ? $numero : null;
    }

    /**
     * Montant signé en centimes. Accepte « 1 500 000 », « 1.500.000,50 »,
     * « 1500000.5 », « -250 », « (250) ». Vide = 0 ; illisible = null.
     */
    public static function montant(?string $valeur): ?int
    {
        $v = preg_replace('/[\s\x{00A0}\x{202F}]|F\s?CFA|XOF|FCFA/u', '', (string) $valeur) ?? '';

        if ($v === '' || $v === '-') {
            return 0;
        }

        $signe = 1;
        if (preg_match('/^\((.*)\)$/', $v, $m) === 1) {
            [$signe, $v] = [-1, $m[1]];
        }
        if (str_starts_with($v, '-')) {
            [$signe, $v] = [-$signe, substr($v, 1)];
        } elseif (str_ends_with($v, '-')) {
            [$signe, $v] = [-$signe, substr($v, 0, -1)];
        }

        // Séparateur décimal : si point et virgule sont présents, le dernier ;
        // sinon un séparateur unique suivi de 1, 2 ou plus de 3 chiffres.
        // « 1.500.000 » et « 1 500,000 »… : séparateurs de milliers.
        $virgule = strrpos($v, ',');
        $point = strrpos($v, '.');
        $decimal = null;

        if ($virgule !== false && $point !== false) {
            $decimal = max($virgule, $point);
        } elseif (($position = $virgule !== false ? $virgule : $point) !== false) {
            $unique = substr_count($v, $v[$position]) === 1;
            $chiffres = strlen($v) - $position - 1;
            $decimal = $unique && $chiffres !== 3 ? $position : null;
        }

        $entier = str_replace(['.', ','], '', $decimal === null ? $v : substr($v, 0, $decimal));
        $fraction = $decimal === null ? '' : substr($v, $decimal + 1);

        if (preg_match('/^\d{0,16}$/', $entier) !== 1 || preg_match('/^\d*$/', $fraction) !== 1 || ($entier === '' && $fraction === '')) {
            return null;
        }

        if (strlen($fraction) > 2) {
            // Valeur brute d'Excel (ex. 1234.5600000001) : arrondi au centime.
            $centimes = (int) round((float) ($entier.'.'.$fraction) * 100);
        } else {
            $centimes = (int) $entier * 100 + (int) str_pad($fraction, 2, '0');
        }

        return $signe * $centimes;
    }

    /**
     * Date en JJ/MM/AAAA, AAAA-MM-JJ, AAAAMMJJ (FEC), JJ/MM/AA ou numéro de série Excel.
     */
    public static function date(?string $valeur): ?CarbonImmutable
    {
        $v = trim((string) $valeur);

        if ($v === '') {
            return null;
        }

        if (preg_match('/^\d{5}(\.\d+)?$/', $v) === 1) {
            return CarbonImmutable::create(1899, 12, 30)->addDays((int) $v);
        }

        $v = preg_replace('/[ T]\d{1,2}:\d{2}(:\d{2})?$/', '', $v) ?? $v;

        foreach (['Y-m-d', 'Ymd', 'd/m/Y', 'd-m-Y', 'd.m.Y', 'd/m/y', 'd-m-y', 'd.m.y', 'Y/m/d'] as $format) {
            try {
                $date = CarbonImmutable::createFromFormat('!'.$format, $v);
            } catch (Throwable) {
                continue;
            }

            if ($date !== null && $date->format($format) === $v) {
                return $date;
            }
        }

        return null;
    }
}
