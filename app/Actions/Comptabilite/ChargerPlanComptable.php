<?php

namespace App\Actions\Comptabilite;

use App\Enums\Referentiel;
use App\Models\Organisation;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Charge le plan de comptes de référence de l'organisation selon son
 * référentiel. Sans effet si l'organisation a déjà des comptes.
 */
class ChargerPlanComptable
{
    /**
     * @return int Nombre de comptes créés
     */
    public function handle(Organisation $organisation): int
    {
        $fichier = $this->fichier($organisation->referentiel);

        if ($fichier === null || $organisation->comptes()->exists()) {
            return 0;
        }

        $lignes = $this->lire($fichier);

        return DB::transaction(function () use ($organisation, $lignes) {
            $maintenant = now();
            $parents = array_flip(array_filter(array_column($lignes, 'parent')));

            $organisation->comptes()->insert(array_map(fn (array $l) => [
                'organisation_id' => $organisation->id,
                'numero' => $l['numero'],
                'libelle' => $l['libelle'],
                'classe' => (int) $l['numero'][0],
                'type' => $l['type'],
                'lettrable' => $l['lettrable'] === '1',
                'regroupement' => isset($parents[$l['numero']]),
                'actif' => true,
                'personnalise' => false,
                'created_at' => $maintenant,
                'updated_at' => $maintenant,
            ], $lignes));

            // Rattache chaque compte à son compte de regroupement.
            $ids = $organisation->comptes()->pluck('id', 'numero');
            $parParent = [];
            foreach ($lignes as $l) {
                if ($l['parent'] !== '') {
                    $parParent[$ids[$l['parent']]][] = $ids[$l['numero']];
                }
            }
            foreach ($parParent as $parentId => $enfants) {
                $organisation->comptes()->whereIn('id', $enfants)->update(['parent_id' => $parentId]);
            }

            return count($lignes);
        });
    }

    private function fichier(Referentiel $referentiel): ?string
    {
        return match ($referentiel) {
            Referentiel::Syscohada => database_path('data/syscohada_revise.csv'),
            // Le plan SYCEBNL arrive avec le module associations et ONG.
            Referentiel::Sycebnl => null,
        };
    }

    /**
     * @return list<array{numero: string, libelle: string, parent: string, type: string, lettrable: string}>
     */
    private function lire(string $fichier): array
    {
        $flux = fopen($fichier, 'r') ?: throw new RuntimeException("Plan comptable introuvable : {$fichier}");
        $entetes = fgetcsv($flux, escape: '');
        $lignes = [];

        while (($ligne = fgetcsv($flux, escape: '')) !== false) {
            /** @var array{numero: string, libelle: string, parent: string, type: string, lettrable: string} $assoc */
            $assoc = array_combine($entetes, $ligne);
            $lignes[] = $assoc;
        }

        fclose($flux);

        return $lignes;
    }
}
