<?php

namespace App\Actions\Comptabilite;

use App\Enums\StatutExercice;
use App\Enums\StatutPeriode;
use App\Models\Organisation;
use App\Models\Periode;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

/**
 * Période qui accueille une écriture datée : l'exercice doit être ouvert et
 * le mois non verrouillé.
 */
class TrouverPeriodeOuverte
{
    /**
     * @throws ValidationException
     */
    public function handle(Organisation $organisation, CarbonInterface $date, string $champ = 'date'): Periode
    {
        $periode = Periode::query()
            ->with('exercice')
            ->whereHas('exercice', fn ($q) => $q->where('organisation_id', $organisation->id))
            ->whereDate('date_debut', '<=', $date)
            ->whereDate('date_fin', '>=', $date)
            ->first();

        $erreur = match (true) {
            $periode === null => 'Aucun exercice ne couvre cette date. Créez d\'abord l\'exercice.',
            $periode->exercice->statut === StatutExercice::Cloture => "L'exercice {$periode->exercice->libelle} est clôturé.",
            $periode->statut === StatutPeriode::Verrouillee => 'Ce mois est verrouillé : aucune saisie possible.',
            default => null,
        };

        if ($erreur !== null) {
            throw ValidationException::withMessages([$champ => $erreur]);
        }

        return $periode;
    }
}
