<?php

namespace App\Enums;

use App\Services\Import\Importateur;
use App\Services\Import\ImportBalanceGenerale;
use App\Services\Import\ImportBalanceOuverture;
use App\Services\Import\ImportEcritures;
use App\Services\Import\ImportImmobilisations;
use App\Services\Import\ImportPlanComptable;
use App\Services\Import\ImportTiers;

/**
 * Données reprises depuis un fichier Excel, CSV ou FEC.
 */
enum TypeImport: string
{
    use HasOptions;

    case PlanComptable = 'plan';
    case Tiers = 'tiers';
    case BalanceOuverture = 'balance';
    case BalanceGenerale = 'balance_generale';
    case Ecritures = 'ecritures';
    case Immobilisations = 'immobilisations';

    public function label(): string
    {
        return match ($this) {
            self::PlanComptable => 'Plan de comptes',
            self::Tiers => 'Tiers (clients, fournisseurs)',
            self::BalanceOuverture => 'Balance d\'ouverture',
            self::BalanceGenerale => 'Balance générale à une date',
            self::Ecritures => 'Écritures',
            self::Immobilisations => 'Immobilisations',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::PlanComptable => 'Ajoute les sous-comptes absents du plan. Les comptes existants ne sont pas modifiés.',
            self::Tiers => 'Crée les tiers absents. Sans colonne Type, le type se déduit du compte (40 fournisseur, 41 client, 42 salarié).',
            self::BalanceOuverture => 'Reprend les soldes des comptes de bilan (classes 1 à 5) en une écriture d\'à-nouveaux au brouillard.',
            self::BalanceGenerale => 'Pour démarrer en cours d\'exercice : reprend tous les soldes à la date d\'arrêté, charges et produits compris, en une écriture d\'opérations diverses au brouillard.',
            self::Immobilisations => 'Crée les fiches du registre (compte, dates, valeur, mode et durée). Les comptes d\'amortissement et de dotation sont proposés s\'ils manquent. Aucune écriture n\'est passée.',
            self::Ecritures => 'Lignes regroupées par journal et n° de pièce, créées au brouillard. Accepte le FEC et les exports de Sage ou Ciel ; les journaux absents sont créés.',
        };
    }

    /**
     * Droit nécessaire (OrganisationPolicy).
     */
    public function droit(): string
    {
        return match ($this) {
            self::PlanComptable, self::Tiers => 'parametrer',
            self::BalanceOuverture, self::BalanceGenerale, self::Ecritures, self::Immobilisations => 'saisir',
        };
    }

    public function demandeExercice(): bool
    {
        return $this === self::BalanceOuverture;
    }

    /**
     * Import daté par l'utilisateur (date d'arrêté de la balance).
     */
    public function demandeDate(): bool
    {
        return $this === self::BalanceGenerale;
    }

    /**
     * @return class-string<Importateur>
     */
    public function importateur(): string
    {
        return match ($this) {
            self::PlanComptable => ImportPlanComptable::class,
            self::Tiers => ImportTiers::class,
            self::BalanceOuverture => ImportBalanceOuverture::class,
            self::BalanceGenerale => ImportBalanceGenerale::class,
            self::Ecritures => ImportEcritures::class,
            self::Immobilisations => ImportImmobilisations::class,
        };
    }

    /**
     * Fichier modèle : en-tête et lignes d'exemple (plan SYSCOHADA révisé).
     *
     * @return list<list<string>>
     */
    public function modele(): array
    {
        return match ($this) {
            self::PlanComptable => [
                ['Numéro', 'Libellé'],
                ['521101', 'Banque principale'],
                ['571101', 'Caisse siège'],
            ],
            self::Tiers => [
                ['Code', 'Nom', 'Type', 'Compte collectif', 'NIF', 'RCCM', 'Téléphone', 'Email', 'Adresse', 'Ville'],
                ['CLI0001', 'Boutique Kaocen', 'Client', '4111', '', '', '+227 90 00 00 00', '', '', 'Niamey'],
                ['FRS0001', 'SONIDEP', 'Fournisseur', '4011', '', '', '', '', '', 'Niamey'],
            ],
            self::BalanceOuverture => [
                ['Compte', 'Libellé', 'Tiers', 'Débit', 'Crédit'],
                ['1013', 'Capital souscrit, appelé, versé', '', '', '1000000'],
                ['5211', 'Banque', '', '750000', ''],
                ['5711', 'Caisse', '', '250000', ''],
            ],
            self::BalanceGenerale => [
                ['Compte', 'Libellé', 'Tiers', 'Solde débiteur', 'Solde créditeur'],
                ['1013', 'Capital souscrit, appelé, versé', '', '', '1000000'],
                ['5211', 'Banque', '', '1400000', ''],
                ['6011', 'Achats de marchandises', '', '600000', ''],
                ['7011', 'Ventes de marchandises', '', '', '1000000'],
            ],
            self::Immobilisations => [
                ['Code', 'Libellé', 'Compte', 'Date d\'acquisition', 'Date de mise en service', 'Valeur d\'origine', 'Mode', 'Durée', 'Compte amortissement', 'Compte dotation', 'Valeur résiduelle', 'Localisation'],
                ['VEH-001', 'Véhicule de liaison', '2451', '20/06/2024', '01/07/2024', '12000000', 'Linéaire', '5', '2845', '6813', '', 'Siège'],
                ['TER-001', 'Terrain du siège', '2221', '15/03/2020', '15/03/2020', '8000000', 'Non amortissable', '', '', '', '', 'Niamey'],
            ],
            self::Ecritures => [
                ['Journal', 'Date', 'Pièce', 'Compte', 'Tiers', 'Libellé', 'Débit', 'Crédit'],
                ['VE', '15/01/2026', 'F2026-001', '4111', 'CLI0001', 'Facture Boutique Kaocen', '119000', ''],
                ['VE', '15/01/2026', 'F2026-001', '7061', '', 'Facture Boutique Kaocen', '', '100000'],
                ['VE', '15/01/2026', 'F2026-001', '4431', '', 'TVA facturée', '', '19000'],
            ],
        };
    }
}
