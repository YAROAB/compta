<?php

/*
 * Prévision de trésorerie (App\Queries\PrevisionTresorerie).
 */

return [

    // Délai de règlement supposé d'une facture non lettrée, à compter de la
    // date de l'écriture. Paramètre de gestion, à ajuster à l'organisation.
    'delai_clients_jours' => 30,
    'delai_fournisseurs_jours' => 30,

    'horizons' => [3, 6, 12],

];
