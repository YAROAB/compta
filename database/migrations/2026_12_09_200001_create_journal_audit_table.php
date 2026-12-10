<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Piste d'audit : qui a fait quoi, quand, sur quel objet. Table en
        // ajout seul : un trigger refuse toute modification ou suppression,
        // et chaque ligne porte une empreinte chaînée à la précédente de
        // l'organisation pour détecter une altération faite hors application.
        Schema::create('journal_audit', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->restrictOnDelete();
            // Pas de clé étrangère : la suppression d'un utilisateur ne doit
            // pas réécrire la trace. Son nom est conservé à la date de l'action.
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('utilisateur')->nullable();
            $table->string('action', 40);
            $table->string('objet_type', 40)->nullable();
            $table->unsignedBigInteger('objet_id')->nullable();
            $table->string('description', 500);
            $table->jsonb('details')->nullable();
            $table->string('ip', 45)->nullable();
            $table->char('empreinte', 64);
            $table->timestamp('created_at');

            $table->index(['organisation_id', 'created_at']);
            $table->index(['organisation_id', 'objet_type', 'objet_id']);
        });

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION journal_audit_inalterable() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'La piste d''audit ne se modifie pas et ne se supprime pas.';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER journal_audit_inalterable BEFORE UPDATE OR DELETE ON journal_audit
            FOR EACH ROW EXECUTE FUNCTION journal_audit_inalterable();

            CREATE TRIGGER journal_audit_sans_vidage BEFORE TRUNCATE ON journal_audit
            FOR EACH STATEMENT EXECUTE FUNCTION journal_audit_inalterable();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_audit');
        DB::unprepared('DROP FUNCTION IF EXISTS journal_audit_inalterable();');
    }
};
