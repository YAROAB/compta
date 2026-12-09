<?php

namespace Tests\Feature\Comptabilite;

use App\Actions\Comptabilite\ChargerPlanComptable;
use App\Actions\Comptabilite\CreerExercice;
use App\Actions\Comptabilite\CreerJournauxParDefaut;
use App\Enums\RoleOrganisation;
use App\Enums\StatutPiece;
use App\Models\Ecriture;
use App\Models\Exercice;
use App\Models\Organisation;
use App\Models\User;
use App\Queries\TableauDeBordDossiers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TableauDeBordDossiersTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-15 09:00'));
        $this->user = User::factory()->create();
    }

    private function dossier(array $attributs = [], bool $sycebnl = false): Organisation
    {
        $factory = Organisation::factory()->avecMembre($this->user);
        $organisation = ($sycebnl ? $factory->sycebnl() : $factory)->create($attributs);
        app(ChargerPlanComptable::class)->handle($organisation);
        app(CreerJournauxParDefaut::class)->handle($organisation);

        return $organisation;
    }

    private function exercice(Organisation $organisation, string $annee): Exercice
    {
        return app(CreerExercice::class)->handle($organisation, $annee, Carbon::parse("{$annee}-01-01"), Carbon::parse("{$annee}-12-31"));
    }

    private function ecriture(Organisation $organisation, Exercice $exercice, string $date, StatutPiece $statut, string $creeLe, array $attributs = []): void
    {
        DB::table('ecritures')->insert([
            'organisation_id' => $organisation->id,
            'exercice_id' => $exercice->id,
            'periode_id' => $exercice->periodes()->whereDate('date_debut', '<=', $date)->whereDate('date_fin', '>=', $date)->value('id'),
            'journal_id' => $organisation->journaux()->value('id'),
            'date' => $date,
            'libelle' => 'Test',
            'statut' => $statut->value,
            'numero' => $statut === StatutPiece::Validee ? DB::table('ecritures')->max('id') + 1 : null,
            'created_at' => $creeLe,
            'updated_at' => $creeLe,
            ...$attributs,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function ligne(Organisation $organisation): array
    {
        return collect(app(TableauDeBordDossiers::class)->handle($this->user))->firstWhere('id', $organisation->id);
    }

    public function test_la_page_liste_les_seuls_dossiers_de_l_utilisateur_les_plus_en_retard_d_abord(): void
    {
        $ajour = $this->dossier(['nom' => 'A jour', 'assujetti_tva' => false]);
        $exercice = $this->exercice($ajour, '2026');
        $this->ecriture($ajour, $exercice, '2026-12-01', StatutPiece::Validee, '2026-12-10');

        $enRetard = $this->dossier(['nom' => 'Zinder Négoce', 'assujetti_tva' => false]);
        $exercice = $this->exercice($enRetard, '2026');
        $this->ecriture($enRetard, $exercice, '2026-06-01', StatutPiece::Validee, '2026-06-02');

        Organisation::factory()->create(['nom' => 'Autre cabinet']);

        $this->actingAs($this->user)->get(route('dossiers.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dossiers/Index')
                ->has('dossiers', 2)
                ->where('dossiers.0.nom', 'Zinder Négoce')
                ->where('dossiers.0.niveau', 'retard')
                ->where('dossiers.0.alertes.0.message', 'Aucune saisie depuis le 02/06/2026')
                ->where('dossiers.1.nom', 'A jour')
                ->where('dossiers.1.niveau', 'a_jour')
                ->where('synthese.total', 2)
                ->where('synthese.retard', 1));
    }

    public function test_la_page_est_accessible_sans_organisation_courante_et_refusee_aux_invites(): void
    {
        $this->get(route('dossiers.index'))->assertRedirect(route('login'));

        $this->actingAs($this->user)->get(route('dossiers.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('dossiers', 0)->where('courante', null));
    }

    public function test_les_brouillards_anciens_sont_en_retard(): void
    {
        $organisation = $this->dossier(['assujetti_tva' => false]);
        $exercice = $this->exercice($organisation, '2026');
        $this->ecriture($organisation, $exercice, '2026-10-05', StatutPiece::Brouillard, '2026-12-14');
        $this->ecriture($organisation, $exercice, '2026-12-10', StatutPiece::Brouillard, '2026-12-14');

        $ligne = $this->ligne($organisation);

        $this->assertSame(['nombre' => 2, 'plus_ancien' => '2026-10-05'], $ligne['brouillard']);
        $this->assertSame('retard', $ligne['niveau']);
        $this->assertSame('2 écritures au brouillard, la plus ancienne du 05/10/2026', $ligne['alertes'][0]['message']);
    }

    public function test_la_tva_du_mois_precedent_est_en_retard_apres_l_echeance_et_disparait_une_fois_liquidee(): void
    {
        $organisation = $this->dossier();
        $exercice = $this->exercice($organisation, '2026');
        $this->ecriture($organisation, $exercice, '2026-12-01', StatutPiece::Validee, '2026-12-14');

        $ligne = $this->ligne($organisation);
        $this->assertSame(['mois' => 'Novembre 2026', 'echeance' => '2026-12-10', 'statut' => 'a_faire'], $ligne['tva']);
        $this->assertSame('retard', $ligne['niveau']);
        $this->assertSame(['type' => 'tva', 'libelle' => 'TVA Novembre 2026', 'date' => '2026-12-10', 'jours' => -5, 'niveau' => 'retard'], $ligne['echeances'][0]);

        $this->ecriture($organisation, $exercice, '2026-11-30', StatutPiece::Validee, '2026-12-14', [
            'nature' => Ecriture::NATURE_LIQUIDATION_TVA,
            'cle_nature' => '2026-11',
        ]);

        $ligne = $this->ligne($organisation);
        $this->assertSame('liquidee', $ligne['tva']['statut']);
        $this->assertSame([], $ligne['echeances']);
        $this->assertSame('a_jour', $ligne['niveau']);
    }

    public function test_avant_l_echeance_la_tva_est_a_surveiller(): void
    {
        $this->travelTo(Carbon::parse('2026-12-05'));
        $organisation = $this->dossier();
        $exercice = $this->exercice($organisation, '2026');
        $this->ecriture($organisation, $exercice, '2026-12-01', StatutPiece::Validee, '2026-12-04');

        $ligne = $this->ligne($organisation);

        $this->assertSame('attention', $ligne['niveau']);
        $this->assertSame(5, $ligne['echeances'][0]['jours']);
    }

    public function test_un_exercice_termine_non_cloture_donne_l_echeance_des_etats_financiers(): void
    {
        $this->travelTo(Carbon::parse('2026-02-15'));
        $organisation = $this->dossier(['assujetti_tva' => false], sycebnl: true);
        $this->exercice($organisation, '2025');
        $exercice = $this->exercice($organisation, '2026');
        $this->ecriture($organisation, $exercice, '2026-02-01', StatutPiece::Validee, '2026-02-10');

        $ligne = $this->ligne($organisation);

        $this->assertSame('SYCEBNL (associations, ONG, fondations)', $ligne['referentiel']);
        $this->assertSame('attention', $ligne['niveau']);
        $this->assertSame('Exercice 2025 terminé, non clôturé', $ligne['alertes'][0]['message']);
        $this->assertSame('2026-04-30', $ligne['echeances'][0]['date']);
        $this->assertSame('2026', $ligne['exercice']['libelle']);
    }

    public function test_l_echeance_des_etats_financiers_depassee_met_le_dossier_en_retard(): void
    {
        $organisation = $this->dossier(['assujetti_tva' => false]);
        $this->exercice($organisation, '2025');
        $exercice = $this->exercice($organisation, '2026');
        $this->ecriture($organisation, $exercice, '2026-12-01', StatutPiece::Validee, '2026-12-14');

        $ligne = $this->ligne($organisation);

        $this->assertSame('retard', $ligne['niveau']);
        $this->assertSame('Exercice 2025 terminé, non clôturé (échéance dépassée)', $ligne['alertes'][0]['message']);
    }

    public function test_le_rapprochement_signale_les_lignes_de_releve_non_rapprochees_et_un_releve_ancien(): void
    {
        $organisation = $this->dossier(['assujetti_tva' => false]);
        $exercice = $this->exercice($organisation, '2026');
        $this->ecriture($organisation, $exercice, '2026-12-01', StatutPiece::Validee, '2026-12-14');
        $banque = $organisation->comptes()->where('numero', 'like', '52%')->where('regroupement', false)->value('id');

        $releve = DB::table('releves')->insertGetId([
            'organisation_id' => $organisation->id, 'compte_id' => $banque, 'source' => 'banque',
            'date_debut' => '2026-09-01', 'date_fin' => '2026-09-30', 'nombre_lignes' => 2,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach (['a', 'b'] as $empreinte) {
            DB::table('lignes_releve')->insert([
                'organisation_id' => $organisation->id, 'compte_id' => $banque, 'releve_id' => $releve,
                'date' => '2026-09-10', 'libelle' => 'VIR', 'montant' => 1000, 'empreinte' => $empreinte,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $ligne = $this->ligne($organisation);

        $this->assertSame(['dernier_releve' => '2026-09-30', 'non_rapprochees' => 2], $ligne['rapprochement']);
        $this->assertSame('retard', $ligne['niveau']);
        $this->assertSame(
            ['Dernier relevé au 30/09/2026', '2 lignes de relevé à rapprocher'],
            array_column($ligne['alertes'], 'message'),
        );
    }

    public function test_un_lecteur_voit_aussi_ses_dossiers(): void
    {
        Organisation::factory()->avecMembre($this->user, RoleOrganisation::Lecteur)->create(['assujetti_tva' => false]);

        $dossiers = app(TableauDeBordDossiers::class)->handle($this->user);

        $this->assertCount(1, $dossiers);
        $this->assertSame('Lecteur', $dossiers[0]['role']);
        $this->assertSame(['Aucune écriture saisie', 'Aucun exercice ouvert'], array_column($dossiers[0]['alertes'], 'message'));
    }
}
