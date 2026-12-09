<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('intitule');
            $table->string('bailleur')->nullable();
            $table->string('convention', 100)->nullable()->comment('Référence de la convention de financement');
            $table->date('date_debut');
            $table->date('date_fin');
            $table->boolean('actif')->default(true);
            $table->timestamps();

            $table->unique(['organisation_id', 'code']);
        });

        Schema::create('lignes_budgetaires', function (Blueprint $table) {
            $table->id();
            $table->foreignId('projet_id')->constrained()->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('libelle');
            $table->decimal('montant', 18, 2)->default(0)->comment('Budget prévu sur toute la durée du projet');
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->timestamps();

            $table->unique(['projet_id', 'code']);
        });

        Schema::table('lignes_ecriture', function (Blueprint $table) {
            // Imputation analytique : modifiable après validation, comme le lettrage.
            $table->foreignId('projet_id')->nullable()->after('taxe_id')->constrained()->restrictOnDelete();
            $table->foreignId('ligne_budgetaire_id')->nullable()->after('projet_id')->constrained('lignes_budgetaires')->restrictOnDelete();
            $table->index(['projet_id', 'ligne_budgetaire_id']);
        });
    }

    public function down(): void
    {
        Schema::table('lignes_ecriture', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ligne_budgetaire_id');
            $table->dropConstrainedForeignId('projet_id');
        });

        Schema::dropIfExists('lignes_budgetaires');
        Schema::dropIfExists('projets');
    }
};
