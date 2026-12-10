<?php

namespace App\Support;

/**
 * Montant en toutes lettres, pour la mention « Arrêtée la présente facture à
 * la somme de … » : 119 000 → « cent dix-neuf mille ». Orthographe
 * traditionnelle (traits d'union sous cent, accords de vingt et cent).
 */
final class MontantEnLettres
{
    private const UNITES = [
        'zéro', 'un', 'deux', 'trois', 'quatre', 'cinq', 'six', 'sept', 'huit', 'neuf', 'dix',
        'onze', 'douze', 'treize', 'quatorze', 'quinze', 'seize', 'dix-sept', 'dix-huit', 'dix-neuf',
    ];

    private const DIZAINES = [2 => 'vingt', 3 => 'trente', 4 => 'quarante', 5 => 'cinquante', 6 => 'soixante'];

    /**
     * @param  int  $centimes  montant en centimes ; les centimes sont ajoutés s'il y en a
     */
    public static function convertir(int $centimes, string $devise = 'francs CFA'): string
    {
        $entier = intdiv(abs($centimes), 100);
        $reste = abs($centimes) % 100;
        $texte = self::nombre($entier).' '.$devise;

        if ($reste > 0) {
            $texte .= ' et '.self::nombre($reste).' centime'.($reste > 1 ? 's' : '');
        }

        return $texte;
    }

    public static function nombre(int $n): string
    {
        if ($n < 1000) {
            return self::moinsDeMille($n, true);
        }

        $parties = [];

        foreach ([1_000_000_000 => 'milliard', 1_000_000 => 'million'] as $valeur => $mot) {
            if ($n >= $valeur) {
                $quantite = intdiv($n, $valeur);
                $parties[] = self::nombre($quantite).' '.$mot.($quantite > 1 ? 's' : '');
                $n %= $valeur;
            }
        }

        if ($n >= 1000) {
            $milliers = intdiv($n, 1000);
            $parties[] = $milliers === 1 ? 'mille' : self::moinsDeMille($milliers, false).' mille';
            $n %= 1000;
        }

        if ($n > 0) {
            $parties[] = self::moinsDeMille($n, true);
        }

        return implode(' ', $parties);
    }

    /**
     * @param  bool  $final  « quatre-vingts » et « deux cents » ne prennent le s qu'en fin de nombre
     */
    private static function moinsDeMille(int $n, bool $final): string
    {
        if ($n < 100) {
            return self::moinsDeCent($n, $final);
        }

        $centaines = intdiv($n, 100);
        $reste = $n % 100;
        $texte = $centaines === 1 ? 'cent' : self::UNITES[$centaines].' cent'.($reste === 0 && $final ? 's' : '');

        return $reste === 0 ? $texte : $texte.' '.self::moinsDeCent($reste, $final);
    }

    private static function moinsDeCent(int $n, bool $final): string
    {
        if ($n < 20) {
            return self::UNITES[$n];
        }

        $dizaine = intdiv($n, 10);
        $unite = $n % 10;

        if ($dizaine === 7 || $dizaine === 9) {
            $base = $dizaine === 7 ? 'soixante' : 'quatre-vingt';
            $suite = self::UNITES[10 + $unite];

            return $dizaine === 7 && $unite === 1 ? 'soixante et onze' : $base.'-'.$suite;
        }

        if ($dizaine === 8) {
            return $unite === 0 ? 'quatre-vingt'.($final ? 's' : '') : 'quatre-vingt-'.self::UNITES[$unite];
        }

        $texte = self::DIZAINES[$dizaine];

        return match ($unite) {
            0 => $texte,
            1 => $texte.' et un',
            default => $texte.'-'.self::UNITES[$unite],
        };
    }
}
