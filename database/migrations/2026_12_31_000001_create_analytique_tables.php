<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Un plan analytique est un axe d'analyse (centres de coût, activités,
        // agences…) ; ses sections sont les valeurs possibles sur cet axe.
        Schema::create('plans_analytiques', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->string('code', 10);
            $table->string('intitule', 100);
            $table->boolean('actif')->default(true);
            $table->timestamps();

            $table->unique(['organisation_id', 'code']);
        });

        Schema::create('sections_analytiques', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_analytique_id')->constrained('plans_analytiques')->cascadeOnDelete();
            $table->string('code', 20);
            $table->string('intitule', 100);
            $table->boolean('actif')->default(true);
            $table->timestamps();

            $table->unique(['plan_analytique_id', 'code']);
        });

        // Part d'une ligne d'écriture affectée à une section. Table à part :
        // la ventilation reste modifiable après validation, comme le lettrage.
        Schema::create('ventilations_analytiques', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ligne_ecriture_id')->constrained('lignes_ecriture')->cascadeOnDelete();
            $table->foreignId('section_analytique_id')->constrained('sections_analytiques')->restrictOnDelete();
            $table->decimal('montant', 18, 2);
            $table->timestamps();

            $table->unique(['ligne_ecriture_id', 'section_analytique_id']);
            $table->index('section_analytique_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ventilations_analytiques');
        Schema::dropIfExists('sections_analytiques');
        Schema::dropIfExists('plans_analytiques');
    }
};
