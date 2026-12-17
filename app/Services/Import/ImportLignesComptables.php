<?php

namespace App\Services\Import;

use App\Models\Organisation;
use Illuminate\Support\Collection;

/**
 * Lecture commune aux balances et aux écritures : compte, tiers et montant
 * de chaque ligne.
 */
abstract class ImportLignesComptables extends Importateur
{
    protected ResolveurComptes $comptes;

    /** @var Collection<string, array{id: int, compte_id: int, actif: bool}> */
    protected Collection $tiers;

    /** @var array<int, string> */
    protected array $numeros = [];

    /**
     * @return array<string, list<string>>
     */
    protected function champsMontants(): array
    {
        return [
            'soldeDebit' => ['soldedebit', 'soldedebiteur', 'debiteur', 'sd', 'soldefinaldebit', 'soldesdebit', 'soldesdebiteurs', 'soldedebiteurs', 'soldefindebit'],
            'soldeCredit' => ['soldecredit', 'soldecrediteur', 'crediteur', 'sc', 'soldefinalcredit', 'soldescredit', 'soldescrediteurs', 'soldecrediteurs', 'soldefincredit'],
            'debit' => ['debit', 'montantdebit', 'debits', 'totaldebit', 'mouvementdebit', 'mouvementsdebit', 'd'],
            'credit' => ['credit', 'montantcredit', 'credits', 'totalcredit', 'mouvementcredit', 'mouvementscredit', 'c'],
            'montant' => ['montant', 'solde', 'soldefinal', 'soldecloture', 'soldeaouverture', 'montantsigne'],
            'sens' => ['sens', 'dc', 'debitcredit', 'sensmontant', 'sensecriture'],
        ];
    }

    protected function preparer(Organisation $organisation): void
    {
        $this->comptes = new ResolveurComptes($organisation);
        $this->tiers = $organisation->tiers()
            ->with('compte:id,numero')
            ->get(['id', 'code', 'compte_id', 'actif'])
            ->mapWithKeys(fn ($t) => [$t->code => ['id' => $t->id, 'compte_id' => $t->compte_id, 'compte' => $t->compte->numero, 'actif' => $t->actif]]);
    }

    /**
     * Compte (et tiers) d'une ligne, ou null après avoir noté l'erreur.
     *
     * @return array{compte_id: int, numero: string, classe: int, tiers_id: int|null}|null
     */
    protected function compteDeLigne(int $ligne, string $numeroBrut, ?string $codeTiers, Analyse $analyse): ?array
    {
        $numero = Valeurs::numeroCompte($numeroBrut);

        if ($numero === null) {
            $analyse->erreur($ligne, "Numéro de compte invalide : « {$numeroBrut} ».");

            return null;
        }

        $compte = $this->comptes->trouver($numero);
        $tiers = null;

        if ($codeTiers !== null) {
            $code = strtoupper(preg_replace('/\s+/', '', $codeTiers) ?? '');
            $tiers = $this->tiers->get($code);

            if ($tiers === null || ! $tiers['actif']) {
                $analyse->erreur($ligne, "Tiers {$code} introuvable ou inactif : importez d'abord les tiers.");

                return null;
            }

            // Compte général « 401 » ou « 401000 » : on prend le collectif du tiers.
            $racine = $compte['numero'] ?? rtrim($numero, '0');
            if (! ResolveurComptes::imputable($compte) && str_starts_with($tiers['compte'], $racine)) {
                $compte = $this->comptes->trouver($tiers['compte']);
            }
        }

        if ($compte === null) {
            $analyse->erreur($ligne, "Compte {$numero} absent du plan : importez d'abord le plan de comptes.");

            return null;
        }

        if (! ResolveurComptes::imputable($compte)) {
            $analyse->erreur($ligne, "Compte {$compte['numero']} : compte de regroupement ou inactif, utilisez un compte de détail.");

            return null;
        }

        if ($tiers !== null && $tiers['compte_id'] !== $compte['id']) {
            $analyse->erreur($ligne, "Le tiers {$codeTiers} est rattaché au compte {$tiers['compte']}, pas au {$compte['numero']}.");

            return null;
        }

        $this->numeros[$compte['id']] = $compte['numero'];

        return ['compte_id' => $compte['id'], 'numero' => $compte['numero'], 'classe' => $compte['classe'], 'tiers_id' => $tiers['id'] ?? null];
    }

    /**
     * Montant signé (débit positif) en centimes, ou null après avoir noté l'erreur.
     *
     * @param  array<string, string>  $v
     */
    protected function montantDeLigne(int $ligne, array $v, Tableau $tableau, Analyse $analyse): ?int
    {
        [$plus, $moins] = match (true) {
            $tableau->a('soldeDebit') || $tableau->a('soldeCredit') => ['soldeDebit', 'soldeCredit'],
            $tableau->a('debit') || $tableau->a('credit') => ['debit', 'credit'],
            default => ['montant', null],
        };

        $a = Valeurs::montant($v[$plus] ?? '');
        $b = $moins === null ? 0 : Valeurs::montant($v[$moins] ?? '');

        if ($a === null || $b === null) {
            $analyse->erreur($ligne, 'Montant illisible : « '.trim(($v[$plus] ?? '').' '.($moins ? $v[$moins] ?? '' : '')).' ».');

            return null;
        }

        $montant = $a - $b;

        if ($moins === null && $tableau->a('sens') && Valeurs::texte($v['sens']) !== null) {
            $sens = Valeurs::cle($v['sens']);

            if (in_array($sens, ['c', 'cr', 'credit', 'crediteur'], true) || $v['sens'] === '-') {
                $montant = -abs($montant);
            } elseif (in_array($sens, ['d', 'db', 'debit', 'debiteur'], true) || $v['sens'] === '+') {
                $montant = abs($montant);
            } else {
                $analyse->erreur($ligne, "Sens « {$v['sens']} » inconnu : D (débit) ou C (crédit).");

                return null;
            }
        }

        return $montant;
    }
}
