<?php

/*
 * Formats de relevés lus par App\Services\Releves\LecteurReleve.
 *
 * Chaque format donne, par champ (date, libelle, reference, debit, credit,
 * montant), des en-têtes possibles (synonymes, comparés sans accents ni
 * casse) ou des colonnes imposées (index à partir de 0 ou en-tête exact).
 * « débit » est une sortie de fonds, « crédit » une entrée.
 */

return [

    // Écart de dates toléré entre le relevé et la comptabilité pour proposer
    // un rapprochement (délai d'encaissement des chèques, virements). À ajuster.
    'tolerance_jours' => 10,

    'formats' => [

        'banque' => [
            'synonymes' => [
                'date' => ['date operation', 'date op', 'date', 'date comptable', 'date de l operation', 'date transaction', 'transaction date'],
                'libelle' => ['libelle', 'libelle operation', 'libelles', 'description', 'designation', 'operation', 'operations', 'detail', 'details', 'motif', 'nature', 'intitule'],
                'reference' => ['reference', 'ref', 'n piece', 'numero', 'n operation', 'n cheque', 'cheque', 'id transaction', 'transaction id'],
                'debit' => ['debit', 'debits', 'retrait', 'retraits', 'sortie', 'sorties', 'montant debit', 'paiement'],
                'credit' => ['credit', 'credits', 'depot', 'depots', 'versement', 'versements', 'entree', 'entrees', 'montant credit', 'encaissement'],
                'montant' => ['montant', 'amount', 'montant net', 'mouvement'],
            ],
            'exclusions' => [
                'date' => ['valeur'],
                'montant' => ['solde'],
                'debit' => ['solde'],
                'credit' => ['solde'],
            ],
            'lignes_ignorees' => ['solde', 'total', 'report', 'ancien solde', 'nouveau solde'],
        ],

    ],

];
