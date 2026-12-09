<?php

namespace App\Etats\Notes;

/**
 * Notes annexes du système normal SYSCOHADA révisé : numérotation du modèle
 * officiel. Chaque rubrique liste ses comptes (préfixes) ; « si » retient
 * seulement les comptes dont le solde est dans ce sens ; « detail » ventile
 * les comptes à 3 chiffres.
 */
final class NotesSyscohada
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function notes(): array
    {
        return [
            ['code' => '1', 'titre' => 'Dettes garanties par des sûretés réelles', 'type' => 'texte',
                'aide' => 'Emprunts, dettes de location-acquisition et autres dettes garanties : montant et nature de la sûreté (hypothèque, nantissement, gage…).'],
            ['code' => '2', 'titre' => 'Informations obligatoires', 'type' => 'texte',
                'aide' => 'Déclaration de conformité au SYSCOHADA révisé, règles et méthodes comptables (évaluation des immobilisations, amortissements, stocks, provisions), dérogations éventuelles.'],
            ['code' => '3A', 'titre' => 'Immobilisations brutes', 'type' => 'mouvements', 'sens' => 'D', 'rubriques' => [
                ['l' => 'Frais de développement et de prospection', 'c' => ['211']],
                ['l' => 'Brevets, licences, logiciels et droits similaires', 'c' => ['212', '213', '214']],
                ['l' => 'Fonds commercial et droit au bail', 'c' => ['215', '216']],
                ['l' => 'Autres immobilisations incorporelles', 'c' => ['217', '218', '219']],
                ['l' => 'Terrains', 'c' => ['22']],
                ['l' => 'Bâtiments', 'c' => ['231', '232', '233', '237', '239']],
                ['l' => 'Aménagements, agencements et installations', 'c' => ['234', '235', '238']],
                ['l' => 'Matériel, mobilier et actifs biologiques', 'c' => ['241', '242', '243', '244', '246', '247', '248', '249']],
                ['l' => 'Matériel de transport', 'c' => ['245']],
                ['l' => 'Avances et acomptes versés sur immobilisations', 'c' => ['25']],
                ['l' => 'Titres de participation', 'c' => ['26']],
                ['l' => 'Autres immobilisations financières', 'c' => ['27']],
            ]],
            ['code' => '3C', 'titre' => 'Amortissements', 'type' => 'mouvements', 'sens' => 'C', 'colonnes' => ['Dotations', 'Reprises'], 'rubriques' => [
                ['l' => 'Immobilisations incorporelles', 'c' => ['281']],
                ['l' => 'Terrains', 'c' => ['282']],
                ['l' => 'Bâtiments, aménagements et installations', 'c' => ['283']],
                ['l' => 'Matériel, mobilier, transport et actifs biologiques', 'c' => ['284']],
            ]],
            ['code' => '3D', 'titre' => 'Plus-values et moins-values de cession', 'type' => 'comparatif', 'sens' => 'C', 'rubriques' => [
                ['l' => 'Produits des cessions d\'immobilisations', 'c' => ['82'], 's' => 'C'],
                ['l' => 'Valeurs comptables des cessions', 'c' => ['81'], 's' => 'D'],
            ]],
            ['code' => '6', 'titre' => 'Stocks et encours', 'type' => 'comparatif', 'sens' => 'D', 'rubriques' => [
                ['l' => 'Marchandises', 'c' => ['31']],
                ['l' => 'Matières premières et fournitures liées', 'c' => ['32']],
                ['l' => 'Autres approvisionnements', 'c' => ['33']],
                ['l' => 'Produits et services en cours', 'c' => ['34', '35']],
                ['l' => 'Produits finis et intermédiaires', 'c' => ['36', '37']],
                ['l' => 'Stocks en cours de route, en consignation ou en dépôt', 'c' => ['38']],
                ['l' => 'Dépréciations des stocks', 'c' => ['39'], 's' => 'C'],
            ]],
            ['code' => '7', 'titre' => 'Clients', 'type' => 'comparatif', 'sens' => 'D', 'rubriques' => [
                ['l' => 'Clients', 'c' => ['411', '413', '417']],
                ['l' => 'Clients, effets à recevoir', 'c' => ['412']],
                ['l' => 'Créances sur cessions d\'immobilisations', 'c' => ['414']],
                ['l' => 'Créances litigieuses ou douteuses', 'c' => ['416']],
                ['l' => 'Clients, produits à recevoir', 'c' => ['418']],
                ['l' => 'Dépréciations des comptes clients', 'c' => ['491'], 's' => 'C'],
            ]],
            ['code' => '8', 'titre' => 'Autres créances', 'type' => 'comparatif', 'sens' => 'D', 'rubriques' => [
                ['l' => 'Fournisseurs, avances et acomptes versés', 'c' => ['409']],
                ['l' => 'Personnel', 'c' => ['42'], 'si' => 'D'],
                ['l' => 'Organismes sociaux', 'c' => ['43'], 'si' => 'D'],
                ['l' => 'État et collectivités publiques', 'c' => ['44'], 'si' => 'D'],
                ['l' => 'Organismes internationaux', 'c' => ['45'], 'si' => 'D'],
                ['l' => 'Apporteurs, associés et groupe', 'c' => ['46'], 'si' => 'D'],
                ['l' => 'Débiteurs divers et charges constatées d\'avance', 'c' => ['47'], 'si' => 'D', 'x' => ['478', '479']],
                ['l' => 'Dépréciations des autres créances', 'c' => ['492', '493', '494', '495', '496', '497'], 's' => 'C'],
            ]],
            ['code' => '9', 'titre' => 'Titres de placement', 'type' => 'comparatif', 'sens' => 'D', 'detail' => [['50']]],
            ['code' => '10', 'titre' => 'Valeurs à encaisser', 'type' => 'comparatif', 'sens' => 'D', 'detail' => [['51']]],
            ['code' => '11', 'titre' => 'Disponibilités', 'type' => 'comparatif', 'sens' => 'D', 'rubriques' => [
                ['l' => 'Banques', 'c' => ['52'], 'si' => 'D'],
                ['l' => 'Établissements financiers et assimilés', 'c' => ['53'], 'si' => 'D'],
                ['l' => 'Instruments de trésorerie', 'c' => ['54']],
                ['l' => 'Instruments de monnaie électronique', 'c' => ['55']],
                ['l' => 'Caisse', 'c' => ['57']],
                ['l' => 'Régies d\'avances et virements de fonds', 'c' => ['58']],
            ]],
            ['code' => '12', 'titre' => 'Écarts de conversion', 'type' => 'comparatif', 'rubriques' => [
                ['l' => 'Écarts de conversion-Actif', 'c' => ['478'], 's' => 'D'],
                ['l' => 'Écarts de conversion-Passif', 'c' => ['479'], 's' => 'C'],
            ]],
            ['code' => '13', 'titre' => 'Capital', 'type' => 'mouvements', 'sens' => 'C', 'rubriques' => [
                ['l' => 'Capital social et personnel', 'c' => ['101', '102', '103', '104']],
                ['l' => 'Apporteurs, capital souscrit non appelé', 'c' => ['109']],
            ]],
            ['code' => '14', 'titre' => 'Primes et réserves', 'type' => 'mouvements', 'sens' => 'C', 'rubriques' => [
                ['l' => 'Primes liées au capital', 'c' => ['105']],
                ['l' => 'Écarts de réévaluation', 'c' => ['106']],
                ['l' => 'Réserves indisponibles', 'c' => ['111', '112']],
                ['l' => 'Réserves libres', 'c' => ['113', '118']],
                ['l' => 'Report à nouveau', 'c' => ['12']],
            ]],
            ['code' => '15A', 'titre' => 'Subventions d\'investissement et provisions réglementées', 'type' => 'mouvements', 'sens' => 'C', 'rubriques' => [
                ['l' => 'Subventions d\'équipement', 'c' => ['141', '142', '143', '144', '145', '146', '147', '148']],
                ['l' => 'Reprises de subventions inscrites au résultat', 'c' => ['149']],
                ['l' => 'Provisions réglementées et fonds assimilés', 'c' => ['15']],
            ]],
            ['code' => '16A', 'titre' => 'Dettes financières et ressources assimilées', 'type' => 'mouvements', 'sens' => 'C', 'colonnes' => ['Nouveaux emprunts', 'Remboursements'], 'rubriques' => [
                ['l' => 'Emprunts obligataires', 'c' => ['161']],
                ['l' => 'Emprunts et dettes auprès des établissements de crédit', 'c' => ['162']],
                ['l' => 'Avances reçues de l\'État et autres emprunts', 'c' => ['163', '164', '165', '166', '167', '168']],
                ['l' => 'Dettes de location-acquisition', 'c' => ['17']],
                ['l' => 'Dettes liées à des participations', 'c' => ['18']],
                ['l' => 'Provisions pour risques et charges', 'c' => ['19']],
            ]],
            ['code' => '17', 'titre' => 'Fournisseurs d\'exploitation', 'type' => 'comparatif', 'sens' => 'C', 'rubriques' => [
                ['l' => 'Fournisseurs, dettes en compte', 'c' => ['401']],
                ['l' => 'Fournisseurs, effets à payer', 'c' => ['402']],
                ['l' => 'Fournisseurs, factures non parvenues', 'c' => ['408']],
            ]],
            ['code' => '18', 'titre' => 'Dettes fiscales et sociales', 'type' => 'comparatif', 'sens' => 'C', 'rubriques' => [
                ['l' => 'Personnel', 'c' => ['42'], 'si' => 'C'],
                ['l' => 'Organismes sociaux', 'c' => ['43'], 'si' => 'C'],
                ['l' => 'État, impôt sur les bénéfices', 'c' => ['441'], 'si' => 'C'],
                ['l' => 'État, TVA', 'c' => ['443', '444', '445'], 'si' => 'C'],
                ['l' => 'État, autres impôts et taxes', 'c' => ['44'], 'si' => 'C', 'x' => ['441', '443', '444', '445']],
            ]],
            ['code' => '19', 'titre' => 'Autres dettes et provisions pour risques à court terme', 'type' => 'comparatif', 'sens' => 'C', 'rubriques' => [
                ['l' => 'Clients, avances reçues', 'c' => ['419']],
                ['l' => 'Organismes internationaux', 'c' => ['45'], 'si' => 'C'],
                ['l' => 'Associés et groupe', 'c' => ['46'], 'si' => 'C'],
                ['l' => 'Créditeurs divers et produits constatés d\'avance', 'c' => ['47'], 'si' => 'C', 'x' => ['478', '479']],
                ['l' => 'Provisions pour risques à court terme', 'c' => ['499', '599']],
            ]],
            ['code' => '20', 'titre' => 'Banques, crédits d\'escompte et de trésorerie', 'type' => 'comparatif', 'sens' => 'C', 'rubriques' => [
                ['l' => 'Banques, découverts', 'c' => ['52', '53'], 'si' => 'C'],
                ['l' => 'Banques, crédits de trésorerie et d\'escompte', 'c' => ['56']],
            ]],
            ['code' => '21', 'titre' => 'Chiffre d\'affaires et autres produits', 'type' => 'comparatif', 'sens' => 'C', 'detail' => [['70', '71', '72', '73', '75', '781']]],
            ['code' => '22', 'titre' => 'Achats', 'type' => 'comparatif', 'sens' => 'D', 'detail' => [['60']]],
            ['code' => '23', 'titre' => 'Transports', 'type' => 'comparatif', 'sens' => 'D', 'detail' => [['61']]],
            ['code' => '24', 'titre' => 'Services extérieurs', 'type' => 'comparatif', 'sens' => 'D', 'detail' => [['62', '63']]],
            ['code' => '25', 'titre' => 'Impôts et taxes', 'type' => 'comparatif', 'sens' => 'D', 'detail' => [['64']]],
            ['code' => '26', 'titre' => 'Autres charges', 'type' => 'comparatif', 'sens' => 'D', 'detail' => [['65']]],
            ['code' => '27A', 'titre' => 'Charges de personnel', 'type' => 'comparatif', 'sens' => 'D', 'detail' => [['66']]],
            ['code' => '27B', 'titre' => 'Effectifs, masse salariale et personnel extérieur', 'type' => 'texte',
                'aide' => 'Effectifs par catégorie (nationaux, autres États OHADA, hors OHADA), masse salariale et personnel extérieur facturé.'],
            ['code' => '28', 'titre' => 'Provisions et dépréciations inscrites au bilan', 'type' => 'mouvements', 'sens' => 'C', 'rubriques' => [
                ['l' => 'Provisions réglementées', 'c' => ['15']],
                ['l' => 'Provisions financières pour risques et charges', 'c' => ['19']],
                ['l' => 'Dépréciations des immobilisations', 'c' => ['29']],
                ['l' => 'Dépréciations des stocks', 'c' => ['39']],
                ['l' => 'Dépréciations des créances et provisions à court terme', 'c' => ['49']],
                ['l' => 'Dépréciations de trésorerie', 'c' => ['59']],
            ]],
            ['code' => '29', 'titre' => 'Charges et revenus financiers', 'type' => 'comparatif', 'detail' => [['67', '697'], ['77', '787', '797']], 'sens_detail' => ['D', 'C']],
            ['code' => '30', 'titre' => 'Autres charges et produits HAO', 'type' => 'comparatif', 'detail' => [['83', '85'], ['84', '86', '88']], 'sens_detail' => ['D', 'C']],
            ['code' => '38', 'titre' => 'Événements postérieurs à la clôture', 'type' => 'texte',
                'aide' => 'Événements survenus entre la clôture et l\'arrêté des comptes qui ont ou pourraient avoir une incidence sur les comptes.'],
            ['code' => '39', 'titre' => 'Changements de méthodes, d\'estimations et corrections d\'erreurs', 'type' => 'texte',
                'aide' => 'Nature, justification et incidence de chaque changement.'],
        ];
    }
}
