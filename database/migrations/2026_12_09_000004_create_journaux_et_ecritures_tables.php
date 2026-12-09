<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journaux', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->string('code', 6);
            $table->string('libelle', 100);
            $table->string('type', 30);
            // Compte de banque ou de caisse d'un journal de trésorerie.
            $table->foreignId('compte_id')->nullable()->constrained('comptes')->restrictOnDelete();
            $table->boolean('actif')->default(true);
            $table->timestamps();

            $table->unique(['organisation_id', 'code']);
        });

        Schema::create('ecritures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exercice_id')->constrained()->restrictOnDelete();
            $table->foreignId('periode_id')->constrained()->restrictOnDelete();
            $table->foreignId('journal_id')->constrained('journaux')->restrictOnDelete();
            // Attribué à la validation, sans trou, par journal et par exercice.
            $table->unsignedInteger('numero')->nullable();
            $table->date('date');
            $table->string('reference', 50)->nullable();
            $table->string('libelle', 255);
            $table->decimal('montant', 18, 2)->default(0);
            $table->string('statut', 20)->default('brouillard');
            $table->foreignId('contrepassation_de_id')->nullable()->unique()->constrained('ecritures')->restrictOnDelete();
            $table->foreignId('cree_par')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('validee_par')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('validee_le')->nullable();
            $table->timestamps();

            $table->unique(['journal_id', 'exercice_id', 'numero']);
            $table->index(['organisation_id', 'date']);
        });

        Schema::create('lignes_ecriture', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ecriture_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('ordre');
            $table->foreignId('compte_id')->constrained()->restrictOnDelete();
            $table->foreignId('tiers_id')->nullable()->constrained('tiers')->restrictOnDelete();
            $table->string('libelle', 255)->nullable();
            $table->decimal('debit', 18, 2)->default(0);
            $table->decimal('credit', 18, 2)->default(0);
            $table->timestamps();

            $table->index('compte_id');
            $table->index('tiers_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE ecritures ADD CONSTRAINT ecritures_numero_check CHECK ((statut = 'validee') = (numero IS NOT NULL))");
            DB::statement('ALTER TABLE lignes_ecriture ADD CONSTRAINT lignes_montants_check CHECK (debit >= 0 AND credit >= 0 AND (debit = 0) <> (credit = 0))');

            // Intangibilité (art. 19 AUDCIF) : une écriture validée ne se
            // modifie ni ne se supprime, même en dehors de l'application.
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION ecritures_intangibles() RETURNS trigger AS $$
                BEGIN
                    IF TG_OP = 'DELETE' AND OLD.statut = 'validee' THEN
                        RAISE EXCEPTION 'Écriture validée % : suppression interdite', OLD.id;
                    END IF;
                    IF TG_OP = 'UPDATE' AND OLD.statut = 'validee' AND (
                        NEW.statut, NEW.numero, NEW.date, NEW.journal_id, NEW.exercice_id, NEW.periode_id, NEW.montant, NEW.libelle, NEW.reference
                    ) IS DISTINCT FROM (
                        OLD.statut, OLD.numero, OLD.date, OLD.journal_id, OLD.exercice_id, OLD.periode_id, OLD.montant, OLD.libelle, OLD.reference
                    ) THEN
                        RAISE EXCEPTION 'Écriture validée % : modification interdite', OLD.id;
                    END IF;
                    RETURN COALESCE(NEW, OLD);
                END $$ LANGUAGE plpgsql;

                CREATE TRIGGER ecritures_intangibles BEFORE UPDATE OR DELETE ON ecritures
                FOR EACH ROW EXECUTE FUNCTION ecritures_intangibles();

                CREATE OR REPLACE FUNCTION lignes_intangibles() RETURNS trigger AS $$
                DECLARE
                    piece_id bigint := COALESCE(OLD.ecriture_id, NEW.ecriture_id);
                BEGIN
                    IF EXISTS (SELECT 1 FROM ecritures WHERE id = piece_id AND statut = 'validee') THEN
                        -- Le lettrage pourra seul évoluer sur une ligne validée.
                        IF TG_OP <> 'UPDATE' OR (
                            NEW.ecriture_id, NEW.compte_id, NEW.tiers_id, NEW.debit, NEW.credit, NEW.libelle, NEW.ordre
                        ) IS DISTINCT FROM (
                            OLD.ecriture_id, OLD.compte_id, OLD.tiers_id, OLD.debit, OLD.credit, OLD.libelle, OLD.ordre
                        ) THEN
                            RAISE EXCEPTION 'Ligne d''une écriture validée : modification interdite';
                        END IF;
                    END IF;
                    RETURN COALESCE(NEW, OLD);
                END $$ LANGUAGE plpgsql;

                CREATE TRIGGER lignes_intangibles BEFORE INSERT OR UPDATE OR DELETE ON lignes_ecriture
                FOR EACH ROW EXECUTE FUNCTION lignes_intangibles();
                SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('lignes_ecriture');
        Schema::dropIfExists('ecritures');
        Schema::dropIfExists('journaux');

        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP FUNCTION IF EXISTS lignes_intangibles(); DROP FUNCTION IF EXISTS ecritures_intangibles();');
        }
    }
};
