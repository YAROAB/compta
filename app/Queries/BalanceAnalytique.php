<?php

namespace App\Queries;

use App\Actions\Comptabilite\ControlerVentilation;
use App\Models\PlanAnalytique;
use App\Support\Montant;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

/**
 * Balance et grand livre analytiques : les charges et les produits de la
 * période, répartis par section d'un plan analytique.
 */
class BalanceAnalytique
{
    public function __construct(private Mouvements $mouvements) {}

    /**
     * Sections du plan avec leurs comptes mouvementés, puis ce qui n'a pas
     * été ventilé sur ce plan. Montants en centimes.
     *
     * @return array{sections: list<array<string, mixed>>, non_ventile: array<string, mixed>|null, debit: int, credit: int}
     */
    public function handle(PeriodeConsultation $periode, PlanAnalytique $plan): array
    {
        $ventile = $this->ventilations($periode)
            ->join('comptes as c', 'c.id', '=', 'l.compte_id')
            ->where('s.plan_analytique_id', $plan->id)
            ->groupBy('s.id', 's.code', 's.intitule', 'c.id', 'c.numero', 'c.libelle')
            ->orderBy('s.code')
            ->orderBy('c.numero')
            ->select('s.id as section_id', 's.code', 's.intitule', 'c.id as compte_id', 'c.numero', 'c.libelle')
            ->selectRaw('coalesce(sum(case when l.debit > 0 then v.montant else 0 end), 0) as debit')
            ->selectRaw('coalesce(sum(case when l.credit > 0 then v.montant else 0 end), 0) as credit')
            ->get();

        $sections = $ventile->groupBy('section_id')->map(function (Collection $lignes) {
            $comptes = $lignes->map(fn ($r) => $this->compte($r))->all();

            return [
                'id' => (int) $lignes->first()->section_id,
                'code' => $lignes->first()->code,
                'intitule' => $lignes->first()->intitule,
                'comptes' => $comptes,
                'debit' => array_sum(array_column($comptes, 'debit')),
                'credit' => array_sum(array_column($comptes, 'credit')),
            ];
        })->values()->all();

        // Ce que la comptabilité générale porte en plus sur les comptes de gestion.
        $dejaVentile = $ventile->groupBy('compte_id')->map(fn (Collection $l) => [
            'debit' => $l->sum(fn ($r) => Montant::enCentimes((string) $r->debit)),
            'credit' => $l->sum(fn ($r) => Montant::enCentimes((string) $r->credit)),
        ]);

        $reste = $this->gestion($periode)
            ->join('comptes as c', 'c.id', '=', 'l.compte_id')
            ->groupBy('c.id', 'c.numero', 'c.libelle')
            ->orderBy('c.numero')
            ->select('c.id as compte_id', 'c.numero', 'c.libelle')
            ->selectRaw('coalesce(sum(l.debit), 0) as debit, coalesce(sum(l.credit), 0) as credit')
            ->get()
            ->map(function ($r) use ($dejaVentile) {
                $compte = $this->compte($r);
                $compte['debit'] -= $dejaVentile[$r->compte_id]['debit'] ?? 0;
                $compte['credit'] -= $dejaVentile[$r->compte_id]['credit'] ?? 0;

                return $compte;
            })
            ->filter(fn (array $c) => $c['debit'] !== 0 || $c['credit'] !== 0)
            ->values()
            ->all();

        $nonVentile = $reste === [] ? null : [
            'comptes' => $reste,
            'debit' => array_sum(array_column($reste, 'debit')),
            'credit' => array_sum(array_column($reste, 'credit')),
        ];

        return [
            'sections' => $sections,
            'non_ventile' => $nonVentile,
            'debit' => array_sum(array_column($sections, 'debit')) + ($nonVentile['debit'] ?? 0),
            'credit' => array_sum(array_column($sections, 'credit')) + ($nonVentile['credit'] ?? 0),
        ];
    }

    /**
     * Mouvements d'une section, dans l'ordre du grand livre.
     */
    public function lignesDeLaSection(PeriodeConsultation $periode, int $sectionId): Builder
    {
        return $this->ventilations($periode)
            ->join('comptes as c', 'c.id', '=', 'l.compte_id')
            ->where('s.id', $sectionId)
            ->orderBy('e.date')
            ->orderBy('j.code')
            ->orderBy('e.numero')
            ->orderBy('e.id')
            ->orderBy('l.ordre')
            ->select([
                'l.id', 'l.ecriture_id', 'l.libelle as libelle_ligne', 'e.date', 'e.numero', 'e.libelle',
                'e.reference', 'j.code as journal', 'c.numero as compte', 'v.montant',
            ])
            ->selectRaw('l.debit > 0 as au_debit');
    }

    /**
     * Lignes des comptes de gestion sur la période.
     */
    private function gestion(PeriodeConsultation $periode): Builder
    {
        return $this->mouvements->lignes($periode)
            ->where('e.date', '>=', $periode->du->toDateString())
            ->whereIn('l.compte_id', fn (Builder $q) => $q->select('id')->from('comptes')
                ->where('organisation_id', $periode->exercice->organisation_id)
                ->whereIn('classe', array_map('intval', ControlerVentilation::CLASSES)));
    }

    private function ventilations(PeriodeConsultation $periode): Builder
    {
        return $this->mouvements->lignes($periode)
            ->where('e.date', '>=', $periode->du->toDateString())
            ->join('ventilations_analytiques as v', 'v.ligne_ecriture_id', '=', 'l.id')
            ->join('sections_analytiques as s', 's.id', '=', 'v.section_analytique_id');
    }

    /**
     * @return array{compte_id: int, numero: string, libelle: string, debit: int, credit: int}
     */
    private function compte(object $r): array
    {
        return [
            'compte_id' => (int) $r->compte_id,
            'numero' => $r->numero,
            'libelle' => $r->libelle,
            'debit' => Montant::enCentimes((string) $r->debit),
            'credit' => Montant::enCentimes((string) $r->credit),
        ];
    }
}
