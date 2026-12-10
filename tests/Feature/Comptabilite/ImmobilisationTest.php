<?php

namespace Tests\Feature\Comptabilite;

use App\Actions\Comptabilite\ChargerPlanComptable;
use App\Actions\Comptabilite\ContrePasserEcriture;
use App\Actions\Comptabilite\CreerExercice;
use App\Actions\Comptabilite\CreerJournauxParDefaut;
use App\Actions\Comptabilite\ValiderEcriture;
use App\Models\Ecriture;
use App\Models\Exercice;
use App\Models\Immobilisation;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ImmobilisationTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Organisation $organisation;

    private Exercice $exercice;

    protected function setUp(): void
    {
        parent::setUp();

        $this->preparer(Organisation::factory());
    }

    private function preparer($factory): void
    {
        $this->user = User::factory()->create();
        $this->organisation = $factory->avecMembre($this->user)->create();
        app(ChargerPlanComptable::class)->handle($this->organisation);
        app(CreerJournauxParDefaut::class)->handle($this->organisation);
        $this->exercice = $this->exercice('2026');
    }

    private function exercice(string $annee): Exercice
    {
        return app(CreerExercice::class)->handle($this->organisation, $annee, Carbon::parse("$annee-01-01"), Carbon::parse("$annee-12-31"));
    }

    private function compte(string $numero): int
    {
        return $this->organisation->comptes()->where('numero', $numero)->value('id');
    }

    /**
     * @param  array<string, mixed>  $donnees
     */
    private function creer(array $donnees = []): Immobilisation
    {
        $this->actingAs($this->user)->post(route('immobilisations.store'), [
            'code' => 'VEH-001',
            'libelle' => 'Véhicule de liaison',
            'compte_id' => $this->compte('2451'),
            'compte_amortissement_id' => $this->compte('2845'),
            'compte_dotation_id' => $this->compte('6813'),
            'mode' => 'lineaire',
            'duree' => 5,
            'date_acquisition' => '2026-06-20',
            'date_mise_en_service' => '2026-07-01',
            'valeur_origine' => '12 000 000',
            ...$donnees,
        ])->assertSessionHasNoErrors();

        return $this->organisation->immobilisations()->latest('id')->firstOrFail();
    }

    /**
     * @return array<string, array{0: string, 1: string}> numéro de compte => [débit, crédit]
     */
    private function lignes(Ecriture $ecriture): array
    {
        return $ecriture->lignes()->with('compte')->get()
            ->mapWithKeys(fn ($l) => [$l->compte->numero => [$l->debit, $l->credit]])
            ->all();
    }

    private function dotations(Exercice $exercice): Ecriture
    {
        $this->actingAs($this->user)->post(route('immobilisations.dotations', $exercice))->assertSessionHasNoErrors();

        return $this->organisation->ecritures()->where('nature', Ecriture::NATURE_DOTATIONS_AMORTISSEMENTS)->latest('id')->firstOrFail();
    }

    public function test_les_comptes_sont_proposes_selon_le_compte_d_actif(): void
    {
        $this->actingAs($this->user)->get(route('immobilisations.create'))
            ->assertOk()
            ->assertInertia(function ($page) {
                $actifs = collect($page->toArray()['props']['comptesActif'])->keyBy(fn ($c) => strtok($c['label'], ' '));

                $this->assertSame((string) $this->compte('2845'), $actifs['2451']['amortissement']);
                $this->assertSame((string) $this->compte('6813'), $actifs['2451']['dotation']);
                $this->assertSame((string) $this->compte('2813'), $actifs['2131']['amortissement']);
                $this->assertSame((string) $this->compte('6812'), $actifs['2131']['dotation']);
            });
    }

    public function test_creation_et_registre(): void
    {
        $immobilisation = $this->creer();

        $this->assertSame('12000000.00', $immobilisation->valeur_origine);

        $this->actingAs($this->user)->get(route('immobilisations.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('immobilisations/Index')
                ->where('lignes.0.code', 'VEH-001')
                ->where('lignes.0.dotation', 1209863)
                ->where('totaux.a_comptabiliser', 1209863));

        $this->actingAs($this->user)->get(route('immobilisations.show', $immobilisation))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('immobilisations/Show')->has('plan', 6));
    }

    public function test_degressif_exige_trois_ans_et_comptes_obligatoires(): void
    {
        $this->actingAs($this->user)->post(route('immobilisations.store'), [
            'code' => 'X1',
            'libelle' => 'Ordinateur',
            'compte_id' => $this->compte('2441'),
            'mode' => 'degressif',
            'duree' => 2,
            'date_acquisition' => '2026-03-01',
            'date_mise_en_service' => '2026-02-01',
            'valeur_origine' => '800000',
            'valeur_residuelle' => '900000',
        ])->assertSessionHasErrors(['duree', 'compte_amortissement_id', 'compte_dotation_id', 'date_mise_en_service', 'valeur_residuelle']);
    }

    public function test_terrain_non_amortissable_sans_dotation(): void
    {
        $this->creer([
            'code' => 'TER-001',
            'compte_id' => $this->compte('2221'),
            'compte_amortissement_id' => null,
            'compte_dotation_id' => null,
            'mode' => 'non_amortissable',
            'duree' => null,
        ]);

        $this->actingAs($this->user)->post(route('immobilisations.dotations', $this->exercice))
            ->assertSessionHasErrors(['dotations' => 'Aucune dotation à comptabiliser sur cet exercice.']);
    }

    public function test_generation_des_dotations_au_brouillard_puis_complement(): void
    {
        $this->creer();
        $ecriture = $this->dotations($this->exercice);

        $this->assertSame('brouillard', $ecriture->statut->value);
        $this->assertSame('2026-12-31', $ecriture->date->toDateString());
        $this->assertSame([
            '6813' => ['1209863.00', '0.00'],
            '2845' => ['0.00', '1209863.00'],
        ], $this->lignes($ecriture));

        // Rien de plus à passer.
        $this->actingAs($this->user)->post(route('immobilisations.dotations', $this->exercice))
            ->assertSessionHasErrors('dotations');

        // Un bien ajouté ensuite : seul son complément est passé.
        $this->creer([
            'code' => 'LOG-001',
            'libelle' => 'Logiciel de gestion',
            'compte_id' => $this->compte('2131'),
            'compte_amortissement_id' => $this->compte('2813'),
            'compte_dotation_id' => $this->compte('6812'),
            'duree' => 3,
            'date_acquisition' => '2026-01-01',
            'date_mise_en_service' => '2026-01-01',
            'valeur_origine' => '900000',
        ]);

        $this->assertSame(['6812' => ['300000.00', '0.00'], '2813' => ['0.00', '300000.00']], $this->lignes($this->dotations($this->exercice)));
    }

    public function test_supprimer_ou_contrepasser_la_dotation_la_propose_a_nouveau(): void
    {
        $this->creer();
        $ecriture = $this->dotations($this->exercice);

        $this->actingAs($this->user)->delete(route('ecritures.destroy', $ecriture));
        $this->assertDatabaseCount('dotations_amortissement', 0);

        $validee = app(ValiderEcriture::class)->handle($this->dotations($this->exercice), $this->user);
        app(ContrePasserEcriture::class)->handle($validee, $this->user, Carbon::parse('2026-12-31'));

        $this->assertSame('1209863.00', $this->dotations($this->exercice)->montant);
    }

    public function test_fiche_verrouillee_apres_dotation(): void
    {
        $immobilisation = $this->creer();
        $this->dotations($this->exercice);

        $this->actingAs($this->user)->put(route('immobilisations.update', $immobilisation), [
            'code' => 'VEH-001',
            'libelle' => 'Pick-up du siège',
            'valeur_origine' => '1',
        ])->assertSessionHasNoErrors();

        $immobilisation->refresh();
        $this->assertSame('Pick-up du siège', $immobilisation->libelle);
        $this->assertSame('12000000.00', $immobilisation->valeur_origine);

        $this->actingAs($this->user)->delete(route('immobilisations.destroy', $immobilisation));
        $this->assertModelExists($immobilisation);
    }

    public function test_cession_avec_dotation_complementaire(): void
    {
        $immobilisation = $this->creer();
        app(ValiderEcriture::class)->handle($this->dotations($this->exercice), $this->user);
        $exercice2027 = $this->exercice('2027');

        $this->actingAs($this->user)->post(route('immobilisations.sortir', $immobilisation), [
            'date_sortie' => '2027-06-30',
            'motif' => 'cession',
            'prix' => '9 000 000',
        ])->assertSessionHasNoErrors();

        $sortie = $this->organisation->ecritures()->where('nature', Ecriture::NATURE_SORTIE_IMMOBILISATION)->firstOrFail();

        // Complément 2027 : 181 jours sur 365 de 2 400 000 = 1 190 137.
        // Cumul à la sortie : 1 209 863 + 1 190 137 = 2 400 000 ; VNC 9 600 000.
        $this->assertEquals([
            ['6813', '1190137.00', '0.00'],
            ['2845', '0.00', '1190137.00'],
            ['2845', '2400000.00', '0.00'],
            ['812', '9600000.00', '0.00'],
            ['2451', '0.00', '12000000.00'],
            ['4852', '9000000.00', '0.00'],
            ['822', '0.00', '9000000.00'],
        ], $sortie->lignes()->with('compte')->get()->map(fn ($l) => [$l->compte->numero, $l->debit, $l->credit])->all());

        $immobilisation->refresh();
        $this->assertTrue($immobilisation->estSortie());

        // Plus de dotation sur 2027 : le complément est déjà passé.
        $this->actingAs($this->user)->post(route('immobilisations.dotations', $exercice2027))
            ->assertSessionHasErrors('dotations');

        $this->actingAs($this->user)->post(route('immobilisations.sortir', $immobilisation), [
            'date_sortie' => '2027-07-01', 'motif' => 'mise_au_rebut',
        ])->assertSessionHasErrors('date_sortie');
    }

    public function test_supprimer_le_brouillard_de_sortie_remet_le_bien_en_service(): void
    {
        $immobilisation = $this->creer();

        $this->actingAs($this->user)->post(route('immobilisations.sortir', $immobilisation), [
            'date_sortie' => '2026-12-31', 'motif' => 'mise_au_rebut',
        ])->assertSessionHasNoErrors();

        $sortie = $immobilisation->refresh()->ecritureSortie;
        $this->assertTrue($immobilisation->estSortie());
        $this->assertArrayHasKey('812', $this->lignes($sortie));

        $this->actingAs($this->user)->delete(route('ecritures.destroy', $sortie));

        $this->assertFalse($immobilisation->refresh()->estSortie());
        $this->assertDatabaseCount('dotations_amortissement', 0);
    }

    public function test_sycebnl(): void
    {
        $this->preparer(Organisation::factory()->sycebnl());
        $immobilisation = $this->creer(['compte_id' => $this->compte('2441'), 'compte_amortissement_id' => $this->compte('2844')]);

        $this->assertSame(['6813' => ['1209863.00', '0.00'], '2844' => ['0.00', '1209863.00']], $this->lignes($this->dotations($this->exercice)));

        $this->actingAs($this->user)->post(route('immobilisations.sortir', $immobilisation), [
            'date_sortie' => '2026-12-31', 'motif' => 'cession', 'prix' => '11000000',
        ])->assertSessionHasNoErrors();

        // Dotation de l'année déjà passée : pas de complément.
        $this->assertSame([
            '2844' => ['1209863.00', '0.00'],
            '812' => ['10790137.00', '0.00'],
            '2441' => ['0.00', '12000000.00'],
            '4852' => ['11000000.00', '0.00'],
            '822' => ['0.00', '11000000.00'],
        ], $this->lignes($immobilisation->refresh()->ecritureSortie));
    }

    public function test_une_autre_organisation_ne_voit_pas_le_bien(): void
    {
        $immobilisation = $this->creer();
        $intrus = User::factory()->create();
        Organisation::factory()->avecMembre($intrus)->create();

        $this->actingAs($intrus)->get(route('immobilisations.show', $immobilisation))->assertNotFound();
        $this->actingAs($intrus)->post(route('immobilisations.dotations', $this->exercice))->assertNotFound();
    }
}
