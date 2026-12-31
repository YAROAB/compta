<?php

namespace App\Enums;

/**
 * Actions tracées dans la piste d'audit.
 */
enum ActionAudit: string
{
    use HasOptions;

    case EcritureCreee = 'ecriture_creee';
    case EcritureModifiee = 'ecriture_modifiee';
    case EcritureSupprimee = 'ecriture_supprimee';
    case EcritureValidee = 'ecriture_validee';
    case EcritureContrePassee = 'ecriture_contrepassee';
    case TvaLiquidee = 'tva_liquidee';
    case PieceDeposee = 'piece_deposee';
    case ReleveImporte = 'releve_importe';
    case ReleveSupprime = 'releve_supprime';
    case Rapprochement = 'rapprochement';
    case RapprochementAnnule = 'rapprochement_annule';
    case Lettrage = 'lettrage';
    case Delettrage = 'delettrage';
    case VentilationAnalytique = 'ventilation_analytique';
    case ExerciceCree = 'exercice_cree';
    case ExerciceCloture = 'exercice_cloture';
    case ResultatAffecte = 'resultat_affecte';
    case ExerciceRouvert = 'exercice_rouvert';
    case PeriodeVerrouillee = 'periode_verrouillee';
    case PeriodeRouverte = 'periode_rouverte';
    case Parametrage = 'parametrage';
    case OrganisationModifiee = 'organisation_modifiee';

    public function label(): string
    {
        return match ($this) {
            self::EcritureCreee => 'Écriture saisie',
            self::EcritureModifiee => 'Brouillard modifié',
            self::EcritureSupprimee => 'Brouillard supprimé',
            self::EcritureValidee => 'Écriture validée',
            self::EcritureContrePassee => 'Écriture contre-passée',
            self::TvaLiquidee => 'TVA liquidée',
            self::PieceDeposee => 'Pièce déposée',
            self::ReleveImporte => 'Relevé importé',
            self::ReleveSupprime => 'Relevé supprimé',
            self::Rapprochement => 'Rapprochement',
            self::RapprochementAnnule => 'Rapprochement annulé',
            self::Lettrage => 'Lettrage',
            self::Delettrage => 'Délettrage',
            self::VentilationAnalytique => 'Ventilation analytique',
            self::ExerciceCree => 'Exercice créé',
            self::ExerciceCloture => 'Exercice clôturé',
            self::ResultatAffecte => 'Résultat affecté',
            self::ExerciceRouvert => 'Exercice rouvert',
            self::PeriodeVerrouillee => 'Période verrouillée',
            self::PeriodeRouverte => 'Période rouverte',
            self::Parametrage => 'Paramétrage',
            self::OrganisationModifiee => 'Organisation modifiée',
        };
    }

    /**
     * Famille d'actions, pour le filtre de la page.
     */
    public function famille(): string
    {
        return match ($this) {
            self::EcritureCreee, self::EcritureModifiee, self::EcritureSupprimee,
            self::EcritureValidee, self::EcritureContrePassee, self::TvaLiquidee => 'ecritures',
            self::PieceDeposee, self::ReleveImporte, self::ReleveSupprime => 'imports',
            self::Rapprochement, self::RapprochementAnnule, self::Lettrage, self::Delettrage,
            self::VentilationAnalytique => 'pointage',
            self::ExerciceCree, self::ExerciceCloture, self::ResultatAffecte, self::ExerciceRouvert,
            self::PeriodeVerrouillee, self::PeriodeRouverte => 'exercices',
            self::Parametrage, self::OrganisationModifiee => 'parametrage',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function familles(): array
    {
        return [
            ['value' => 'ecritures', 'label' => 'Écritures'],
            ['value' => 'imports', 'label' => 'Imports (pièces, relevés)'],
            ['value' => 'pointage', 'label' => 'Lettrage et rapprochement'],
            ['value' => 'exercices', 'label' => 'Exercices et périodes'],
            ['value' => 'parametrage', 'label' => 'Paramétrage'],
        ];
    }

    /**
     * @return list<string>
     */
    public static function deLaFamille(string $famille): array
    {
        return array_values(array_map(
            fn (self $a) => $a->value,
            array_filter(self::cases(), fn (self $a) => $a->famille() === $famille),
        ));
    }
}
