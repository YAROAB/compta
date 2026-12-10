<?php

use App\Http\Controllers\Comptabilite\VenteController;
use App\Http\Middleware\EnsureOrganisationSelected;
use Illuminate\Support\Facades\Route;

// Devis et factures de vente.
Route::middleware(['auth', 'verified', EnsureOrganisationSelected::class])->group(function () {
    Route::get('ventes', [VenteController::class, 'index'])->name('ventes.index');
    Route::get('ventes/create', [VenteController::class, 'create'])->name('ventes.create');
    Route::post('ventes', [VenteController::class, 'store'])->name('ventes.store');
    Route::get('ventes/{document}', [VenteController::class, 'show'])->name('ventes.show');
    Route::get('ventes/{document}/edit', [VenteController::class, 'edit'])->name('ventes.edit');
    Route::put('ventes/{document}', [VenteController::class, 'update'])->name('ventes.update');
    Route::delete('ventes/{document}', [VenteController::class, 'destroy'])->name('ventes.destroy');
    Route::post('ventes/{document}/emettre', [VenteController::class, 'emettre'])->name('ventes.emettre');
    Route::post('ventes/{document}/transformer', [VenteController::class, 'transformer'])->name('ventes.transformer');
    Route::get('ventes/{document}/pdf', [VenteController::class, 'pdf'])->name('ventes.pdf');
});
