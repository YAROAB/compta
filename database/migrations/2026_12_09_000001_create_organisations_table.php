<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organisations', function (Blueprint $table) {
            $table->id();
            $table->string('nom');
            $table->string('sigle', 50)->nullable();
            $table->string('forme_juridique', 100)->nullable();
            $table->string('nif', 50)->nullable()->comment("Numéro d'identification fiscale");
            $table->string('rccm', 50)->nullable()->comment('Registre du commerce et du crédit mobilier');
            $table->string('adresse')->nullable();
            $table->string('ville', 100)->nullable();
            $table->char('pays', 2)->default('NE');
            $table->string('telephone', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('referentiel', 20);
            $table->string('systeme', 20)->default('normal');
            $table->string('regime_fiscal', 30)->nullable();
            $table->boolean('assujetti_tva')->default(true);
            $table->char('devise', 3)->default('XOF');
            $table->timestamps();
        });

        Schema::create('organisation_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20);
            $table->timestamps();

            $table->unique(['organisation_id', 'user_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('current_organisation_id')
                ->nullable()
                ->after('email')
                ->constrained('organisations')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('current_organisation_id');
        });

        Schema::dropIfExists('organisation_user');
        Schema::dropIfExists('organisations');
    }
};
