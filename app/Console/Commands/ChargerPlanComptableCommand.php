<?php

namespace App\Console\Commands;

use App\Actions\Comptabilite\ChargerPlanComptable;
use App\Actions\Comptabilite\CreerJournauxParDefaut;
use App\Actions\Comptabilite\CreerTaxesParDefaut;
use App\Models\Organisation;
use Illuminate\Console\Command;

class ChargerPlanComptableCommand extends Command
{
    protected $signature = 'compta:charger-plan {organisation? : Identifiant de l\'organisation (toutes par défaut)}';

    protected $description = 'Charge le plan de comptes de référence et les journaux et codes TVA usuels des organisations qui n\'en ont pas encore';

    public function handle(ChargerPlanComptable $charger, CreerJournauxParDefaut $journaux, CreerTaxesParDefaut $taxes): int
    {
        $organisations = $this->argument('organisation')
            ? Organisation::whereKey($this->argument('organisation'))->get()
            : Organisation::all();

        foreach ($organisations as $organisation) {
            $nombre = $charger->handle($organisation);
            $nombreJournaux = $journaux->handle($organisation);
            $taxes->handle($organisation);
            $this->line("{$organisation->nom} : {$nombre} comptes et {$nombreJournaux} journaux créés.");
        }

        return self::SUCCESS;
    }
}
