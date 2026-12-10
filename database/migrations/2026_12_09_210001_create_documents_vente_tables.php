<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Devis et factures de vente. Une facture émise reçoit un numéro
        // définitif et génère son écriture au journal des ventes.
        Schema::create('documents_vente', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10);
            $table->string('statut', 15);
            // Numéro attribué à la création (devis) ou à l'émission (facture).
            $table->string('numero', 20)->nullable();
            $table->foreignId('tiers_id')->constrained('tiers')->restrictOnDelete();
            $table->date('date');
            // Échéance de paiement (facture) ou fin de validité (devis).
            $table->date('date_echeance')->nullable();
            $table->string('objet')->nullable();
            $table->text('notes')->nullable();
            $table->decimal('total_ht', 18, 2)->default(0);
            $table->decimal('total_tva', 18, 2)->default(0);
            $table->decimal('total_ttc', 18, 2)->default(0);
            $table->foreignId('devis_id')->nullable()->constrained('documents_vente')->nullOnDelete();
            $table->foreignId('ecriture_id')->nullable()->constrained('ecritures')->nullOnDelete();
            $table->foreignId('cree_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('emis_le')->nullable();
            $table->timestamps();

            $table->unique(['organisation_id', 'type', 'numero']);
            $table->index(['organisation_id', 'type', 'date']);
        });

        Schema::create('lignes_document_vente', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_vente_id')->constrained('documents_vente')->cascadeOnDelete();
            $table->unsignedSmallInteger('ordre');
            $table->string('designation');
            $table->decimal('quantite', 12, 3);
            $table->decimal('prix_unitaire', 18, 2);
            $table->foreignId('taxe_id')->nullable()->constrained('taxes')->restrictOnDelete();
            $table->foreignId('compte_id')->constrained('comptes')->restrictOnDelete();
            $table->decimal('montant_ht', 18, 2);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lignes_document_vente');
        Schema::dropIfExists('documents_vente');
    }
};
