<?php

use App\Http\Controllers\Comptabilite\AccesClientController;
use App\Http\Controllers\Comptabilite\AnalytiqueController;
use App\Http\Controllers\Comptabilite\AuditController;
use App\Http\Controllers\Comptabilite\BalanceAgeeController;
use App\Http\Controllers\Comptabilite\BudgetController;
use App\Http\Controllers\Comptabilite\CompteController;
use App\Http\Controllers\Comptabilite\ConsultationController;
use App\Http\Controllers\Comptabilite\DashboardController;
use App\Http\Controllers\Comptabilite\DeclarationController;
use App\Http\Controllers\Comptabilite\DepotController;
use App\Http\Controllers\Comptabilite\DossierController;
use App\Http\Controllers\Comptabilite\EcritureController;
use App\Http\Controllers\Comptabilite\EtatsController;
use App\Http\Controllers\Comptabilite\ExerciceController;
use App\Http\Controllers\Comptabilite\ImmobilisationController;
use App\Http\Controllers\Comptabilite\ImportController;
use App\Http\Controllers\Comptabilite\JournalController;
use App\Http\Controllers\Comptabilite\JournauxSaisieController;
use App\Http\Controllers\Comptabilite\LettrageController;
use App\Http\Controllers\Comptabilite\MobileMoneyController;
use App\Http\Controllers\Comptabilite\ModeleEcritureController;
use App\Http\Controllers\Comptabilite\OrganisationController;
use App\Http\Controllers\Comptabilite\PieceController;
use App\Http\Controllers\Comptabilite\PieceDeposeeController;
use App\Http\Controllers\Comptabilite\ProjetController;
use App\Http\Controllers\Comptabilite\RapprochementController;
use App\Http\Controllers\Comptabilite\TiersController;
use App\Http\Controllers\Comptabilite\TresorerieController;
use App\Http\Controllers\Comptabilite\TvaController;
use App\Http\Middleware\EnsureOrganisationSelected;
use App\Http\Middleware\LimiterEspaceClient;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('organisations', [OrganisationController::class, 'index'])->name('organisations.index');
    Route::get('organisations/create', [OrganisationController::class, 'create'])->name('organisations.create');
    Route::post('organisations', [OrganisationController::class, 'store'])->name('organisations.store');
    Route::get('organisations/{organisation}/edit', [OrganisationController::class, 'edit'])->name('organisations.edit');
    Route::put('organisations/{organisation}', [OrganisationController::class, 'update'])->name('organisations.update');
    Route::post('organisations/{organisation}/switch', [OrganisationController::class, 'switch'])->name('organisations.switch');
    Route::get('dossiers', DossierController::class)->name('dossiers.index');

    Route::middleware([EnsureOrganisationSelected::class, LimiterEspaceClient::class])->group(function () {
        Route::get('dashboard', DashboardController::class)->name('dashboard');

        Route::get('exercices', [ExerciceController::class, 'index'])->name('exercices.index');
        Route::post('exercices', [ExerciceController::class, 'store'])->name('exercices.store');
        Route::get('exercices/{exercice}', [ExerciceController::class, 'show'])->name('exercices.show');
        Route::get('exercices/{exercice}/cloture', [ExerciceController::class, 'cloture'])->name('exercices.cloture');
        Route::post('exercices/{exercice}/cloturer', [ExerciceController::class, 'cloturer'])->name('exercices.cloturer');
        Route::post('exercices/{exercice}/affecter', [ExerciceController::class, 'affecter'])->name('exercices.affecter');
        Route::post('exercices/{exercice}/rouvrir', [ExerciceController::class, 'rouvrir'])->name('exercices.rouvrir');
        Route::post('periodes/{periode}/basculer', [ExerciceController::class, 'basculerPeriode'])->name('periodes.basculer');

        Route::get('comptes', [CompteController::class, 'index'])->name('comptes.index');
        Route::post('comptes', [CompteController::class, 'store'])->name('comptes.store');
        Route::put('comptes/{compte}', [CompteController::class, 'update'])->name('comptes.update');
        Route::delete('comptes/{compte}', [CompteController::class, 'destroy'])->name('comptes.destroy');

        Route::get('tiers', [TiersController::class, 'index'])->name('tiers.index');
        Route::get('tiers/create', [TiersController::class, 'create'])->name('tiers.create');
        Route::post('tiers', [TiersController::class, 'store'])->name('tiers.store');
        Route::get('tiers/{tiers}/edit', [TiersController::class, 'edit'])->name('tiers.edit');
        Route::put('tiers/{tiers}', [TiersController::class, 'update'])->name('tiers.update');

        Route::get('journaux', [JournalController::class, 'index'])->name('journaux.index');
        Route::post('journaux', [JournalController::class, 'store'])->name('journaux.store');
        Route::put('journaux/{journal}', [JournalController::class, 'update'])->name('journaux.update');
        Route::delete('journaux/{journal}', [JournalController::class, 'destroy'])->name('journaux.destroy');

        Route::get('depot', [DepotController::class, 'index'])->name('depot.index');
        Route::post('depot', [DepotController::class, 'store'])->name('depot.store');
        Route::get('depot/{piece}/fichier', [DepotController::class, 'fichier'])->name('depot.fichier');
        Route::get('acces-clients', [AccesClientController::class, 'index'])->name('acces-clients.index');
        Route::post('acces-clients', [AccesClientController::class, 'store'])->name('acces-clients.store');
        Route::delete('acces-clients/{user}', [AccesClientController::class, 'destroy'])->name('acces-clients.destroy');

        Route::get('pieces', [PieceDeposeeController::class, 'index'])->name('pieces.index');
        Route::post('pieces/{piece}/ecarter', [PieceDeposeeController::class, 'ecarter'])->name('pieces.ecarter');
        Route::get('pieces/create', [PieceController::class, 'create'])->name('pieces.create');
        Route::post('pieces', [PieceController::class, 'store'])->name('pieces.store');
        Route::get('pieces/{piece}/fichier', [PieceController::class, 'fichier'])->name('pieces.fichier');

        Route::get('journaux-saisie', JournauxSaisieController::class)->name('journaux-saisie.index');
        Route::get('ecritures', [EcritureController::class, 'index'])->name('ecritures.index');
        Route::get('ecritures/create', [EcritureController::class, 'create'])->name('ecritures.create');
        Route::post('ecritures', [EcritureController::class, 'store'])->name('ecritures.store');
        Route::get('ecritures/{ecriture}', [EcritureController::class, 'show'])->name('ecritures.show');
        Route::get('ecritures/{ecriture}/edit', [EcritureController::class, 'edit'])->name('ecritures.edit');
        Route::put('ecritures/{ecriture}', [EcritureController::class, 'update'])->name('ecritures.update');
        Route::delete('ecritures/{ecriture}', [EcritureController::class, 'destroy'])->name('ecritures.destroy');
        Route::post('ecritures/{ecriture}/valider', [EcritureController::class, 'valider'])->name('ecritures.valider');
        Route::get('modeles-ecriture', [ModeleEcritureController::class, 'index'])->name('modeles-ecriture.index');
        Route::post('modeles-ecriture/generer', [ModeleEcritureController::class, 'generer'])->name('modeles-ecriture.generer');
        Route::post('ecritures/{ecriture}/modele', [ModeleEcritureController::class, 'store'])->name('modeles-ecriture.store');
        Route::get('modeles-ecriture/{modele}/utiliser', [ModeleEcritureController::class, 'utiliser'])->name('modeles-ecriture.utiliser');
        Route::get('modeles-ecriture/{modele}/edit', [ModeleEcritureController::class, 'edit'])->name('modeles-ecriture.edit');
        Route::put('modeles-ecriture/{modele}', [ModeleEcritureController::class, 'update'])->name('modeles-ecriture.update');
        Route::put('modeles-ecriture/{modele}/planning', [ModeleEcritureController::class, 'planifier'])->name('modeles-ecriture.planifier');
        Route::delete('modeles-ecriture/{modele}', [ModeleEcritureController::class, 'destroy'])->name('modeles-ecriture.destroy');
        Route::get('grand-livre', [ConsultationController::class, 'grandLivre'])->name('grand-livre');
        Route::get('grand-livre/export', [ConsultationController::class, 'exporterGrandLivre'])->name('grand-livre.export');
        Route::get('balance', [ConsultationController::class, 'balance'])->name('balance');
        Route::get('recettes-depenses', [ConsultationController::class, 'recettesDepenses'])->name('recettes-depenses');
        Route::get('recettes-depenses/export', [ConsultationController::class, 'exporterRecettesDepenses'])->name('recettes-depenses.export');
        Route::get('balance/export', [ConsultationController::class, 'exporterBalance'])->name('balance.export');

        Route::get('projets', [ProjetController::class, 'index'])->name('projets.index');
        Route::get('projets/create', [ProjetController::class, 'create'])->name('projets.create');
        Route::post('projets', [ProjetController::class, 'store'])->name('projets.store');
        Route::get('projets/{projet}', [ProjetController::class, 'show'])->name('projets.show');
        Route::get('projets/{projet}/edit', [ProjetController::class, 'edit'])->name('projets.edit');
        Route::put('projets/{projet}', [ProjetController::class, 'update'])->name('projets.update');
        Route::get('projets/{projet}/export', [ProjetController::class, 'exporter'])->name('projets.export');
        Route::post('projets/{projet}/lignes', [ProjetController::class, 'storeLigne'])->name('projets.lignes.store');
        Route::put('lignes-budgetaires/{ligne}', [ProjetController::class, 'updateLigne'])->name('lignes-budgetaires.update');
        Route::delete('lignes-budgetaires/{ligne}', [ProjetController::class, 'destroyLigne'])->name('lignes-budgetaires.destroy');
        Route::get('etats-financiers', [EtatsController::class, 'index'])->name('etats.index');
        Route::get('etats-financiers/notes', [EtatsController::class, 'notes'])->name('etats.notes');
        Route::put('exercices/{exercice}/notes/{code}', [EtatsController::class, 'enregistrerNote'])->name('etats.notes.update');
        require __DIR__.'/exports.php';

        Route::get('tva', [TvaController::class, 'index'])->name('tva.index');
        Route::post('tva/{periode}/liquider', [TvaController::class, 'liquider'])->name('tva.liquider');
        Route::post('taxes', [TvaController::class, 'storeTaxe'])->name('taxes.store');
        Route::put('taxes/{taxe}', [TvaController::class, 'updateTaxe'])->name('taxes.update');

        Route::get('declarations', [DeclarationController::class, 'index'])->name('declarations.index');

        Route::get('lettrage', [LettrageController::class, 'index'])->name('lettrage.index');
        Route::post('lettrage', [LettrageController::class, 'store'])->name('lettrage.store');
        Route::delete('lettrage/{compte}/{code}', [LettrageController::class, 'destroy'])->name('lettrage.destroy')->where('code', '[A-Z]{2,4}');

        Route::get('balance-agee', [BalanceAgeeController::class, 'index'])->name('balance-agee.index');
        Route::get('relances/{tiers}', [BalanceAgeeController::class, 'relance'])->name('relances.show');

        Route::get('releves/mobile-money', [MobileMoneyController::class, 'index'])->name('releves.mobile-money');
        Route::post('releves/mobile-money', [MobileMoneyController::class, 'store'])->name('releves.mobile-money.store');
        Route::post('releves/mobile-money/comptabiliser', [MobileMoneyController::class, 'comptabiliser'])->name('releves.mobile-money.comptabiliser');

        Route::get('imports', [ImportController::class, 'index'])->name('imports.index');
        Route::post('imports', [ImportController::class, 'store'])->name('imports.store');
        Route::get('imports/modele/{type}', [ImportController::class, 'modele'])->name('imports.modele');
        Route::get('imports/{import}', [ImportController::class, 'show'])->name('imports.show');
        Route::post('imports/{import}', [ImportController::class, 'importer'])->name('imports.importer');
        Route::delete('imports/{import}', [ImportController::class, 'destroy'])->name('imports.destroy');

        Route::get('rapprochement', [RapprochementController::class, 'index'])->name('rapprochement.index');
        Route::post('rapprochement', [RapprochementController::class, 'rapprocher'])->name('rapprochement.store');
        Route::post('rapprochement/releves', [RapprochementController::class, 'importer'])->name('rapprochement.importer');
        Route::post('rapprochement/propositions', [RapprochementController::class, 'accepter'])->name('rapprochement.accepter');
        Route::delete('rapprochement/releves/{releve}', [RapprochementController::class, 'supprimerReleve'])->name('rapprochement.releves.destroy');
        Route::delete('rapprochement/{rapprochement}', [RapprochementController::class, 'defaire'])->name('rapprochement.destroy');

        Route::get('budget', [BudgetController::class, 'index'])->name('budget.index');
        Route::post('budget', [BudgetController::class, 'store'])->name('budget.store');
        Route::delete('budget/{exercice}/{compte}', [BudgetController::class, 'destroy'])->name('budget.destroy');
        Route::post('budget/{exercice}/reprendre', [BudgetController::class, 'reprendre'])->name('budget.reprendre');

        Route::get('tresorerie', [TresorerieController::class, 'index'])->name('tresorerie.index');

        Route::get('immobilisations', [ImmobilisationController::class, 'index'])->name('immobilisations.index');
        Route::get('immobilisations/create', [ImmobilisationController::class, 'create'])->name('immobilisations.create');
        Route::post('immobilisations', [ImmobilisationController::class, 'store'])->name('immobilisations.store');
        Route::get('immobilisations/{immobilisation}', [ImmobilisationController::class, 'show'])->name('immobilisations.show');
        Route::get('immobilisations/{immobilisation}/edit', [ImmobilisationController::class, 'edit'])->name('immobilisations.edit');
        Route::put('immobilisations/{immobilisation}', [ImmobilisationController::class, 'update'])->name('immobilisations.update');
        Route::delete('immobilisations/{immobilisation}', [ImmobilisationController::class, 'destroy'])->name('immobilisations.destroy');
        Route::post('immobilisations/{immobilisation}/sortie', [ImmobilisationController::class, 'sortir'])->name('immobilisations.sortir');
        Route::post('exercices/{exercice}/dotations', [ImmobilisationController::class, 'dotations'])->name('immobilisations.dotations');

        Route::get('plans-analytiques', [AnalytiqueController::class, 'index'])->name('plans-analytiques.index');
        Route::post('plans-analytiques', [AnalytiqueController::class, 'storePlan'])->name('plans-analytiques.store');
        Route::put('plans-analytiques/{plan}', [AnalytiqueController::class, 'updatePlan'])->name('plans-analytiques.update');
        Route::delete('plans-analytiques/{plan}', [AnalytiqueController::class, 'destroyPlan'])->name('plans-analytiques.destroy');
        Route::post('plans-analytiques/{plan}/sections', [AnalytiqueController::class, 'storeSection'])->name('plans-analytiques.sections.store');
        Route::put('sections-analytiques/{section}', [AnalytiqueController::class, 'updateSection'])->name('sections-analytiques.update');
        Route::delete('sections-analytiques/{section}', [AnalytiqueController::class, 'destroySection'])->name('sections-analytiques.destroy');
        Route::put('lignes-ecriture/{ligne}/ventilation', [AnalytiqueController::class, 'ventiler'])->name('lignes-ecriture.ventiler');
        Route::get('balance-analytique', [AnalytiqueController::class, 'balance'])->name('balance-analytique');
        Route::get('grand-livre-analytique', [AnalytiqueController::class, 'grandLivre'])->name('grand-livre-analytique');

        Route::get('piste-audit', [AuditController::class, 'index'])->name('audit.index');
        Route::get('piste-audit/export', [AuditController::class, 'exporter'])->name('audit.export');

        Route::post('ecritures/{ecriture}/contrepasser', [EcritureController::class, 'contrepasser'])->name('ecritures.contrepasser');
    });
});

require __DIR__.'/settings.php';
require __DIR__.'/ventes.php';
