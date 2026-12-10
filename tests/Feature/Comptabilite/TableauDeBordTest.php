<?php

namespace Tests\Feature\Comptabilite;

use App\Actions\Comptabilite\ChargerPlanComptable;
use App\Actions\Comptabilite\CreerExercice;
use App\Actions\Comptabilite\CreerJournauxParDefaut;
use App\Actions\Comptabilite\EnregistrerEcriture;
use App\Actions\Comptabilite\ValiderEcriture;
use App\Enums\Referentiel;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class TableauDeBordTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Organisation $organisation;

    private function organisation(Referentiel $referentiel): void
    {
        $this->user = User::factory()->create();
        $factory = Organisation::factory()->avecMembre($this->user);
        $this->organisation = ($referentiel === Referentiel::Sycebnl ? $factory->sycebnl() : $factory)->create();
        app(ChargerPlanComptable::class)->handle($this->organisation);
        app(CreerJournauxParDefaut::class)->handle($this->organisation);
        app(CreerExercice::class)->handle($this->organisation, '2026', Carbon::parse('2026-01-01'), Carbon::parse('2026-12-31'));
    }

    private function ecriture(string $journal, string $date, array $lignes, bool $valider = true): void
    {
        $ecriture = app(EnregistrerEcriture::class)->handle($this->organisation, $this->user, [
            'journal_id' => $this->organisation->journaux()->where('code', $journal)->value('id'),
            'date' => Carbon::parse($date),
            'reference' => null,
            'libelle' => "Écriture du $date",
        ], array_map(fn ($l) => [
            'compte_id' => $this->organisation->comptes()->where('numero', $l[0])->value('id'),
            'tiers_id' => null,
            'libelle' => null,
            'debit' => $l[1] * 100,
            'credit' => $l[2] * 100,
        ], $lignes));

        if ($valider) {
            app(ValiderEcriture::class)->handle($ecriture, $this->user);
        }
    }

    public function test_indicateurs_d_une_entreprise_syscohada(): void
    {
        Carbon::setTestNow('2026-04-15');
        $this->organisation(Referentiel::Syscohada);

        $this->ecriture('AN', '2026-01-01', [['5211', 1000000, 0], ['1011', 0, 1000000]]);
        $this->ecriture('VE', '2026-01-20', [['4111', 590000, 0], ['7011', 0, 500000], ['4431', 0, 90000]]);
        $this->ecriture('AC', '2026-02-05', [['6011', 200000, 0], ['4011', 0, 200000]]);
        $this->ecriture('BQ', '2026-03-10', [['5211', 300000, 0], ['4111', 0, 300000]]);
        $this->ecriture('BQ', '2026-03-20', [['6611', 100000, 0], ['5211', 0, 100000]]);
        // Concours bancaire : réduit la trésorerie nette.
        $this->ecriture('OD', '2026-03-25', [['5211', 50000, 0], ['561', 0, 50000]]);
        // Brouillard : exclu par défaut.
        $this->ecriture('VE', '2026-03-28', [['4111', 1000, 0], ['7011', 0, 1000]], valider: false);

        $this->actingAs($this->user)->get(route('dashboard'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('Dashboard')
                ->where('libelleActivite', "Chiffre d'affaires")
                ->where('filtres.au', '2026-04-15')
                ->where('indicateurs.activite', 500000)
                ->where('indicateurs.produits', 500000)
                ->where('indicateurs.charges', 300000)
                ->where('indicateurs.resultat', 200000)
                ->where('indicateurs.tresorerie', 1200000)
                ->where('indicateurs.creances_clients', 290000)
                ->where('indicateurs.dettes_fournisseurs', 200000)
                ->where('indicateurs.dettes_fiscales_sociales', 90000)
                ->has('indicateurs.mois', 4)
                ->where('indicateurs.mois.0.mois', '2026-01-01')
                ->where('indicateurs.mois.0.produits', 500000)
                ->where('indicateurs.mois.0.tresorerie', 1000000)
                ->where('indicateurs.mois.1.charges', 200000)
                ->where('indicateurs.mois.1.resultat', -200000)
                ->where('indicateurs.mois.2.tresorerie', 1200000)
                ->where('indicateurs.mois.3.tresorerie', 1200000));

        // Brouillard inclus sur demande.
        $this->actingAs($this->user)->get(route('dashboard', ['brouillard' => 1]))->assertOk()
            ->assertInertia(fn ($page) => $page->where('indicateurs.activite', 501000));
    }

    public function test_indicateurs_d_une_association_sycebnl(): void
    {
        Carbon::setTestNow('2026-12-31');
        $this->organisation(Referentiel::Sycebnl);

        $this->ecriture('BQ', '2026-02-01', [['5211', 1500000, 0], ['7041', 0, 1500000]]);
        $this->ecriture('CA', '2026-03-01', [['6041', 300000, 0], ['571', 0, 300000]]);

        $this->actingAs($this->user)->get(route('dashboard'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('Dashboard')
                ->where('libelleActivite', 'Revenus')
                ->where('indicateurs.activite', 1500000)
                ->where('indicateurs.resultat', 1200000)
                ->where('indicateurs.tresorerie', 1200000)
                ->has('indicateurs.mois', 12));
    }

    public function test_sans_exercice_le_tableau_de_bord_reste_accessible(): void
    {
        $user = User::factory()->create();
        Organisation::factory()->avecMembre($user)->create();

        $this->actingAs($user)->get(route('dashboard'))->assertOk()
            ->assertInertia(fn ($page) => $page->where('indicateurs', null)->where('filtres', null));
    }
}
