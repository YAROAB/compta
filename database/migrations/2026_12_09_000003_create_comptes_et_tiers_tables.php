<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comptes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('comptes')->nullOnDelete();
            $table->string('numero', 12);
            $table->string('libelle');
            $table->unsignedTinyInteger('classe');
            $table->string('type', 20);
            $table->boolean('lettrable')->default(false);
            $table->boolean('regroupement')->default(false)->comment('Compte de regroupement : aucune saisie directe');
            $table->boolean('actif')->default(true);
            $table->boolean('personnalise')->default(false)->comment("Créé par l'organisation, hors plan de référence");
            $table->timestamps();

            $table->unique(['organisation_id', 'numero']);
            $table->index(['organisation_id', 'classe']);
        });

        Schema::create('tiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('compte_id')->constrained('comptes')->restrictOnDelete()->comment('Compte collectif');
            $table->string('type', 20);
            $table->string('code', 20);
            $table->string('nom');
            $table->string('nif', 50)->nullable();
            $table->string('rccm', 50)->nullable();
            $table->string('telephone', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('adresse')->nullable();
            $table->string('ville', 100)->nullable();
            $table->boolean('actif')->default(true);
            $table->timestamps();

            $table->unique(['organisation_id', 'code']);
            $table->index(['organisation_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tiers');
        Schema::dropIfExists('comptes');
    }
};
