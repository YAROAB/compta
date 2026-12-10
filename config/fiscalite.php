<?php

/*
 * Paramètres des déclarations fiscales mensuelles (Niger), lus par
 * App\Queries\DeclarationsMensuelles.
 *
 * Tous ces taux, comptes et délais sont À CONFIRMER par un expert-comptable
 * et la loi de finances en vigueur : voir le dossier de validation
 * (declarations-fiscales.md). Ils ne produisent aucune écriture.
 */

return [

    // Jour du mois suivant avant lequel les déclarations sont déposées et
    // payées. À confirmer (calendrier fiscal DGI).
    'jour_echeance' => 15,

    // Arrondi des montants à déclarer, en francs CFA (la plateforme
    // attend des montants sans centimes). À confirmer.
    'arrondi' => 1,

    // Impôt sur les bénéfices (ISB) : acompte mensuel calculé sur le
    // chiffre d'affaires hors taxe du mois. Taux en pourcentage.
    // Taux, assiette et régimes concernés à confirmer.
    'isb' => [
        'taux_acompte' => '1.00',
        'prefixes_chiffre_affaires' => ['70'],
        'regimes' => ['reel_normal', 'reel_simplifie'],
    ],

    // Retenues à la source à reverser : retenues comptabilisées au crédit
    // de ces comptes pendant le mois. À confirmer (comptes utilisés pour
    // l'ITS, les retenues sur loyers, prestations, non-résidents…).
    'retenues' => [
        'prefixes' => ['447'],
    ],

];
