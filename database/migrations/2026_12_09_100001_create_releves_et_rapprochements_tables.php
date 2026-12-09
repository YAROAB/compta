<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Relevés importés (banque, mobile money…) et rapprochement de leurs lignes
 * avec les lignes d'écriture du compte de trésorerie. Le lien est porté par
 * une table à part : les lignes d'écriture validées sont intangibles.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('releves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('compte_id')->constrained('comptes');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 50);
            $table->string('fichier')->nullable();
            $table->date('date_debut');
            $table->date('date_fin');
            // Solde de fin du relevé, du point de vue de l'organisation (+ = disponible).
            $table->decimal('solde_final', 18, 2)->nullable();
            $table->unsignedInteger('nombre_lignes')->default(0);
            $table->unsignedInteger('nombre_doublons')->default(0);
            $table->timestamps();

            $table->index(['organisation_id', 'compte_id', 'date_fin']);
        });

        Schema::create('rapprochements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('compte_id')->constrained('comptes');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('automatique')->default(false);
            $table->timestamps();
        });

        Schema::create('lignes_releve', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('compte_id')->constrained('comptes');
            $table->foreignId('releve_id')->constrained()->cascadeOnDelete();
            $table->foreignId('rapprochement_id')->nullable()->constrained()->nullOnDelete();
            $table->date('date');
            $table->string('libelle');
            $table->string('reference', 100)->nullable();
            // Signé : + entrée de fonds, - sortie (même sens que débit - crédit du compte).
            $table->decimal('montant', 18, 2);
            // Identifie l'opération pour ne pas l'importer deux fois.
            $table->string('empreinte', 64);
            $table->timestamps();

            $table->unique(['compte_id', 'empreinte']);
            $table->index(['compte_id', 'date']);
        });

        Schema::create('rapprochement_ligne_ecriture', function (Blueprint $table) {
            $table->foreignId('rapprochement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ligne_ecriture_id')->unique()->constrained('lignes_ecriture');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rapprochement_ligne_ecriture');
        Schema::dropIfExists('lignes_releve');
        Schema::dropIfExists('rapprochements');
        Schema::dropIfExists('releves');
    }
};
