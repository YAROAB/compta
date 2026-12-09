<?php

namespace App\Services\Releves;

use Carbon\CarbonImmutable;

/**
 * Ligne lue dans un relevé (banque, mobile money…), avant enregistrement.
 * Le montant est signé du point de vue de l'organisation : positif pour une
 * entrée de fonds, soit le même signe que « débit − crédit » du compte 5x.
 * « frais » marque les frais d'une transaction, lus dans une colonne à part.
 */
final readonly class LigneLue
{
    public function __construct(
        public CarbonImmutable $date,
        public string $libelle,
        public ?string $reference,
        public int $montant,
        public int $rang,
        public bool $frais = false,
    ) {}
}
