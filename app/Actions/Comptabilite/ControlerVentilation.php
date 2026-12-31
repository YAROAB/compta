<?php

namespace App\Actions\Comptabilite;

use App\Models\Organisation;
use App\Models\SectionAnalytique;
use App\Support\Montant;
use Illuminate\Support\Collection;

/**
 * Contrôle et normalise la ventilation analytique d'une ligne d'écriture.
 *
 * Sur chaque plan utilisé, la ligne est ventilée en entier : une seule
 * section reçoit tout le montant, plusieurs sections se le partagent au
 * centime près. Un plan peut rester sans ventilation.
 */
class ControlerVentilation
{
    /**
     * Classes de comptes ventilables : charges, produits et comptes hors
     * activités ordinaires. À confirmer : ouvrir la ventilation aux
     * immobilisations (classe 2) pour le suivi des investissements.
     */
    public const CLASSES = ['6', '7', '8'];

    public static function ventilable(string $numeroCompte): bool
    {
        return in_array($numeroCompte[0] ?? '', self::CLASSES, true);
    }

    /**
     * Sections actives de l'organisation, par identifiant.
     *
     * @return Collection<int, object{id: int, plan_id: int, plan: string}>
     */
    public function sections(Organisation $organisation): Collection
    {
        return SectionAnalytique::query()
            ->join('plans_analytiques as p', 'p.id', '=', 'sections_analytiques.plan_analytique_id')
            ->where('p.organisation_id', $organisation->id)
            ->where('p.actif', true)
            ->where('sections_analytiques.actif', true)
            ->toBase()
            ->get(['sections_analytiques.id', 'p.id as plan_id', 'p.intitule as plan'])
            ->keyBy('id');
    }

    /**
     * @param  mixed  $saisies  liste de {section_id, montant} ; le montant peut rester vide quand la section est seule sur son plan
     * @param  int  $montantLigne  montant de la ligne, en centimes
     * @param  Collection<int, object>  $sections  résultat de sections()
     * @return array{ventilations: list<array{section_id: int, montant: int}>, erreur: string|null}
     */
    public function handle(mixed $saisies, int $montantLigne, string $numeroCompte, Collection $sections): array
    {
        $saisies = collect(is_array($saisies) ? $saisies : [])
            ->filter(fn ($v) => is_array($v) && ($v['section_id'] ?? '') !== '' && ($v['section_id'] ?? null) !== null)
            ->values();

        if ($saisies->isEmpty()) {
            return ['ventilations' => [], 'erreur' => null];
        }

        if (! self::ventilable($numeroCompte)) {
            return $this->erreur('La ventilation analytique se saisit sur un compte de charge ou de produit (classes 6 à 8).');
        }

        $parPlan = [];

        foreach ($saisies as $v) {
            $section = $sections->get((int) $v['section_id']);

            if ($section === null) {
                return $this->erreur('Section analytique introuvable ou inactive.');
            }

            if (isset($parPlan[$section->plan_id][$section->id])) {
                return $this->erreur('Une section ne figure qu\'une fois dans la ventilation.');
            }

            if (! Montant::estValide($v['montant'] ?? null)) {
                return $this->erreur('Montant de ventilation invalide (deux décimales au plus).');
            }

            $parPlan[$section->plan_id][$section->id] = Montant::enCentimes($v['montant'] ?? null);
        }

        $ventilations = [];

        foreach ($parPlan as $planId => $montants) {
            // Une seule section sans montant : elle reçoit toute la ligne.
            if (count($montants) === 1 && reset($montants) === 0) {
                $montants = [array_key_first($montants) => $montantLigne];
            }

            if (in_array(0, $montants, true)) {
                return $this->erreur('Indiquez le montant de chaque section.');
            }

            $ecart = $montantLigne - array_sum($montants);

            if ($ecart !== 0) {
                $plan = $sections->firstWhere('plan_id', $planId)->plan;
                $reste = number_format(abs($ecart) / 100, 2, ',', ' ');

                return $this->erreur($ecart > 0
                    ? "Plan « {$plan} » : il reste {$reste} à ventiler."
                    : "Plan « {$plan} » : la ventilation dépasse la ligne de {$reste}.");
            }

            foreach ($montants as $sectionId => $montant) {
                $ventilations[] = ['section_id' => (int) $sectionId, 'montant' => $montant];
            }
        }

        return ['ventilations' => $ventilations, 'erreur' => null];
    }

    /**
     * @return array{ventilations: list<array{section_id: int, montant: int}>, erreur: string}
     */
    private function erreur(string $message): array
    {
        return ['ventilations' => [], 'erreur' => $message];
    }
}
