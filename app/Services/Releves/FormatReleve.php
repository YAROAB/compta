<?php

namespace App\Services\Releves;

use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Description des colonnes d'un relevé. Chaque champ (date, libelle,
 * reference, debit, credit, montant) se désigne par un index (à partir de 0)
 * ou par un nom d'en-tête ; à défaut, il est cherché parmi les synonymes.
 *
 * Il faut une date et soit un montant signé, soit une colonne débit et/ou
 * crédit. Sur un relevé, « débit » est une sortie de fonds pour l'organisation.
 *
 * Champs facultatifs, surtout pour le mobile money : « frais » (lus à part,
 * en sortie), « sens » (type d'opération qui donne le signe d'un montant
 * positif : envoi, retrait…), « statut » (transactions échouées écartées) et
 * « contrepartie » (numéro ou nom du correspondant, ajouté au libellé).
 */
final readonly class FormatReleve
{
    public const CHAMPS = ['date', 'libelle', 'reference', 'debit', 'credit', 'montant', 'frais', 'sens', 'statut', 'contrepartie'];

    /**
     * @param  array<string, int|string>  $colonnes  champ => index ou en-tête
     * @param  array<string, list<string>>  $synonymes  champ => en-têtes possibles
     * @param  array<string, list<string>>  $exclusions  champ => mots qui écartent un en-tête
     * @param  string|null  $separateur  séparateur CSV ; null = détection
     * @param  string|null  $formatDate  format PHP (ex. « d/m/Y ») ; null = détection
     * @param  string|null  $separateurDecimal  « , » ou « . » ; null = détection
     * @param  bool  $inverserSigne  vrai si la colonne montant compte les sorties en positif
     * @param  list<string>  $lignesIgnorees  débuts de libellé à ignorer (solde, total…)
     * @param  list<string>  $motsSortie  mots de la colonne « sens » qui marquent une sortie de fonds
     * @param  list<string>  $motsEntree  mots de la colonne « sens » qui marquent une entrée de fonds
     * @param  list<string>  $statutsIgnores  mots de la colonne « statut » qui écartent la ligne (échec…)
     */
    public function __construct(
        public array $colonnes = [],
        public array $synonymes = [],
        public array $exclusions = [],
        public ?string $separateur = null,
        public ?string $formatDate = null,
        public ?string $separateurDecimal = null,
        public bool $inverserSigne = false,
        public array $lignesIgnorees = [],
        public array $motsSortie = [],
        public array $motsEntree = [],
        public array $statutsIgnores = [],
    ) {
        foreach (array_keys($colonnes + $synonymes) as $champ) {
            if (! in_array($champ, self::CHAMPS, true)) {
                throw new InvalidArgumentException("Champ de relevé inconnu : {$champ}");
            }
        }
    }

    /**
     * Format prédéfini de config/releves.php.
     */
    public static function predefini(string $cle): self
    {
        $config = config("releves.formats.{$cle}");

        if (! is_array($config)) {
            throw new InvalidArgumentException("Format de relevé inconnu : {$cle}");
        }

        return new self(
            colonnes: $config['colonnes'] ?? [],
            synonymes: $config['synonymes'] ?? [],
            exclusions: $config['exclusions'] ?? [],
            separateur: $config['separateur'] ?? null,
            formatDate: $config['format_date'] ?? null,
            separateurDecimal: $config['separateur_decimal'] ?? null,
            inverserSigne: $config['inverser_signe'] ?? false,
            lignesIgnorees: $config['lignes_ignorees'] ?? [],
            motsSortie: $config['mots_sortie'] ?? [],
            motsEntree: $config['mots_entree'] ?? [],
            statutsIgnores: $config['statuts_ignores'] ?? [],
        );
    }

    /**
     * Index des colonnes trouvées dans une ligne d'en-tête, ou null si elle
     * ne permet pas de lire un relevé (pas de date ou pas de montant).
     *
     * @param  list<string|null>  $entetes
     * @return array<string, int>|null
     */
    public function resoudre(array $entetes): ?array
    {
        $normalises = array_map(fn ($e) => self::normaliser((string) $e), $entetes);
        $trouves = [];

        foreach ($this->colonnes as $champ => $colonne) {
            $index = is_int($colonne) ? $colonne : array_search(self::normaliser($colonne), $normalises, true);

            if ($index !== false && $index !== null) {
                $trouves[$champ] = $index;
            }
        }

        // Égalité stricte d'abord, puis en-tête qui contient le synonyme.
        foreach ([true, false] as $strict) {
            foreach ($this->synonymes as $champ => $mots) {
                if (isset($trouves[$champ])) {
                    continue;
                }

                foreach ($normalises as $index => $entete) {
                    if ($entete === '' || in_array($index, $trouves, true) || $this->exclu($champ, $entete)) {
                        continue;
                    }

                    foreach ($mots as $mot) {
                        $mot = self::normaliser($mot);

                        if ($strict ? $entete === $mot : preg_match('/\b'.preg_quote($mot, '/').'\b/', $entete) === 1) {
                            $trouves[$champ] = $index;

                            continue 3;
                        }
                    }
                }
            }
        }

        $aMontant = isset($trouves['montant']) || isset($trouves['debit']) || isset($trouves['credit']);

        return isset($trouves['date']) && $aMontant ? $trouves : null;
    }

    /**
     * Colonnes utilisables sans ligne d'en-tête (toutes données par index).
     *
     * @return array<string, int>|null
     */
    public function colonnesParIndex(): ?array
    {
        if ($this->colonnes === [] || array_filter($this->colonnes, fn ($c) => ! is_int($c)) !== []) {
            return null;
        }

        /** @var array<string, int> */
        return $this->colonnes;
    }

    public static function normaliser(string $texte): string
    {
        $texte = Str::lower(Str::ascii($texte));

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $texte));
    }

    /**
     * Signe donné par la colonne « sens » : -1 sortie, 1 entrée, null inconnu.
     * Le mot reconnu le plus long l'emporte (« paiement reçu » avant « paiement »).
     */
    public function signeDuSens(string $sens): ?int
    {
        $sens = self::normaliser($sens);
        $sortie = self::plusLongMot($sens, $this->motsSortie);
        $entree = self::plusLongMot($sens, $this->motsEntree);

        return match (true) {
            $sortie === 0 && $entree === 0 => null,
            $entree > $sortie => 1,
            default => -1,
        };
    }

    public function statutIgnore(string $statut): bool
    {
        return self::contientUn(self::normaliser($statut), $this->statutsIgnores);
    }

    /**
     * @param  list<string>  $mots
     */
    private static function contientUn(string $texteNormalise, array $mots): bool
    {
        return self::plusLongMot($texteNormalise, $mots) > 0;
    }

    /**
     * Longueur du plus long mot de la liste présent dans le texte (0 si aucun).
     *
     * @param  list<string>  $mots
     */
    private static function plusLongMot(string $texteNormalise, array $mots): int
    {
        $longueur = 0;

        foreach ($mots as $mot) {
            $mot = self::normaliser($mot);

            if ($mot !== '' && preg_match('/\b'.preg_quote($mot, '/').'\b/', $texteNormalise) === 1) {
                $longueur = max($longueur, strlen($mot));
            }
        }

        return $longueur;
    }

    private function exclu(string $champ, string $entete): bool
    {
        foreach ($this->exclusions[$champ] ?? [] as $mot) {
            if (str_contains($entete, self::normaliser($mot))) {
                return true;
            }
        }

        return false;
    }
}
