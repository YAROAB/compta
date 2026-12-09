<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('taxes', function (Blueprint $table) {
            // normal, reduit ou exonere (taux 0, base déclarée sans TVA).
            $table->string('categorie', 20)->default('normal')->after('taux');
            // Période d'application du taux (loi de finances).
            $table->date('date_debut')->nullable()->after('categorie');
            $table->date('date_fin')->nullable()->after('date_debut');
            // Texte applicable : article du CGI, loi de finances…
            $table->string('reference_legale', 150)->nullable()->after('date_fin');
        });

        DB::table('taxes')->where('taux', 0)->update(['categorie' => 'exonere']);
        DB::table('taxes')->where('taux', '>', 0)->where('taux', '<', 19)->update(['categorie' => 'reduit']);
    }

    public function down(): void
    {
        Schema::table('taxes', function (Blueprint $table) {
            $table->dropColumn(['categorie', 'date_debut', 'date_fin', 'reference_legale']);
        });
    }
};
