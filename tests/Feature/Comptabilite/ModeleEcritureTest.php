<?php

namespace Tests\Feature\Comptabilite;

use App\Actions\Comptabilite\ChargerPlanComptable;
use App\Actions\Comptabilite\CreerExercice;
use App\Actions\Comptabilite\CreerJournauxParDefaut;
use App\Enums\ActionAudit;
use App\Enums\RoleOrganisation;
use App\Enums\StatutPeriode;
use App\Enums\StatutPiece;
use App\Models\Ecriture;
use App\Models\ModeleEcriture;
use App\Models\Organisation;
use App\Models\TraceAudit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ModeleEcritureTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Organisation $organisation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-04-10 09:00'));
        $this->user = User::factory()->create();
        $this->preparer(Organisation::factory()->avecMembre($this->user)->create());
    }

    private function preparer(Organisation $organisation): void
    {
        $this->organisation = $organisation;
        app(ChargerPlanComptable::class)->handle($organisation);
        app(CreerJournauxParDefaut::class)->handle($organisation);
        app(CreerExercice::class)->handle($organisation, '2026', Carbon::parse('2026-01-01'), Carbon::parse('2026-12-31'));
    }

    private function compte(string $numero): int
    {
        return $this->organisation->comptes()->where('numero', $numero)->value('id');
    }

    /** Loyer de 150 000 payé par banque, saisi au brouillard. */
    private function loyer(): Ecriture
    {
        $this->actingAs($this->user)->post(route('ecritures.store'), [
            'journal_id' => $this->organisation->journaux()->where('code', 'BQ')->value('id'),
            'date' => '2026-01-31',
            'reference' => 'BAIL',
            'libelle' => 'Loyer du bureau',
            'lignes' => [
                ['compte_id' => $this->compte('6222'), 'debit' => '150000', 'credit' => ''],
                ['compte_id' => $this->compte('5211'), 'debit' => '', 'credit' => '150000'],
            ],
        ])->assertSessionHasNoErrors();

        return $this->organisation->ecritures()->latest('id')->firstOrFail();
    }

    private function abonnement(array $planning = []): ModeleEcriture
    {
        $this->actingAs($this->user)->post(route('modeles-ecriture.store', $this->loyer()), [
            'nom' => 'Loyer',
            'periodicite' => 'mensuelle',
            'prochaine_echeance' => '2026-01-31',
            ...$planning,
        ])->assertSessionHasNoErrors();

        return ModeleEcriture::where('organisation_id', $this->organisation->id)->latest('id')->firstOrFail();
    }

    private function generer(): void
    {
        $this->actingAs($this->user)->post(route('modeles-ecriture.generer'))->assertSessionHasNoErrors();
    }

    /**
     * @return list<string>
     */
    private function datesGenerees(): array
    {
        return $this->organisation->ecritures()->where('nature', ModeleEcriture::NATURE)
            ->orderBy('date')->pluck('date')->map->toDateString()->all();
    }

    public static function referentiels(): array
    {
        return ['SYSCOHADA' => [false], 'SYCEBNL' => [true]];
    }

    #[DataProvider('referentiels')]
    public function test_enregistrer_une_ecriture_comme_modele(bool $sycebnl): void
    {
        if ($sycebnl) {
            $this->preparer(Organisation::factory()->sycebnl()->avecMembre($this->user)->create());
        }

        $modele = $this->abonnement();

        $this->assertSame('Loyer du bureau', $modele->libelle);
        $this->assertSame(31, $modele->jour);
        $this->assertSame(['150000.00', '0.00'], $modele->lignes->pluck('debit')->all());

        $this->actingAs($this->user)->get(route('modeles-ecriture.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('modeles/Index')
                ->where('modeles.0.nom', 'Loyer')
                ->where('modeles.0.montant', '150000.00')
                ->where('modeles.0.du', true));
    }

    public function test_generer_rattrape_les_echeances_au_brouillard_sans_numero(): void
    {
        $this->abonnement();

        $this->generer();

        // Fin de mois : le 31 est ramené au 28 février et au 30 avril (mais avril
        // n'est pas encore échu au 10).
        $this->assertSame(['2026-01-31', '2026-02-28', '2026-03-31'], $this->datesGenerees());

        $generees = $this->organisation->ecritures()->where('nature', ModeleEcriture::NATURE)->get();
        $this->assertTrue($generees->every(fn (Ecriture $e) => $e->statut === StatutPiece::Brouillard && $e->numero === null));
        $this->assertSame('Loyer du bureau 02/2026', $generees[1]->libelle);
        $this->assertSame('150000.00', $generees[1]->montant);
        $this->assertSame(2, $generees[1]->lignes()->count());

        $modele = ModeleEcriture::firstOrFail();
        $this->assertSame('2026-04-30', $modele->prochaine_echeance->toDateString());
    }

    public function test_une_echeance_n_est_jamais_generee_deux_fois(): void
    {
        $this->abonnement();
        $this->generer();

        // Brouillard supprimé puis nouvelle génération : rien ne revient.
        $this->organisation->ecritures()->where('nature', ModeleEcriture::NATURE)->first()->delete();
        $this->generer();

        $this->assertCount(2, $this->datesGenerees());

        // Même en reculant l'échéance à la main, la clé d'échéance protège.
        ModeleEcriture::firstOrFail()->update(['prochaine_echeance' => '2026-02-28']);
        $this->generer();

        $this->assertCount(2, $this->datesGenerees());
        $this->assertSame('2026-04-30', ModeleEcriture::firstOrFail()->prochaine_echeance->toDateString());
    }

    public function test_la_validation_numerote_sans_trou(): void
    {
        $this->abonnement();
        $this->generer();

        foreach ($this->organisation->ecritures()->where('nature', ModeleEcriture::NATURE)->orderBy('date')->get() as $e) {
            $this->actingAs($this->user)->post(route('ecritures.valider', $e))->assertSessionHasNoErrors();
        }

        // L'écriture source (brouillard) n'a pas de numéro ; les trois générées
        // prennent 1, 2, 3 dans le journal de banque.
        $this->assertSame([1, 2, 3], $this->organisation->ecritures()->whereNotNull('numero')->orderBy('numero')->pluck('numero')->all());
    }

    public function test_un_mois_verrouille_arrete_la_generation(): void
    {
        $exercice = $this->organisation->exercices()->firstOrFail();
        $exercice->periodes()->whereDate('date_debut', '2026-02-01')->update(['statut' => StatutPeriode::Verrouillee]);
        $this->abonnement();

        $this->actingAs($this->user)->post(route('modeles-ecriture.generer'))->assertSessionHasErrors('generation');

        $this->assertSame(['2026-01-31'], $this->datesGenerees());
        $this->assertSame('2026-02-28', ModeleEcriture::firstOrFail()->prochaine_echeance->toDateString());
    }

    public function test_la_date_de_fin_et_l_inactivite_arretent_l_abonnement(): void
    {
        $this->abonnement(['date_fin' => '2026-02-28']);
        $this->generer();
        $this->assertSame(['2026-01-31', '2026-02-28'], $this->datesGenerees());
        $this->assertTrue(ModeleEcriture::firstOrFail()->estTermine());

        $trimestriel = $this->abonnement(['nom' => 'Assurance', 'periodicite' => 'trimestrielle', 'prochaine_echeance' => '2026-01-15', 'actif' => false]);
        $this->generer();
        $this->assertSame('2026-01-15', $trimestriel->fresh()->prochaine_echeance->toDateString());
    }

    public function test_la_commande_planifiee_genere_pour_chaque_organisation(): void
    {
        $this->abonnement(['periodicite' => 'trimestrielle']);

        $this->artisan('compta:generer-recurrentes', ['--date' => '2026-07-31'])->assertSuccessful();

        $this->assertSame(['2026-01-31', '2026-04-30', '2026-07-31'], $this->datesGenerees());
        $this->assertSame($this->user->id, $this->organisation->ecritures()->where('nature', ModeleEcriture::NATURE)->value('cree_par'));
    }

    public function test_chaque_echeance_generee_est_tracee_dans_la_piste_d_audit(): void
    {
        $this->abonnement();

        $this->generer();

        $traces = TraceAudit::where('organisation_id', $this->organisation->id)
            ->where('action', ActionAudit::EcritureCreee)->where('description', 'like', 'Écriture récurrente%')->orderBy('id')->get();
        $generees = $this->organisation->ecritures()->where('nature', ModeleEcriture::NATURE)->orderBy('date')->pluck('id')->all();

        $this->assertSame($generees, $traces->pluck('objet_id')->all());
        $this->assertSame('ecriture', $traces[0]->objet_type);
        $this->assertSame($this->user->id, $traces[0]->user_id);
        $this->assertStringContainsString('modèle Loyer', $traces[0]->description);
        $this->assertSame('2026-01-31', $traces[0]->details['echeance']);
        $this->assertSame('génération manuelle', $traces[0]->details['origine']);

        // Une seconde génération ne refait rien et ne trace rien.
        $this->generer();
        $this->assertSame(3, TraceAudit::where('organisation_id', $this->organisation->id)->where('action', ActionAudit::EcritureCreee)->where('description', 'like', 'Écriture récurrente%')->count());
    }

    public function test_la_tache_planifiee_trace_sans_utilisateur(): void
    {
        $this->abonnement(['periodicite' => 'trimestrielle']);

        $this->artisan('compta:generer-recurrentes', ['--date' => '2026-07-31'])->assertSuccessful();

        $traces = TraceAudit::where('organisation_id', $this->organisation->id)->where('action', ActionAudit::EcritureCreee)->where('description', 'like', 'Écriture récurrente%')->get();
        $this->assertCount(3, $traces);
        $this->assertTrue($traces->every(fn (TraceAudit $t) => $t->user_id === null && $t->details['origine'] === 'tâche planifiée'));
    }

    public function test_utiliser_et_modifier_un_modele(): void
    {
        $modele = $this->abonnement();

        $this->actingAs($this->user)->get(route('modeles-ecriture.utiliser', $modele))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('ecritures/Create')
                ->where('valeurs.libelle', 'Loyer du bureau')
                ->where('valeurs.date', '2026-04-10')
                ->where('valeurs.lignes.0.debit', '150000'));

        $this->actingAs($this->user)->get(route('modeles-ecriture.edit', $modele))->assertOk();

        $this->actingAs($this->user)->put(route('modeles-ecriture.update', $modele), [
            'journal_id' => $modele->journal_id,
            'date' => '2026-04-30',
            'reference' => 'BAIL',
            'libelle' => 'Loyer révisé',
            'lignes' => [
                ['compte_id' => $this->compte('6222'), 'debit' => '175000', 'credit' => ''],
                ['compte_id' => $this->compte('5211'), 'debit' => '', 'credit' => '175000'],
            ],
        ])->assertSessionHasNoErrors();

        $this->assertSame('Loyer révisé', $modele->fresh()->libelle);
        $this->assertSame('175000.00', $modele->fresh()->lignes->first()->debit);

        $this->actingAs($this->user)->put(route('modeles-ecriture.update', $modele), [
            'journal_id' => $modele->journal_id,
            'date' => '2026-04-30',
            'libelle' => 'Déséquilibré',
            'lignes' => [
                ['compte_id' => $this->compte('6222'), 'debit' => '1', 'credit' => ''],
                ['compte_id' => $this->compte('5211'), 'debit' => '', 'credit' => '2'],
            ],
        ])->assertSessionHasErrors('lignes');

        $this->actingAs($this->user)->put(route('modeles-ecriture.planifier', $modele), [
            'nom' => 'Loyer bureau', 'periodicite' => '', 'prochaine_echeance' => '',
        ])->assertSessionHasNoErrors();
        $this->assertNull($modele->fresh()->periodicite);
        $this->assertNull($modele->fresh()->prochaine_echeance);

        $this->actingAs($this->user)->delete(route('modeles-ecriture.destroy', $modele))->assertRedirect();
        $this->assertDatabaseCount('modeles_ecriture', 0);
    }

    public function test_droits_et_cloisonnement(): void
    {
        $modele = $this->abonnement();

        $lecteur = User::factory()->create();
        $this->organisation->users()->attach($lecteur->id, ['role' => RoleOrganisation::Lecteur->value]);
        $lecteur->switchOrganisation($this->organisation);
        $this->actingAs($lecteur)->post(route('modeles-ecriture.generer'))->assertForbidden();
        $this->actingAs($lecteur)->get(route('modeles-ecriture.index'))->assertOk();

        $autre = User::factory()->create();
        Organisation::factory()->avecMembre($autre)->create();
        $this->actingAs($autre->fresh())->get(route('modeles-ecriture.edit', $modele))->assertNotFound();
        $this->actingAs($autre->fresh())->delete(route('modeles-ecriture.destroy', $modele))->assertNotFound();
    }
}
