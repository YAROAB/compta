<?php

namespace App\Services\Import;

use App\Actions\Comptabilite\CreerSousCompte;
use App\Models\Exercice;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Ajoute au plan les comptes absents (sous-comptes de comptes existants ou
 * importés). Les comptes déjà présents ne sont pas modifiés.
 */
class ImportPlanComptable extends Importateur
{
    public function __construct(private CreerSousCompte $creer) {}

    public function champs(): array
    {
        return [
            'numero' => [...self::ALIAS_COMPTE, 'numero', 'no', 'n'],
            'libelle' => ['libelle', 'intitule', 'comptelib', 'intituleducompte', 'intitulecompte', 'libellecompte', 'libelleducompte', 'designation', 'nom'],
        ];
    }

    protected function requis(): array
    {
        return ['numero' => 'Numéro de compte', 'libelle' => 'Libellé'];
    }

    protected function analyserLignes(Organisation $organisation, Tableau $tableau, ?Exercice $exercice, Analyse $analyse): void
    {
        $existants = $organisation->comptes()->get(['numero', 'libelle'])->pluck('libelle', 'numero');
        $avecTiers = $organisation->comptes()->whereHas('tiers')->pluck('numero')->flip();
        $avecLignes = $organisation->comptes()->whereHas('lignes')->pluck('numero')->flip();
        $nouveaux = [];
        $vus = [];
        $ignores = 0;

        foreach ($tableau->lignes() as $ligne => $v) {
            $numero = Valeurs::numeroCompte($v['numero']);
            $libelle = Valeurs::texte($v['libelle']);

            if ($numero === null || strlen($numero) < 3) {
                $analyse->erreur($ligne, "Numéro de compte invalide : « {$v['numero']} » (3 à 12 chiffres, commençant par la classe).");

                continue;
            }

            if ($libelle === null || mb_strlen($libelle) > 255) {
                $analyse->erreur($ligne, "Compte {$numero} : libellé manquant ou trop long (255 caractères au plus).");

                continue;
            }

            if (isset($vus[$numero])) {
                $analyse->erreur($ligne, "Compte {$numero} en double (déjà ligne {$vus[$numero]}).");

                continue;
            }

            $vus[$numero] = $ligne;

            if ($existants->has($numero)) {
                $ignores++;
                $analyse->apercevoir(['ligne' => $ligne, 'numero' => $numero, 'libelle' => $libelle, 'action' => 'Déjà présent']);

                continue;
            }

            $nouveaux[$numero] = ['ligne' => $ligne, 'libelle' => $libelle];
        }

        // Les comptes courts d'abord : un compte importé peut être le parent d'un autre.
        uksort($nouveaux, fn ($a, $b) => strlen((string) $a) <=> strlen((string) $b) ?: strcmp((string) $a, (string) $b));
        $connus = $existants->keys()->flip()->all();

        foreach ($nouveaux as $numero => ['ligne' => $ligne, 'libelle' => $libelle]) {
            $numero = (string) $numero;
            $parent = null;

            for ($n = strlen($numero) - 1; $n >= 2; $n--) {
                if (isset($connus[substr($numero, 0, $n)])) {
                    $parent = substr($numero, 0, $n);
                    break;
                }
            }

            if ($parent === null) {
                $analyse->erreur($ligne, "Compte {$numero} : aucun compte parent dans le plan (il doit commencer par un compte existant d'au moins 2 chiffres).");

                continue;
            }

            if ($avecTiers->has($parent)) {
                $analyse->erreur($ligne, "Compte {$numero} : le compte {$parent} sert de compte collectif à des tiers et ne peut pas être subdivisé.");

                continue;
            }

            if ($avecLignes->has($parent)) {
                $analyse->avertissement($ligne, "Le compte {$parent} a déjà des écritures : il deviendra un compte de regroupement.");
            }

            $connus[$numero] = true;
            $analyse->operations[] = ['numero' => $numero, 'libelle' => $libelle];
            $analyse->apercevoir(['ligne' => $ligne, 'numero' => $numero, 'libelle' => $libelle, 'action' => "Créé sous {$parent}"]);
        }

        usort($analyse->apercu, fn ($a, $b) => $a['ligne'] <=> $b['ligne']);

        $analyse->colonnesApercu = [
            ['cle' => 'numero', 'libelle' => 'Numéro'],
            ['cle' => 'libelle', 'libelle' => 'Libellé'],
            ['cle' => 'action', 'libelle' => 'Action'],
        ];
        $analyse->resume = [
            'Comptes à créer' => self::nombre(count($analyse->operations)),
            'Déjà présents (ignorés)' => self::nombre($ignores),
        ];
    }

    public function importer(Organisation $organisation, User $auteur, Analyse $analyse, ?Exercice $exercice): array
    {
        DB::transaction(function () use ($organisation, $analyse) {
            foreach ($analyse->operations as $compte) {
                $this->creer->handle($organisation, $compte['numero'], $compte['libelle']);
            }
        });

        return ['message' => count($analyse->operations).' compte(s) ajouté(s) au plan.', 'url' => route('comptes.index')];
    }
}
