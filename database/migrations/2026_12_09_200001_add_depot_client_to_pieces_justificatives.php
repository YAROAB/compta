<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pieces_justificatives', function (Blueprint $table) {
            $table->string('origine', 20)->default('cabinet')->after('user_id');
            $table->string('commentaire', 500)->nullable()->after('nom_original');
            $table->timestamp('ecartee_le')->nullable();
            $table->string('motif_ecart', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pieces_justificatives', function (Blueprint $table) {
            $table->dropColumn(['origine', 'commentaire', 'ecartee_le', 'motif_ecart']);
        });
    }
};
