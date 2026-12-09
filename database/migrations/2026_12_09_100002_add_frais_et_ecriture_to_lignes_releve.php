<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Relevés mobile money : une ligne peut être des frais de transaction (lus
 * dans une colonne à part) et peut avoir donné lieu à une écriture générée
 * au brouillard, pour ne pas la comptabiliser deux fois.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lignes_releve', function (Blueprint $table) {
            $table->boolean('frais')->default(false)->after('montant');
            $table->foreignId('ecriture_id')->nullable()->after('rapprochement_id')->constrained('ecritures')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('lignes_releve', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ecriture_id');
            $table->dropColumn('frais');
        });
    }
};
