<?php

use App\Http\Controllers\Comptabilite\CompteController;
use App\Http\Controllers\Comptabilite\DashboardController;
use App\Http\Controllers\Comptabilite\ExerciceController;
use App\Http\Controllers\Comptabilite\OrganisationController;
use App\Http\Controllers\Comptabilite\TiersController;
use App\Http\Middleware\EnsureOrganisationSelected;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('organisations', [OrganisationController::class, 'index'])->name('organisations.index');
    Route::get('organisations/create', [OrganisationController::class, 'create'])->name('organisations.create');
    Route::post('organisations', [OrganisationController::class, 'store'])->name('organisations.store');
    Route::get('organisations/{organisation}/edit', [OrganisationController::class, 'edit'])->name('organisations.edit');
    Route::put('organisations/{organisation}', [OrganisationController::class, 'update'])->name('organisations.update');
    Route::post('organisations/{organisation}/switch', [OrganisationController::class, 'switch'])->name('organisations.switch');

    Route::middleware(EnsureOrganisationSelected::class)->group(function () {
        Route::get('dashboard', DashboardController::class)->name('dashboard');

        Route::get('exercices', [ExerciceController::class, 'index'])->name('exercices.index');
        Route::post('exercices', [ExerciceController::class, 'store'])->name('exercices.store');
        Route::get('exercices/{exercice}', [ExerciceController::class, 'show'])->name('exercices.show');

        Route::get('comptes', [CompteController::class, 'index'])->name('comptes.index');
        Route::post('comptes', [CompteController::class, 'store'])->name('comptes.store');
        Route::put('comptes/{compte}', [CompteController::class, 'update'])->name('comptes.update');
        Route::delete('comptes/{compte}', [CompteController::class, 'destroy'])->name('comptes.destroy');

        Route::get('tiers', [TiersController::class, 'index'])->name('tiers.index');
        Route::get('tiers/create', [TiersController::class, 'create'])->name('tiers.create');
        Route::post('tiers', [TiersController::class, 'store'])->name('tiers.store');
        Route::get('tiers/{tiers}/edit', [TiersController::class, 'edit'])->name('tiers.edit');
        Route::put('tiers/{tiers}', [TiersController::class, 'update'])->name('tiers.update');
    });
});

require __DIR__.'/settings.php';
