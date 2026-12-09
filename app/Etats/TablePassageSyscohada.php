<?php

namespace App\Etats;

/**
 * Table de passage des comptes vers les postes des états financiers du
 * SYSCOHADA révisé (système normal). Un compte va au poste dont le préfixe
 * est le plus long ; « sens » limite un poste aux soldes débiteurs (D) ou
 * créditeurs (C), pour les comptes de tiers et de trésorerie.
 *
 * À faire valider par un expert-comptable, comme le plan de comptes.
 */
final class TablePassageSyscohada
{
    /**
     * Postes de l'actif : brut (comptes) et amortissements / dépréciations.
     *
     * @return list<array{ref: string, libelle: string, comptes?: list<string>, amort?: list<string>, sens?: string, total?: list<string>, note?: string}>
     */
    public static function actif(): array
    {
        return [
            ['ref' => 'AD', 'libelle' => 'Immobilisations incorporelles', 'total' => ['AE', 'AF', 'AG', 'AH']],
            ['ref' => 'AE', 'libelle' => 'Frais de développement et de prospection', 'comptes' => ['211', '2181', '2191'], 'amort' => ['2811', '2818', '2911', '2918', '2919']],
            ['ref' => 'AF', 'libelle' => 'Brevets, licences, logiciels et droits similaires', 'comptes' => ['212', '213', '214', '2193'], 'amort' => ['2812', '2813', '2814', '2912', '2913', '2914']],
            ['ref' => 'AG', 'libelle' => 'Fonds commercial et droit au bail', 'comptes' => ['215', '216'], 'amort' => ['2815', '2816', '2915', '2916']],
            ['ref' => 'AH', 'libelle' => 'Autres immobilisations incorporelles', 'comptes' => ['217', '218', '219'], 'amort' => ['2817', '2917']],
            ['ref' => 'AI', 'libelle' => 'Immobilisations corporelles', 'total' => ['AJ', 'AK', 'AL', 'AM', 'AN']],
            ['ref' => 'AJ', 'libelle' => 'Terrains', 'comptes' => ['22'], 'amort' => ['282', '292']],
            ['ref' => 'AK', 'libelle' => 'Bâtiments', 'comptes' => ['231', '232', '233', '237', '2391'], 'amort' => ['2831', '2832', '2833', '2837', '2931', '2932', '2933', '2937', '2939']],
            ['ref' => 'AL', 'libelle' => 'Aménagements, agencements et installations', 'comptes' => ['234', '235', '238', '239', '2392', '2393'], 'amort' => ['2834', '2835', '2838', '2934', '2935', '2938']],
            ['ref' => 'AM', 'libelle' => 'Matériel, mobilier et actifs biologiques', 'comptes' => ['24'], 'amort' => ['284', '294']],
            ['ref' => 'AN', 'libelle' => 'Matériel de transport', 'comptes' => ['245', '2495'], 'amort' => ['2845', '2945']],
            ['ref' => 'AP', 'libelle' => 'Avances et acomptes versés sur immobilisations', 'comptes' => ['25'], 'amort' => ['295']],
            ['ref' => 'AQ', 'libelle' => 'Immobilisations financières', 'total' => ['AR', 'AS']],
            ['ref' => 'AR', 'libelle' => 'Titres de participation', 'comptes' => ['26'], 'amort' => ['296']],
            ['ref' => 'AS', 'libelle' => 'Autres immobilisations financières', 'comptes' => ['27'], 'amort' => ['297']],
            ['ref' => 'AZ', 'libelle' => 'TOTAL ACTIF IMMOBILISÉ', 'total' => ['AD', 'AI', 'AP', 'AQ']],
            ['ref' => 'BA', 'libelle' => 'Actif circulant HAO', 'comptes' => ['485', '488'], 'amort' => ['498']],
            ['ref' => 'BB', 'libelle' => 'Stocks et encours', 'comptes' => ['3'], 'amort' => ['39']],
            ['ref' => 'BG', 'libelle' => 'Créances et emplois assimilés', 'total' => ['BH', 'BI', 'BJ']],
            ['ref' => 'BH', 'libelle' => 'Fournisseurs, avances versées', 'comptes' => ['409'], 'amort' => ['490']],
            ['ref' => 'BI', 'libelle' => 'Clients', 'comptes' => ['41'], 'amort' => ['491']],
            ['ref' => 'BJ', 'libelle' => 'Autres créances', 'comptes' => ['42', '43', '44', '45', '46', '47', '185'], 'sens' => 'D', 'amort' => ['492', '493', '494', '495', '496', '497']],
            ['ref' => 'BK', 'libelle' => 'TOTAL ACTIF CIRCULANT', 'total' => ['BA', 'BB', 'BG']],
            ['ref' => 'BQ', 'libelle' => 'Titres de placement', 'comptes' => ['50'], 'amort' => ['590']],
            ['ref' => 'BR', 'libelle' => 'Valeurs à encaisser', 'comptes' => ['51'], 'amort' => ['591']],
            ['ref' => 'BS', 'libelle' => 'Banques, chèques postaux, caisse et assimilés', 'comptes' => ['52', '53', '54', '55', '57', '58'], 'sens' => 'D', 'amort' => ['592', '593', '594']],
            ['ref' => 'BT', 'libelle' => 'TOTAL TRÉSORERIE-ACTIF', 'total' => ['BQ', 'BR', 'BS']],
            ['ref' => 'BU', 'libelle' => 'Écart de conversion-Actif', 'comptes' => ['478']],
            ['ref' => 'BZ', 'libelle' => 'TOTAL GÉNÉRAL', 'total' => ['AZ', 'BK', 'BT', 'BU']],
        ];
    }

    /**
     * @return list<array{ref: string, libelle: string, comptes?: list<string>, sens?: string, total?: list<string>, resultat?: bool}>
     */
    public static function passif(): array
    {
        return [
            ['ref' => 'CA', 'libelle' => 'Capital', 'comptes' => ['101', '102', '103', '104']],
            ['ref' => 'CB', 'libelle' => 'Apporteurs capital non appelé (-)', 'comptes' => ['109']],
            ['ref' => 'CD', 'libelle' => 'Primes liées au capital social', 'comptes' => ['105']],
            ['ref' => 'CE', 'libelle' => 'Écarts de réévaluation', 'comptes' => ['106']],
            ['ref' => 'CF', 'libelle' => 'Réserves indisponibles', 'comptes' => ['111', '112', '113']],
            ['ref' => 'CG', 'libelle' => 'Réserves libres', 'comptes' => ['118']],
            ['ref' => 'CH', 'libelle' => 'Report à nouveau (+ ou -)', 'comptes' => ['12']],
            ['ref' => 'CJ', 'libelle' => "Résultat net de l'exercice (bénéfice + ou perte -)", 'comptes' => ['13'], 'resultat' => true],
            ['ref' => 'CL', 'libelle' => "Subventions d'investissement", 'comptes' => ['14']],
            ['ref' => 'CM', 'libelle' => 'Provisions réglementées', 'comptes' => ['15']],
            ['ref' => 'CP', 'libelle' => 'TOTAL CAPITAUX PROPRES ET RESSOURCES ASSIMILÉES', 'total' => ['CA', 'CB', 'CD', 'CE', 'CF', 'CG', 'CH', 'CJ', 'CL', 'CM']],
            ['ref' => 'DA', 'libelle' => 'Emprunts et dettes financières diverses', 'comptes' => ['16', '18']],
            ['ref' => 'DB', 'libelle' => 'Dettes de location-acquisition', 'comptes' => ['17']],
            ['ref' => 'DC', 'libelle' => 'Provisions pour risques et charges', 'comptes' => ['19']],
            ['ref' => 'DD', 'libelle' => 'TOTAL DETTES FINANCIÈRES ET RESSOURCES ASSIMILÉES', 'total' => ['DA', 'DB', 'DC']],
            ['ref' => 'DF', 'libelle' => 'TOTAL RESSOURCES STABLES', 'total' => ['CP', 'DD']],
            ['ref' => 'DH', 'libelle' => 'Dettes circulantes HAO', 'comptes' => ['481', '482', '484', '4998']],
            ['ref' => 'DI', 'libelle' => 'Clients, avances reçues', 'comptes' => ['419']],
            ['ref' => 'DJ', 'libelle' => "Fournisseurs d'exploitation", 'comptes' => ['40']],
            ['ref' => 'DK', 'libelle' => 'Dettes fiscales et sociales', 'comptes' => ['42', '43', '44'], 'sens' => 'C'],
            ['ref' => 'DM', 'libelle' => 'Autres dettes', 'comptes' => ['45', '46', '47', '185'], 'sens' => 'C'],
            ['ref' => 'DN', 'libelle' => 'Provisions pour risques à court terme', 'comptes' => ['499', '599']],
            ['ref' => 'DP', 'libelle' => 'TOTAL PASSIF CIRCULANT', 'total' => ['DH', 'DI', 'DJ', 'DK', 'DM', 'DN']],
            ['ref' => 'DQ', 'libelle' => "Banques, crédits d'escompte", 'comptes' => ['564', '565']],
            ['ref' => 'DR', 'libelle' => 'Banques, établissements financiers et crédits de trésorerie', 'comptes' => ['52', '53', '56', '57'], 'sens' => 'C'],
            ['ref' => 'DT', 'libelle' => 'TOTAL TRÉSORERIE-PASSIF', 'total' => ['DQ', 'DR']],
            ['ref' => 'DV', 'libelle' => 'Écart de conversion-Passif', 'comptes' => ['479']],
            ['ref' => 'DZ', 'libelle' => 'TOTAL GÉNÉRAL', 'total' => ['DF', 'DP', 'DT', 'DV']],
        ];
    }

    /**
     * Compte de résultat. « nature » : P produit (solde créditeur), C charge
     * (solde débiteur). Les totaux soustraient les postes préfixés de « - ».
     *
     * @return list<array{ref: string, libelle: string, comptes?: list<string>, nature?: string, total?: list<string>}>
     */
    public static function resultat(): array
    {
        return [
            ['ref' => 'TA', 'libelle' => 'Ventes de marchandises', 'comptes' => ['701'], 'nature' => 'P'],
            ['ref' => 'RA', 'libelle' => 'Achats de marchandises', 'comptes' => ['601'], 'nature' => 'C'],
            ['ref' => 'RB', 'libelle' => 'Variation de stocks de marchandises', 'comptes' => ['6031'], 'nature' => 'C'],
            ['ref' => 'XA', 'libelle' => 'MARGE COMMERCIALE', 'total' => ['TA', '-RA', '-RB']],
            ['ref' => 'TB', 'libelle' => 'Ventes de produits fabriqués', 'comptes' => ['702', '703', '704'], 'nature' => 'P'],
            ['ref' => 'TC', 'libelle' => 'Travaux, services vendus', 'comptes' => ['705', '706'], 'nature' => 'P'],
            ['ref' => 'TD', 'libelle' => 'Produits accessoires', 'comptes' => ['707', '70'], 'nature' => 'P'],
            ['ref' => 'XB', 'libelle' => "CHIFFRE D'AFFAIRES", 'total' => ['TA', 'TB', 'TC', 'TD']],
            ['ref' => 'TE', 'libelle' => 'Production stockée (ou déstockage)', 'comptes' => ['73'], 'nature' => 'P'],
            ['ref' => 'TF', 'libelle' => 'Production immobilisée', 'comptes' => ['72'], 'nature' => 'P'],
            ['ref' => 'TG', 'libelle' => "Subventions d'exploitation", 'comptes' => ['71'], 'nature' => 'P'],
            ['ref' => 'TH', 'libelle' => 'Autres produits', 'comptes' => ['75', '74', '76'], 'nature' => 'P'],
            ['ref' => 'TI', 'libelle' => "Transferts de charges d'exploitation", 'comptes' => ['781'], 'nature' => 'P'],
            ['ref' => 'RC', 'libelle' => 'Achats de matières premières et fournitures liées', 'comptes' => ['602'], 'nature' => 'C'],
            ['ref' => 'RD', 'libelle' => 'Variation de stocks de matières premières et fournitures liées', 'comptes' => ['6032'], 'nature' => 'C'],
            ['ref' => 'RE', 'libelle' => 'Autres achats', 'comptes' => ['604', '605', '608', '60'], 'nature' => 'C'],
            ['ref' => 'RF', 'libelle' => "Variation de stocks d'autres approvisionnements", 'comptes' => ['6033'], 'nature' => 'C'],
            ['ref' => 'RG', 'libelle' => 'Transports', 'comptes' => ['61'], 'nature' => 'C'],
            ['ref' => 'RH', 'libelle' => 'Services extérieurs', 'comptes' => ['62', '63'], 'nature' => 'C'],
            ['ref' => 'RI', 'libelle' => 'Impôts et taxes', 'comptes' => ['64'], 'nature' => 'C'],
            ['ref' => 'RJ', 'libelle' => 'Autres charges', 'comptes' => ['65'], 'nature' => 'C'],
            ['ref' => 'XC', 'libelle' => 'VALEUR AJOUTÉE', 'total' => ['XB', '-RA', '-RB', 'TE', 'TF', 'TG', 'TH', 'TI', '-RC', '-RD', '-RE', '-RF', '-RG', '-RH', '-RI', '-RJ']],
            ['ref' => 'RK', 'libelle' => 'Charges de personnel', 'comptes' => ['66'], 'nature' => 'C'],
            ['ref' => 'XD', 'libelle' => "EXCÉDENT BRUT D'EXPLOITATION", 'total' => ['XC', '-RK']],
            ['ref' => 'TJ', 'libelle' => "Reprises d'amortissements, provisions et dépréciations", 'comptes' => ['791', '798', '799', '79'], 'nature' => 'P'],
            ['ref' => 'RL', 'libelle' => 'Dotations aux amortissements, aux provisions et dépréciations', 'comptes' => ['681', '691', '68', '69'], 'nature' => 'C'],
            ['ref' => 'XE', 'libelle' => "RÉSULTAT D'EXPLOITATION", 'total' => ['XD', 'TJ', '-RL']],
            ['ref' => 'TK', 'libelle' => 'Revenus financiers et assimilés', 'comptes' => ['77'], 'nature' => 'P'],
            ['ref' => 'TL', 'libelle' => 'Reprises de provisions et dépréciations financières', 'comptes' => ['797'], 'nature' => 'P'],
            ['ref' => 'TM', 'libelle' => 'Transferts de charges financières', 'comptes' => ['787', '78'], 'nature' => 'P'],
            ['ref' => 'RM', 'libelle' => 'Frais financiers et charges assimilées', 'comptes' => ['67'], 'nature' => 'C'],
            ['ref' => 'RN', 'libelle' => 'Dotations aux provisions et aux dépréciations financières', 'comptes' => ['697'], 'nature' => 'C'],
            ['ref' => 'XF', 'libelle' => 'RÉSULTAT FINANCIER', 'total' => ['TK', 'TL', 'TM', '-RM', '-RN']],
            ['ref' => 'XG', 'libelle' => 'RÉSULTAT DES ACTIVITÉS ORDINAIRES', 'total' => ['XE', 'XF']],
            ['ref' => 'TN', 'libelle' => "Produits des cessions d'immobilisations", 'comptes' => ['82'], 'nature' => 'P'],
            ['ref' => 'TO', 'libelle' => 'Autres produits HAO', 'comptes' => ['84', '86', '88'], 'nature' => 'P'],
            ['ref' => 'RO', 'libelle' => "Valeurs comptables des cessions d'immobilisations", 'comptes' => ['81'], 'nature' => 'C'],
            ['ref' => 'RP', 'libelle' => 'Autres charges HAO', 'comptes' => ['83', '85'], 'nature' => 'C'],
            ['ref' => 'XH', 'libelle' => 'RÉSULTAT HORS ACTIVITÉS ORDINAIRES', 'total' => ['TN', 'TO', '-RO', '-RP']],
            ['ref' => 'RQ', 'libelle' => 'Participation des travailleurs', 'comptes' => ['87'], 'nature' => 'C'],
            ['ref' => 'RS', 'libelle' => 'Impôts sur le résultat', 'comptes' => ['89'], 'nature' => 'C'],
            ['ref' => 'XI', 'libelle' => 'RÉSULTAT NET', 'total' => ['XG', 'XH', '-RQ', '-RS']],
        ];
    }
}
