<?php

namespace App\Actions\Comptabilite;

use App\Enums\TypeJournal;
use App\Models\Organisation;

/**
 * Crée les journaux usuels d'une nouvelle organisation. Sans effet si elle
 * a déjà des journaux.
 */
class CreerJournauxParDefaut
{
    /**
     * Code, libellé, type et compte de trésorerie associé.
     */
    private const JOURNAUX = [
        ['AC', 'Achats', TypeJournal::Achats, null],
        ['VE', 'Ventes', TypeJournal::Ventes, null],
        ['BQ', 'Banque', TypeJournal::Tresorerie, '5211'],
        ['CA', 'Caisse', TypeJournal::Tresorerie, '5711'],
        ['OD', 'Opérations diverses', TypeJournal::OperationsDiverses, null],
        ['AN', 'À-nouveaux', TypeJournal::ANouveaux, null],
    ];

    public function handle(Organisation $organisation): int
    {
        if ($organisation->journaux()->exists()) {
            return 0;
        }

        $comptes = $organisation->comptes()
            ->whereIn('numero', array_filter(array_column(self::JOURNAUX, 3)))
            ->pluck('id', 'numero');

        foreach (self::JOURNAUX as [$code, $libelle, $type, $compte]) {
            $organisation->journaux()->create([
                'code' => $code,
                'libelle' => $libelle,
                'type' => $type,
                'compte_id' => $compte ? $comptes->get($compte) : null,
            ]);
        }

        return count(self::JOURNAUX);
    }
}
