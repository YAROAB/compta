<?php

namespace App\Services\Import;

use App\Enums\TypeJournal;
use App\Models\Exercice;
use App\Models\Journal;
use App\Models\Organisation;
use Carbon\CarbonImmutable;

/**
 * Reprend une balance générale arrêtée à une date, pour démarrer en cours
 * d'exercice : tous les soldes, charges et produits compris, en une écriture
 * d'opérations diverses au brouillard, datée du jour d'arrêté. Le résultat
 * de la période déjà écoulée est ainsi repris avec le bilan.
 */
class ImportBalanceGenerale extends ImportBalanceOuverture
{
    protected function dateReprise(Organisation $organisation, ?Exercice $exercice, Analyse $analyse): ?CarbonImmutable
    {
        if ($this->date === null) {
            $analyse->erreur(null, 'Indiquez la date d\'arrêté de la balance.');
        }

        return $this->date;
    }

    protected function typeJournal(): TypeJournal
    {
        return TypeJournal::OperationsDiverses;
    }

    protected function classes(): array
    {
        return [[1, 2, 3, 4, 5, 6, 7, 8], 'les comptes de classe 9 (engagements, analytique) ne se reprennent pas par la balance.'];
    }

    protected function signalerDoublon(Organisation $organisation, Journal $journal, CarbonImmutable $date, ?Exercice $exercice, Analyse $analyse): void
    {
        $exercice = $organisation->exercices()
            ->whereDate('date_debut', '<=', $date)
            ->whereDate('date_fin', '>=', $date)
            ->first();

        if ($exercice === null) {
            return;
        }

        $nombre = $organisation->ecritures()->where('exercice_id', $exercice->id)->whereDate('date', '<=', $date)->count();

        if ($nombre > 0) {
            $analyse->avertissement(null, "L'exercice {$exercice->libelle} contient déjà ".self::nombre($nombre)." écriture(s) jusqu'au {$date->format('d/m/Y')} : la balance reprend des soldes cumulés, à-nouveaux compris. Vérifiez qu'ils ne seront pas comptés deux fois.");
        }
    }

    protected function intitules(CarbonImmutable $date): array
    {
        return [
            'reference' => 'BALANCE',
            'libelle' => "Balance au {$date->format('d/m/Y')} importée",
            'message' => "Balance au {$date->format('d/m/Y')}",
        ];
    }
}
