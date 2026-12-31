<?php

namespace App\Actions\Comptabilite;

use App\Enums\StatutPiece;
use App\Models\Ecriture;
use App\Models\Organisation;
use App\Models\User;
use App\Support\Montant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Crée ou remplace une écriture au brouillard. Les contrôles de saisie
 * (équilibre, comptes, tiers) sont faits en amont par EcritureRequest.
 */
class EnregistrerEcriture
{
    public function __construct(private TrouverPeriodeOuverte $periodes) {}

    /**
     * @param  array{journal_id: int, date: Carbon, reference: string|null, libelle: string, contrepassation_de_id?: int|null, nature?: string|null, cle_nature?: string|null}  $entete
     * @param  list<array{compte_id: int, tiers_id: int|null, taxe_id?: int|null, projet_id?: int|null, ligne_budgetaire_id?: int|null, base_taxe?: int|null, libelle: string|null, debit: int, credit: int, ventilations?: list<array{section_id: int, montant: int}>}>  $lignes  montants en centimes
     */
    public function handle(Organisation $organisation, User $auteur, array $entete, array $lignes, ?Ecriture $ecriture = null): Ecriture
    {
        if ($ecriture?->estValidee()) {
            throw new LogicException('Une écriture validée ne se modifie pas.');
        }

        $periode = $this->periodes->handle($organisation, $entete['date']);

        return DB::transaction(function () use ($organisation, $auteur, $entete, $lignes, $ecriture, $periode) {
            $donnees = [
                'journal_id' => $entete['journal_id'],
                'exercice_id' => $periode->exercice_id,
                'periode_id' => $periode->id,
                'date' => $entete['date']->toDateString(),
                'reference' => $entete['reference'],
                'libelle' => $entete['libelle'],
                'montant' => Montant::versDecimal(array_sum(array_column($lignes, 'debit'))),
            ];

            if ($ecriture === null) {
                $ecriture = $organisation->ecritures()->create([
                    ...$donnees,
                    'statut' => StatutPiece::Brouillard,
                    'contrepassation_de_id' => $entete['contrepassation_de_id'] ?? null,
                    'nature' => $entete['nature'] ?? null,
                    'cle_nature' => $entete['cle_nature'] ?? null,
                    'cree_par' => $auteur->id,
                ]);
            } else {
                $ecriture->update($donnees);
                $ecriture->lignes()->delete();
            }

            $creees = $ecriture->lignes()->createMany(array_map(fn (array $l, int $i) => [
                'ordre' => $i + 1,
                'compte_id' => $l['compte_id'],
                'tiers_id' => $l['tiers_id'],
                'taxe_id' => $l['taxe_id'] ?? null,
                'projet_id' => $l['projet_id'] ?? null,
                'ligne_budgetaire_id' => $l['ligne_budgetaire_id'] ?? null,
                'base_taxe' => isset($l['base_taxe']) ? Montant::versDecimal($l['base_taxe']) : null,
                'libelle' => $l['libelle'],
                'debit' => Montant::versDecimal($l['debit']),
                'credit' => Montant::versDecimal($l['credit']),
            ], $lignes, array_keys($lignes)));

            foreach (array_values($lignes) as $i => $l) {
                if (! empty($l['ventilations'])) {
                    $creees[$i]->ventilations()->createMany(array_map(fn (array $v) => [
                        'section_analytique_id' => $v['section_id'],
                        'montant' => Montant::versDecimal($v['montant']),
                    ], $l['ventilations']));
                }
            }

            return $ecriture;
        });
    }
}
