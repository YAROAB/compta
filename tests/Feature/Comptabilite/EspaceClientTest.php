<?php

namespace Tests\Feature\Comptabilite;

use App\Actions\Comptabilite\ChargerPlanComptable;
use App\Actions\Comptabilite\CreerExercice;
use App\Actions\Comptabilite\CreerJournauxParDefaut;
use App\Enums\OriginePiece;
use App\Enums\RoleOrganisation;
use App\Models\Organisation;
use App\Models\PieceJustificative;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EspaceClientTest extends TestCase
{
    use RefreshDatabase;

    private User $comptable;

    private User $client;

    private Organisation $organisation;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->comptable = User::factory()->create();
        $this->client = User::factory()->create(['name' => 'Gérant Client']);
        $this->organisation = Organisation::factory()->avecMembre($this->comptable)->create(['nom' => 'Entreprise Test']);
        $this->organisation->users()->attach($this->client->id, ['role' => RoleOrganisation::Client->value]);
        app(ChargerPlanComptable::class)->handle($this->organisation);
        app(CreerJournauxParDefaut::class)->handle($this->organisation);
        app(CreerExercice::class)->handle($this->organisation, '2026', Carbon::parse('2026-01-01'), Carbon::parse('2026-12-31'));
    }

    /** PDF minimal d'une page contenant le texte donné. */
    private function pdf(string $texte): string
    {
        $flux = "BT /F1 10 Tf 14 TL 40 800 Td\n";
        foreach (array_filter(explode("\n", $texte)) as $ligne) {
            $flux .= '('.addcslashes(trim($ligne), '()\\').") '\n";
        }
        $flux .= 'ET';

        $objets = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($flux)." >>\nstream\n$flux\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];

        $pdf = "%PDF-1.4\n";
        $positions = [];
        foreach ($objets as $i => $objet) {
            $positions[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n$objet\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objets) + 1)."\n0000000000 65535 f \n";
        foreach ($positions as $p) {
            $pdf .= sprintf("%010d 00000 n \n", $p);
        }

        return $pdf."trailer\n<< /Size ".(count($objets) + 1)." /Root 1 0 R >>\nstartxref\n$xref\n%%EOF";
    }

    private function facture(string $nom = 'facture.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($nom, $this->pdf("GARAGE DU FLEUVE\nFACTURE N 77\nNiamey, le 12/03/2026\nNet a payer 59 000 FCFA"));
    }

    public function test_le_client_depose_ses_pieces_meme_illisibles(): void
    {
        $this->actingAs($this->client)->post(route('depot.store'), [
            'fichiers' => [$this->facture(), UploadedFile::fake()->createWithContent('vide.pdf', $this->pdf(''))],
            'commentaire' => 'Réparation du camion',
        ])->assertRedirect(route('depot.index'))->assertSessionHasNoErrors();

        $pieces = PieceJustificative::orderBy('id')->get();
        $this->assertCount(2, $pieces);
        $this->assertSame(OriginePiece::Client, $pieces[0]->origine);
        $this->assertSame($this->client->id, $pieces[0]->user_id);
        $this->assertSame('Réparation du camion', $pieces[0]->commentaire);
        $this->assertSame(5_900_000, $pieces[0]->analyse['ttc']);
        $this->assertNull($pieces[1]->texte);
        $this->assertNull($pieces[1]->analyse);
        Storage::disk('local')->assertExists($pieces[1]->chemin);

        $this->get(route('depot.index'))->assertInertia(fn (Assert $page) => $page
            ->component('depot/Index')
            ->has('pieces', 2)
            ->where('pieces.0.statut', 'recue')
            ->where('pieces.0.deposant', 'Gérant Client'));
    }

    public function test_le_depot_refuse_un_format_inconnu(): void
    {
        $this->actingAs($this->client)->post(route('depot.store'), [
            'fichiers' => [UploadedFile::fake()->createWithContent('notes.txt', 'bonjour')],
        ])->assertSessionHasErrors('fichiers.0');

        $this->post(route('depot.store'), [])->assertSessionHasErrors('fichiers');
        $this->assertSame(0, PieceJustificative::count());
    }

    public function test_le_client_ne_voit_que_son_espace(): void
    {
        $piece = $this->organisation->pieces()->create([
            'chemin' => 'pieces/x.pdf', 'nom_original' => 'interne.pdf', 'mime' => 'application/pdf', 'taille' => 10,
        ]);

        $this->actingAs($this->client);
        foreach (['dashboard', 'ecritures.index', 'balance', 'grand-livre', 'pieces.index', 'acces-clients.index', 'tiers.index'] as $route) {
            $this->get(route($route))->assertRedirect(route('depot.index'));
        }
        $this->get(route('pieces.fichier', $piece))->assertRedirect(route('depot.index'));
        $this->get(route('depot.fichier', $piece))->assertNotFound();
        $this->post(route('ecritures.store'), [])->assertRedirect(route('depot.index'));
        $this->assertSame(0, $this->organisation->ecritures()->count());

        $this->get(route('depot.index'))->assertInertia(fn (Assert $page) => $page
            ->where('organisation.role', 'client')
            ->has('pieces', 0));
    }

    public function test_le_tableau_multi_dossiers_n_affiche_pas_les_dossiers_ou_l_on_est_client(): void
    {
        $this->actingAs($this->client)->get(route('dossiers.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('dossiers/Index')
                ->has('dossiers', 0));
    }

    public function test_le_cabinet_comptabilise_une_piece_du_client(): void
    {
        $this->actingAs($this->client)->post(route('depot.store'), [
            'fichiers' => [UploadedFile::fake()->createWithContent('vide.pdf', $this->pdf(''))],
        ]);
        $piece = PieceJustificative::firstOrFail();

        $this->actingAs($this->comptable)->get(route('pieces.index'))->assertInertia(fn (Assert $page) => $page
            ->component('pieces/Index')
            ->has('pieces', 1)
            ->where('pieces.0.client', true)
            ->where('pieces.0.lue', false));

        // Pièce illisible : la saisie s'ouvre quand même, à compléter à la main.
        $this->get(route('ecritures.create', ['piece' => $piece->id]))
            ->assertInertia(fn (Assert $page) => $page->component('ecritures/Create')->where('piece.id', $piece->id));

        $compte = fn (string $numero) => $this->organisation->comptes()->where('numero', $numero)->value('id');
        $this->post(route('ecritures.store'), [
            'journal_id' => $this->organisation->journaux()->where('code', 'AC')->value('id'),
            'date' => '2026-03-12',
            'libelle' => 'Réparation camion',
            'piece_id' => $piece->id,
            'lignes' => [
                ['compte_id' => $compte('6241'), 'debit' => 59_000],
                ['compte_id' => $compte('4011'), 'credit' => 59_000],
            ],
        ])->assertSessionHasNoErrors();

        $this->get(route('pieces.index'))->assertInertia(fn (Assert $page) => $page->has('pieces', 0));
        $this->actingAs($this->client)->get(route('depot.index'))
            ->assertInertia(fn (Assert $page) => $page->where('pieces.0.statut', 'comptabilisee'));
    }

    public function test_le_cabinet_ecarte_une_piece_avec_un_motif(): void
    {
        $this->actingAs($this->client)->post(route('depot.store'), ['fichiers' => [$this->facture()]]);
        $piece = PieceJustificative::firstOrFail();

        $this->actingAs($this->comptable)->post(route('pieces.ecarter', $piece), [])->assertSessionHasErrors('motif');
        $this->post(route('pieces.ecarter', $piece), ['motif' => 'Doublon de la facture 77'])
            ->assertRedirect(route('pieces.index'));

        $this->get(route('pieces.index'))->assertInertia(fn (Assert $page) => $page->has('pieces', 0));
        $this->actingAs($this->client)->get(route('depot.index'))->assertInertia(fn (Assert $page) => $page
            ->where('pieces.0.statut', 'ecartee')
            ->where('pieces.0.motif_ecart', 'Doublon de la facture 77'));
        $this->get(route('depot.fichier', $piece))->assertOk();
    }

    public function test_l_ecart_d_une_piece_d_une_autre_organisation_est_introuvable(): void
    {
        $autre = Organisation::factory()->create();
        $piece = $autre->pieces()->create([
            'chemin' => 'pieces/x.pdf', 'nom_original' => 'x.pdf', 'mime' => 'application/pdf', 'taille' => 10, 'origine' => OriginePiece::Client,
        ]);

        $this->actingAs($this->comptable)->post(route('pieces.ecarter', $piece), ['motif' => 'x'])->assertNotFound();
        $this->get(route('depot.fichier', $piece))->assertNotFound();
    }

    public function test_l_administrateur_ouvre_et_retire_un_acces_client(): void
    {
        $this->actingAs($this->comptable)->get(route('acces-clients.index'))->assertInertia(fn (Assert $page) => $page
            ->component('acces-clients/Index')
            ->has('clients', 1));

        $this->post(route('acces-clients.store'), ['nom' => 'Nouveau Client', 'email' => 'nouveau@exemple.ne'])
            ->assertSessionHasErrors('password');
        $this->post(route('acces-clients.store'), ['nom' => 'Nouveau Client', 'email' => 'nouveau@exemple.ne', 'password' => 'provisoire-2026'])
            ->assertRedirect(route('acces-clients.index'));

        $nouveau = User::where('email', 'nouveau@exemple.ne')->firstOrFail();
        $this->assertTrue(Hash::check('provisoire-2026', $nouveau->password));
        $this->assertSame(RoleOrganisation::Client, $nouveau->roleIn($this->organisation));
        $this->assertSame($this->organisation->id, $nouveau->current_organisation_id);

        // Compte existant : rattaché sans mot de passe ; déjà membre : refusé.
        $existant = User::factory()->create();
        $this->post(route('acces-clients.store'), ['nom' => 'X', 'email' => $existant->email])->assertSessionHasNoErrors();
        $this->assertSame(RoleOrganisation::Client, $existant->roleIn($this->organisation));
        $this->post(route('acces-clients.store'), ['nom' => 'X', 'email' => $this->client->email])->assertSessionHasErrors('email');

        $this->delete(route('acces-clients.destroy', $nouveau))->assertRedirect(route('acces-clients.index'));
        $this->assertNull($nouveau->fresh()->roleIn($this->organisation));
        $this->delete(route('acces-clients.destroy', $this->comptable))->assertNotFound();
    }

    public function test_seul_l_administrateur_gere_les_acces_clients(): void
    {
        $comptable = User::factory()->create();
        $this->organisation->users()->attach($comptable->id, ['role' => RoleOrganisation::Comptable->value]);

        $this->actingAs($comptable)->get(route('acces-clients.index'))->assertForbidden();
        $this->post(route('acces-clients.store'), ['nom' => 'X', 'email' => 'x@exemple.ne', 'password' => 'provisoire-2026'])->assertForbidden();
        $this->get(route('pieces.index'))->assertOk();
    }
}
