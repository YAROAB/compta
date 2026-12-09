<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Notes annexes rédigées (texte libre), par exercice.
        Schema::create('notes_annexes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exercice_id')->constrained()->cascadeOnDelete();
            $table->string('code', 10);
            $table->text('contenu');
            $table->timestamps();

            $table->unique(['exercice_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notes_annexes');
    }
};
