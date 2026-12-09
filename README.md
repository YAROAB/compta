# Compta OHADA

Logiciel comptable web conforme aux référentiels OHADA : SYSCOHADA révisé (entreprises), SYCEBNL (associations, ONG) et suivi des projets de développement. Niger en premier. Interface en français, pensée pour le mobile (PWA installable).

## Stack

- Laravel 13 (PHP 8.3), Fortify pour l'authentification
- Vue 3 + Inertia, Tailwind CSS 4, TypeScript
- PostgreSQL 16 (montants en décimal exact)
- PHPUnit, Pint, vue-tsc, GitHub Actions

## Installation locale

Prérequis : PHP 8.3 avec `pdo_pgsql` et `intl`, Composer 2, Node 22, PostgreSQL 16.

```bash
createuser -P compta            # mot de passe : compta (ou adaptez .env)
createdb -O compta compta
createdb -O compta compta_test  # base des tests

composer setup                  # dépendances, .env, clé, migrations, build front
composer dev                    # serveur + Vite sur http://localhost:8000
```

## Tests et qualité

```bash
php artisan test     # tests PHP (base compta_test)
composer lint        # formatage PHP (Pint)
npm run check        # formatage et lint du front
npm run types:check  # vérification TypeScript
```

## Organisation du code

| Dossier                                       | Contenu                                                                |
| --------------------------------------------- | ---------------------------------------------------------------------- |
| `app/Enums`                                   | Référentiel, système comptable, régime fiscal, rôles, statuts          |
| `app/Models`                                  | Organisation, Exercice, Periode, User                                  |
| `app/Actions/Comptabilite`                    | Règles métier (création d'organisation, d'exercice et de ses périodes) |
| `app/Http/Controllers/Comptabilite`           | Écrans comptables                                                      |
| `resources/js/pages`                          | Pages Vue (organisations, exercices, tableau de bord)                  |
| `public/sw.js`, `public/manifest.webmanifest` | PWA : installation et page hors connexion                              |

## Feuille de route SYSCOHADA

1. **J0 Socle** : authentification, organisations multi-entités, exercices et périodes, PWA. ✅
2. **J1 Plan de comptes** : plan SYSCOHADA révisé, comptes et tiers. ✅
3. **J2 Journaux et saisie** : pièces, validation, numérotation, contre-passation.
4. **J3 Consultation** : grand livre, balances, lettrage, exports.
5. **J4 TVA Niger** : codes TVA, déclaration mensuelle.
6. **J5 États financiers** : bilan, compte de résultat, TFT.
7. **J6 Clôture** : verrouillage, clôture d'exercice, à-nouveaux, audit.

Puis SYCEBNL et le suivi des projets de développement, sur le même noyau.
