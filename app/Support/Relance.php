<?php

namespace App\Support;

use App\Models\Organisation;
use App\Models\Tiers;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Textes des relances clients : lettre à imprimer et message court à copier
 * (SMS, WhatsApp, courriel), selon trois niveaux de fermeté.
 */
class Relance
{
    public const RAPPEL = 1;

    public const RELANCE = 2;

    public const MISE_EN_DEMEURE = 3;

    /** @return list<array{value: string, label: string}> */
    public static function niveaux(): array
    {
        return [
            ['value' => '1', 'label' => 'Rappel courtois'],
            ['value' => '2', 'label' => 'Deuxième relance'],
            ['value' => '3', 'label' => 'Mise en demeure'],
        ];
    }

    /** Niveau proposé d'après l'ancienneté (jours) de la plus vieille pièce due. */
    public static function niveauConseille(int $plusAncien): int
    {
        return match (true) {
            $plusAncien > 90 => self::MISE_EN_DEMEURE,
            $plusAncien > 60 => self::RELANCE,
            default => self::RAPPEL,
        };
    }

    public static function montant(int $centimes, string $devise): string
    {
        $decimales = in_array($devise, ['XOF', 'XAF'], true) ? 0 : 2;
        $unite = in_array($devise, ['XOF', 'XAF'], true) ? 'FCFA' : $devise;

        return number_format($centimes / 100, $decimales, ',', ' ').' '.$unite;
    }

    /**
     * @return array{objet: string, paragraphes: list<string>}
     */
    public static function lettre(int $niveau, Organisation $organisation, Tiers $tiers, int $total, CarbonImmutable $arrete): array
    {
        $somme = self::montant($total, $organisation->devise);
        $date = $arrete->format('d/m/Y');

        return match ($niveau) {
            self::MISE_EN_DEMEURE => [
                'objet' => 'Mise en demeure de payer',
                'paragraphes' => [
                    "Malgré nos précédentes relances, nous constatons qu'à la date du {$date}, votre compte présente toujours un solde impayé de {$somme}, détaillé ci-dessous.",
                    'Nous vous mettons en demeure de régler cette somme dans un délai de huit (8) jours à compter de la réception de la présente.',
                    'À défaut de règlement dans ce délai, nous nous réservons le droit d\'engager toute procédure de recouvrement, sans autre avis.',
                ],
            ],
            self::RELANCE => [
                'objet' => 'Deuxième relance : factures impayées',
                'paragraphes' => [
                    "Sauf erreur de notre part, notre précédent rappel est resté sans suite. À la date du {$date}, votre compte présente un solde impayé de {$somme}, détaillé ci-dessous.",
                    'Nous vous prions de bien vouloir procéder à son règlement dans les meilleurs délais, ou de nous indiquer la date à laquelle il interviendra.',
                ],
            ],
            default => [
                'objet' => 'Rappel de factures à régler',
                'paragraphes' => [
                    "Sauf erreur ou omission de notre part, votre compte présente à la date du {$date} un solde de {$somme} restant à régler, détaillé ci-dessous.",
                    'Nous vous remercions de bien vouloir procéder à son règlement. Si celui-ci a été effectué entre-temps, merci de ne pas tenir compte de ce courrier.',
                ],
            ],
        };
    }

    /**
     * Message court, sans mise en forme, à coller dans un SMS ou WhatsApp.
     *
     * @param  Collection<int, array<string, mixed>>  $pieces
     */
    public static function message(int $niveau, Organisation $organisation, Tiers $tiers, Collection $pieces, int $total): string
    {
        $emetteur = $organisation->sigle ?: $organisation->nom;
        $somme = self::montant($total, $organisation->devise);
        $detail = $pieces->take(5)->map(fn (array $p) => '- '
            .CarbonImmutable::parse($p['date'])->format('d/m/Y').' '
            .($p['reference'] ?: $p['numero'] ?: $p['libelle']).' : '
            .self::montant($p['reste'], $organisation->devise))->implode("\n");
        if ($pieces->count() > 5) {
            $detail .= "\n- et ".($pieces->count() - 5).' autre(s) pièce(s)';
        }

        $intro = match ($niveau) {
            self::MISE_EN_DEMEURE => "Bonjour {$tiers->nom}, malgré nos relances, {$somme} restent impayés à {$emetteur}. Sans règlement sous 8 jours, nous engagerons une procédure de recouvrement.",
            self::RELANCE => "Bonjour {$tiers->nom}, sauf erreur, notre précédent rappel est resté sans suite : {$somme} restent à régler à {$emetteur}.",
            default => "Bonjour {$tiers->nom}, sauf erreur de notre part, {$somme} restent à régler à {$emetteur}.",
        };

        $fin = $niveau === self::RAPPEL
            ? 'Merci de votre règlement. Si c\'est déjà fait, ne tenez pas compte de ce message.'
            : 'Merci de régler au plus vite ou de nous indiquer une date de paiement.';

        return "{$intro}\n{$detail}\n{$fin}".($organisation->telephone ? "\nContact : {$organisation->telephone}" : '');
    }
}
