<?php

namespace App\Http\Controllers\Comptabilite;

use App\Actions\Ventes\CalculerTotaux;
use App\Actions\Ventes\EmettreFacture;
use App\Actions\Ventes\EnregistrerDocumentVente;
use App\Actions\Ventes\TransformerDevis;
use App\Enums\Referentiel;
use App\Enums\StatutDocumentVente;
use App\Enums\TypeDocumentVente;
use App\Enums\TypeTiers;
use App\Http\Controllers\Controller;
use App\Http\Requests\Comptabilite\DocumentVenteRequest;
use App\Models\Compte;
use App\Models\DocumentVente;
use App\Models\LigneDocumentVente;
use App\Models\Organisation;
use App\Models\Taxe;
use App\Models\Tiers;
use App\Support\Montant;
use App\Support\MontantEnLettres;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Devis et factures de vente : saisie, transformation du devis en facture,
 * émission (numéro définitif et écriture au journal des ventes) et PDF.
 */
class VenteController extends Controller
{
    public function index(Request $request): Response
    {
        $organisation = $this->organisation($request);
        $type = TypeDocumentVente::tryFrom((string) $request->query('type')) ?? TypeDocumentVente::Facture;
        $statut = StatutDocumentVente::tryFrom((string) $request->query('statut'));
        $recherche = trim((string) $request->query('q', ''));

        $documents = DocumentVente::query()
            ->where('organisation_id', $organisation->id)
            ->where('type', $type)
            ->with('tiers:id,nom')
            ->when($statut, fn ($q) => $q->where('statut', $statut))
            ->when($recherche !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('numero', 'ilike', '%'.$recherche.'%')
                ->orWhere('objet', 'ilike', '%'.$recherche.'%')
                ->orWhereHas('tiers', fn ($q) => $q->where('nom', 'ilike', '%'.$recherche.'%'))))
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString()
            ->through(fn (DocumentVente $d) => [
                'id' => $d->id,
                'numero' => $d->numero,
                'date' => $d->date->toDateString(),
                'client' => $d->tiers->nom,
                'objet' => $d->objet,
                'total_ttc' => $d->total_ttc,
                'statut' => $d->statut->value,
                'statut_label' => $this->statutLabel($d),
            ]);

        return Inertia::render('ventes/Index', [
            'documents' => $documents,
            'types' => TypeDocumentVente::options(),
            'filtres' => ['type' => $type->value, 'statut' => $statut?->value, 'q' => $recherche],
            'peutSaisir' => $request->user()->can('saisir', $organisation),
        ]);
    }

    public function create(Request $request): Response
    {
        $organisation = $this->organisation($request);
        Gate::authorize('saisir', $organisation);

        $type = TypeDocumentVente::tryFrom((string) $request->query('type')) ?? TypeDocumentVente::Facture;
        $compte = $this->compteProduitParDefaut($organisation);
        $taxe = $this->taxeParDefaut($organisation);

        return Inertia::render('ventes/Create', [
            ...$this->options($organisation),
            'type' => $type->value,
            'valeurs' => [
                'tiers_id' => (int) $request->query('client') ?: null,
                'date' => today()->toDateString(),
                'date_echeance' => today()->addDays(30)->toDateString(),
                'objet' => '',
                'notes' => '',
                'lignes' => [[
                    'designation' => '', 'quantite' => '1', 'prix_unitaire' => '',
                    'taxe_id' => $taxe, 'compte_id' => $compte,
                ]],
            ],
        ]);
    }

    public function store(DocumentVenteRequest $request, EnregistrerDocumentVente $enregistrer): RedirectResponse
    {
        $organisation = $this->organisation($request);
        Gate::authorize('saisir', $organisation);

        $type = TypeDocumentVente::from($request->validated('type'));
        $document = $enregistrer->handle($organisation, $request->user(), [
            ...$request->entete(),
            'type' => $type,
        ], $request->lignes());

        Inertia::flash('toast', ['type' => 'success', 'message' => $document->intitule().' enregistré'.($type === TypeDocumentVente::Facture ? 'e' : '').'.']);

        return to_route('ventes.show', $document);
    }

    public function show(Request $request, DocumentVente $document): Response
    {
        $organisation = $this->organisation($request);
        $this->verifier($organisation, $document);

        $document->load(['tiers', 'lignes.taxe', 'lignes.compte:id,numero,libelle', 'devis:id,numero', 'facture:id,devis_id,numero', 'ecriture.journal:id,code']);
        $totaux = $this->recapitulatifTva($document);

        return Inertia::render('ventes/Show', [
            'document' => [
                'id' => $document->id,
                'type' => $document->type->value,
                'type_label' => $document->type->label(),
                'numero' => $document->numero,
                'statut' => $document->statut->value,
                'statut_label' => $this->statutLabel($document),
                'date' => $document->date->toDateString(),
                'date_echeance' => $document->date_echeance?->toDateString(),
                'objet' => $document->objet,
                'notes' => $document->notes,
                'client' => [
                    'id' => $document->tiers->id,
                    'nom' => $document->tiers->nom,
                    'nif' => $document->tiers->nif,
                    'adresse' => trim(($document->tiers->adresse ?? '').' '.($document->tiers->ville ?? '')) ?: null,
                ],
                'lignes' => $document->lignes->map(fn (LigneDocumentVente $l) => [
                    'id' => $l->id,
                    'designation' => $l->designation,
                    'quantite' => $this->quantiteAffichee($l->quantite),
                    'prix_unitaire' => $l->prix_unitaire,
                    'taxe' => $l->taxe?->code,
                    'compte' => $l->compte->numero.' '.$l->compte->libelle,
                    'montant_ht' => $l->montant_ht,
                ]),
                'tva' => $totaux,
                'total_ht' => $document->total_ht,
                'total_tva' => $document->total_tva,
                'total_ttc' => $document->total_ttc,
                'en_lettres' => MontantEnLettres::convertir(Montant::enCentimes($document->total_ttc)),
                'devis' => $document->devis ? ['id' => $document->devis->id, 'numero' => $document->devis->numero] : null,
                'facture' => $document->facture ? ['id' => $document->facture->id, 'numero' => $document->facture->numero] : null,
                'ecriture' => $document->ecriture ? [
                    'id' => $document->ecriture->id,
                    'numero' => $document->ecriture->numeroComplet(),
                    'validee' => $document->ecriture->estValidee(),
                ] : null,
            ],
            'peutSaisir' => $request->user()->can('saisir', $organisation),
        ]);
    }

    public function edit(Request $request, DocumentVente $document): Response|RedirectResponse
    {
        $organisation = $this->organisation($request);
        $this->verifier($organisation, $document);
        Gate::authorize('saisir', $organisation);

        if (! $document->estModifiable()) {
            return to_route('ventes.show', $document);
        }

        return Inertia::render('ventes/Edit', [
            ...$this->options($organisation),
            'document' => ['id' => $document->id, 'type' => $document->type->value, 'numero' => $document->numero],
            'type' => $document->type->value,
            'valeurs' => [
                'tiers_id' => $document->tiers_id,
                'date' => $document->date->toDateString(),
                'date_echeance' => $document->date_echeance?->toDateString() ?? '',
                'objet' => $document->objet ?? '',
                'notes' => $document->notes ?? '',
                'lignes' => $document->lignes->map(fn (LigneDocumentVente $l) => [
                    'designation' => $l->designation,
                    'quantite' => $this->quantiteAffichee($l->quantite),
                    'prix_unitaire' => $this->saisie($l->prix_unitaire),
                    'taxe_id' => $l->taxe_id,
                    'compte_id' => $l->compte_id,
                ])->all(),
            ],
        ]);
    }

    public function update(DocumentVenteRequest $request, DocumentVente $document, EnregistrerDocumentVente $enregistrer): RedirectResponse
    {
        $organisation = $this->organisation($request);
        $this->verifier($organisation, $document);
        Gate::authorize('saisir', $organisation);
        abort_unless($document->estModifiable(), 403, 'Ce document ne se modifie plus.');

        $enregistrer->handle($organisation, $request->user(), [
            ...$request->entete(),
            'type' => $document->type,
        ], $request->lignes(), $document);

        Inertia::flash('toast', ['type' => 'success', 'message' => $document->intitule().' mis à jour.']);

        return to_route('ventes.show', $document);
    }

    public function destroy(Request $request, DocumentVente $document): RedirectResponse
    {
        $organisation = $this->organisation($request);
        $this->verifier($organisation, $document);
        Gate::authorize('saisir', $organisation);
        abort_unless($document->estModifiable(), 403, 'Une facture émise ne se supprime pas.');

        $type = $document->type;
        $intitule = $document->intitule();

        DB::transaction(function () use ($document) {
            // Le devis repris dans cette facture redevient modifiable.
            $document->devis()->where('statut', StatutDocumentVente::Transforme)
                ->update(['statut' => StatutDocumentVente::Brouillon]);
            $document->delete();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => $intitule.' supprimé'.($type === TypeDocumentVente::Facture ? 'e' : '').'.']);

        return to_route('ventes.index', ['type' => $type->value]);
    }

    public function emettre(Request $request, DocumentVente $document, EmettreFacture $emettre): RedirectResponse
    {
        $organisation = $this->organisation($request);
        $this->verifier($organisation, $document);
        Gate::authorize('saisir', $organisation);
        abort_unless($document->estFacture(), 404);

        $emettre->handle($organisation, $request->user(), $document);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Facture {$document->numero} émise : écriture créée au brouillard du journal des ventes."]);

        return to_route('ventes.show', $document);
    }

    public function transformer(Request $request, DocumentVente $document, TransformerDevis $transformer): RedirectResponse
    {
        $organisation = $this->organisation($request);
        $this->verifier($organisation, $document);
        Gate::authorize('saisir', $organisation);
        abort_unless($document->type === TypeDocumentVente::Devis && $document->estModifiable(), 404);

        $facture = $transformer->handle($organisation, $request->user(), $document->load('lignes'), today());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Devis {$document->numero} repris en facture brouillon : vérifiez-la puis émettez-la."]);

        return to_route('ventes.show', $facture);
    }

    public function pdf(Request $request, DocumentVente $document): HttpResponse
    {
        $organisation = $this->organisation($request);
        $this->verifier($organisation, $document);

        $document->load(['tiers', 'lignes.taxe']);

        $html = view('ventes.pdf', [
            'organisation' => $organisation,
            'document' => $document,
            'tva' => $this->recapitulatifTva($document),
            'enLettres' => MontantEnLettres::convertir(Montant::enCentimes($document->total_ttc)),
            'quantite' => fn (string $q) => $this->quantiteAffichee($q),
            'montant' => fn (string|int $m) => number_format((float) $m, Montant::enCentimes((string) $m) % 100 === 0 ? 0 : 2, ',', ' '),
        ])->render();

        $options = new Options;
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', false);
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4');
        $dompdf->render();

        $nom = str_replace(' ', '-', strtolower($document->type->label().'-'.($document->numero ?? 'brouillon-'.$document->id))).'.pdf';

        return response((string) $dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('telecharger') ? 'attachment' : 'inline').'; filename="'.$nom.'"',
        ]);
    }

    /**
     * TVA par code, en centimes convertis en unités.
     *
     * @return list<array{code: string, libelle: string, base: string, montant: string}>
     */
    private function recapitulatifTva(DocumentVente $document): array
    {
        return $document->lignes
            ->filter(fn (LigneDocumentVente $l) => $l->taxe !== null)
            ->groupBy('taxe_id')
            ->map(function ($lignes) {
                /** @var Taxe $taxe */
                $taxe = $lignes->first()->taxe;
                $base = $lignes->sum(fn (LigneDocumentVente $l) => Montant::enCentimes($l->montant_ht));

                return [
                    'code' => $taxe->code,
                    'libelle' => $taxe->libelle,
                    'base' => Montant::versDecimal($base),
                    'montant' => Montant::versDecimal(CalculerTotaux::tva($base, (string) $taxe->taux)),
                ];
            })
            ->values()
            ->all();
    }

    private function statutLabel(DocumentVente $document): string
    {
        return match (true) {
            $document->type === TypeDocumentVente::Devis && $document->statut === StatutDocumentVente::Brouillon => 'En cours',
            default => $document->statut->label(),
        };
    }

    private function quantiteAffichee(string $quantite): string
    {
        return str_replace('.', ',', rtrim(rtrim($quantite, '0'), '.'));
    }

    private function saisie(string $montant): string
    {
        return str_ends_with($montant, '.00') ? substr($montant, 0, -3) : $montant;
    }

    /**
     * Compte de produit proposé sur une nouvelle ligne : services vendus
     * (7061 en SYSCOHADA, 7052 en SYCEBNL), modifiable par ligne. À confirmer.
     */
    private function compteProduitParDefaut(Organisation $organisation): ?int
    {
        $numeros = $organisation->referentiel === Referentiel::Sycebnl
            ? ['7052', '7051', '705']
            : ['7061', '706', '7011', '701'];

        $comptes = $organisation->comptes()->imputables()->whereIn('numero', $numeros)->pluck('id', 'numero');

        foreach ($numeros as $numero) {
            if ($comptes->has($numero)) {
                return $comptes->get($numero);
            }
        }

        return $organisation->comptes()->imputables()->where('classe', 7)->orderBy('numero')->value('id');
    }

    private function taxeParDefaut(Organisation $organisation): ?int
    {
        if (! $organisation->assujetti_tva) {
            return null;
        }

        return $organisation->taxes()->where('actif', true)->where('categorie', 'normal')
            ->get()->first(fn (Taxe $t) => $t->applicableLe(today()))?->id;
    }

    /**
     * @return array<string, mixed>
     */
    private function options(Organisation $organisation): array
    {
        return [
            'clients' => $organisation->tiers()->where('actif', true)
                ->orderByRaw('case when type = ? then 0 else 1 end', [TypeTiers::Client->value])
                ->orderBy('nom')
                ->get(['id', 'code', 'nom', 'type'])
                ->map(fn (Tiers $t) => ['value' => (string) $t->id, 'label' => "{$t->nom} ({$t->code})"]),
            'comptes' => $organisation->comptes()->imputables()->where('classe', 7)->orderBy('numero')
                ->get(['id', 'numero', 'libelle'])
                ->map(fn (Compte $c) => [$c->id, $c->numero, $c->libelle]),
            'taxes' => $organisation->assujetti_tva ? $organisation->taxes()->where('actif', true)->orderBy('code')
                ->get(['id', 'code', 'libelle', 'taux', 'categorie'])
                ->map(fn (Taxe $t) => [
                    'id' => $t->id,
                    'code' => $t->code,
                    'libelle' => $t->libelle,
                    'taux' => (string) $t->taux,
                ]) : [],
        ];
    }

    private function organisation(Request $request): Organisation
    {
        return $request->user()->currentOrganisation;
    }

    private function verifier(Organisation $organisation, DocumentVente $document): void
    {
        abort_unless($document->organisation_id === $organisation->id, 404);
        Gate::authorize('view', $organisation);
    }
}
