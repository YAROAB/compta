<?php

namespace App\Services\Import;

/**
 * Lignes d'un fichier dont les colonnes sont associées aux champs attendus
 * d'après leur en-tête (« N° compte », « CompteNum », « Compte »…).
 */
final class Tableau
{
    /**
     * @param  array<string, int>  $colonnes  champ => index de colonne
     * @param  list<string>  $ignorees  en-têtes non reconnus
     * @param  list<array{numero: int, valeurs: list<string>}>  $lignes
     * @param  array<string, string>  $entetes  champ => en-tête du fichier
     */
    private function __construct(
        public readonly array $colonnes,
        public readonly array $ignorees,
        private readonly array $lignes,
        public readonly array $entetes,
    ) {}

    /**
     * La première ligne non vide est l'en-tête.
     *
     * @param  list<list<string>>  $lignes
     * @param  array<string, list<string>>  $champs  champ => en-têtes acceptés (forme réduite par Valeurs::cle)
     */
    public static function depuis(array $lignes, array $champs): self
    {
        $entete = array_shift($lignes) ?? [];
        $colonnes = [];
        $entetes = [];
        $ignorees = [];

        foreach ($entete as $index => $libelle) {
            $cle = Valeurs::cle($libelle);
            $champ = null;

            foreach ($champs as $nom => $alias) {
                if (! isset($colonnes[$nom]) && in_array($cle, $alias, true)) {
                    $champ = $nom;
                    break;
                }
            }

            if ($champ === null) {
                if (trim($libelle) !== '') {
                    $ignorees[] = trim($libelle);
                }

                continue;
            }

            $colonnes[$champ] = $index;
            $entetes[$champ] = trim($libelle);
        }

        return new self(
            $colonnes,
            $ignorees,
            array_map(fn (array $l, int $i) => ['numero' => $i + 2, 'valeurs' => $l], $lignes, array_keys($lignes)),
            $entetes,
        );
    }

    public function a(string $champ): bool
    {
        return isset($this->colonnes[$champ]);
    }

    public function nombreLignes(): int
    {
        return count($this->lignes);
    }

    /**
     * Lignes de données : numéro de ligne dans le fichier et valeur de chaque champ.
     *
     * @return iterable<int, array<string, string>>
     */
    public function lignes(): iterable
    {
        foreach ($this->lignes as $ligne) {
            $valeurs = [];

            foreach ($this->colonnes as $champ => $index) {
                $valeurs[$champ] = trim($ligne['valeurs'][$index] ?? '');
            }

            yield $ligne['numero'] => $valeurs;
        }
    }
}
