<?php

namespace App\Queries;

use App\Models\Compte;
use App\Models\Journal;
use App\Models\LigneBudgetaire;
use App\Models\Organisation;
use App\Models\PlanAnalytique;
use App\Models\Projet;
use App\Models\SectionAnalytique;
use App\Models\Taxe;
use App\Models\Tiers;

/**
 * Listes proposées par le formulaire de saisie d'une écriture (ou d'un
 * modèle) : journaux, comptes imputables, TVA, projets et tiers actifs.
 */
class OptionsSaisie
{
    /**
     * @return array<string, mixed>
     */
    public function handle(Organisation $organisation): array
    {
        return [
            'journaux' => $organisation->journaux()->where('actif', true)->orderBy('code')
                ->get(['id', 'code', 'libelle', 'type', 'compte_id'])
                ->map(fn (Journal $j) => [
                    'id' => $j->id,
                    'code' => $j->code,
                    'libelle' => $j->libelle,
                    'type' => $j->type->value,
                    'compte_id' => $j->compte_id,
                ]),
            'comptes' => $organisation->comptes()->imputables()->orderBy('numero')
                ->get(['id', 'numero', 'libelle'])
                ->map(fn (Compte $c) => [$c->id, $c->numero, $c->libelle]),
            'taxes' => $organisation->assujetti_tva ? $organisation->taxes()->where('actif', true)->orderBy('code')
                ->get(['id', 'code', 'libelle', 'taux', 'categorie', 'date_debut', 'date_fin', 'compte_collecte_id', 'compte_deductible_id'])
                ->map(fn (Taxe $t) => [
                    'id' => $t->id,
                    'code' => $t->code,
                    'libelle' => $t->libelle,
                    'taux' => (float) $t->taux,
                    'exoneree' => $t->estExoneree(),
                    'date_debut' => $t->date_debut?->toDateString(),
                    'date_fin' => $t->date_fin?->toDateString(),
                    'compte_collecte_id' => $t->compte_collecte_id,
                    'compte_deductible_id' => $t->compte_deductible_id,
                ]) : [],
            'projets' => $organisation->projets()->where('actif', true)->with('lignesBudgetaires:id,projet_id,code,libelle')
                ->get(['id', 'code', 'intitule'])
                ->map(fn (Projet $p) => [
                    'id' => $p->id,
                    'code' => $p->code,
                    'intitule' => $p->intitule,
                    'lignes' => $p->lignesBudgetaires->map(fn (LigneBudgetaire $l) => ['id' => $l->id, 'code' => $l->code, 'libelle' => $l->libelle]),
                ]),
            'plansAnalytiques' => $this->plansAnalytiques($organisation),
            'tiers' => $organisation->tiers()->where('actif', true)->orderBy('nom')
                ->get(['id', 'code', 'nom', 'compte_id'])
                ->map(fn (Tiers $t) => ['id' => $t->id, 'code' => $t->code, 'nom' => $t->nom, 'compte_id' => $t->compte_id]),
        ];
    }

    /**
     * Plans analytiques actifs et leurs sections actives. Un plan sans
     * section n'est pas proposé à la saisie.
     *
     * @return list<array{id: int, code: string, intitule: string, sections: list<array{id: int, code: string, intitule: string}>}>
     */
    public function plansAnalytiques(Organisation $organisation): array
    {
        return $organisation->plansAnalytiques()->where('actif', true)
            ->with(['sections' => fn ($q) => $q->where('actif', true)])
            ->get()
            ->filter(fn (PlanAnalytique $p) => $p->sections->isNotEmpty())
            ->map(fn (PlanAnalytique $p) => [
                'id' => $p->id,
                'code' => $p->code,
                'intitule' => $p->intitule,
                'sections' => $p->sections->map(fn (SectionAnalytique $s) => [
                    'id' => $s->id,
                    'code' => $s->code,
                    'intitule' => $s->intitule,
                ])->all(),
            ])
            ->values()
            ->all();
    }
}
