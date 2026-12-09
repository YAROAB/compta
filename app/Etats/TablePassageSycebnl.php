<?php

namespace App\Etats;

/**
 * Table de passage des comptes vers les postes du bilan et du compte de
 * résultat SYCEBNL (système normal). Mêmes règles que pour le SYSCOHADA :
 * préfixe le plus long, « sens » pour les comptes de tiers et de trésorerie.
 *
 * Les références (AA, CA, TA, XA…) reprennent la logique du SYSCOHADA pour
 * les totaux (BZ, DZ, XI, CJ) ; elles sont indicatives. Les rubriques
 * propres aux entités à but non lucratif (dotations, fonds affectés, fonds
 * reportés, revenus de la générosité, dons en nature) sont isolées.
 *
 * À faire valider par un expert-comptable, comme le plan de comptes.
 */
final class TablePassageSycebnl
{
    /**
     * @return list<array{ref: string, libelle: string, comptes?: list<string>, amort?: list<string>, sens?: string, total?: list<string>}>
     */
    public static function actif(): array
    {
        return [
            ['ref' => 'AA', 'libelle' => 'Immobilisations non reçues (dons, legs, usufruit)', 'comptes' => ['20'], 'amort' => ['280', '290']],
            ['ref' => 'AD', 'libelle' => 'Immobilisations incorporelles', 'comptes' => ['21'], 'amort' => ['281', '291']],
            ['ref' => 'AI', 'libelle' => 'Immobilisations corporelles', 'total' => ['AJ', 'AK', 'AM']],
            ['ref' => 'AJ', 'libelle' => 'Terrains', 'comptes' => ['22'], 'amort' => ['282', '292']],
            ['ref' => 'AK', 'libelle' => 'Bâtiments, installations et agencements', 'comptes' => ['23'], 'amort' => ['283', '293']],
            ['ref' => 'AM', 'libelle' => 'Matériel, mobilier, transport et actifs biologiques', 'comptes' => ['24'], 'amort' => ['284', '294']],
            ['ref' => 'AP', 'libelle' => 'Avances et acomptes versés sur immobilisations', 'comptes' => ['25'], 'amort' => ['295']],
            ['ref' => 'AQ', 'libelle' => 'Immobilisations financières', 'comptes' => ['26', '27'], 'amort' => ['296', '297']],
            ['ref' => 'AZ', 'libelle' => 'TOTAL ACTIF IMMOBILISÉ', 'total' => ['AA', 'AD', 'AI', 'AP', 'AQ']],
            ['ref' => 'BA', 'libelle' => 'Actif circulant HAO', 'comptes' => ['485', '4865'], 'amort' => ['498']],
            ['ref' => 'BB', 'libelle' => 'Stocks et encours', 'comptes' => ['31', '32', '33', '35', '36', '37'], 'amort' => ['391', '392', '393', '396', '397']],
            ['ref' => 'BC', 'libelle' => 'Dons en nature en stock', 'comptes' => ['34', '38']],
            ['ref' => 'BG', 'libelle' => 'Créances et emplois assimilés', 'total' => ['BH', 'BI', 'BJ']],
            ['ref' => 'BH', 'libelle' => 'Fournisseurs, avances versées', 'comptes' => ['409'], 'amort' => ['490']],
            ['ref' => 'BI', 'libelle' => 'Adhérents et clients-usagers', 'comptes' => ['41'], 'amort' => ['491']],
            ['ref' => 'BJ', 'libelle' => 'Autres créances (dont subventions et générosités à recevoir)', 'comptes' => ['42', '43', '44', '45', '46', '47'], 'sens' => 'D', 'amort' => ['492', '493', '494', '497']],
            ['ref' => 'BK', 'libelle' => 'TOTAL ACTIF CIRCULANT', 'total' => ['BA', 'BB', 'BC', 'BG']],
            ['ref' => 'BQ', 'libelle' => 'Titres de placement', 'comptes' => ['50'], 'amort' => ['590']],
            ['ref' => 'BR', 'libelle' => 'Valeurs à encaisser', 'comptes' => ['51'], 'amort' => ['591']],
            ['ref' => 'BS', 'libelle' => 'Banques, établissements financiers, caisse et assimilés', 'comptes' => ['52', '53', '55', '57', '58'], 'sens' => 'D', 'amort' => ['592', '593', '595']],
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
            ['ref' => 'CA', 'libelle' => 'Dotations et droits d\'entrée', 'comptes' => ['101', '102', '103', '104']],
            ['ref' => 'CE', 'libelle' => 'Écarts de réévaluation', 'comptes' => ['106']],
            ['ref' => 'CF', 'libelle' => 'Réserves', 'comptes' => ['11']],
            ['ref' => 'CH', 'libelle' => 'Report à nouveau et résultat en instance d\'affectation (+ ou -)', 'comptes' => ['12']],
            ['ref' => 'CJ', 'libelle' => 'Résultat net de l\'exercice (excédent + ou déficit -)', 'comptes' => ['13'], 'resultat' => true],
            ['ref' => 'CL', 'libelle' => 'Subventions d\'investissement', 'comptes' => ['14']],
            ['ref' => 'CM', 'libelle' => 'Provisions réglementées et fonds assimilés', 'comptes' => ['15']],
            ['ref' => 'CN', 'libelle' => 'Fonds affectés et fonds provenant de dons ou legs d\'immobilisations', 'comptes' => ['16']],
            ['ref' => 'CO', 'libelle' => 'Fonds reportés', 'comptes' => ['17']],
            ['ref' => 'CP', 'libelle' => 'TOTAL FONDS PROPRES ET RESSOURCES ASSIMILÉES', 'total' => ['CA', 'CE', 'CF', 'CH', 'CJ', 'CL', 'CM', 'CN', 'CO']],
            ['ref' => 'DA', 'libelle' => 'Emprunts et dettes financières diverses', 'comptes' => ['18']],
            ['ref' => 'DB', 'libelle' => 'Dettes de location-acquisition', 'comptes' => ['187']],
            ['ref' => 'DC', 'libelle' => 'Provisions pour risques et charges', 'comptes' => ['19']],
            ['ref' => 'DD', 'libelle' => 'TOTAL DETTES FINANCIÈRES ET RESSOURCES ASSIMILÉES', 'total' => ['DA', 'DB', 'DC']],
            ['ref' => 'DF', 'libelle' => 'TOTAL RESSOURCES STABLES', 'total' => ['CP', 'DD']],
            ['ref' => 'DH', 'libelle' => 'Dettes circulantes HAO (dont dons en nature HAO non consommés)', 'comptes' => ['481', '484', '4861', '488', '4998']],
            ['ref' => 'DI', 'libelle' => 'Adhérents et clients-usagers, avances reçues', 'comptes' => ['419']],
            ['ref' => 'DJ', 'libelle' => 'Fournisseurs d\'exploitation', 'comptes' => ['40']],
            ['ref' => 'DK', 'libelle' => 'Dettes fiscales et sociales', 'comptes' => ['42', '43', '44'], 'sens' => 'C'],
            ['ref' => 'DL', 'libelle' => 'Bailleurs, État et autres organismes, fonds d\'administration', 'comptes' => ['46'], 'sens' => 'C'],
            ['ref' => 'DM', 'libelle' => 'Autres dettes (dont dons en nature non consommés)', 'comptes' => ['45', '47'], 'sens' => 'C'],
            ['ref' => 'DN', 'libelle' => 'Provisions pour risques à court terme', 'comptes' => ['499', '599']],
            ['ref' => 'DP', 'libelle' => 'TOTAL PASSIF CIRCULANT', 'total' => ['DH', 'DI', 'DJ', 'DK', 'DL', 'DM', 'DN']],
            ['ref' => 'DR', 'libelle' => 'Banques, établissements financiers et crédits de trésorerie', 'comptes' => ['52', '53', '56', '57'], 'sens' => 'C'],
            ['ref' => 'DT', 'libelle' => 'TOTAL TRÉSORERIE-PASSIF', 'total' => ['DR']],
            ['ref' => 'DV', 'libelle' => 'Écart de conversion-Passif', 'comptes' => ['479']],
            ['ref' => 'DZ', 'libelle' => 'TOTAL GÉNÉRAL', 'total' => ['DF', 'DP', 'DT', 'DV']],
        ];
    }

    /**
     * Compte de résultat. « nature » : P produit, C charge.
     *
     * @return list<array{ref: string, libelle: string, comptes?: list<string>, nature?: string, total?: list<string>}>
     */
    public static function resultat(): array
    {
        return [
            ['ref' => 'TA', 'libelle' => 'Cotisations des adhérents', 'comptes' => ['701'], 'nature' => 'P'],
            ['ref' => 'TB', 'libelle' => 'Revenus liés à la générosité (dons, legs, mécénat)', 'comptes' => ['704'], 'nature' => 'P'],
            ['ref' => 'TC', 'libelle' => 'Quote-part des fonds d\'administration et dotations consomptibles', 'comptes' => ['702', '703'], 'nature' => 'P'],
            ['ref' => 'TD', 'libelle' => 'Ventes de marchandises, services et produits finis', 'comptes' => ['705'], 'nature' => 'P'],
            ['ref' => 'TE', 'libelle' => 'Revenus des manifestations et autres revenus', 'comptes' => ['706', '707', '708', '70'], 'nature' => 'P'],
            ['ref' => 'XB', 'libelle' => 'TOTAL DES REVENUS', 'total' => ['TA', 'TB', 'TC', 'TD', 'TE']],
            ['ref' => 'TF', 'libelle' => 'Subventions d\'exploitation', 'comptes' => ['71'], 'nature' => 'P'],
            ['ref' => 'TG', 'libelle' => 'Production immobilisée et stockée', 'comptes' => ['72', '73'], 'nature' => 'P'],
            ['ref' => 'TH', 'libelle' => 'Autres produits (dont dons en nature courants)', 'comptes' => ['75'], 'nature' => 'P'],
            ['ref' => 'TI', 'libelle' => 'Transferts de charges d\'exploitation', 'comptes' => ['781'], 'nature' => 'P'],
            ['ref' => 'RA', 'libelle' => 'Achats et variations de stocks', 'comptes' => ['60'], 'nature' => 'C'],
            ['ref' => 'RG', 'libelle' => 'Transports', 'comptes' => ['61'], 'nature' => 'C'],
            ['ref' => 'RH', 'libelle' => 'Services extérieurs (dont frais de recherche de fonds)', 'comptes' => ['62', '63'], 'nature' => 'C'],
            ['ref' => 'RI', 'libelle' => 'Impôts et taxes', 'comptes' => ['64'], 'nature' => 'C'],
            ['ref' => 'RJ', 'libelle' => 'Autres charges (dont subventions versées et dons en nature distribués)', 'comptes' => ['65'], 'nature' => 'C'],
            ['ref' => 'XC', 'libelle' => 'VALEUR AJOUTÉE', 'total' => ['XB', 'TF', 'TG', 'TH', 'TI', '-RA', '-RG', '-RH', '-RI', '-RJ']],
            ['ref' => 'RK', 'libelle' => 'Charges de personnel', 'comptes' => ['66'], 'nature' => 'C'],
            ['ref' => 'XD', 'libelle' => 'EXCÉDENT BRUT D\'EXPLOITATION', 'total' => ['XC', '-RK']],
            ['ref' => 'TJ', 'libelle' => 'Reprises d\'amortissements, provisions, dépréciations et fonds affectés', 'comptes' => ['79'], 'nature' => 'P'],
            ['ref' => 'RL', 'libelle' => 'Dotations aux amortissements, provisions, dépréciations et fonds affectés', 'comptes' => ['68', '69'], 'nature' => 'C'],
            ['ref' => 'XE', 'libelle' => 'RÉSULTAT D\'EXPLOITATION', 'total' => ['XD', 'TJ', '-RL']],
            ['ref' => 'TK', 'libelle' => 'Revenus financiers et assimilés', 'comptes' => ['77'], 'nature' => 'P'],
            ['ref' => 'TL', 'libelle' => 'Reprises de provisions et dépréciations financières', 'comptes' => ['797'], 'nature' => 'P'],
            ['ref' => 'TM', 'libelle' => 'Transferts de charges financières', 'comptes' => ['787'], 'nature' => 'P'],
            ['ref' => 'RM', 'libelle' => 'Frais financiers et charges assimilées', 'comptes' => ['67'], 'nature' => 'C'],
            ['ref' => 'RN', 'libelle' => 'Dotations aux provisions et aux dépréciations financières', 'comptes' => ['697'], 'nature' => 'C'],
            ['ref' => 'XF', 'libelle' => 'RÉSULTAT FINANCIER', 'total' => ['TK', 'TL', 'TM', '-RM', '-RN']],
            ['ref' => 'XG', 'libelle' => 'RÉSULTAT DES ACTIVITÉS ORDINAIRES', 'total' => ['XE', 'XF']],
            ['ref' => 'TN', 'libelle' => 'Produits des cessions d\'immobilisations', 'comptes' => ['82'], 'nature' => 'P'],
            ['ref' => 'TO', 'libelle' => 'Autres produits HAO (dont subventions d\'équilibre)', 'comptes' => ['84', '86', '88'], 'nature' => 'P'],
            ['ref' => 'RO', 'libelle' => 'Valeurs comptables des cessions d\'immobilisations', 'comptes' => ['81'], 'nature' => 'C'],
            ['ref' => 'RP', 'libelle' => 'Autres charges HAO (dont dons en nature HAO)', 'comptes' => ['83', '85', '87'], 'nature' => 'C'],
            ['ref' => 'XH', 'libelle' => 'RÉSULTAT HORS ACTIVITÉS ORDINAIRES', 'total' => ['TN', 'TO', '-RO', '-RP']],
            ['ref' => 'XI', 'libelle' => 'RÉSULTAT NET (EXCÉDENT OU DÉFICIT)', 'total' => ['XG', 'XH']],
        ];
    }
}
