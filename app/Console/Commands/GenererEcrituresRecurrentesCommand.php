<?php

namespace App\Console\Commands;

use App\Actions\Comptabilite\GenererEcrituresRecurrentes;
use App\Models\ModeleEcriture;
use App\Models\Organisation;
use Illuminate\Console\Command;

class GenererEcrituresRecurrentesCommand extends Command
{
    protected $signature = 'compta:generer-recurrentes {--date= : Générer les échéances dues jusqu\'à cette date (AAAA-MM-JJ)}';

    protected $description = 'Génère au brouillard les écritures récurrentes (abonnements) arrivées à échéance';

    public function handle(GenererEcrituresRecurrentes $generer): int
    {
        $date = $this->option('date') ? today()->parse($this->option('date'))->startOfDay() : today();

        $organisations = ModeleEcriture::query()->where('actif', true)->whereNotNull('periodicite')
            ->whereDate('prochaine_echeance', '<=', $date)->distinct()->pluck('organisation_id');

        foreach (Organisation::whereKey($organisations)->get() as $organisation) {
            ['generees' => $generees, 'erreurs' => $erreurs] = $generer->handle($organisation, $date);

            $this->info("{$organisation->nom} : ".count($generees).' écriture(s) générée(s).');

            foreach ($erreurs as $erreur) {
                $this->warn("  {$erreur}");
            }
        }

        return self::SUCCESS;
    }
}
