<?php

namespace App\Actions\Ventes;

use App\Enums\StatutDocumentVente;
use App\Enums\TypeDocumentVente;
use App\Models\DocumentVente;
use App\Models\Organisation;
use App\Models\Taxe;
use App\Models\User;
use App\Support\Montant;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Crée ou remplace un devis ou une facture brouillon et recalcule ses
 * totaux. Le devis est numéroté dès sa création, la facture à son émission.
 * Les contrôles de saisie sont faits en amont par DocumentVenteRequest.
 */
class EnregistrerDocumentVente
{
    public function __construct(private CalculerTotaux $calcul, private NumeroterDocument $numeros) {}

    /**
     * @param  array{type: TypeDocumentVente, tiers_id: int, date: CarbonInterface, date_echeance: CarbonInterface|null, objet: string|null, notes: string|null, devis_id?: int|null}  $entete
     * @param  list<array{designation: string, quantite: string, prix_unitaire: int, taxe_id: int|null, compte_id: int}>  $lignes  prix en centimes
     */
    public function handle(Organisation $organisation, User $auteur, array $entete, array $lignes, ?DocumentVente $document = null): DocumentVente
    {
        if ($document !== null && ! $document->estModifiable()) {
            throw new LogicException('Ce document ne se modifie plus.');
        }

        $taxes = Taxe::query()->where('organisation_id', $organisation->id)
            ->whereIn('id', array_filter(array_column($lignes, 'taxe_id')))->get()->keyBy('id');

        $totaux = $this->calcul->handle(array_map(fn (array $l) => [
            'quantite' => $l['quantite'],
            'prix_unitaire' => $l['prix_unitaire'],
            'taxe' => $l['taxe_id'] !== null ? $taxes->get($l['taxe_id']) : null,
        ], $lignes));

        return DB::transaction(function () use ($organisation, $auteur, $entete, $lignes, $document, $totaux) {
            $donnees = [
                'tiers_id' => $entete['tiers_id'],
                'date' => $entete['date']->toDateString(),
                'date_echeance' => $entete['date_echeance']?->toDateString(),
                'objet' => $entete['objet'],
                'notes' => $entete['notes'],
                'total_ht' => Montant::versDecimal($totaux['ht']),
                'total_tva' => Montant::versDecimal($totaux['total_tva']),
                'total_ttc' => Montant::versDecimal($totaux['ttc']),
            ];

            if ($document === null) {
                $document = new DocumentVente([
                    ...$donnees,
                    'type' => $entete['type'],
                    'statut' => StatutDocumentVente::Brouillon,
                    'devis_id' => $entete['devis_id'] ?? null,
                    'cree_par' => $auteur->id,
                    'numero' => $entete['type'] === TypeDocumentVente::Devis
                        ? $this->numeros->handle($organisation, TypeDocumentVente::Devis, $entete['date'])
                        : null,
                ]);
                $document->organisation_id = $organisation->id;
                $document->save();
            } else {
                $document->update($donnees);
                $document->lignes()->delete();
            }

            $document->lignes()->createMany(array_map(fn (array $l, int $i) => [
                'ordre' => $i + 1,
                'designation' => $l['designation'],
                'quantite' => CalculerTotaux::quantiteDecimale($l['quantite']),
                'prix_unitaire' => Montant::versDecimal($l['prix_unitaire']),
                'taxe_id' => $l['taxe_id'],
                'compte_id' => $l['compte_id'],
                'montant_ht' => Montant::versDecimal($totaux['lignes'][$i]),
            ], $lignes, array_keys($lignes)));

            return $document;
        });
    }
}
