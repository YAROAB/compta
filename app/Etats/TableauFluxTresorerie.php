<?php

namespace App\Etats;

use App\Enums\Referentiel;
use App\Queries\Mouvements;
use App\Queries\PeriodeConsultation;

/**
 * Tableau des flux de trésorerie (méthode indirecte), à partir des
 * mouvements de l'exercice de chaque compte. Montants en centimes, positifs
 * pour un encaissement.
 *
 * Chaque compte hors trésorerie est rattaché à un flux par son préfixe le
 * plus long. Le mode précise la part retenue : « net » (mouvement net),
 * « debit » ou « credit » (un seul sens, ex. acquisitions d'immobilisations),
 * « bf » (comptes de tiers, répartis entre créances FD et dettes FE selon le
 * sens de leur solde). Les mouvements sans effet sur la trésorerie
 * (dotations, reprises, sorties d'immobilisations) vont en FR et s'annulent
 * entre eux : la variation calculée est donc toujours égale à celle de la
 * trésorerie au bilan, FR signale un défaut de ventilation.
 *
 * À faire valider par un expert-comptable.
 */
final class TableauFluxTresorerie
{
    /** Comptes de trésorerie (actif et passif), hors dépréciations 59. */
    private const TRESORERIE = ['50', '51', '52', '53', '54', '55', '56', '57', '58'];

    public function __construct(private Mouvements $mouvements) {}

    /**
     * @return list<array{ref: string, libelle: string, total: bool, valeur: int}>
     */
    public function handle(PeriodeConsultation $periode): array
    {
        $regles = self::regles($periode->exercice->organisation->referentiel);
        $flux = [];
        $ouverture = 0;
        $cloture = 0;

        foreach ($this->mouvements->balance($periode) as $c) {
            if ($c['classe'] > 8) {
                continue;
            }

            if ($this->commencePar($c['numero'], self::TRESORERIE)) {
                $ouverture += $c['ouverture'];
                $cloture += $c['solde'];

                continue;
            }

            foreach ($this->reglesDuCompte($c['numero'], $regles) as [$ref, $mode]) {
                match ($mode) {
                    'net' => $this->ajouter($flux, $ref, $c['credit'] - $c['debit']),
                    'debit' => $this->ajouter($flux, $ref, -$c['debit']),
                    'credit' => $this->ajouter($flux, $ref, $c['credit']),
                    'bf' => $this->variationBesoin($flux, $c['ouverture'], $c['solde']),
                };
            }
        }

        $v = fn (string $ref) => $flux[$ref] ?? 0;
        $somme = fn (array $refs) => array_sum(array_map($v, $refs));

        $zb = $somme(['FA', 'FB', 'FC', 'FD', 'FE']);
        $zc = $somme(['FF', 'FG', 'FH', 'FI', 'FJ']);
        $zd = $somme(['FK', 'FL', 'FM', 'FN']);
        $ze = $somme(['FO', 'FP', 'FQ']);
        $zg = $zb + $zc + $zd + $ze + $v('FR');

        $libelles = self::libelles($periode->exercice->organisation->referentiel);
        $valeurs = [
            'ZA' => $ouverture,
            'FA' => $v('FA'), 'FB' => $v('FB'), 'FC' => $v('FC'), 'FD' => $v('FD'), 'FE' => $v('FE'),
            'ZB' => $zb,
            'FF' => $v('FF'), 'FG' => $v('FG'), 'FH' => $v('FH'), 'FI' => $v('FI'), 'FJ' => $v('FJ'),
            'ZC' => $zc,
            'FK' => $v('FK'), 'FL' => $v('FL'), 'FM' => $v('FM'), 'FN' => $v('FN'),
            'ZD' => $zd,
            'FO' => $v('FO'), 'FP' => $v('FP'), 'FQ' => $v('FQ'),
            'ZE' => $ze,
            'ZF' => $zd + $ze,
            'FR' => $v('FR'),
            'ZG' => $zg,
            'ZH' => $ouverture + $zg,
            'ZZ' => $cloture,
        ];

        return array_map(fn (string $ref) => [
            'ref' => $ref,
            'libelle' => $libelles[$ref],
            'total' => str_starts_with($ref, 'Z'),
            'valeur' => $valeurs[$ref],
        ], array_keys($valeurs));
    }

    /**
     * Règles [préfixe, flux, mode] par référentiel.
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    public static function regles(Referentiel $referentiel): array
    {
        $communes = [
            // Activités opérationnelles : résultat hors éléments calculés.
            ['6', 'FA', 'net'], ['7', 'FA', 'net'], ['8', 'FA', 'net'],
            ['3', 'FC', 'net'],
            ['4', 'FA', 'bf'], ['59', 'FA', 'bf'],
            ['485', 'FB', 'net'], ['488', 'FB', 'net'],
            // Éléments sans effet sur la trésorerie.
            ['68', 'FR', 'net'], ['69', 'FR', 'net'], ['79', 'FR', 'net'], ['85', 'FR', 'net'], ['86', 'FR', 'net'],
            ['81', 'FR', 'net'], ['28', 'FR', 'net'], ['29', 'FR', 'net'], ['19', 'FR', 'net'],
            // Investissement : acquisitions au débit, sorties au coût en FR.
            ['21', 'FF', 'debit'], ['21', 'FR', 'credit'],
            ['22', 'FG', 'debit'], ['22', 'FR', 'credit'],
            ['23', 'FG', 'debit'], ['23', 'FR', 'credit'],
            ['24', 'FG', 'debit'], ['24', 'FR', 'credit'],
            ['25', 'FG', 'debit'], ['25', 'FR', 'credit'],
            ['481', 'FG', 'net'],
            ['26', 'FH', 'debit'], ['26', 'FJ', 'credit'],
            ['27', 'FH', 'debit'], ['27', 'FJ', 'credit'],
            ['82', 'FI', 'net'], ['826', 'FJ', 'net'],
            // Fonds propres.
            ['10', 'FK', 'credit'], ['10', 'FM', 'debit'], ['1049', 'FL', 'net'],
            ['11', 'FN', 'net'], ['12', 'FN', 'net'], ['13', 'FN', 'net'],
            ['14', 'FL', 'net'], ['799', 'FL', 'net'],
        ];

        return match ($referentiel) {
            Referentiel::Syscohada => [
                ...$communes,
                ['15', 'FN', 'net'], ['465', 'FN', 'net'],
                ['20', 'FF', 'debit'], ['20', 'FR', 'credit'],
                ['16', 'FO', 'credit'], ['16', 'FQ', 'debit'],
                ['17', 'FP', 'credit'], ['17', 'FQ', 'debit'],
                ['18', 'FP', 'credit'], ['18', 'FQ', 'debit'],
            ],
            Referentiel::Sycebnl => [
                ...$communes,
                // Fonds affectés et reportés : ressources des bailleurs et donateurs.
                ['15', 'FL', 'net'], ['16', 'FL', 'net'], ['17', 'FL', 'net'], ['20', 'FL', 'net'],
                ['692', 'FL', 'net'], ['792', 'FL', 'net'], ['796', 'FL', 'net'], ['703', 'FL', 'net'],
                ['18', 'FO', 'credit'], ['18', 'FQ', 'debit'],
                ['187', 'FP', 'credit'], ['187', 'FQ', 'debit'],
            ],
        };
    }

    /**
     * @return array<string, string>
     */
    private static function libelles(Referentiel $referentiel): array
    {
        $ebnl = $referentiel === Referentiel::Sycebnl;

        return [
            'ZA' => 'Trésorerie nette au début de l\'exercice',
            'FA' => 'Capacité d\'autofinancement globale (CAFG)',
            'FB' => '- Variation de l\'actif circulant HAO',
            'FC' => '- Variation des stocks',
            'FD' => '- Variation des créances',
            'FE' => '+ Variation du passif circulant',
            'ZB' => 'FLUX DE TRÉSORERIE PROVENANT DES ACTIVITÉS OPÉRATIONNELLES',
            'FF' => '- Décaissements liés aux acquisitions d\'immobilisations incorporelles',
            'FG' => '- Décaissements liés aux acquisitions d\'immobilisations corporelles',
            'FH' => '- Décaissements liés aux acquisitions d\'immobilisations financières',
            'FI' => '+ Encaissements liés aux cessions d\'immobilisations incorporelles et corporelles',
            'FJ' => '+ Encaissements liés aux cessions d\'immobilisations financières',
            'ZC' => 'FLUX DE TRÉSORERIE PROVENANT DES ACTIVITÉS D\'INVESTISSEMENT',
            'FK' => $ebnl ? '+ Dotations et apports reçus' : '+ Augmentations de capital par apports nouveaux',
            'FL' => $ebnl ? '+ Subventions d\'investissement et fonds affectés reçus' : '+ Subventions d\'investissement reçues',
            'FM' => $ebnl ? '- Reprises de dotations' : '- Prélèvements sur le capital',
            'FN' => $ebnl ? '- Autres mouvements des fonds propres' : '- Dividendes versés',
            'ZD' => $ebnl ? 'FLUX DES FONDS PROPRES' : 'FLUX DES CAPITAUX PROPRES',
            'FO' => '+ Emprunts',
            'FP' => '+ Autres dettes financières',
            'FQ' => '- Remboursements des emprunts et autres dettes financières',
            'ZE' => 'FLUX DES CAPITAUX ÉTRANGERS',
            'ZF' => 'FLUX DE TRÉSORERIE PROVENANT DES ACTIVITÉS DE FINANCEMENT',
            'FR' => 'Autres flux non ventilés (contrôle, normalement nul)',
            'ZG' => 'VARIATION DE LA TRÉSORERIE NETTE DE LA PÉRIODE',
            'ZH' => 'Trésorerie nette à la fin de l\'exercice',
            'ZZ' => 'Contrôle : trésorerie nette au bilan',
        ];
    }

    /**
     * Règles du préfixe le plus long qui s'applique au compte.
     *
     * @param  list<array{0: string, 1: string, 2: string}>  $regles
     * @return list<array{0: string, 1: string}>
     */
    private function reglesDuCompte(string $numero, array $regles): array
    {
        $longueur = 0;
        $retenues = [];

        foreach ($regles as [$prefixe, $ref, $mode]) {
            if (! str_starts_with($numero, $prefixe) || strlen($prefixe) < $longueur) {
                continue;
            }

            if (strlen($prefixe) > $longueur) {
                $longueur = strlen($prefixe);
                $retenues = [];
            }

            $retenues[] = [$ref, $mode];
        }

        return $retenues ?: [['FR', 'net']];
    }

    /**
     * Compte de tiers : la part débitrice est une créance (FD), la part
     * créditrice une dette (FE).
     *
     * @param  array<string, int>  $flux
     */
    private function variationBesoin(array &$flux, int $ouverture, int $cloture): void
    {
        $this->ajouter($flux, 'FD', -(max($cloture, 0) - max($ouverture, 0)));
        $this->ajouter($flux, 'FE', max(-$cloture, 0) - max(-$ouverture, 0));
    }

    /**
     * @param  array<string, int>  $flux
     */
    private function ajouter(array &$flux, string $ref, int $montant): void
    {
        $flux[$ref] = ($flux[$ref] ?? 0) + $montant;
    }

    /**
     * @param  list<string>  $prefixes
     */
    private function commencePar(string $numero, array $prefixes): bool
    {
        foreach ($prefixes as $p) {
            if (str_starts_with($numero, $p)) {
                return true;
            }
        }

        return false;
    }
}
