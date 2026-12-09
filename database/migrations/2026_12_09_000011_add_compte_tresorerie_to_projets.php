<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projets', function (Blueprint $table) {
            // Compte bancaire (ou de caisse) dédié au projet, pour le
            // tableau de réconciliation de trésorerie.
            $table->foreignId('compte_tresorerie_id')->nullable()->after('convention')->constrained('comptes')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('projets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('compte_tresorerie_id');
        });
    }
};
