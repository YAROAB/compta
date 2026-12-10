# Données de référence

## `syscohada_revise.csv`

Plan de comptes du SYSCOHADA révisé (Acte uniforme OHADA du 26 janvier 2017), chargé automatiquement pour chaque organisation SYSCOHADA.

| Colonne     | Contenu                                                                                          |
| ----------- | ------------------------------------------------------------------------------------------------ |
| `numero`    | Numéro de compte (classe, compte principal, divisionnaire, sous-compte)                          |
| `libelle`   | Libellé                                                                                          |
| `parent`    | Numéro du compte de regroupement immédiatement supérieur                                         |
| `type`      | capitaux, immobilisation, stock, tiers, tresorerie, charge, produit, hao, hors_bilan, analytique |
| `lettrable` | 1 si le compte se lettre : comptes de détail uniquement (voir « Lettrage » ci-dessous)           |

Lettrage (à confirmer par l'expert-comptable) : seuls les comptes de détail sont lettrables, jamais un compte de regroupement. Par défaut, dans les deux plans : 40, 41, 421, 422, 423, 427, 4711, 4712, 4717, 481 (sauf 4813), 482, 484, 485 ; en plus 488 (SYSCOHADA) et 45, 462 à 464, 469 (SYCEBNL). Chaque organisation ajuste le paramètre compte par compte dans le plan comptable ; un sous-compte hérite du paramètre de son parent, qui cesse d'être lettrable. On ne peut pas retirer le lettrage d'un compte qui a des lignes lettrées.

Sources :

- Comptes de détail : modèle de plan SYSCOHADA révisé du module `l10n_syscohada` d'Odoo 16 (licence LGPL-3), libellés harmonisés (accents, casse).
- Comptes de regroupement (classes, comptes à 2 et 3 chiffres absents de la source), banques (51, 52) et quelques comptes manquants : saisis d'après la nomenclature du SYSCOHADA révisé.

Ce fichier doit être relu par un expert-comptable avant une mise en production. Chaque organisation peut ensuite créer ses sous-comptes et adapter les libellés.

## `sycebnl.csv`

Plan de comptes du SYCEBNL (Acte uniforme OHADA relatif au système comptable des entités à but non lucratif), chargé pour chaque organisation SYCEBNL (associations, ONG, fondations, projets de développement). Mêmes colonnes que ci-dessus.

Sources et choix :

- Classes 1 à 9 : nomenclature du plan des comptes détaillé de l'Acte uniforme relatif au SYCEBNL (Journal officiel OHADA, numéro spécial du 15 mars 2023, pages 77 à 105), reprise compte par compte avec ses libellés.
- Coquilles du texte officiel corrigées (à confirmer) : sous 452, le compte « Fondateurs, dirigeants, comptes courants » est imprimé 4555, en double avec le compte des syndicats : il est numéroté 4525. Sous 832, les sous-comptes imprimés 8311 et 8315 sont numérotés 8321 et 8325 ; sous 842, ceux imprimés 8411, 8412 et 8415 sont numérotés 8421, 8422 et 8425.
- Compléments hors texte (à confirmer) : 4431, 4441, 4449, 4451, 4452 et 4454, sous-comptes de 443, 444 et 445 utilisés par le module TVA ; 692 « Dotations aux fonds affectés non consommés », que le texte ne prévoit pas en classe 6.
- Les comptes 92 à 99 (comptabilité analytique de gestion) ne sont pas chargés.

Ce fichier doit être relu par un expert-comptable avant une mise en production.

## Mobile money (à confirmer)

Relevés Airtel Money, Moov Money (Flooz), Zamani Cash et Nita, importés par `config/releves.php` :

- Compte : 552 « Monnaie électronique, téléphone portable », un sous-compte par opérateur (5521, 5522…) et un journal de trésorerie rattaché. Frais de transaction : 6317 « Frais sur instruments de monnaie électronique » (présent dans les deux plans). À confirmer par l'expert-comptable, ainsi que le traitement de la TVA éventuelle sur ces frais.
- Formats de fichiers : aucun opérateur ne publie de spécification d'export. Les en-têtes reconnus (type d'opération, frais, statut…) viennent d'exemples courants et doivent être vérifiés sur de vrais relevés de chaque opérateur ; on les corrige dans `config/releves.php` sans toucher au code.
- Hypothèse : la colonne « Frais » s'ajoute au montant de la transaction (frais à la charge de l'organisation, débités en plus). Si un opérateur inclut les frais dans le montant, son format doit être adapté.
