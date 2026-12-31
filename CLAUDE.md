# CLAUDE.md

Guide pour Claude Code (et tout développeur) sur ce dépôt. Répondre et écrire en **français** : interface, noms de classes et de méthodes métier, messages de commit, PR.

## Projet

Logiciel comptable web OHADA, mobile d'abord (PWA), pour le Niger :

- **SYSCOHADA révisé** (entreprises) et **SYCEBNL** (associations, ONG, projets), choisis par organisation (`App\Enums\Referentiel`).
- Saisie, validation et contre-passation, lettrage, TVA, balance, grand livre, états financiers (bilan, compte de résultat, flux de trésorerie), notes annexes, clôture et à-nouveaux, suivi de projets par bailleur, recettes et dépenses (système minimal de trésorerie).
- Hors périmètre pour l'instant : DSF (liasse fiscale), paie.
- Choix comptables à faire valider par un expert-comptable : voir `database/data/README.md` et le dossier de validation.

## Stack

Laravel 13 (PHP 8.3, Fortify), Vue 3 + Inertia, TypeScript, Tailwind 4, PostgreSQL 16, Wayfinder (routes typées), PHPUnit, Pint, Vite+ (`vp`) pour le lint et le format du front.

## Commandes

Avec Docker (recommandé) :

```bash
UID=$(id -u) GID=$(id -g) docker compose up --build   # Linux ; sur macOS : docker compose up --build
docker compose exec app php artisan test --compact
docker compose exec app php artisan migrate:fresh
docker compose exec app composer lint
docker compose exec vite npm run check
```

Sans Docker : `composer setup` puis `composer dev` (http://localhost:8000). PostgreSQL local avec les bases `compta` et `compta_test` (utilisateur et mot de passe `compta`).

Avant de proposer une modification, tout doit passer :

```bash
vendor/bin/pint            # format PHP (la CI échoue sinon : composer lint:check)
npm run check:fix && npm run check
npm run types:check
npm run test                 # tests du front (règles d'assistance à la saisie)
php artisan test --compact
```

Pièges connus :

- Les tests de pages Inertia exigent le manifeste Vite : lancer `npm run build` (ou laisser tourner `npm run dev`) après avoir créé une page, sinon « Unable to locate file in Vite manifest ».
- Après un ajout de route : `php artisan wayfinder:generate --with-form` (le plugin Vite le fait en dev). Les fichiers générés (`resources/js/routes`, `resources/js/actions`) ne sont pas versionnés. Une route nommée `export` est exportée sous le nom `exportMethod`.

## Architecture

| Dossier                             | Rôle                                                                                                                |
| ----------------------------------- | ------------------------------------------------------------------------------------------------------------------- |
| `app/Actions/Comptabilite`          | Règles métier qui écrivent : `EnregistrerEcriture`, `ValiderEcriture`, `ContrePasserEcriture`, `CloturerExercice`…  |
| `app/Queries`                       | Lectures : `Mouvements` (balance, lignes), `PeriodeConsultation` (filtres exercice/dates/brouillard), TVA, projets… |
| `app/Etats`                         | États financiers, tables de passage par référentiel, tableau des flux, notes annexes (`Notes/`)                     |
| `app/Http/Controllers/Comptabilite` | Contrôleurs minces : valident, autorisent, appellent Actions/Queries, rendent une page Inertia                      |
| `app/Policies/OrganisationPolicy`   | Droits par rôle : `saisir`, `gererExercices`, `parametrer`, `deposer` (rôle client : espace de dépôt seul)          |
| `database/data`                     | Plans de comptes CSV (SYSCOHADA, SYCEBNL) et leur documentation                                                     |
| `resources/js/pages`                | Pages Vue par domaine (`ecritures`, `consultation`, `etats`, `projets`…)                                            |
| `tests/Feature/Comptabilite`        | Un fichier de tests par fonctionnalité                                                                              |

Règles à respecter :

- **Multi-organisation** : tout passe par `$request->user()->currentOrganisation`. Vérifier qu'un modèle reçu en paramètre appartient à l'organisation (`abort_unless(... === $organisation->id, 404)`) et autoriser avec `Gate::authorize`.
- **Montants** : `decimal(18,2)` en base, **centimes (`int`) en PHP** via `App\Support\Montant`. `Montant::enCentimes` refuse les négatifs : pour une somme SQL signée, utiliser `Mouvements::centimesSignes`. Les contrôleurs envoient des unités (centimes / 100) au front ; afficher avec `formatMontant`.
- **Intangibilité** : des triggers PostgreSQL interdisent de modifier ou supprimer une écriture validée et ses lignes (seuls le lettrage, l'imputation projet et la ventilation analytique, tenue dans sa propre table, restent modifiables). On corrige par contre-passation.
- **Clôture** : le résultat net est constaté en 131/139 (`CloturerExercice`), son affectation est une opération distincte sur décision (`AffecterResultat`), la réouverture est réservée aux administrateurs, motivée et contre-passe sans rien supprimer (`RouvrirExercice`). Ces opérations sont tracées dans `evenements_exercice`.
- **Référentiel** : toute logique qui dépend du plan (tables de passage, flux, notes, compte de résultat de clôture) se choisit via `Referentiel`. Penser aux deux référentiels et tester les deux.
- **Analytique** : plans (`PlanAnalytique`) et sections ; la ventilation d'une ligne (`ventilations_analytiques`) passe toujours par `ControlerVentilation` : classes 6 à 8, et chaque plan utilisé reçoit tout le montant de la ligne.
- **Dates** : `CarbonImmutable` partout (`Date::use`).
- **Front** : mobile d'abord (vérifier à 412 px de large), composants `resources/js/components/ui`, icônes `@lucide/vue`, routes importées depuis `@/routes/...`.

## Façon de travailler

- Une branche et une PR par fonctionnalité, avec ses tests. Commits et PR en français.
- Toute règle comptable incertaine (numéro de compte, rubrique, seuil, taux) est signalée « à confirmer » dans le code ou la doc, et ajoutée au dossier de validation.
