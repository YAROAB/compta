<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Registre des immobilisations et dotations aux amortissements comptabilisées.
 * Le plan d'amortissement se recalcule à partir de la fiche ; la table des
 * dotations mémorise ce qui a déjà été passé en écriture, exercice par exercice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('immobilisations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->string('code', 30);
            $table->string('libelle');
            $table->string('localisation')->nullable();
            $table->foreignId('compte_id')->constrained('comptes');
            $table->foreignId('compte_amortissement_id')->nullable()->constrained('comptes');
            $table->foreignId('compte_dotation_id')->nullable()->constrained('comptes');
            $table->date('date_acquisition');
            $table->date('date_mise_en_service');
            $table->decimal('valeur_origine', 18, 2);
            $table->decimal('valeur_residuelle', 18, 2)->default(0);
            $table->string('mode', 20);
            $table->unsignedSmallInteger('duree')->nullable();
            $table->date('date_sortie')->nullable();
            $table->string('motif_sortie', 20)->nullable();
            $table->decimal('prix_cession', 18, 2)->nullable();
            // Supprimer le brouillard de sortie remet le bien en service.
            $table->foreignId('ecriture_sortie_id')->nullable()->constrained('ecritures')->nullOnDelete();
            $table->timestamps();

            $table->unique(['organisation_id', 'code']);
        });

        Schema::create('dotations_amortissement', function (Blueprint $table) {
            $table->id();
            $table->foreignId('immobilisation_id')->constrained()->cascadeOnDelete();
            // Supprimer le brouillard supprime la dotation : elle sera proposée à nouveau.
            $table->foreignId('ecriture_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exercice_id')->constrained();
            $table->decimal('montant', 18, 2);
            $table->timestamps();

            $table->index(['immobilisation_id', 'exercice_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dotations_amortissement');
        Schema::dropIfExists('immobilisations');
    }
};
