<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Budget de l'exercice par compte de charge ou de produit et par mois.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exercice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('periode_id')->constrained()->cascadeOnDelete();
            $table->foreignId('compte_id')->constrained('comptes')->restrictOnDelete();
            // Dans le sens du compte : charge prévue (classe 6) ou produit prévu (classe 7).
            $table->decimal('montant', 18, 2);
            $table->timestamps();

            $table->unique(['periode_id', 'compte_id']);
            $table->index(['exercice_id', 'compte_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE budgets ADD CONSTRAINT budgets_montant_check CHECK (montant > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('budgets');
    }
};
