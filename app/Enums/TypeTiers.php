<?php

namespace App\Enums;

enum TypeTiers: string
{
    use HasOptions;

    case Client = 'client';
    case Fournisseur = 'fournisseur';
    case Salarie = 'salarie';
    case Autre = 'autre';

    public function label(): string
    {
        return match ($this) {
            self::Client => 'Client',
            self::Fournisseur => 'Fournisseur',
            self::Salarie => 'Salarié',
            self::Autre => 'Autre tiers',
        };
    }

    /**
     * Compte collectif proposé par défaut (plan SYSCOHADA révisé).
     */
    public function compteCollectif(): string
    {
        return match ($this) {
            self::Client => '4111',
            self::Fournisseur => '4011',
            self::Salarie => '422',
            self::Autre => '4711',
        };
    }

    /**
     * Préfixe du code tiers généré automatiquement (CLI0001…).
     */
    public function prefixe(): string
    {
        return match ($this) {
            self::Client => 'CLI',
            self::Fournisseur => 'FRS',
            self::Salarie => 'SAL',
            self::Autre => 'TRS',
        };
    }
}
