<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exercices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->string('libelle', 100);
            $table->date('date_debut');
            $table->date('date_fin');
            $table->string('statut', 20)->default('ouvert');
            $table->timestamps();

            $table->unique(['organisation_id', 'date_debut']);
        });

        Schema::create('periodes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exercice_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('numero');
            $table->date('date_debut');
            $table->date('date_fin');
            $table->string('statut', 20)->default('ouverte');
            $table->timestamps();

            $table->unique(['exercice_id', 'numero']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE exercices ADD CONSTRAINT exercices_dates_check CHECK (date_fin > date_debut)');
            DB::statement('ALTER TABLE periodes ADD CONSTRAINT periodes_dates_check CHECK (date_fin >= date_debut)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('periodes');
        Schema::dropIfExists('exercices');
    }
};
