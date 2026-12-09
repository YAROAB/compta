<?php

namespace Tests\Feature\Comptabilite;

use App\Actions\Comptabilite\ChargerPlanComptable;
use App\Actions\Comptabilite\CreerExercice;
use App\Actions\Comptabilite\CreerJournauxParDefaut;
use App\Actions\Comptabilite\EnregistrerEcriture;
use App\Actions\Comptabilite\Lettrer;
use App\Actions\Comptabilite\ValiderEcriture;
use App\Enums\FrequenceRecurrence;
use App\Enums\Referentiel;
use App\Enums\RoleOrganisation;
use App\Models\Ecriture;
use App\Models\Exercice;
use App\Models\OperationRecurrente;
use App\Models\Organisation;
use App\Models\Tiers;
use App\Models\User;
use App\Queries\PrevisionTresorerie;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PrevisionTresorerieTest extends TestCase
{
    use RefreshDatabase;

    private const COMPTES = [
        'syscohada' => ['capital' => '1013', 'client' => '4111', 'produit' => '7011'],
        'sycebnl' => ['capital' => '1011', 'client' => '412', 'produit' => '701'],
    ];

    private User $user;

    private Organisation $organisation;

    private Exercice $exercice;

    /** @var array<string, string> */
    private array $comptes;

    private function preparer(Referentiel $referentiel = Referentiel::Syscohada): void
    {
        Carbon::setTestNow('2026-03-15 10:00:00');
        $this->user = User::factory()->create();
        $this->organisation = Organisation::factory()->avecMembre($this->user)->create(['referentiel' => $referentiel]);
        app(ChargerPlanComptable::class)->handle($this->organisation);
        app(CreerJournauxParDefaut::class)->handle($this->organisation);
        $this->exercice = app(CreerExercice::class)->handle($this->organisation, '2026', Carbon::parse('2026-01-01'), Carbon::parse('2026-12-31'));
        $this->comptes = self::COMPTES[$referentiel->value];

        $client = $this->organisation->tiers()->create([
            'type' => 'client', 'code' => 'CLI0001', 'nom' => 'Boutique Kaocen', 'compte_id' => $this->compte('client'),
        ]);

        $this->ecriture('AN', '2026-01-01', 'Reprise', [['5211', 1000000, 0], ['capital', 0, 1000000]]);
        // Client : deux factures, un règlement qui solde la plus ancienne.
        $this->ecriture('VE', '2026-02-01', 'Facture 1', [['client', 300000, 0, $client], ['produit', 0, 300000]]);
        $this->ecriture('VE', '2026-03-01', 'Facture 2', [['client', 200000, 0, $client], ['produit', 0, 200000]]);
        $this->ecriture('BQ', '2026-03-10', 'Règlement facture 1', [['5211', 300000, 0], ['client', 0, 300000, $client]]);
        // Fournisseur : une facture échue, une autre réglée et lettrée.
        $this->ecriture('AC', '2026-01-20', 'Eau janvier', [['6051', 100000, 0], ['4011', 0, 100000]]);
        $f = $this->ecriture('AC', '2026-02-01', 'Eau février', [['6051', 50000, 0], ['4011', 0, 50000]]);
        $r = $this->ecriture('BQ', '2026-02-15', 'Paiement eau février', [['4011', 50000, 0], ['5211', 0, 50000]]);
        app(Lettrer::class)->handle($this->organisation, [
            $f->lignes->firstWhere('credit', '>', 0)->id,
            $r->lignes->firstWhere('debit', '>', 0)->id,
        ]);
        // Brouillard et écriture postérieure au départ : ignorés.
        $this->ecriture('VE', '2026-03-12', 'Brouillard', [['client', 999000, 0, $client], ['produit', 0, 999000]], valider: false);
        $this->ecriture('BQ', '2026-03-20', 'Plus tard', [['5211', 7000, 0], ['produit', 0, 7000]]);

        OperationRecurrente::create([
            'organisation_id' => $this->organisation->id, 'libelle' => 'Loyer', 'sens' => 'decaissement',
            'montant' => '80000.00', 'frequence' => 'mensuelle', 'date_debut' => '2026-01-05',
        ]);
        OperationRecurrente::create([
            'organisation_id' => $this->organisation->id, 'libelle' => 'Subvention', 'sens' => 'encaissement',
            'montant' => '250000.00', 'frequence' => 'trimestrielle', 'date_debut' => '2026-01-31',
        ]);
        OperationRecurrente::create([
            'organisation_id' => $this->organisation->id, 'libelle' => 'Abonnement arrêté', 'sens' => 'decaissement',
            'montant' => '1000.00', 'frequence' => 'mensuelle', 'date_debut' => '2026-01-01', 'actif' => false,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function compte(string $numero): int
    {
        return $this->organisation->comptes()->where('numero', $this->comptes[$numero] ?? $numero)->value('id');
    }

    /**
     * @param  list<array{0: string, 1: int, 2: int, 3?: Tiers}>  $lignes
     */
    private function ecriture(string $journal, string $date, string $libelle, array $lignes, bool $valider = true): Ecriture
    {
        $ecriture = app(EnregistrerEcriture::class)->handle($this->organisation, $this->user, [
            'journal_id' => $this->organisation->journaux()->where('code', $journal)->value('id'),
            'date' => Carbon::parse($date),
            'reference' => null,
            'libelle' => $libelle,
        ], array_map(fn ($l) => [
            'compte_id' => $this->compte($l[0]),
            'tiers_id' => isset($l[3]) ? $l[3]->id : null,
            'libelle' => null,
            'debit' => $l[1] * 100,
            'credit' => $l[2] * 100,
        ], $lignes));

        return $valider ? app(ValiderEcriture::class)->handle($ecriture, $this->user)->load('lignes') : $ecriture;
    }

    /**
     * @return array<string, array{Referentiel}>
     */
    public static function referentiels(): array
    {
        return ['SYSCOHADA' => [Referentiel::Syscohada], 'SYCEBNL' => [Referentiel::Sycebnl]];
    }

    #[DataProvider('referentiels')]
    public function test_prevision_mois_par_mois(Referentiel $referentiel): void
    {
        $this->preparer($referentiel);

        $p = app(PrevisionTresorerie::class)->handle($this->exercice, CarbonImmutable::parse('2026-03-15'), 3);

        // 1 000 000 + 300 000 - 50 000.
        $this->assertSame(125000000, $p['solde_initial']);
        $this->assertSame(['5211'], array_column($p['comptes'], 'numero'));

        $this->assertSame([
            ['mois' => '2026-03-01', 'encaissements' => 20000000, 'decaissements' => 10000000, 'solde_fin' => 135000000],
            ['mois' => '2026-04-01', 'encaissements' => 25000000, 'decaissements' => 8000000, 'solde_fin' => 152000000],
            ['mois' => '2026-05-01', 'encaissements' => 0, 'decaissements' => 8000000, 'solde_fin' => 144000000],
        ], $p['mois']);

        $flux = collect($p['flux']);
        $facture = $flux->firstWhere('origine', 'client');
        $this->assertSame('2026-03-31', $facture['date']);
        $this->assertStringContainsString('Facture 2', $facture['libelle']);
        $this->assertSame(20000000, $facture['montant']);

        $eau = $flux->firstWhere('origine', 'fournisseur');
        $this->assertSame('2026-02-19', $eau['date']);
        $this->assertSame(-10000000, $eau['montant']);
        $this->assertTrue($eau['en_retard']);
        $this->assertCount(1, $flux->where('origine', 'fournisseur'));

        $this->assertSame(['2026-04-05', '2026-04-30', '2026-05-05'], $flux->where('origine', 'recurrente')->pluck('date')->values()->all());
    }

    public function test_echeances_d_une_operation_recurrente(): void
    {
        $operation = new OperationRecurrente([
            'frequence' => FrequenceRecurrence::Mensuelle, 'date_debut' => '2026-01-31', 'date_fin' => '2026-04-30',
        ]);

        $dates = array_map(fn ($d) => $d->toDateString(), $operation->echeances(CarbonImmutable::parse('2026-02-01'), CarbonImmutable::parse('2026-12-31')));

        $this->assertSame(['2026-02-28', '2026-03-31', '2026-04-30'], $dates);
    }

    public function test_la_page_de_prevision(): void
    {
        $this->preparer();

        $this->actingAs($this->user)->get(route('tresorerie.index', ['horizon' => 12]))
            ->assertInertia(fn (Assert $page) => $page->component('tresorerie/Index')
                ->where('horizon', 12)
                ->where('prevision.depart', '2026-03-15')
                ->where('prevision.solde_initial', 1250000)
                ->has('prevision.mois', 12)
                ->where('prevision.mois.0.solde_fin', 1350000)
                ->has('operations', 3)
                ->where('peutModifier', true));

        // Horizon inconnu : 6 mois par défaut.
        $this->actingAs($this->user)->get(route('tresorerie.index', ['horizon' => 50]))
            ->assertInertia(fn (Assert $page) => $page->where('horizon', 6)->has('prevision.mois', 6));
    }

    public function test_gerer_les_operations_recurrentes(): void
    {
        $this->preparer();

        $this->actingAs($this->user)->post(route('operations-recurrentes.store'), [
            'libelle' => 'Salaires', 'sens' => 'decaissement', 'montant' => '1 200 000',
            'frequence' => 'mensuelle', 'date_debut' => '2026-03-28',
        ])->assertSessionHasNoErrors();

        $salaires = OperationRecurrente::where('libelle', 'Salaires')->sole();
        $this->assertSame('1200000.00', $salaires->montant);
        $this->assertTrue($salaires->actif);

        $this->actingAs($this->user)->put(route('operations-recurrentes.update', $salaires), [
            'libelle' => 'Salaires', 'sens' => 'decaissement', 'montant' => '1 300 000',
            'frequence' => 'mensuelle', 'date_debut' => '2026-03-28', 'date_fin' => '2026-12-28', 'actif' => false,
        ])->assertSessionHasNoErrors();
        $this->assertSame('1300000.00', $salaires->fresh()->montant);
        $this->assertFalse($salaires->fresh()->actif);

        $this->actingAs($this->user)->post(route('operations-recurrentes.store'), [
            'libelle' => '', 'sens' => 'autre', 'montant' => '0', 'frequence' => 'hebdo',
            'date_debut' => '2026-03-28', 'date_fin' => '2026-01-01',
        ])->assertSessionHasErrors(['libelle', 'sens', 'montant', 'frequence', 'date_fin']);

        $this->actingAs($this->user)->delete(route('operations-recurrentes.destroy', $salaires))->assertRedirect();
        $this->assertNull($salaires->fresh());
    }

    public function test_droits_et_cloisonnement(): void
    {
        $this->preparer();
        $loyer = OperationRecurrente::where('libelle', 'Loyer')->sole();

        $lecteur = User::factory()->create();
        $this->organisation->users()->attach($lecteur->id, ['role' => RoleOrganisation::Lecteur->value]);
        $lecteur->switchOrganisation($this->organisation);
        $this->actingAs($lecteur)->get(route('tresorerie.index'))->assertOk();
        $this->actingAs($lecteur)->delete(route('operations-recurrentes.destroy', $loyer))->assertForbidden();

        $intrus = User::factory()->create();
        Organisation::factory()->avecMembre($intrus)->create();
        $this->actingAs($intrus)->delete(route('operations-recurrentes.destroy', $loyer))->assertNotFound();
        $this->actingAs($intrus)->get(route('tresorerie.index'))
            ->assertInertia(fn (Assert $page) => $page->has('operations', 0));

        $this->assertNotNull($loyer->fresh());
    }
}
