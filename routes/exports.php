<?php

use App\Http\Controllers\Comptabilite\ExportController;
use Illuminate\Support\Facades\Route;

/*
 * Exports Excel et PDF des états. Inclus dans le groupe authentifié avec
 * organisation sélectionnée (routes/web.php).
 */
Route::prefix('exports')->name('exports.')->controller(ExportController::class)
    ->where(['format' => 'xlsx|pdf'])
    ->group(function () {
        Route::get('balance.{format}', 'balance')->name('balance');
        Route::get('grand-livre.{format}', 'grandLivre')->name('grand-livre');
        Route::get('journal.{format}', 'journal')->name('journal');
        Route::get('etats-financiers.{format}', 'etatsFinanciers')->name('etats-financiers');
        Route::get('recettes-depenses.{format}', 'recettesDepenses')->name('recettes-depenses');
        Route::get('projets/{projet}.{format}', 'projet')->name('projet');
    });
