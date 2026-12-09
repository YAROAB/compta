<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('taxes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organisation_id')->constrained()->cascadeOnDelete();
            $table->string('code', 10);
            $table->string('libelle', 100);
            $table->decimal('taux', 5, 2);
            // TVA facturée (ventes) et TVA récupérable (achats).
            $table->foreignId('compte_collecte_id')->nullable()->constrained('comptes')->restrictOnDelete();
            $table->foreignId('compte_deductible_id')->nullable()->constrained('comptes')->restrictOnDelete();
            $table->boolean('actif')->default(true);
            $table->timestamps();

            $table->unique(['organisation_id', 'code']);
        });

        Schema::table('lignes_ecriture', function (Blueprint $table) {
            // Sur une ligne de TVA : le code appliqué et la base hors taxe.
            $table->foreignId('taxe_id')->nullable()->after('tiers_id')->constrained('taxes')->restrictOnDelete();
            $table->decimal('base_taxe', 18, 2)->nullable()->after('credit');
        });

        Schema::table('ecritures', function (Blueprint $table) {
            // Écritures générées par l'application, ex. liquidation_tva.
            $table->string('nature', 30)->nullable()->after('statut');
            $table->string('cle_nature', 30)->nullable()->after('nature');
            $table->unique(['organisation_id', 'nature', 'cle_nature']);
        });

        if (DB::getDriverName() === 'pgsql') {
            // La TVA et sa base font partie des données intangibles.
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION lignes_intangibles() RETURNS trigger AS $$
                DECLARE
                    piece_id bigint := COALESCE(OLD.ecriture_id, NEW.ecriture_id);
                BEGIN
                    IF EXISTS (SELECT 1 FROM ecritures WHERE id = piece_id AND statut = 'validee') THEN
                        IF TG_OP <> 'UPDATE' OR (
                            NEW.ecriture_id, NEW.compte_id, NEW.tiers_id, NEW.taxe_id, NEW.debit, NEW.credit, NEW.base_taxe, NEW.libelle, NEW.ordre
                        ) IS DISTINCT FROM (
                            OLD.ecriture_id, OLD.compte_id, OLD.tiers_id, OLD.taxe_id, OLD.debit, OLD.credit, OLD.base_taxe, OLD.libelle, OLD.ordre
                        ) THEN
                            RAISE EXCEPTION 'Ligne d''une écriture validée : modification interdite';
                        END IF;
                    END IF;
                    RETURN COALESCE(NEW, OLD);
                END $$ LANGUAGE plpgsql;
                SQL);
        }
    }

    public function down(): void
    {
        Schema::table('ecritures', function (Blueprint $table) {
            $table->dropUnique(['organisation_id', 'nature', 'cle_nature']);
            $table->dropColumn(['nature', 'cle_nature']);
        });

        Schema::table('lignes_ecriture', function (Blueprint $table) {
            $table->dropConstrainedForeignId('taxe_id');
            $table->dropColumn('base_taxe');
        });

        Schema::dropIfExists('taxes');
    }
};
