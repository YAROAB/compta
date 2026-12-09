<?php

namespace App\Enums;

enum RoleOrganisation: string
{
    use HasOptions;

    case Admin = 'admin';
    case Comptable = 'comptable';
    case AideComptable = 'aide_comptable';
    case Auditeur = 'auditeur';
    case Lecteur = 'lecteur';

    /**
     * Ce que le rôle permet, en une phrase.
     */
    public function description(): string
    {
        return match ($this) {
            self::Admin => 'Tous les droits, dont la réouverture d\'un exercice.',
            self::Comptable => 'Saisit, valide, contre-passe, paramètre et clôture.',
            self::AideComptable => 'Saisit au brouillard, lettre et rapproche, sans valider.',
            self::Auditeur => 'Consulte la comptabilité et la piste d\'audit, sans rien modifier.',
            self::Lecteur => 'Consulte la comptabilité.',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrateur',
            self::Comptable => 'Comptable',
            self::AideComptable => 'Aide-comptable',
            self::Auditeur => 'Auditeur',
            self::Lecteur => 'Lecteur',
        };
    }
}
