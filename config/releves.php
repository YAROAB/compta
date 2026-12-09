<?php

/*
 * Formats de relevés lus par App\Services\Releves\LecteurReleve.
 *
 * Chaque format donne, par champ (date, libelle, reference, debit, credit,
 * montant), des en-têtes possibles (synonymes, comparés sans accents ni
 * casse) ou des colonnes imposées (index à partir de 0 ou en-tête exact).
 * « débit » est une sortie de fonds, « crédit » une entrée.
 */

/*
 * Base commune aux relevés mobile money (Airtel Money, Moov Money, Zamani
 * Cash, Nita). À CONFIRMER : aucun opérateur ne publie de spécification de
 * ses exports ; ces en-têtes viennent d'exemples courants et se corrigent ici
 * sans toucher au code. Les montants sont souvent positifs, le signe venant
 * du type d'opération (colonne « sens »), et les frais sont dans une colonne
 * à part.
 */
$mobileMoney = [
    'synonymes' => [
        'date' => ['date', 'date transaction', 'date de transaction', 'date operation', 'transaction date', 'date heure', 'date et heure', 'horodatage'],
        'libelle' => ['description', 'libelle', 'details', 'detail', 'motif', 'commentaire'],
        'reference' => ['id transaction', 'transaction id', 'reference', 'ref', 'n transaction', 'numero transaction', 'txn id', 'id'],
        'sens' => ['type', 'type transaction', 'type de transaction', 'type operation', 'type d operation', 'operation', 'nature', 'service'],
        'debit' => ['debit', 'sortie', 'montant debit', 'retrait'],
        'credit' => ['credit', 'entree', 'montant credit', 'depot'],
        'montant' => ['montant', 'amount', 'montant transaction', 'valeur'],
        'frais' => ['frais', 'fee', 'fees', 'commission', 'charges', 'frais de service'],
        'statut' => ['statut', 'status', 'etat'],
        'contrepartie' => ['destinataire', 'expediteur', 'beneficiaire', 'correspondant', 'numero', 'msisdn', 'telephone', 'contrepartie', 'partenaire', 'sender receiver', 'from to'],
    ],
    'exclusions' => [
        'montant' => ['solde', 'frais', 'balance'],
        'debit' => ['solde'],
        'credit' => ['solde'],
        'date' => ['valeur'],
        'reference' => ['externe'],
    ],
    'mots_sortie' => ['envoi', 'envoye', 'transfert envoye', 'retrait', 'paiement', 'payment', 'achat', 'facture', 'cash out', 'cashout', 'debit', 'sent', 'withdrawal', 'merchant payment', 'bill payment', 'airtime', 'credit telephonique', 'recharge', 'sortant'],
    'mots_entree' => ['paiement recu', 'transfert recu', 'argent recu', 'reception', 'recu', 'transfert recu', 'depot', 'cash in', 'cashin', 'credit', 'received', 'deposit', 'remboursement', 'entrant'],
    'statuts_ignores' => ['echec', 'echoue', 'echouee', 'failed', 'annule', 'annulee', 'cancelled', 'canceled', 'rejete', 'rejetee', 'en attente', 'pending', 'expire'],
    'lignes_ignorees' => ['solde', 'total'],
];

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

        // Opérateurs mobile money au Niger : en-têtes à confirmer sur de vrais
        // relevés. Ajoutez une entrée par opérateur (clé = source enregistrée).
        'airtel_money' => [...$mobileMoney, 'nom' => 'Airtel Money', 'mobile_money' => true],
        'moov_money' => [...$mobileMoney, 'nom' => 'Moov Money (Flooz)', 'mobile_money' => true],
        'zamani_cash' => [...$mobileMoney, 'nom' => 'Zamani Cash', 'mobile_money' => true],
        'nita' => [...$mobileMoney, 'nom' => 'Nita', 'mobile_money' => true],
        'mobile_money' => [...$mobileMoney, 'nom' => 'Autre opérateur', 'mobile_money' => true],

    ],

    // Comptes proposés pour les relevés mobile money (à confirmer) :
    // 552 « Monnaie électronique, téléphone portable » pour le compte, 6317
    // « Frais sur instruments de monnaie électronique » pour les frais.
    'mobile_money' => [
        'compte' => '552',
        'compte_frais' => '6317',
    ],

];
