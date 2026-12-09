<?php

namespace App\Services\Import;

/**
 * Résultat de l'analyse d'un fichier avant import : ce qui sera créé,
 * les erreurs bloquantes et les avertissements, ligne par ligne.
 */
final class Analyse
{
    /** Erreurs et avertissements montrés à l'écran au plus. */
    public const MESSAGES_MAX = 200;

    public const APERCU_MAX = 50;

    /** @var list<array{ligne: int|null, message: string}> */
    public array $erreurs = [];

    /** @var list<array{ligne: int|null, message: string}> */
    public array $avertissements = [];

    /** Données normalisées passées à l'import. @var list<mixed> */
    public array $operations = [];

    /** @var list<array{cle: string, libelle: string}> */
    public array $colonnesApercu = [];

    /** @var list<array<string, string|int|null>> */
    public array $apercu = [];

    /** Chiffres clés, déjà mis en forme. @var array<string, string> */
    public array $resume = [];

    public function erreur(?int $ligne, string $message): void
    {
        $this->erreurs[] = ['ligne' => $ligne, 'message' => $message];
    }

    public function avertissement(?int $ligne, string $message): void
    {
        $this->avertissements[] = ['ligne' => $ligne, 'message' => $message];
    }

    /**
     * @param  array<string, string|int|null>  $ligne
     */
    public function apercevoir(array $ligne): void
    {
        if (count($this->apercu) < self::APERCU_MAX) {
            $this->apercu[] = $ligne;
        }
    }

    public function peutImporter(): bool
    {
        return $this->erreurs === [] && $this->operations !== [];
    }

    /**
     * @return array<string, mixed>
     */
    public function versTableau(): array
    {
        return [
            'erreurs' => array_slice($this->erreurs, 0, self::MESSAGES_MAX),
            'nombreErreurs' => count($this->erreurs),
            'avertissements' => array_slice($this->avertissements, 0, self::MESSAGES_MAX),
            'nombreAvertissements' => count($this->avertissements),
            'colonnes' => $this->colonnesApercu,
            'apercu' => $this->apercu,
            'resume' => collect($this->resume)->map(fn (string $valeur, string $libelle) => ['libelle' => $libelle, 'valeur' => $valeur])->values()->all(),
            'peutImporter' => $this->peutImporter(),
        ];
    }
}
