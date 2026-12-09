# Données de référence

## `syscohada_revise.csv`

Plan de comptes du SYSCOHADA révisé (Acte uniforme OHADA du 26 janvier 2017), chargé automatiquement pour chaque organisation SYSCOHADA.

| Colonne     | Contenu                                                                                          |
| ----------- | ------------------------------------------------------------------------------------------------ |
| `numero`    | Numéro de compte (classe, compte principal, divisionnaire, sous-compte)                          |
| `libelle`   | Libellé                                                                                          |
| `parent`    | Numéro du compte de regroupement immédiatement supérieur                                         |
| `type`      | capitaux, immobilisation, stock, tiers, tresorerie, charge, produit, hao, hors_bilan, analytique |
| `lettrable` | 1 si le compte se lettre (fournisseurs, clients, personnel…)                                     |

Sources :

- Comptes de détail : modèle de plan SYSCOHADA révisé du module `l10n_syscohada` d'Odoo 16 (licence LGPL-3), libellés harmonisés (accents, casse).
- Comptes de regroupement (classes, comptes à 2 et 3 chiffres absents de la source), banques (51, 52) et quelques comptes manquants : saisis d'après la nomenclature du SYSCOHADA révisé.

Ce fichier doit être relu par un expert-comptable avant une mise en production. Chaque organisation peut ensuite créer ses sous-comptes et adapter les libellés.

## `sycebnl.csv`

Plan de comptes du SYCEBNL (Acte uniforme OHADA relatif au système comptable des entités à but non lucratif), chargé pour chaque organisation SYCEBNL (associations, ONG, fondations, projets de développement). Mêmes colonnes que ci-dessus.

Sources et choix :

- Classes 1, 2, 3, 4, 6, 7 et 8 : nomenclature SYCEBNL (document de présentation ONEC, Sénégal, 2024), comptes à 2, 3 et 4 chiffres. Les rubriques propres aux EBNL y figurent : dotations (10), fonds affectés (16), fonds reportés (17), adhérents (411), fondateurs et apporteurs (45), bailleurs et fonds d'administration (46), cotisations (701), revenus de la générosité (704), subventions d'exploitation (71), reprises de fonds affectés (792).
- Classe 5 : reprise du SYSCOHADA révisé (sauf 54, absent du SYCEBNL).
- Comptes de TVA 4431 à 4456, 4441 et 4449 : repris du SYSCOHADA pour le module TVA.
- 4525 « Fondateurs, dirigeants, comptes courants » : la source numérote ce compte 4555, en double avec le compte des syndicats.
- Classe 9 (contributions volontaires en nature) : 90 emplois et 91 ressources ; les sous-comptes 901 à 914 sont proposés d'après le guide d'application et restent à confirmer.

Ce fichier doit être relu par un expert-comptable avant une mise en production.
