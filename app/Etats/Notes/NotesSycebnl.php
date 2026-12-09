<?php

namespace App\Etats\Notes;

/**
 * Notes annexes du SYCEBNL. La numérotation suit l'ordre des états
 * financiers ; elle est une proposition, à confirmer sur le modèle officiel.
 */
final class NotesSycebnl
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function notes(): array
    {
        return [
            ['code' => '1', 'titre' => 'Présentation de l\'entité', 'type' => 'texte',
                'aide' => 'Forme juridique, objet, date de création et d\'agrément, siège, organes dirigeants, principaux bailleurs et programmes.'],
            ['code' => '2', 'titre' => 'Règles et méthodes comptables', 'type' => 'texte',
                'aide' => 'Conformité au SYCEBNL, évaluation des immobilisations et des dons en nature, amortissements, fonds affectés et reportés, contributions volontaires.'],
            ['code' => '3', 'titre' => 'Immobilisations brutes', 'type' => 'mouvements', 'sens' => 'D', 'rubriques' => [
                ['l' => 'Immobilisations non reçues (dons, legs, usufruit)', 'c' => ['20']],
                ['l' => 'Immobilisations incorporelles', 'c' => ['21']],
                ['l' => 'Terrains', 'c' => ['22']],
                ['l' => 'Bâtiments, installations et agencements', 'c' => ['23']],
                ['l' => 'Matériel, mobilier, transport et actifs biologiques', 'c' => ['24']],
                ['l' => 'Avances et acomptes versés sur immobilisations', 'c' => ['25']],
                ['l' => 'Immobilisations financières', 'c' => ['26', '27']],
            ]],
            ['code' => '4', 'titre' => 'Amortissements et dépréciations des immobilisations', 'type' => 'mouvements', 'sens' => 'C', 'colonnes' => ['Dotations', 'Reprises'], 'rubriques' => [
                ['l' => 'Amortissements', 'c' => ['28']],
                ['l' => 'Dépréciations', 'c' => ['29']],
            ]],
            ['code' => '5', 'titre' => 'Stocks et dons en nature en stock', 'type' => 'comparatif', 'sens' => 'D', 'rubriques' => [
                ['l' => 'Marchandises et approvisionnements', 'c' => ['31', '32', '33']],
                ['l' => 'Dons en nature en stock', 'c' => ['34', '38']],
                ['l' => 'Produits finis', 'c' => ['36']],
                ['l' => 'Dépréciations des stocks', 'c' => ['39'], 's' => 'C'],
            ]],
            ['code' => '6', 'titre' => 'Créances', 'type' => 'comparatif', 'sens' => 'D', 'rubriques' => [
                ['l' => 'Fournisseurs, avances versées', 'c' => ['409']],
                ['l' => 'Adhérents et clients-usagers', 'c' => ['41'], 'x' => ['419']],
                ['l' => 'Personnel et organismes sociaux', 'c' => ['42', '43'], 'si' => 'D'],
                ['l' => 'État et collectivités publiques', 'c' => ['44'], 'si' => 'D'],
                ['l' => 'Fondateurs et apporteurs', 'c' => ['45'], 'si' => 'D'],
                ['l' => 'Bailleurs, subventions et fonds à recevoir', 'c' => ['46'], 'si' => 'D'],
                ['l' => 'Débiteurs divers', 'c' => ['47'], 'si' => 'D', 'x' => ['478', '479']],
                ['l' => 'Dépréciations des créances', 'c' => ['49'], 'x' => ['499'], 's' => 'C'],
            ]],
            ['code' => '7', 'titre' => 'Trésorerie', 'type' => 'comparatif', 'sens' => 'D', 'rubriques' => [
                ['l' => 'Titres de placement et valeurs à encaisser', 'c' => ['50', '51']],
                ['l' => 'Banques et établissements financiers', 'c' => ['52', '53'], 'si' => 'D'],
                ['l' => 'Monnaie électronique', 'c' => ['55']],
                ['l' => 'Caisse', 'c' => ['57']],
                ['l' => 'Régies d\'avances et virements de fonds', 'c' => ['58']],
            ]],
            ['code' => '8', 'titre' => 'Fonds propres et ressources assimilées', 'type' => 'mouvements', 'sens' => 'C', 'rubriques' => [
                ['l' => 'Dotations et droits d\'entrée', 'c' => ['101', '102', '103', '104']],
                ['l' => 'Écarts de réévaluation', 'c' => ['106']],
                ['l' => 'Réserves', 'c' => ['11']],
                ['l' => 'Report à nouveau', 'c' => ['12']],
                ['l' => 'Subventions d\'investissement', 'c' => ['14']],
                ['l' => 'Provisions réglementées', 'c' => ['15']],
            ]],
            ['code' => '9', 'titre' => 'Fonds affectés et fonds reportés', 'type' => 'mouvements', 'sens' => 'C', 'colonnes' => ['Fonds reçus ou reportés', 'Fonds utilisés'], 'rubriques' => [
                ['l' => 'Fonds affectés et fonds provenant de dons ou legs d\'immobilisations', 'c' => ['16']],
                ['l' => 'Fonds reportés', 'c' => ['17']],
            ]],
            ['code' => '10', 'titre' => 'Dettes financières et provisions', 'type' => 'mouvements', 'sens' => 'C', 'colonnes' => ['Nouveaux emprunts', 'Remboursements'], 'rubriques' => [
                ['l' => 'Emprunts et dettes financières diverses', 'c' => ['18'], 'x' => ['187']],
                ['l' => 'Dettes de location-acquisition', 'c' => ['187']],
                ['l' => 'Provisions pour risques et charges', 'c' => ['19']],
            ]],
            ['code' => '11', 'titre' => 'Dettes circulantes', 'type' => 'comparatif', 'sens' => 'C', 'rubriques' => [
                ['l' => 'Fournisseurs', 'c' => ['40'], 'x' => ['409']],
                ['l' => 'Adhérents et usagers, avances reçues', 'c' => ['419']],
                ['l' => 'Personnel et organismes sociaux', 'c' => ['42', '43'], 'si' => 'C'],
                ['l' => 'État', 'c' => ['44'], 'si' => 'C'],
                ['l' => 'Fondateurs et apporteurs', 'c' => ['45'], 'si' => 'C'],
                ['l' => 'Bailleurs et fonds d\'administration', 'c' => ['46'], 'si' => 'C'],
                ['l' => 'Créditeurs divers', 'c' => ['47'], 'si' => 'C', 'x' => ['478', '479']],
                ['l' => 'Banques, découverts et crédits de trésorerie', 'c' => ['52', '53', '56'], 'si' => 'C'],
            ]],
            ['code' => '12', 'titre' => 'Revenus et subventions d\'exploitation', 'type' => 'comparatif', 'sens' => 'C', 'detail' => [['70', '71', '75']]],
            ['code' => '13', 'titre' => 'Charges d\'activité', 'type' => 'comparatif', 'sens' => 'D', 'detail' => [['60', '61', '62', '63', '64', '65']]],
            ['code' => '14', 'titre' => 'Charges de personnel et effectifs', 'type' => 'comparatif', 'sens' => 'D', 'detail' => [['66']]],
            ['code' => '15', 'titre' => 'Dotations et reprises (amortissements, provisions, fonds affectés)', 'type' => 'comparatif', 'detail' => [['68', '69'], ['79']], 'sens_detail' => ['D', 'C']],
            ['code' => '16', 'titre' => 'Résultat financier et HAO', 'type' => 'comparatif', 'detail' => [['67', '81', '83', '85'], ['77', '82', '84', '86', '88']], 'sens_detail' => ['D', 'C']],
            ['code' => '17', 'titre' => 'Contributions volontaires en nature', 'type' => 'comparatif', 'detail' => [['90'], ['91']], 'sens_detail' => ['D', 'C'], 'titres_detail' => ['Emplois', 'Ressources'],
                'aide' => 'Bénévolat, mises à disposition gratuites et dons en nature, hors bilan (classe 9).'],
            ['code' => '18', 'titre' => 'Événements postérieurs à la clôture', 'type' => 'texte',
                'aide' => 'Événements survenus après la clôture ayant une incidence sur les comptes ou sur la poursuite des programmes.'],
        ];
    }
}
