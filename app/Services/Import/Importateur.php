<?php

namespace App\Services\Import;

use App\Models\Exercice;
use App\Models\Organisation;
use App\Models\User;
use App\Support\Montant;
use Carbon\CarbonImmutable;

/**
 * Analyse puis importe un type de données. L'analyse n'écrit rien ;
 * l'import n'est lancé que si elle ne relève aucune erreur.
 */
abstract class Importateur
{
    public const ALIAS_COMPTE = [
        'compte', 'ncompte', 'nocompte', 'numerocompte', 'numcompte', 'numeroducompte', 'comptenum',
        'comptegeneral', 'cptgeneral', 'cpte', 'cpt', 'numerodecompte',
        // En-têtes des exports Sage 100.
        'ncomptegeneral', 'numerocomptegeneral', 'nocomptegeneral',
    ];

    /**
     * Date choisie au dépôt du fichier, pour les imports qui en demandent une
     * (TypeImport::demandeDate).
     */
    public ?CarbonImmutable $date = null;

    /**
     * Champs reconnus et en-têtes acceptés pour chacun (forme réduite).
     *
     * @return array<string, list<string>>
     */
    abstract public function champs(): array;

    /**
     * Champs sans lesquels l'analyse ne peut pas commencer, avec leur nom
     * lisible. « a|b » : l'un des deux suffit.
     *
     * @return array<string, string>
     */
    abstract protected function requis(): array;

    abstract protected function analyserLignes(Organisation $organisation, Tableau $tableau, ?Exercice $exercice, Analyse $analyse): void;

    /**
     * Écrit les opérations de l'analyse ; renvoie le message de confirmation
     * et la page où vérifier le résultat.
     *
     * @return array{message: string, url: string}
     */
    abstract public function importer(Organisation $organisation, User $auteur, Analyse $analyse, ?Exercice $exercice): array;

    public function analyser(Organisation $organisation, Tableau $tableau, ?Exercice $exercice): Analyse
    {
        $analyse = new Analyse;

        foreach ($this->requis() as $champs => $libelle) {
            $trouve = collect(explode('|', $champs))->contains(fn (string $c) => $tableau->a($c));

            if (! $trouve) {
                $analyse->erreur(null, "Colonne « {$libelle} » introuvable dans l'en-tête du fichier.");
            }
        }

        if ($tableau->nombreLignes() === 0) {
            $analyse->erreur(null, 'Le fichier ne contient aucune ligne après l\'en-tête.');
        }

        if ($analyse->erreurs === []) {
            $this->analyserLignes($organisation, $tableau, $exercice, $analyse);
        }

        return $analyse;
    }

    protected static function formater(int $centimes): string
    {
        $decimales = $centimes % 100 === 0 ? 0 : 2;

        return number_format($centimes / 100, $decimales, ',', "\u{202F}");
    }

    protected static function nombre(int $n): string
    {
        return number_format($n, 0, ',', "\u{202F}");
    }

    protected static function decimal(int $centimes): string
    {
        return Montant::versDecimal($centimes);
    }
}
