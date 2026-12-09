<?php

namespace App\Http\Controllers\Comptabilite;

use App\Actions\Comptabilite\GenererLiquidationTva;
use App\Enums\ActionAudit;
use App\Http\Controllers\Concerns\TraceLesActions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Comptabilite\TaxeRequest;
use App\Models\Compte;
use App\Models\Ecriture;
use App\Models\Organisation;
use App\Models\Periode;
use App\Models\Taxe;
use App\Queries\DeclarationTva;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class TvaController extends Controller
{
    use TraceLesActions;

    public function index(Request $request, DeclarationTva $declaration): Response
    {
        $organisation = $this->organisation($request);

        $periodes = Periode::query()
            ->whereHas('exercice', fn ($q) => $q->where('organisation_id', $organisation->id))
            ->orderByDesc('date_debut')
            ->get();

        // Par défaut, le mois précédent : celui qu'on déclare.
        $periode = $periodes->firstWhere('id', (int) $request->query('periode'))
            ?? $periodes->first(fn (Periode $p) => today()->subMonthNoOverflow()->between($p->date_debut, $p->date_fin))
            ?? $periodes->first();

        $resultat = $periode && $organisation->assujetti_tva ? $declaration->handle($organisation, $periode) : null;

        $liquidation = $periode ? $organisation->ecritures()
            ->where('nature', Ecriture::NATURE_LIQUIDATION_TVA)
            ->where('cle_nature', $periode->date_debut->format('Y-m'))
            ->first(['id', 'statut', 'numero', 'journal_id']) : null;

        return Inertia::render('tva/Index', [
            'assujetti' => $organisation->assujetti_tva,
            'periodes' => $periodes->map(fn (Periode $p) => [
                'value' => (string) $p->id,
                'label' => ucfirst($p->date_debut->locale('fr')->translatedFormat('F Y')),
            ]),
            'periode' => $periode ? [
                'id' => $periode->id,
                'date_debut' => $periode->date_debut->toDateString(),
                'date_fin' => $periode->date_fin->toDateString(),
            ] : null,
            'declaration' => $resultat ? $this->enUnites($resultat) : null,
            'liquidation' => $liquidation ? [
                'id' => $liquidation->id,
                'numero' => $liquidation->numeroComplet(),
                'statut' => $liquidation->statut->value,
            ] : null,
            'taxes' => $organisation->taxes()->with(['compteCollecte:id,numero', 'compteDeductible:id,numero'])->orderBy('code')->get()
                ->map(fn (Taxe $t) => [
                    'id' => $t->id,
                    'code' => $t->code,
                    'libelle' => $t->libelle,
                    'taux' => $t->taux,
                    'categorie' => $t->categorie,
                    'date_debut' => $t->date_debut?->toDateString(),
                    'date_fin' => $t->date_fin?->toDateString(),
                    'reference_legale' => $t->reference_legale,
                    'compte_collecte_id' => $t->compte_collecte_id,
                    'compte_deductible_id' => $t->compte_deductible_id,
                    'comptes' => trim(($t->compteCollecte?->numero ?? '').' / '.($t->compteDeductible?->numero ?? ''), ' /'),
                    'actif' => $t->actif,
                ]),
            'comptesCollecte' => $this->comptes($organisation, '443'),
            'comptesDeductible' => $this->comptes($organisation, '445'),
            'peutSaisir' => $request->user()->can('saisir', $organisation),
            'peutParametrer' => $request->user()->can('parametrer', $organisation),
        ]);
    }

    public function liquider(Request $request, Periode $periode, GenererLiquidationTva $generer): RedirectResponse
    {
        $organisation = $this->organisation($request);
        abort_unless($periode->exercice->organisation_id === $organisation->id, 404);
        Gate::authorize('saisir', $organisation);

        $ecriture = $generer->handle($organisation, $periode, $request->user());
        $this->tracer($request, ActionAudit::TvaLiquidee, "Liquidation de la TVA de {$periode->date_debut->format('m/Y')} saisie au brouillard", $ecriture, ['montant' => (string) $ecriture->montant]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Écriture de liquidation créée au brouillard : vérifiez-la puis validez-la.']);

        return to_route('ecritures.show', $ecriture);
    }

    public function storeTaxe(TaxeRequest $request): RedirectResponse
    {
        $organisation = $this->organisation($request);
        Gate::authorize('parametrer', $organisation);

        $taxe = $organisation->taxes()->create($request->validated());
        $this->tracer($request, ActionAudit::Parametrage, "Code taxe {$taxe->code} créé : {$taxe->libelle}", $taxe);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Code {$taxe->code} créé."]);

        return back();
    }

    public function updateTaxe(TaxeRequest $request, Taxe $taxe): RedirectResponse
    {
        $organisation = $this->organisation($request);
        abort_unless($taxe->organisation_id === $organisation->id, 404);
        Gate::authorize('parametrer', $organisation);

        $donnees = $request->validated();

        // Un taux déjà utilisé ne change pas : créez un nouveau code.
        if ($organisation->ecritures()->whereHas('lignes', fn ($q) => $q->where('taxe_id', $taxe->id))->exists()) {
            unset($donnees['taux'], $donnees['code']);
        }

        $taxe->update($donnees);
        if ($taxe->wasChanged()) {
            $this->tracer($request, ActionAudit::Parametrage, "Code taxe {$taxe->code} modifié", $taxe, $this->modifications($taxe));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Code {$taxe->code} mis à jour."]);

        return back();
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private function enUnites(array $d): array
    {
        $unites = fn (int $c) => $c / 100;

        return [
            'collectee' => array_map(fn ($c) => [...$c, 'montant' => $unites($c['montant'])], $d['collectee']),
            'deductible' => array_map(fn ($c) => [...$c, 'montant' => $unites($c['montant'])], $d['deductible']),
            'par_taux' => array_map(fn ($t) => [...$t, 'base' => $unites($t['base']), 'montant' => $unites($t['montant'])], $d['par_taux']),
            'exonerees' => array_map(fn ($t) => [...$t, 'ventes' => $unites($t['ventes']), 'achats' => $unites($t['achats'])], $d['exonerees']),
            'total_collectee' => $unites($d['total_collectee']),
            'total_deductible' => $unites($d['total_deductible']),
            'credit_anterieur' => $unites($d['credit_anterieur']),
            'a_payer' => $unites($d['a_payer']),
            'credit_a_reporter' => $unites($d['credit_a_reporter']),
            'non_ventile' => $unites($d['non_ventile']),
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function comptes(Organisation $organisation, string $prefixe): array
    {
        return $organisation->comptes()->imputables()->where('numero', 'like', $prefixe.'%')->orderBy('numero')
            ->get(['id', 'numero', 'libelle'])
            ->map(fn (Compte $c) => ['value' => (string) $c->id, 'label' => "{$c->numero} {$c->libelle}"])
            ->all();
    }

    private function organisation(Request $request): Organisation
    {
        return $request->user()->currentOrganisation;
    }
}
