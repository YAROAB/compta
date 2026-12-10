<?php

namespace Tests\Feature\Comptabilite;

use App\Actions\Comptabilite\ChargerPlanComptable;
use App\Actions\Comptabilite\CreerExercice;
use App\Actions\Comptabilite\CreerJournauxParDefaut;
use App\Actions\Comptabilite\CreerTaxesParDefaut;
use App\Actions\Comptabilite\ValiderEcriture;
use App\Enums\RoleOrganisation;
use App\Enums\StatutDocumentVente;
use App\Enums\StatutPiece;
use App\Models\DocumentVente;
use App\Models\Organisation;
use App\Models\Tiers;
use App\Models\User;
use App\Support\MontantEnLettres;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class VenteTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Organisation $organisation;

    private Tiers $client;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-03-15');
        $this->user = User::factory()->create();
        $this->organisation = Organisation::factory()->avecMembre($this->user)->create(['nom' => 'Sahel Services SARL']);
        $this->preparer($this->organisation);
        $this->client = $this->organisation->tiers()->create([
            'type' => 'client', 'code' => 'CLI0001', 'nom' => 'Hôtel du Fleuve', 'nif' => '998877/P', 'compte_id' => $this->compte('4111'),
        ]);
    }

    private function preparer(Organisation $organisation): void
    {
        app(ChargerPlanComptable::class)->handle($organisation);
        app(CreerJournauxParDefaut::class)->handle($organisation);
        app(CreerTaxesParDefaut::class)->handle($organisation);
        app(CreerExercice::class)->handle($organisation, '2026', Carbon::parse('2026-01-01'), Carbon::parse('2026-12-31'));
    }

    private function compte(string $numero, ?Organisation $organisation = null): int
    {
        return ($organisation ?? $this->organisation)->comptes()->where('numero', $numero)->value('id');
    }

    private function taxe(string $code): int
    {
        return $this->organisation->taxes()->where('code', $code)->value('id');
    }

    /**
     * @param  list<array<string, mixed>>|null  $lignes
     */
    private function saisir(string $type = 'facture', ?array $lignes = null, string $date = '2026-03-15'): DocumentVente
    {
        $this->actingAs($this->user)->post(route('ventes.store'), [
            'type' => $type,
            'tiers_id' => $this->client->id,
            'date' => $date,
            'date_echeance' => Carbon::parse($date)->addDays(30)->toDateString(),
            'objet' => 'Maintenance climatisation',
            'lignes' => $lignes ?? [
                ['designation' => 'Entretien split 2 CV', 'quantite' => '3', 'prix_unitaire' => '25 000', 'taxe_id' => $this->taxe('TVA19'), 'compte_id' => $this->compte('7061')],
                ['designation' => 'Gaz R410', 'quantite' => '2,5', 'prix_unitaire' => '8 333', 'taxe_id' => $this->taxe('TVA19'), 'compte_id' => $this->compte('7011')],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        return DocumentVente::query()->latest('id')->firstOrFail();
    }

    public function test_un_devis_est_numerote_et_ses_totaux_calcules(): void
    {
        $devis = $this->saisir('devis');

        $this->assertSame('DEV-2026-0001', $devis->numero);
        $this->assertSame(StatutDocumentVente::Brouillon, $devis->statut);
        // 3 × 25 000 + 2,5 × 8 333 = 75 000 + 20 832,50
        $this->assertSame('95832.50', $devis->total_ht);
        // 19 % de 95 832,50 = 18 208,175 : arrondi au franc
        $this->assertSame('18208.00', $devis->total_tva);
        $this->assertSame('114040.50', $devis->total_ttc);
        $this->assertSame('2.500', $devis->lignes[1]->quantite);
        $this->assertNull($devis->ecriture_id);

        $this->assertSame('DEV-2026-0002', $this->saisir('devis')->numero);
    }

    public function test_une_facture_brouillon_n_a_pas_de_numero(): void
    {
        $facture = $this->saisir();

        $this->assertNull($facture->numero);
        $this->assertTrue($facture->estModifiable());
        $this->assertSame(0, $this->organisation->ecritures()->count());
    }

    public function test_l_emission_numerote_et_genere_l_ecriture_de_vente(): void
    {
        $facture = $this->saisir();

        $this->post(route('ventes.emettre', $facture))->assertSessionHasNoErrors()->assertRedirect(route('ventes.show', $facture));

        $facture->refresh();
        $this->assertSame('FAC-2026-0001', $facture->numero);
        $this->assertSame(StatutDocumentVente::Emis, $facture->statut);

        $ecriture = $facture->ecriture;
        $this->assertSame(StatutPiece::Brouillard, $ecriture->statut);
        $this->assertSame('VE', $ecriture->journal->code);
        $this->assertSame('FAC-2026-0001', $ecriture->reference);
        $this->assertSame('2026-03-15', $ecriture->date->toDateString());

        $lignes = $ecriture->lignes->map(fn ($l) => [$l->compte->numero, $l->tiers_id, $l->debit, $l->credit, $l->taxe?->code, $l->base_taxe])->all();
        $this->assertSame([
            ['4111', $this->client->id, '114040.50', '0.00', null, null],
            ['7061', null, '0.00', '75000.00', null, null],
            ['7011', null, '0.00', '20832.50', null, null],
            ['4431', null, '0.00', '18208.00', 'TVA19', '95832.50'],
        ], $lignes);

        // L'écriture générée se valide comme une écriture saisie.
        app(ValiderEcriture::class)->handle($ecriture, $this->user);
        $this->assertTrue($ecriture->refresh()->estValidee());

        // Une deuxième émission ne crée rien.
        $this->post(route('ventes.emettre', $facture))->assertRedirect();
        $this->assertSame(1, $this->organisation->ecritures()->count());
    }

    public function test_une_vente_exoneree_porte_son_code_sur_la_ligne_de_produit(): void
    {
        $facture = $this->saisir('facture', [
            ['designation' => 'Formation', 'quantite' => '1', 'prix_unitaire' => '500000', 'taxe_id' => $this->taxe('EXO'), 'compte_id' => $this->compte('7061')],
        ]);

        $this->post(route('ventes.emettre', $facture))->assertSessionHasNoErrors();

        $lignes = $facture->refresh()->ecriture->lignes;
        $this->assertCount(2, $lignes);
        $this->assertSame('EXO', $lignes[1]->taxe->code);
        $this->assertSame('500000.00', $lignes[1]->base_taxe);
        $this->assertSame('0.00', $facture->total_tva);
    }

    public function test_les_numeros_de_facture_se_suivent_par_annee(): void
    {
        app(CreerExercice::class)->handle($this->organisation, '2027', Carbon::parse('2027-01-01'), Carbon::parse('2027-12-31'));
        $premiere = $this->saisir();
        $seconde = $this->saisir();
        $autreAnnee = $this->saisir(date: '2027-01-05');

        // L'ordre d'émission, non de saisie, fixe le numéro.
        $this->post(route('ventes.emettre', $seconde));
        $this->post(route('ventes.emettre', $premiere));
        $this->post(route('ventes.emettre', $autreAnnee));

        $this->assertSame('FAC-2026-0001', $seconde->refresh()->numero);
        $this->assertSame('FAC-2026-0002', $premiere->refresh()->numero);
        $this->assertSame('FAC-2027-0001', $autreAnnee->refresh()->numero);
    }

    public function test_sans_exercice_ouvert_la_facture_reste_brouillon(): void
    {
        $facture = $this->saisir(date: '2025-12-20');

        $this->post(route('ventes.emettre', $facture))->assertSessionHasErrors('date');

        $facture->refresh();
        $this->assertNull($facture->numero);
        $this->assertSame(StatutDocumentVente::Brouillon, $facture->statut);
    }

    public function test_une_facture_emise_ne_se_modifie_ni_ne_se_supprime(): void
    {
        $facture = $this->saisir();
        $this->post(route('ventes.emettre', $facture));

        $this->put(route('ventes.update', $facture), [
            'tiers_id' => $this->client->id, 'date' => '2026-03-15',
            'lignes' => [['designation' => 'X', 'quantite' => '1', 'prix_unitaire' => '1', 'compte_id' => $this->compte('7061')]],
        ])->assertForbidden();
        $this->delete(route('ventes.destroy', $facture))->assertForbidden();
        $this->get(route('ventes.edit', $facture))->assertRedirect(route('ventes.show', $facture));
    }

    public function test_un_devis_se_transforme_en_facture(): void
    {
        $devis = $this->saisir('devis');

        $this->post(route('ventes.transformer', $devis))->assertSessionHasNoErrors();

        $facture = DocumentVente::query()->latest('id')->firstOrFail();
        $this->assertTrue($facture->estFacture());
        $this->assertSame($devis->id, $facture->devis_id);
        $this->assertNull($facture->numero);
        $this->assertSame($devis->total_ttc, $facture->total_ttc);
        $this->assertCount(2, $facture->lignes);
        $this->assertSame(StatutDocumentVente::Transforme, $devis->refresh()->statut);

        // Supprimer la facture brouillon rend le devis de nouveau modifiable.
        $this->delete(route('ventes.destroy', $facture))->assertRedirect();
        $this->assertSame(StatutDocumentVente::Brouillon, $devis->refresh()->statut);
    }

    public function test_la_saisie_est_controlee(): void
    {
        $this->actingAs($this->user)->post(route('ventes.store'), [
            'type' => 'facture',
            'tiers_id' => $this->client->id,
            'date' => '2026-03-15',
            'lignes' => [
                ['designation' => 'Prestation', 'quantite' => '0', 'prix_unitaire' => '12,345', 'compte_id' => $this->compte('4111')],
            ],
        ])->assertSessionHasErrors(['lignes.0.quantite', 'lignes.0.prix_unitaire', 'lignes.0.compte_id']);

        $this->assertSame(0, DocumentVente::query()->count());
    }

    public function test_une_organisation_non_assujettie_ne_facture_pas_de_tva(): void
    {
        $this->organisation->update(['assujetti_tva' => false]);

        $this->actingAs($this->user)->post(route('ventes.store'), [
            'type' => 'facture',
            'tiers_id' => $this->client->id,
            'date' => '2026-03-15',
            'lignes' => [
                ['designation' => 'Prestation', 'quantite' => '1', 'prix_unitaire' => '1000', 'taxe_id' => $this->taxe('TVA19'), 'compte_id' => $this->compte('7061')],
            ],
        ])->assertSessionHasErrors('lignes.0.taxe_id');
    }

    public function test_le_pdf_est_genere(): void
    {
        $facture = $this->saisir();
        $this->post(route('ventes.emettre', $facture));

        $reponse = $this->get(route('ventes.pdf', $facture))->assertOk();

        $this->assertSame('application/pdf', $reponse->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', (string) $reponse->getContent());
        $this->assertStringContainsString('facture-fac-2026-0001.pdf', (string) $reponse->headers->get('Content-Disposition'));
    }

    public function test_les_pages_s_affichent(): void
    {
        $facture = $this->saisir();

        $this->get(route('ventes.index', ['type' => 'facture']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('ventes/Index')->has('documents.data', 1));
        $this->get(route('ventes.create', ['type' => 'devis']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('ventes/Create')
                ->where('valeurs.lignes.0.compte_id', $this->compte('7061'))
                ->where('valeurs.lignes.0.taxe_id', $this->taxe('TVA19')));
        $this->get(route('ventes.show', $facture))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('ventes/Show')
                ->where('document.total_ttc', '114040.50')
                ->where('document.en_lettres', 'cent quatorze mille quarante francs CFA et cinquante centimes'));
        $this->get(route('ventes.edit', $facture))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('ventes/Edit')->where('valeurs.lignes.1.quantite', '2,5'));
    }

    public function test_sycebnl_propose_le_compte_de_services_vendus(): void
    {
        $user = User::factory()->create();
        $ong = Organisation::factory()->sycebnl()->avecMembre($user)->create();
        $this->preparer($ong);

        $this->actingAs($user)->get(route('ventes.create'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('ventes/Create')
                ->where('valeurs.lignes.0.compte_id', $this->compte('7052', $ong))
                ->where('valeurs.lignes.0.taxe_id', null)
                ->where('taxes', []));
    }

    public function test_les_documents_d_une_autre_organisation_sont_inaccessibles(): void
    {
        $facture = $this->saisir();
        $autre = User::factory()->create();
        Organisation::factory()->avecMembre($autre)->create();

        $this->actingAs($autre)->get(route('ventes.show', $facture))->assertNotFound();
        $this->actingAs($autre)->get(route('ventes.pdf', $facture))->assertNotFound();
        $this->actingAs($autre)->post(route('ventes.emettre', $facture))->assertNotFound();
    }

    public function test_un_lecteur_ne_saisit_pas(): void
    {
        $lecteur = User::factory()->create();
        $this->organisation->users()->attach($lecteur->id, ['role' => RoleOrganisation::Lecteur->value]);
        $lecteur->switchOrganisation($this->organisation);
        $facture = $this->saisir();

        $this->actingAs($lecteur)->get(route('ventes.show', $facture))->assertOk();
        $this->actingAs($lecteur)->post(route('ventes.emettre', $facture))->assertForbidden();
        $this->actingAs($lecteur)->get(route('ventes.create'))->assertForbidden();
    }

    public function test_montant_en_lettres(): void
    {
        $this->assertSame('zéro francs CFA', MontantEnLettres::convertir(0));
        $this->assertSame('cent dix-neuf mille francs CFA', MontantEnLettres::convertir(11_900_000));
        $this->assertSame('quatre-vingts francs CFA', MontantEnLettres::convertir(8_000));
        $this->assertSame('quatre-vingt mille deux cents francs CFA', MontantEnLettres::convertir(8_020_000));
        $this->assertSame('soixante et onze', MontantEnLettres::nombre(71));
        $this->assertSame('quatre-vingt-onze', MontantEnLettres::nombre(91));
        $this->assertSame('vingt et un', MontantEnLettres::nombre(21));
        $this->assertSame('deux millions trois cent mille', MontantEnLettres::nombre(2_300_000));
        $this->assertSame('un milliard', MontantEnLettres::nombre(1_000_000_000));
        $this->assertSame('mille un', MontantEnLettres::nombre(1001));
    }
}
