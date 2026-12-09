<?php

namespace App\Console\Commands;

use App\Actions\Comptabilite\ChargerPlanComptable;
use App\Models\Organisation;
use Illuminate\Console\Command;

class ChargerPlanComptableCommand extends Command
{
    protected $signature = 'compta:charger-plan {organisation? : Identifiant de l\'organisation (toutes par défaut)}';

    protected $description = 'Charge le plan de comptes de référence des organisations qui n\'en ont pas encore';

    public function handle(ChargerPlanComptable $charger): int
    {
        $organisations = $this->argument('organisation')
            ? Organisation::whereKey($this->argument('organisation'))->get()
            : Organisation::all();

        foreach ($organisations as $organisation) {
            $nombre = $charger->handle($organisation);
            $this->line("{$organisation->nom} : {$nombre} comptes chargés.");
        }

        return self::SUCCESS;
    }
}
