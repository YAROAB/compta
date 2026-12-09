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
