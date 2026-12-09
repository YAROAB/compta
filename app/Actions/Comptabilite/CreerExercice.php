<?php

namespace App\Actions\Comptabilite;

use App\Enums\StatutExercice;
use App\Enums\StatutPeriode;
use App\Models\Exercice;
use App\Models\Organisation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CreerExercice
{
    /**
     * Crée l'exercice et ses périodes mensuelles. Le premier mois commence à
     * la date de début, le dernier s'arrête à la date de fin.
     */
    public function handle(Organisation $organisation, string $libelle, Carbon $debut, Carbon $fin): Exercice
    {
        return DB::transaction(function () use ($organisation, $libelle, $debut, $fin) {
            $exercice = $organisation->exercices()->create([
                'libelle' => $libelle,
                'date_debut' => $debut->toDateString(),
                'date_fin' => $fin->toDateString(),
                'statut' => StatutExercice::Ouvert,
            ]);

            $exercice->periodes()->createMany($this->periodes($debut, $fin));

            return $exercice;
        });
    }

    /**
     * @return list<array{numero: int, date_debut: string, date_fin: string, statut: StatutPeriode}>
     */
    public function periodes(Carbon $debut, Carbon $fin): array
    {
        $periodes = [];
        $curseur = $debut->copy()->startOfDay();
        $numero = 1;

        while ($curseur->lte($fin)) {
            $finMois = $curseur->copy()->endOfMonth()->startOfDay();

            $periodes[] = [
                'numero' => $numero++,
                'date_debut' => $curseur->toDateString(),
                'date_fin' => ($finMois->gt($fin) ? $fin : $finMois)->toDateString(),
                'statut' => StatutPeriode::Ouverte,
            ];

            $curseur = $finMois->addDay();
        }

        return $periodes;
    }
}
