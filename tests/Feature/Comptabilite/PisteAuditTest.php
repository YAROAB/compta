<?php

namespace Tests\Feature\Comptabilite;

use App\Actions\Comptabilite\ChargerPlanComptable;
use App\Actions\Comptabilite\CreerExercice;
use App\Actions\Comptabilite\CreerJournauxParDefaut;
use App\Actions\Comptabilite\Tracer;
use App\Enums\ActionAudit;
use App\Enums\Referentiel;
use App\Enums\RoleOrganisation;
use App\Models\Ecriture;
use App\Models\Organisation;
use App\Models\TraceAudit;
use App\Models\User;
use App\Queries\IntegritePisteAudit;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class PisteAuditTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Organisation $organisation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['name' => 'Awa Admin']);
        $this->organisation = $this->organisation(Referentiel::Syscohada, $this->admin);
    }

    private function organisation(Referentiel $referentiel, User $admin): Organisation
    {
        $organisation = Organisation::factory()->avecMembre($admin)->create(['referentiel' => $referentiel]);
        app(ChargerPlanComptable::class)->handle($organisation);
        app(CreerJournauxParDefaut::class)->handle($organisation);
        app(CreerExercice::class)->handle($organisation, '2026', Carbon::parse('2026-01-01'), Carbon::parse('2026-12-31'));

        return $organisation;
    }

    private function membre(RoleOrganisation $role, string $nom = 'Membre'): User
    {
        $user = User::factory()->create(['name' => $nom]);
        $this->organisation->users()->attach($user->id, ['role' => $role->value]);
        $user->switchOrganisation($this->organisation);

        return $user;
    }

    private function compte(Organisation $organisation, string $prefixe): int
    {
        return $organisation->comptes()->where('numero', 'like', $prefixe.'%')->where('regroupement', false)->orderBy('numero')->value('id');
    }

    /**
     * @return array<string, mixed>
     */
    private function ecriture(?Organisation $organisation = null, string $libelle = 'Achat fournitures'): array
    {
        $organisation ??= $this->organisation;

        return [
            'journal_id' => $organisation->journaux()->whereNull('compte_id')->orderBy('code')->value('id'),
            'date' => '2026-03-15',
            'reference' => 'P-1',
            'libelle' => $libelle,
            'lignes' => [
                ['compte_id' => $this->compte($organisation, '6'), 'debit' => '50000', 'credit' => ''],
                ['compte_id' => $this->compte($organisation, '57'), 'debit' => '', 'credit' => '50000'],
            ],
        ];
    }

    private function saisir(User $user, ?Organisation $organisation = null): Ecriture
    {
        $organisation ??= $this->organisation;
        $this->actingAs($user)->post(route('ecritures.store'), $this->ecriture($organisation))->assertSessionHasNoErrors();

        return $organisation->ecritures()->latest('id')->firstOrFail();
    }

    /**
     * @return list<string>
     */
    private function actions(): array
    {
        return TraceAudit::where('organisation_id', $this->organisation->id)->orderBy('id')->get()
            ->map(fn (TraceAudit $t) => $t->action->value)->all();
    }

    public function test_le_cycle_de_vie_d_une_ecriture_est_trace(): void
    {
        $ecriture = $this->saisir($this->admin);

        $this->actingAs($this->admin)->put(route('ecritures.update', $ecriture), $this->ecriture(libelle: 'Achat corrigé'))->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('ecritures.valider', $ecriture))->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('ecritures.contrepasser', $ecriture), ['date' => '2026-03-20'])->assertSessionHasNoErrors();

        $this->assertSame([
            ActionAudit::EcritureCreee->value,
            ActionAudit::EcritureModifiee->value,
            ActionAudit::EcritureValidee->value,
            ActionAudit::EcritureContrePassee->value,
            ActionAudit::EcritureCreee->value,
        ], $this->actions());

        $modification = TraceAudit::where('action', ActionAudit::EcritureModifiee)->sole();
        $this->assertSame('Achat fournitures', $modification->details['avant']['libelle']);
        $this->assertSame('Achat corrigé', $modification->details['apres']['libelle']);
        $this->assertSame('Awa Admin', $modification->utilisateur);
        $this->assertSame('127.0.0.1', $modification->ip);

        $validation = TraceAudit::where('action', ActionAudit::EcritureValidee)->sole();
        $this->assertSame($ecriture->id, $validation->objet_id);
        $this->assertSame('ecriture', $validation->objet_type);
    }

    public function test_la_suppression_d_un_brouillard_garde_son_contenu(): void
    {
        $ecriture = $this->saisir($this->admin);

        $this->actingAs($this->admin)->delete(route('ecritures.destroy', $ecriture))->assertRedirect();

        $trace = TraceAudit::where('action', ActionAudit::EcritureSupprimee)->sole();
        $this->assertSame('50000.00', $trace->details['montant']);
        $this->assertCount(2, $trace->details['lignes']);
    }

    public function test_la_page_d_une_ecriture_montre_son_historique(): void
    {
        $ecriture = $this->saisir($this->admin);
        $this->actingAs($this->admin)->post(route('ecritures.valider', $ecriture));

        $this->actingAs($this->admin)->get(route('ecritures.show', $ecriture))->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('historique', 2)
                ->where('historique.0.action', 'Écriture saisie')
                ->where('historique.1.action', 'Écriture validée')
                ->where('historique.1.utilisateur', 'Awa Admin'));
    }

    public function test_la_piste_d_audit_ne_se_modifie_ni_ne_se_supprime(): void
    {
        $this->saisir($this->admin);
        $trace = TraceAudit::firstOrFail();

        $this->assertBloque(fn () => DB::table('journal_audit')->where('id', $trace->id)->update(['description' => 'falsifié']));
        $this->assertBloque(fn () => DB::table('journal_audit')->where('id', $trace->id)->delete());
        $this->assertBloque(fn () => DB::statement('TRUNCATE journal_audit'));

        $this->expectException(LogicException::class);
        $trace->update(['description' => 'falsifié']);
    }

    private function assertBloque(callable $requete): void
    {
        DB::beginTransaction();

        try {
            $requete();
            $this->fail('La base aurait dû refuser la requête.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('piste d\'audit', $e->getMessage());
        } finally {
            DB::rollBack();
        }
    }

    public function test_la_chaine_d_empreintes_detecte_une_alteration(): void
    {
        $this->saisir($this->admin);
        $this->saisir($this->admin);
        $this->saisir($this->admin);

        $integrite = app(IntegritePisteAudit::class);
        $this->assertSame(['intacte' => true, 'lignes' => 3, 'premiere_anomalie' => null], $integrite->handle($this->organisation));

        // Altération directe en base, triggers désactivés (accès administrateur au serveur).
        $deuxieme = TraceAudit::orderBy('id')->skip(1)->firstOrFail();
        DB::statement('ALTER TABLE journal_audit DISABLE TRIGGER journal_audit_inalterable');
        DB::table('journal_audit')->where('id', $deuxieme->id)->update(['description' => 'Écriture effacée']);
        DB::statement('ALTER TABLE journal_audit ENABLE TRIGGER journal_audit_inalterable');

        $resultat = $integrite->handle($this->organisation);
        $this->assertFalse($resultat['intacte']);
        $this->assertSame($deuxieme->id, $resultat['premiere_anomalie']);
    }

    public function test_les_chaines_sont_propres_a_chaque_organisation(): void
    {
        $autreAdmin = User::factory()->create();
        $autre = $this->organisation(Referentiel::Sycebnl, $autreAdmin);

        $this->saisir($this->admin);
        $this->saisir($autreAdmin, $autre);
        $this->saisir($this->admin);

        $integrite = app(IntegritePisteAudit::class);
        $this->assertTrue($integrite->handle($this->organisation)['intacte']);
        $this->assertSame(1, $integrite->handle($autre)['lignes']);

        // La page ne montre que l'organisation courante.
        $this->actingAs($this->admin)->get(route('audit.index'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('audit/Index')->has('traces.data', 2)->where('integrite.intacte', true));
    }

    public function test_les_details_sont_verifiables_apres_relecture(): void
    {
        // Clés dans un ordre que jsonb ne conserve pas, valeurs imbriquées.
        app(Tracer::class)->handle($this->organisation, $this->admin, ActionAudit::Parametrage, 'Essai', null, [
            'zeta' => ['b' => 1, 'a' => [3, 2]], 'alpha' => 'é', 'm' => null,
        ]);

        $this->assertTrue(app(IntegritePisteAudit::class)->handle($this->organisation)['intacte']);
    }

    public function test_filtres_et_export(): void
    {
        $comptable = $this->membre(RoleOrganisation::Comptable, 'Ibrahim Comptable');
        $ecriture = $this->saisir($this->admin);
        $this->actingAs($comptable)->post(route('ecritures.valider', $ecriture));
        $this->actingAs($this->admin)->post(route('exercices.store'), ['libelle' => '2027', 'date_debut' => '2027-01-01', 'date_fin' => '2027-12-31']);

        $this->actingAs($this->admin)->get(route('audit.index', ['utilisateur' => $comptable->id]))
            ->assertInertia(fn ($page) => $page->has('traces.data', 1)->where('traces.data.0.action', 'ecriture_validee'));

        $this->actingAs($this->admin)->get(route('audit.index', ['famille' => 'exercices']))
            ->assertInertia(fn ($page) => $page->has('traces.data', 1)->where('traces.data.0.action', 'exercice_cree'));

        $this->actingAs($this->admin)->get(route('audit.index', ['q' => 'Validée sous']))
            ->assertInertia(fn ($page) => $page->has('traces.data', 1));

        $csv = $this->actingAs($this->admin)->get(route('audit.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString('Ibrahim Comptable', $csv);
        $this->assertStringContainsString('Écriture validée', $csv);
    }

    public function test_droits_de_consultation(): void
    {
        $auditeur = $this->membre(RoleOrganisation::Auditeur, 'Auditeur');
        $lecteur = $this->membre(RoleOrganisation::Lecteur, 'Lecteur');
        $aide = $this->membre(RoleOrganisation::AideComptable, 'Aide');

        $this->actingAs($auditeur)->get(route('audit.index'))->assertOk();
        $this->actingAs($auditeur)->get(route('audit.export'))->assertOk();
        $this->actingAs($lecteur)->get(route('audit.index'))->assertForbidden();
        $this->actingAs($aide)->get(route('audit.index'))->assertForbidden();
        $this->actingAs($lecteur)->get(route('audit.export'))->assertForbidden();
    }

    public function test_l_auditeur_consulte_sans_rien_modifier(): void
    {
        $auditeur = $this->membre(RoleOrganisation::Auditeur);
        $ecriture = $this->saisir($this->admin);

        $this->actingAs($auditeur)->get(route('ecritures.show', $ecriture))->assertOk()
            ->assertInertia(fn ($page) => $page->where('peutModifier', false)->where('peutValider', false)->has('historique', 1));
        $this->actingAs($auditeur)->post(route('ecritures.store'), $this->ecriture())->assertForbidden();
        $this->actingAs($auditeur)->post(route('ecritures.valider', $ecriture))->assertForbidden();
    }

    public function test_l_aide_comptable_saisit_mais_ne_valide_pas(): void
    {
        $aide = $this->membre(RoleOrganisation::AideComptable, 'Aide');
        $ecriture = $this->saisir($aide);

        $this->actingAs($aide)->get(route('ecritures.show', $ecriture))->assertOk()
            ->assertInertia(fn ($page) => $page->where('peutModifier', true)->where('peutValider', false)->where('historique', null));
        $this->actingAs($aide)->put(route('ecritures.update', $ecriture), $this->ecriture(libelle: 'Corrigé'))->assertSessionHasNoErrors();
        $this->actingAs($aide)->post(route('ecritures.valider', $ecriture))->assertForbidden();
        $this->assertFalse($ecriture->refresh()->estValidee());

        $this->actingAs($this->admin)->post(route('ecritures.valider', $ecriture));
        $this->actingAs($aide)->post(route('ecritures.contrepasser', $ecriture), ['date' => '2026-03-20'])->assertForbidden();

        $this->assertSame(['Aide', 'Aide', 'Awa Admin'], TraceAudit::orderBy('id')->pluck('utilisateur')->all());
    }

    public function test_le_parametrage_et_la_cloture_de_periode_sont_traces(): void
    {
        $journal = $this->organisation->journaux()->whereNull('compte_id')->orderBy('code')->firstOrFail();
        $this->actingAs($this->admin)->put(route('journaux.update', $journal), [
            'code' => $journal->code, 'libelle' => 'Nouveau libellé', 'type' => $journal->type->value, 'actif' => true,
        ])->assertSessionHasNoErrors();

        $periode = $this->organisation->exercices()->firstOrFail()->periodes()->orderBy('numero')->firstOrFail();
        $this->actingAs($this->admin)->post(route('periodes.basculer', $periode))->assertSessionHasNoErrors();

        $parametrage = TraceAudit::where('action', ActionAudit::Parametrage)->sole();
        $this->assertSame('Nouveau libellé', $parametrage->details['libelle']['apres']);
        $this->assertTrue(TraceAudit::where('action', ActionAudit::PeriodeVerrouillee)->exists());
    }

    public function test_le_role_courant_est_partage_avec_l_interface(): void
    {
        $auditeur = $this->membre(RoleOrganisation::Auditeur);

        $this->actingAs($auditeur)->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page->where('organisation.role', 'auditeur'));
    }
}
