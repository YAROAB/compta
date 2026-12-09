<?php

namespace App\Enums;

/**
 * Nature d'un compte, déduite de sa classe SYSCOHADA.
 */
enum TypeCompte: string
{
    use HasOptions;

    case Capitaux = 'capitaux';
    case Immobilisation = 'immobilisation';
    case Stock = 'stock';
    case Tiers = 'tiers';
    case Tresorerie = 'tresorerie';
    case Charge = 'charge';
    case Produit = 'produit';
    case Hao = 'hao';
    case HorsBilan = 'hors_bilan';
    case Analytique = 'analytique';

    public function label(): string
    {
        return match ($this) {
            self::Capitaux => 'Capitaux et ressources durables',
            self::Immobilisation => 'Actif immobilisé',
            self::Stock => 'Stocks',
            self::Tiers => 'Tiers',
            self::Tresorerie => 'Trésorerie',
            self::Charge => 'Charges',
            self::Produit => 'Produits',
            self::Hao => 'Hors activités ordinaires',
            self::HorsBilan => 'Engagements hors bilan',
            self::Analytique => 'Comptabilité analytique',
        };
    }

    public static function pourNumero(string $numero): self
    {
        return match ($numero[0]) {
            '1' => self::Capitaux,
            '2' => self::Immobilisation,
            '3' => self::Stock,
            '4' => self::Tiers,
            '5' => self::Tresorerie,
            '6' => self::Charge,
            '7' => self::Produit,
            '8' => self::Hao,
            default => in_array(substr($numero, 0, 2), ['9', '90', '91'], true) ? self::HorsBilan : self::Analytique,
        };
    }
}
