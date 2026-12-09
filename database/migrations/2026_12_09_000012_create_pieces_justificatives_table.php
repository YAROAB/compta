<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pieces_justificatives', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('ecriture_id')->nullable()->constrained('ecritures')->nullOnDelete();
            $table->string('chemin');
            $table->string('nom_original');
            $table->string('mime', 100);
            $table->unsignedInteger('taille');
            $table->text('texte')->nullable();
            $table->json('analyse')->nullable();
            $table->timestamps();

            $table->index(['organisation_id', 'ecriture_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pieces_justificatives');
    }
};
