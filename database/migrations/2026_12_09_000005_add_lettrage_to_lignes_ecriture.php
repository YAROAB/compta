<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lignes_ecriture', function (Blueprint $table) {
            // Code commun aux lignes d'un même compte qui se soldent (AA, AB…).
            $table->string('lettrage', 4)->nullable()->after('credit');
            $table->timestamp('lettree_le')->nullable()->after('lettrage');

            $table->index(['compte_id', 'lettrage']);
        });
    }

    public function down(): void
    {
        Schema::table('lignes_ecriture', function (Blueprint $table) {
            $table->dropIndex(['compte_id', 'lettrage']);
            $table->dropColumn(['lettrage', 'lettree_le']);
        });
    }
};
