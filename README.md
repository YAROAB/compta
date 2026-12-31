# Compta OHADA

Logiciel comptable web conforme aux référentiels OHADA : SYSCOHADA révisé (entreprises), SYCEBNL (associations, ONG) et suivi des projets de développement. Niger en premier. Interface en français, pensée pour le mobile (PWA installable).

## Stack

- Laravel 13 (PHP 8.3), Fortify pour l'authentification
- Vue 3 + Inertia, Tailwind CSS 4, TypeScript
- PostgreSQL 16 (montants en décimal exact)
- PHPUnit, Pint, vue-tsc, GitHub Actions

## Installation avec Docker

Prérequis : Docker et Docker Compose.

```bash
git clone https://github.com/YAROAB/compta.git && cd compta
UID=$(id -u) GID=$(id -g) docker compose up --build   # Linux ; sur macOS : docker compose up --build
```

Au premier démarrage, le conteneur crée `.env`, installe les dépendances PHP et JS, génère la clé et lance les migrations. L'application est sur http://localhost:8000, Vite sur le port 5173 et PostgreSQL sur le port 5432 (bases `compta` et `compta_test`, utilisateur et mot de passe `compta`).

```bash
docker compose exec app php artisan test --compact   # tests
docker compose exec app php artisan migrate:fresh    # base vide
docker compose down                                  # arrêt (-v efface la base)
```

## Installation locale sans Docker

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

## Organisation du code et conventions

Voir [CLAUDE.md](CLAUDE.md).

## Fonctionnalités

- Organisations multi-entités, rôles, exercices et périodes, PWA.
- Plans de comptes SYSCOHADA révisé et SYCEBNL, comptes et tiers.
- Journaux, saisie, validation, contre-passation, lettrage, TVA (Niger).
- Balance, grand livre, exports CSV, recettes et dépenses (système minimal de trésorerie).
- Bilan, compte de résultat, tableau des flux de trésorerie, notes annexes.
- Clôture d'exercice et à-nouveaux ; suivi des projets par bailleur et ligne budgétaire.
- Comptabilité analytique : plans et sections, ventilation des charges et des produits à la saisie (ou après validation), balance et grand livre analytiques.

Hors périmètre à ce jour : DSF (liasse fiscale) et paie.
