<?php

/*
 * Seuils du tableau de bord multi-dossiers (App\Queries\TableauDeBordDossiers).
 *
 * Les échéances fiscales sont « à confirmer » par un expert-comptable : voir
 * le dossier de validation.
 */

return [

    // Sans nouvelle saisie depuis ce nombre de jours, le dossier est en retard.
    'saisie_jours' => 45,

    // Une écriture restée au brouillard plus longtemps est signalée.
    'brouillard_jours' => 30,

    // Dernier relevé importé plus ancien : rapprochement en retard.
    'releve_jours' => 45,

    // À confirmer : déclaration et paiement de la TVA du mois au plus tard
    // le N du mois suivant (CGI du Niger, régimes du réel).
    'tva_jour_limite' => 10,

    // À confirmer : délai d'établissement des états financiers après la
    // clôture de l'exercice (AUDCIF, art. 23 : quatre mois ; DSF au Niger :
    // 30 avril pour un exercice civil).
    'etats_financiers_mois' => 4,

];
