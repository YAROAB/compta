<?php

namespace App\Actions\Comptabilite;

use App\Enums\TypeJournal;
use App\Models\Compte;
use App\Models\LigneEcriture;
use App\Models\Organisation;
use App\Models\Taxe;
use App\Models\Tiers;
use App\Support\Montant;
use Carbon\CarbonImmutable;

/**
 * Transforme l'analyse d'une pièce en écriture à vérifier : journal d'achats
 * ou de ventes, ligne du tiers, ligne hors taxe et ligne de TVA. Le compte de
 * charge ou de produit reprend celui de la dernière écriture du même tiers.
 */
class ProposerEcriture
{
    /**
     * @param  array<string, mixed>  $analyse
     * @return array{valeurs: array<string, mixed>, remarques: list<string>}
     */
    public function handle(Organisation $organisation, array $analyse): array
    {
        $vente = ($analyse['type'] ?? 'achat') === 'vente';
        $remarques = $analyse['indices'] ?? [];
        $date = $analyse['date'] ?? null;

        if ($date === null) {
            $remarques[] = 'Date non trouvée : la date du jour est proposée.';
            $date = today()->toDateString();
        }

        $journal = $organisation->journaux()->where('actif', true)
            ->where('type', $vente ? TypeJournal::Ventes : TypeJournal::Achats)
            ->orderBy('code')->first();
        $tiers = isset($analyse['tiers_id']) ? $organisation->tiers()->find($analyse['tiers_id']) : null;
        $libelle = trim(($tiers?->nom ?? ($vente ? 'Vente' : 'Achat')).(isset($analyse['numero']) ? ' - facture '.$analyse['numero'] : ''));

        $valeurs = [
            'journal_id' => $journal?->id,
            'date' => $date,
            'reference' => (string) ($analyse['numero'] ?? ''),
            'libelle' => $libelle,
            'lignes' => [],
        ];

        $ttc = $analyse['ttc'] ?? null;

        if (! $ttc) {
            return ['valeurs' => $valeurs, 'remarques' => $remarques];
        }

        $taxe = $this->taxe($organisation, $analyse, CarbonImmutable::parse($date), $vente);
        $tva = $taxe ? (int) ($analyse['tva'] ?? 0) : 0;
        $ht = $ttc - $tva;

        if (($analyse['tva'] ?? 0) > 0 && $taxe === null) {
            $remarques[] = $organisation->assujetti_tva
                ? 'TVA lue mais aucun code de TVA en vigueur ne correspond : elle est incluse dans la charge.'
                : 'Organisation non assujettie : la TVA est incluse dans le montant.';
        }

        $compteTiers = $tiers?->compte_id ?? $this->compte($organisation, $vente ? '411' : '401');
        $contrepartie = $this->derniereContrepartie($organisation, $tiers, $vente);

        if ($contrepartie === null) {
            $remarques[] = $vente ? 'Choisissez le compte de produit.' : 'Choisissez le compte de charge ou d\'immobilisation.';
        }

        $ligne = fn (?int $compte, int $montant, bool $debit, array $plus = []) => [
            'cle' => $plus['cle'] ?? null,
            'source' => $plus['source'] ?? null,
            'compte_id' => $compte,
            'tiers_id' => $plus['tiers_id'] ?? null,
            'taxe_id' => $plus['taxe_id'] ?? null,
            'base_taxe' => $plus['base_taxe'] ?? '',
            'projet_id' => null,
            'ligne_budgetaire_id' => null,
            'libelle' => $valeurs['libelle'],
            'debit' => $debit ? Montant::versDecimal($montant) : '',
            'credit' => $debit ? '' : Montant::versDecimal($montant),
        ];

        $lignes = [
            $ligne($compteTiers, $ttc, $vente, ['tiers_id' => $tiers?->id]),
            $ligne($contrepartie, $ht, ! $vente, ['cle' => 'ht']),
        ];

        if ($taxe && $tva > 0) {
            $lignes[] = $ligne($vente ? $taxe->compte_collecte_id : $taxe->compte_deductible_id, $tva, ! $vente, [
                'source' => 'ht', 'taxe_id' => $taxe->id, 'base_taxe' => Montant::versDecimal($ht),
            ]);
        }

        $valeurs['lignes'] = $lignes;

        return ['valeurs' => $valeurs, 'remarques' => $remarques];
    }

    /**
     * Code de TVA en vigueur à la date, au taux lu si possible.
     *
     * @param  array<string, mixed>  $analyse
     */
    private function taxe(Organisation $organisation, array $analyse, CarbonImmutable $date, bool $vente): ?Taxe
    {
        if (! $organisation->assujetti_tva || ! ($analyse['tva'] ?? 0)) {
            return null;
        }

        $taxes = $organisation->taxes()->where('actif', true)->get()
            ->filter(fn (Taxe $t) => ! $t->estExoneree() && $t->applicableLe($date)
                && ($vente ? $t->compte_collecte_id : $t->compte_deductible_id));
        $taux = $analyse['taux'] ?? null;

        return $taux !== null
            ? ($taxes->first(fn (Taxe $t) => abs((float) $t->taux - (float) $taux) < 0.5) ?? $taxes->first())
            : $taxes->first();
    }

    private function compte(Organisation $organisation, string $prefixe): ?int
    {
        return $organisation->comptes()->imputables()->where('numero', 'like', $prefixe.'%')->orderBy('numero')->value('id');
    }

    /**
     * Compte de charge (6, 2) ou de produit (7) de la dernière écriture du tiers.
     */
    private function derniereContrepartie(Organisation $organisation, ?Tiers $tiers, bool $vente): ?int
    {
        if ($tiers === null) {
            return null;
        }

        $ecriture = LigneEcriture::query()
            ->where('tiers_id', $tiers->id)
            ->whereHas('ecriture', fn ($q) => $q->where('organisation_id', $organisation->id))
            ->latest('id')
            ->value('ecriture_id');

        if ($ecriture === null) {
            return null;
        }

        return LigneEcriture::query()
            ->where('ecriture_id', $ecriture)
            ->whereHas('compte', fn ($q) => $vente
                ? $q->where('numero', 'like', '7%')
                : $q->where(fn ($q) => $q->where('numero', 'like', '6%')->orWhere('numero', 'like', '2%')))
            ->orderBy('ordre')
            ->value('compte_id');
    }
}
