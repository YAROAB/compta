<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Modèle d'écriture réutilisable ; avec une périodicité, il devient un
        // abonnement (loyer, salaires, électricité) généré au brouillard.
        Schema::create('modeles_ecriture', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('journal_id')->constrained('journaux')->restrictOnDelete();
            $table->string('nom', 100);
            $table->string('libelle', 255);
            $table->string('reference', 50)->nullable();
            $table->string('periodicite', 20)->nullable();
            // Jour du mois visé (1 à 31), ramené au dernier jour des mois courts.
            $table->unsignedTinyInteger('jour')->nullable();
            $table->date('prochaine_echeance')->nullable();
            $table->date('date_fin')->nullable();
            $table->boolean('actif')->default(true);
            $table->foreignId('cree_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['organisation_id', 'nom']);
        });

        Schema::create('lignes_modele_ecriture', function (Blueprint $table) {
            $table->id();
            $table->foreignId('modele_ecriture_id')->constrained('modeles_ecriture')->cascadeOnDelete();
            $table->unsignedSmallInteger('ordre');
            $table->foreignId('compte_id')->constrained()->restrictOnDelete();
            $table->foreignId('tiers_id')->nullable()->constrained('tiers')->restrictOnDelete();
            $table->foreignId('taxe_id')->nullable()->constrained('taxes')->restrictOnDelete();
            $table->decimal('base_taxe', 18, 2)->nullable();
            $table->foreignId('projet_id')->nullable()->constrained('projets')->restrictOnDelete();
            $table->foreignId('ligne_budgetaire_id')->nullable()->constrained('lignes_budgetaires')->restrictOnDelete();
            $table->string('libelle', 255)->nullable();
            $table->decimal('debit', 18, 2)->default(0);
            $table->decimal('credit', 18, 2)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lignes_modele_ecriture');
        Schema::dropIfExists('modeles_ecriture');
    }
};
