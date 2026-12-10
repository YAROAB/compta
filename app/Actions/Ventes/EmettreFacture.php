<?php

namespace App\Actions\Ventes;

use App\Actions\Comptabilite\EnregistrerEcriture;
use App\Enums\StatutDocumentVente;
use App\Enums\TypeJournal;
use App\Models\DocumentVente;
use App\Models\Organisation;
use App\Models\Taxe;
use App\Models\User;
use App\Support\Montant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Émet une facture : numéro définitif sans trou, puis écriture au brouillard
 * du journal des ventes (client au débit pour le TTC, produits et TVA
 * facturée au crédit). Rappelée sur une facture émise dont l'écriture a été
 * supprimée, elle génère de nouveau l'écriture sans changer le numéro.
 */
class EmettreFacture
{
    public function __construct(
        private NumeroterDocument $numeros,
        private EnregistrerEcriture $ecritures,
    ) {}

    /**
     * @throws ValidationException
     */
    public function handle(Organisation $organisation, User $auteur, DocumentVente $facture): DocumentVente
    {
        if (! $facture->estFacture() || $facture->statut === StatutDocumentVente::Transforme) {
            throw new LogicException('Seule une facture s\'émet.');
        }

        if ($facture->ecriture_id !== null) {
            return $facture;
        }

        return DB::transaction(function () use ($organisation, $auteur, $facture) {
            if ($facture->statut === StatutDocumentVente::Brouillon) {
                $facture->update([
                    'numero' => $this->numeros->handle($organisation, $facture->type, $facture->date),
                    'statut' => StatutDocumentVente::Emis,
                    'emis_le' => now(),
                ]);
            }

            $ecriture = $this->ecritures->handle($organisation, $auteur, [
                'journal_id' => $this->journal($organisation),
                'date' => CarbonImmutable::parse($facture->date),
                'reference' => $facture->numero,
                'libelle' => mb_substr("Facture {$facture->numero} - {$facture->tiers->nom}", 0, 255),
                'nature' => 'facture_vente',
                'cle_nature' => (string) $facture->id,
            ], $this->lignes($facture));

            $facture->update(['ecriture_id' => $ecriture->id]);

            return $facture;
        });
    }

    private function journal(Organisation $organisation): int
    {
        $journal = $organisation->journaux()->where('actif', true)
            ->where('type', TypeJournal::Ventes)->orderBy('code')->value('id');

        if ($journal === null) {
            throw ValidationException::withMessages(['facture' => 'Créez d\'abord un journal de ventes actif.']);
        }

        return $journal;
    }

    /**
     * @return list<array{compte_id: int, tiers_id: int|null, taxe_id: int|null, base_taxe: int|null, libelle: string, debit: int, credit: int}>
     */
    private function lignes(DocumentVente $facture): array
    {
        $facture->load('lignes.taxe', 'tiers');
        $libelle = mb_substr("Facture {$facture->numero}", 0, 255);
        $ttc = Montant::enCentimes($facture->total_ttc);

        if ($ttc === 0) {
            throw ValidationException::withMessages(['facture' => 'Une facture d\'un montant nul ne se comptabilise pas.']);
        }

        $ligne = fn (int $compte, int $credit, array $plus = []) => [
            'compte_id' => $compte,
            'tiers_id' => $plus['tiers_id'] ?? null,
            'taxe_id' => $plus['taxe_id'] ?? null,
            'base_taxe' => $plus['base_taxe'] ?? null,
            'libelle' => $libelle,
            'debit' => $plus['debit'] ?? 0,
            'credit' => $credit,
        ];

        $lignes = [$ligne($facture->tiers->compte_id, 0, ['tiers_id' => $facture->tiers_id, 'debit' => $ttc])];

        // Produits par compte ; une ligne exonérée porte son code pour la
        // déclaration de TVA (chiffre d'affaires exonéré).
        $produits = [];
        $tva = [];

        foreach ($facture->lignes as $l) {
            $exoneree = $l->taxe?->estExoneree() ?? false;
            $cle = $l->compte_id.'-'.($exoneree ? $l->taxe_id : '');
            $produits[$cle] ??= ['compte_id' => $l->compte_id, 'taxe_id' => $exoneree ? $l->taxe_id : null, 'montant' => 0];
            $produits[$cle]['montant'] += Montant::enCentimes($l->montant_ht);

            if ($l->taxe !== null && ! $exoneree) {
                $tva[$l->taxe_id] ??= ['taxe' => $l->taxe, 'base' => 0];
                $tva[$l->taxe_id]['base'] += Montant::enCentimes($l->montant_ht);
            }
        }

        foreach ($produits as $p) {
            if ($p['montant'] > 0) {
                $lignes[] = $ligne($p['compte_id'], $p['montant'], ['taxe_id' => $p['taxe_id'], 'base_taxe' => $p['taxe_id'] ? $p['montant'] : null]);
            }
        }

        foreach ($tva as ['taxe' => $taxe, 'base' => $base]) {
            /** @var Taxe $taxe */
            $montant = CalculerTotaux::tva($base, (string) $taxe->taux);

            if ($montant === 0) {
                continue;
            }

            if ($taxe->compte_collecte_id === null) {
                throw ValidationException::withMessages(['facture' => "Le code {$taxe->code} n'a pas de compte de TVA facturée."]);
            }

            $lignes[] = $ligne($taxe->compte_collecte_id, $montant, ['taxe_id' => $taxe->id, 'base_taxe' => $base]);
        }

        return $lignes;
    }
}
