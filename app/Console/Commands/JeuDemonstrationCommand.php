<?php

namespace App\Console\Commands;

use App\Actions\Comptabilite\AffecterResultat;
use App\Actions\Comptabilite\CloturerExercice;
use App\Actions\Comptabilite\ContrePasserEcriture;
use App\Actions\Comptabilite\CreerExercice;
use App\Actions\Comptabilite\EnregistrerEcriture;
use App\Actions\Comptabilite\GenererLiquidationTva;
use App\Actions\Comptabilite\Lettrer;
use App\Actions\Comptabilite\ValiderEcriture;
use App\Enums\Referentiel;
use App\Enums\TypeTiers;
use App\Models\Ecriture;
use App\Models\Exercice;
use App\Models\LigneEcriture;
use App\Models\Organisation;
use App\Models\Periode;
use App\Models\User;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use stdClass;

/**
 * Jeu de démonstration SYSCOHADA : la vie d'une SARL de services
 * informatiques, de sa constitution (janvier 2025) à aujourd'hui.
 *
 * Tous les montants, taux et durées sont ILLUSTRATIFS (à confirmer par un
 * expert-comptable) : TVA 19 %, CNSS 5,25 % salariale et 16,4 % patronale,
 * retenue sur salaires forfaitaire de 9 %, impôt sur les bénéfices 30 %,
 * retenue de 10 % sur dividendes, amortissements linéaires.
 */
class JeuDemonstrationCommand extends Command
{
    protected $signature = 'compta:jeu-demo
        {organisation : Identifiant de l\'organisation (SYSCOHADA, sans écriture)}
        {--jusqu-au= : Dernière date d\'écriture (aujourd\'hui par défaut)}';

    protected $description = 'Génère un jeu d\'écritures de démonstration, de la constitution de la société à aujourd\'hui';

    private const TVA = 19;

    private Organisation $organisation;

    private User $auteur;

    private string $aujourdhui;

    /** @var array<string, int> */
    private array $comptes = [];

    /** @var array<string, int> */
    private array $journaux = [];

    /** @var array<string, int> */
    private array $taxes = [];

    /** @var array<string, int> */
    private array $tiers = [];

    /** @var list<array{date: string, priorite: int, ordre: int, action: Closure}> */
    private array $file = [];

    private int $ordre = 0;

    /** Postes ouverts (facture en attente de règlement), par clé. @var array<string, array{groupe: stdClass, montant: int}> */
    private array $ouverts = [];

    /** @var array<string, int> */
    private array $compteurs = [];

    public function __construct(
        private EnregistrerEcriture $enregistrer,
        private ValiderEcriture $valider,
        private ContrePasserEcriture $contrePasser,
        private Lettrer $lettrer,
        private GenererLiquidationTva $liquidation,
        private CreerExercice $creerExercice,
        private CloturerExercice $cloturer,
        private AffecterResultat $affecter,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $organisation = Organisation::find($this->argument('organisation'));

        if ($organisation === null || $organisation->referentiel !== Referentiel::Syscohada) {
            $this->error('Organisation SYSCOHADA introuvable.');

            return self::FAILURE;
        }

        if ($organisation->ecritures()->exists() || $organisation->tiers()->exists()) {
            $this->error('Cette organisation a déjà des écritures ou des tiers : le jeu de démonstration se charge sur un dossier vide.');

            return self::FAILURE;
        }

        $auteur = $organisation->users()->orderBy('users.id')->first();

        if ($auteur === null) {
            $this->error('Aucun utilisateur rattaché à cette organisation.');

            return self::FAILURE;
        }

        $this->organisation = $organisation;
        $this->auteur = $auteur;
        $this->aujourdhui = Carbon::parse($this->option('jusqu-au') ?: now()->toDateString())->toDateString();

        if ($this->aujourdhui < '2026-01-01' || $this->aujourdhui > '2026-12-31') {
            $this->error('Le scénario couvre 2025 et 2026 : la date de fin doit être en 2026.');

            return self::FAILURE;
        }

        try {
            DB::transaction(function () {
                $this->preparer();
                $this->planifier();
                $this->executer('2025-12-31');
                $this->cloturer2025();
                $this->executer($this->aujourdhui);
                $this->brouillard();
            });
        } finally {
            Carbon::setTestNow();
        }

        $this->bilan();

        return self::SUCCESS;
    }

    // ------------------------------------------------------------------
    // Préparation : exercices, comptes, journaux, tiers
    // ------------------------------------------------------------------

    private function preparer(): void
    {
        $o = $this->organisation;

        foreach (['2025', '2026'] as $annee) {
            if (! $o->exercices()->whereDate('date_debut', "$annee-01-01")->exists()) {
                $this->creerExercice->handle($o, $annee, Carbon::parse("$annee-01-01"), Carbon::parse("$annee-12-31"));
            }
        }

        $this->comptes = $o->comptes()->where('regroupement', false)->where('actif', true)->pluck('id', 'numero')->all();
        $this->journaux = $o->journaux()->pluck('id', 'code')->all();
        $this->taxes = $o->taxes()->pluck('id', 'code')->all();

        $tiers = [
            // code, nom, type, compte collectif
            ['C-SAHEL', 'Sahel Connect SA', TypeTiers::Client, '4111'],
            ['C-BANQUE', 'Banque du Fleuve', TypeTiers::Client, '4111'],
            ['C-PHARMA', 'Pharmacie du Plateau', TypeTiers::Client, '4111'],
            ['C-HOTEL', 'Hôtel des Dunes', TypeTiers::Client, '4111'],
            ['C-ONG', 'ONG Espoir Sahel (exonérée)', TypeTiers::Client, '4111'],
            ['C-TENERE', 'Transport Ténéré SARL', TypeTiers::Client, '4111'],
            ['F-BAIL', 'Immobilière du Fleuve (bailleur)', TypeTiers::Fournisseur, '4011'],
            ['F-BUREAU', 'Niger Bureautique (grossiste)', TypeTiers::Fournisseur, '4011'],
            ['F-ELEC', 'Compagnie d\'électricité', TypeTiers::Fournisseur, '4011'],
            ['F-TEL', 'Opérateur télécom et internet', TypeTiers::Fournisseur, '4011'],
            ['F-EXPERT', 'Cabinet d\'expertise comptable', TypeTiers::Fournisseur, '4011'],
            ['F-CLOUD', 'CloudHost Inc. (étranger, USD)', TypeTiers::Fournisseur, '4011'],
            ['F-EQUIP', 'Équipements Pro (immobilisations)', TypeTiers::Fournisseur, '4812'],
            ['F-AUTO', 'Garage Central (véhicules)', TypeTiers::Fournisseur, '4812'],
            ['F-LOGI', 'Éditeur de logiciels de gestion', TypeTiers::Fournisseur, '4041'],
        ];

        foreach ($tiers as [$code, $nom, $type, $compte]) {
            $this->tiers[$code] = $o->tiers()->create([
                'compte_id' => $this->compte($compte),
                'type' => $type,
                'code' => $code,
                'nom' => $nom,
                'ville' => $code === 'F-CLOUD' ? null : 'Niamey',
                'actif' => true,
            ])->id;
        }
    }

    // ------------------------------------------------------------------
    // Scénario
    // ------------------------------------------------------------------

    private function planifier(): void
    {
        $this->constitution();

        for ($n = 1; $n <= 23; $n++) {
            $this->mois($n);
        }

        $this->evenements2025();
        $this->evenements2026();
    }

    /**
     * Janvier 2025 : capital, frais de constitution, investissements,
     * emprunt.
     */
    private function constitution(): void
    {
        $this->plan('2025-01-06', fn () => $this->ecrire('OD', '2025-01-06', 'STATUTS', 'Constitution : souscription du capital (promesse d\'apport des associés)', [
            ['4612', 15_000_000, 0, 'libelle' => 'Apports en numéraire promis'],
            ['1012', 0, 15_000_000, 'libelle' => 'Capital souscrit, appelé, non versé'],
        ]));

        $this->plan('2025-01-08', function () {
            $this->ecrire('BQ', '2025-01-08', 'VIR-CAPITAL', 'Libération du capital : versement des associés en banque', [
                ['5211', 15_000_000, 0],
                ['4612', 0, 15_000_000],
            ]);
            $this->ecrire('OD', '2025-01-08', 'STATUTS', 'Capital entièrement libéré : virement de 1012 à 1013', [
                ['1012', 15_000_000, 0],
                ['1013', 0, 15_000_000],
            ]);
        });

        $this->plan('2025-01-10', fn () => $this->ecrire('BQ', '2025-01-10', 'NOT-001', 'Frais de constitution : notaire, RCCM et timbres (passés en charges)', [
            ['6324', 400_000, 0, 'libelle' => 'Honoraires du notaire'],
            ['6462', 150_000, 0, 'libelle' => 'Droits et timbres'],
            ['4452', 76_000, 0, 'tva' => 400_000],
            ['5211', 0, 626_000],
        ]));

        $this->plan('2025-01-15', function () {
            $this->ecrire('BQ', '2025-01-15', 'BAIL', 'Dépôt de garantie du bail : deux mois de loyer (récupérable en fin de bail)', [
                ['2751', 600_000, 0],
                ['5211', 0, 600_000],
            ]);
            $this->ecrire('BQ', '2025-01-15', 'CCA-001', 'Avance en compte courant du gérant associé', [
                ['5211', 5_000_000, 0],
                ['4621', 0, 5_000_000],
            ]);
            $this->ecrire('BQ', '2025-01-15', 'VIR-CAISSE', 'Retrait pour alimenter la caisse', [
                ['585', 300_000, 0],
                ['5211', 0, 300_000],
            ]);
            $this->ecrire('CA', '2025-01-15', 'VIR-CAISSE', 'Alimentation de la caisse', [
                ['5711', 300_000, 0],
                ['585', 0, 300_000],
            ]);
        });

        // Immobilisations : la TVA va en 4451 (récupérable sur immobilisations).
        $this->plan('2025-01-20', function () {
            $e = $this->ecrire('AC', '2025-01-20', 'EQP-2025-014', 'Acquisition de 12 postes de travail et d\'un serveur', [
                ['2442', 3_600_000, 0, 'libelle' => '12 postes de travail (amortis sur 3 ans)'],
                ['2442', 1_200_000, 0, 'libelle' => 'Serveur (amorti sur 4 ans)'],
                ['4451', 912_000, 0],
                ['4812', 0, 5_712_000, 'tiers' => 'F-EQUIP'],
            ]);
            $this->ouvrir('immo-info', '4812', 'F-EQUIP', $e);
            $this->plan('2025-02-05', fn () => $this->regler('immo-info', '2025-02-05', 'Règlement Équipements Pro : postes et serveur'));
        });

        $this->plan('2025-01-22', function () {
            $e = $this->ecrire('AC', '2025-01-22', 'EQP-2025-019', 'Acquisition du mobilier de bureau', [
                ['2444', 1_800_000, 0, 'libelle' => 'Bureaux, sièges, armoires (amortis sur 10 ans)'],
                ['4451', 342_000, 0],
                ['4812', 0, 2_142_000, 'tiers' => 'F-EQUIP'],
            ]);
            $this->ouvrir('immo-mobilier', '4812', 'F-EQUIP', $e);
            $this->plan('2025-02-05', fn () => $this->regler('immo-mobilier', '2025-02-05', 'Règlement Équipements Pro : mobilier'));
        });

        $this->plan('2025-01-27', function () {
            $this->vente('2025-01-27', 'v-premiere', 'C-PHARMA', 'Première vente : installation d\'un réseau local', 500_000, 0);
            $this->plan('2025-02-20', fn () => $this->regler('v-premiere', '2025-02-20', 'Encaissement Pharmacie du Plateau'));
        });

        $this->plan('2025-01-31', fn () => $this->liquiderTva('2025-01'), 9);

        // Février : emprunt bancaire et véhicule.
        $this->plan('2025-02-01', function () {
            $this->ecrire('BQ', '2025-02-01', 'PRET-0457', 'Déblocage de l\'emprunt bancaire : 8 000 000 sur 40 mois à 9 %', [
                ['5211', 8_000_000, 0],
                ['162', 0, 8_000_000],
            ]);
            $e = $this->ecrire('AC', '2025-02-01', 'GC-2025-031', 'Acquisition d\'un véhicule utilitaire', [
                ['2451', 9_000_000, 0, 'libelle' => 'Véhicule utilitaire (amorti sur 5 ans)'],
                ['4451', 1_710_000, 0],
                ['4812', 0, 10_710_000, 'tiers' => 'F-AUTO'],
            ]);
            $this->ouvrir('immo-auto', '4812', 'F-AUTO', $e);
            $this->plan('2025-02-10', fn () => $this->regler('immo-auto', '2025-02-10', 'Règlement Garage Central : véhicule'));
        });

        $this->plan('2025-03-03', function () {
            $e = $this->ecrire('AC', '2025-03-03', 'LOG-7781', 'Acquisition d\'un logiciel de gestion (licence perpétuelle)', [
                ['2131', 1_440_000, 0, 'libelle' => 'Logiciel de gestion (amorti sur 3 ans)'],
                ['4451', 273_600, 0],
                ['4041', 0, 1_713_600, 'tiers' => 'F-LOGI'],
            ]);
            $this->ouvrir('immo-logiciel', '4041', 'F-LOGI', $e);
            $this->plan('2025-03-28', fn () => $this->regler('immo-logiciel', '2025-03-28', 'Règlement de l\'éditeur du logiciel'));
        });
    }

    /**
     * Opérations courantes du mois n (1 = février 2025… 23 = décembre 2026).
     */
    private function mois(int $n): void
    {
        $annee = 2025 + intdiv($n, 12);
        $m = $n % 12 + 1;
        $cle = sprintf('%04d-%02d', $annee, $m);
        $fin = Carbon::parse("$cle-01")->endOfMonth()->day;
        $j = fn (int $jour) => sprintf('%s-%02d', $cle, min($jour, $fin));
        $suivant = Carbon::parse("$cle-01")->addMonth()->format('Y-m');
        $nomMois = Carbon::parse("$cle-01")->locale('fr')->translatedFormat('F Y');

        // Loyer : facture le 1er, payée le 5.
        $this->plan($j(1), function () use ($j, $n, $nomMois) {
            $this->achat($j(1), "loyer-$n", 'F-BAIL', "Loyer des bureaux de $nomMois", '6222', 300_000);
            $this->plan($j(5), fn () => $this->regler("loyer-$n", $j(5), "Paiement du loyer de $nomMois"));
        });

        // Alimentation de la caisse par virement interne (compte 585).
        $this->plan($j(2), function () use ($j) {
            $this->ecrire('BQ', $j(2), 'VIR-CAISSE', 'Retrait pour alimenter la caisse', [
                ['585', 150_000, 0],
                ['5211', 0, 150_000],
            ]);
            $this->ecrire('CA', $j(2), 'VIR-CAISSE', 'Alimentation de la caisse', [
                ['5711', 150_000, 0],
                ['585', 0, 150_000],
            ]);
        });

        // Contrat de maintenance mensuel.
        $this->plan($j(3), function () use ($j, $n, $annee, $nomMois, $suivant) {
            $this->vente($j(3), "maint-$n", 'C-SAHEL', "Maintenance informatique de $nomMois", $annee === 2025 ? 1_800_000 : 2_000_000, 0);
            $this->plan("$suivant-10", fn () => $this->regler("maint-$n", "$suivant-10", "Encaissement Sahel Connect : maintenance de $nomMois"));
        });

        // Petites dépenses payées en espèces (sans TVA récupérable).
        $this->plan($j(8), fn () => $this->ecrire('CA', $j(8), null, 'Fournitures de bureau payées en espèces', [
            ['6055', 35_000, 0],
            ['5711', 0, 35_000],
        ]));
        $this->plan($j(18), fn () => $this->ecrire('CA', $j(18), null, 'Carburant du véhicule payé en espèces', [
            ['6053', 60_000, 0],
            ['5711', 0, 60_000],
        ]));
        $this->plan($j(25), fn () => $this->ecrire('CA', $j(25), null, 'Courses et taxis payés en espèces', [
            ['6183', 15_000, 0],
            ['5711', 0, 15_000],
        ]));

        // Achat de marchandises (matériel revendu), payé le 25 du mois suivant.
        $this->plan($j(12), function () use ($j, $n, $suivant, $nomMois) {
            $this->achat($j(12), "am-$n", 'F-BUREAU', "Achat de marchandises : matériel informatique à revendre ($nomMois)", '6011', 600_000 + 50_000 * ($n % 4));
            $this->plan("$suivant-25", fn () => $this->regler("am-$n", "$suivant-25", "Paiement Niger Bureautique : achats de $nomMois"));
        });

        // Vente de marchandises, encaissée le 20 du mois suivant.
        $client = $n % 2 === 0 ? 'C-HOTEL' : 'C-PHARMA';
        $this->plan($j(14), function () use ($j, $n, $client, $suivant, $cle) {
            $this->vente($j(14), "vm-$n", $client, 'Vente de matériel informatique', 0, 1_000_000 + 100_000 * ($n % 4));

            // Août 2026 : le client paie comptant et obtient un escompte (voir evenements2026).
            if ($cle !== '2026-08') {
                $this->plan("$suivant-20", fn () => $this->regler("vm-$n", "$suivant-20", 'Encaissement de la vente de matériel'));
            }
        });

        // Projet de développement facturé tous les deux mois (avril 2025 : voir l'acompte).
        if ($n % 2 === 1 && $cle !== '2025-04') {
            $this->plan($j(16), function () use ($j, $n, $suivant) {
                $this->vente($j(16), "dev-$n", 'C-BANQUE', 'Développement d\'application : lot livré', 3_000_000, 0);
                $this->plan("$suivant-20", fn () => $this->regler("dev-$n", "$suivant-20", 'Encaissement Banque du Fleuve : lot de développement'));
            });
        }

        // Formation trimestrielle à un client exonéré de TVA.
        if ($n % 3 === 2) {
            $this->plan($j(17), function () use ($j, $n, $suivant) {
                $this->vente($j(17), "form-$n", 'C-ONG', 'Formation bureautique (client exonéré de TVA)', 600_000, 0, exonere: true);
                $this->plan("$suivant-15", fn () => $this->regler("form-$n", "$suivant-15", 'Encaissement ONG Espoir Sahel : formation'));
            });
        }

        // Vente au comptant en espèces, un mois sur trois.
        if ($n % 3 === 0) {
            $this->plan($j(21), fn () => $this->ecrire('CA', $j(21), $this->numero('TC', $j(21)), 'Vente au comptant d\'accessoires (ticket de caisse)', [
                ['5711', 119_000, 0],
                ['7011', 0, 100_000],
                ['4431', 0, 19_000, 'tva' => 100_000],
            ]));
        }

        // Électricité et télécommunications : factures le 20, payées le 28.
        $this->plan($j(20), function () use ($j, $n, $nomMois) {
            $this->achat($j(20), "elec-$n", 'F-ELEC', "Électricité de $nomMois", '6052', 85_000 + 5_000 * ($n % 3));
            $this->achat($j(20), "tel-$n", 'F-TEL', "Téléphone et internet de $nomMois", '6281', 120_000);
            $this->plan($j(28), function () use ($j, $n) {
                $this->regler("elec-$n", $j(28), 'Paiement de la facture d\'électricité');
                $this->regler("tel-$n", $j(28), 'Paiement de la facture de téléphone et internet');
                $this->ecrire('BQ', $j(28), 'RELEVE', 'Frais de tenue de compte prélevés par la banque', [
                    ['6318', 15_000, 0],
                    ['5211', 0, 15_000],
                ]);
            });
        });

        // Paie : bulletin, charges patronales, paiement du net, puis
        // reversement des cotisations et de l'impôt le 15 du mois suivant.
        $this->plan($j(31), function () use ($j, $annee, $nomMois, $suivant) {
            $brut = $annee === 2025 ? 1_800_000 : 2_400_000;
            $retraiteSalariale = (int) ($brut * 0.0525);
            $impot = (int) ($brut * 0.09);
            $net = $brut - $retraiteSalariale - $impot;
            $famille = (int) ($brut * 0.084);
            $accidents = (int) ($brut * 0.0175);
            $retraitePatronale = (int) ($brut * 0.0625);

            $paie = $this->ecrire('OD', $j(31), "PAIE $nomMois", "Salaires de $nomMois : bulletins de paie", [
                ['6611', $brut, 0, 'libelle' => 'Salaires bruts'],
                ['4313', 0, $retraiteSalariale, 'libelle' => 'CNSS : part salariale retenue (5,25 %)'],
                ['4472', 0, $impot, 'libelle' => 'Impôt sur salaires retenu à la source'],
                ['422', 0, $net, 'libelle' => 'Net à payer aux salariés'],
            ]);
            $this->ecrire('OD', $j(31), "PAIE $nomMois", "Charges patronales de $nomMois (CNSS 16,4 %)", [
                ['6641', $famille + $accidents + $retraitePatronale, 0],
                ['4311', 0, $famille, 'libelle' => 'Prestations familiales (8,4 %)'],
                ['4312', 0, $accidents, 'libelle' => 'Accidents du travail (1,75 %)'],
                ['4313', 0, $retraitePatronale, 'libelle' => 'Retraite : part patronale (6,25 %)'],
            ]);
            $virement = $this->ecrire('BQ', $j(31), 'VIR-PAIE', "Virement des salaires nets de $nomMois", [
                ['422', $net, 0],
                ['5211', 0, $net],
            ]);
            $this->lettrer->handle($this->organisation, [$this->ligne($paie, '422'), $this->ligne($virement, '422')]);

            $this->plan("$suivant-15", fn () => $this->ecrire('BQ', "$suivant-15", 'CNSS-IMPOTS', "Reversement des cotisations CNSS et de l'impôt sur salaires de $nomMois", [
                ['4311', $famille, 0],
                ['4312', $accidents, 0],
                ['4313', $retraiteSalariale + $retraitePatronale, 0],
                ['4472', $impot, 0],
                ['5211', 0, $famille + $accidents + $retraiteSalariale + $retraitePatronale + $impot],
            ]));
        });

        // Échéance de l'emprunt : 200 000 de capital et les intérêts du mois
        // (0,75 % du capital restant dû).
        if ($n <= 40) {
            $interets = 60_000 - 1_500 * ($n - 1);
            $this->plan($j(31), fn () => $this->ecrire('BQ', $j(31), 'PRET-0457', "Échéance n° $n de l'emprunt : capital et intérêts", [
                ['162', 200_000, 0, 'libelle' => 'Remboursement du capital'],
                ['6712', $interets, 0, 'libelle' => 'Intérêts du mois'],
                ['5211', 0, 200_000 + $interets],
            ]));
        }

        $this->plan($j(31), fn () => $this->liquiderTva($cle), 9);
    }

    private function evenements2025(): void
    {
        // Acompte reçu puis facture qui l'impute.
        $this->plan('2025-03-20', function () {
            $e = $this->ecrire('BQ', '2025-03-20', 'VIR-ACOMPTE', 'Acompte reçu de la Banque du Fleuve à la commande', [
                ['5211', 1_000_000, 0],
                ['4191', 0, 1_000_000, 'libelle' => 'Acompte reçu (dette envers le client jusqu\'à la facture)'],
            ]);
            $this->ouverts['acompte'] = ['groupe' => (object) ['lignes' => [$this->ligne($e, '4191')]], 'montant' => 0];
        });
        $this->plan('2025-04-16', function () {
            $this->vente('2025-04-16', 'dev-3', 'C-BANQUE', 'Développement d\'application : lot livré (acompte à déduire)', 3_000_000, 0);
            $e = $this->ecrire('OD', '2025-04-16', 'VIR-ACOMPTE', 'Imputation de l\'acompte sur la facture de la Banque du Fleuve', [
                ['4191', 1_000_000, 0],
                ['4111', 0, 1_000_000, 'tiers' => 'C-BANQUE'],
            ]);
            $this->ajouter('dev-3', $e);
            $this->lettrer->handle($this->organisation, [...$this->ouverts['acompte']['groupe']->lignes, $this->ligne($e, '4191')]);
            unset($this->ouverts['acompte']);
            $this->plan('2025-05-20', fn () => $this->regler('dev-3', '2025-05-20', 'Encaissement Banque du Fleuve : solde après acompte'));
        });

        $this->plan('2025-03-14', fn () => $this->ecrire('BQ', '2025-03-14', 'PATENTE 2025', 'Patente de l\'année 2025', [
            ['6412', 200_000, 0],
            ['5211', 0, 200_000],
        ]));

        // Avoir client : retour de marchandises sur la vente de mai.
        $this->plan('2025-05-22', function () {
            $e = $this->ecrire('VE', '2025-05-22', $this->numero('AV', '2025-05-22'), 'Avoir : retour de deux écrans défectueux', [
                ['7011', 200_000, 0],
                ['4431', 38_000, 0, 'tva' => 200_000],
                ['4111', 0, 238_000, 'tiers' => 'C-HOTEL'],
            ]);
            $this->ajouter('vm-4', $e);
        });

        // Avoir fournisseur : remise de 5 % obtenue sur l'achat de juin.
        $this->plan('2025-06-18', function () {
            $e = $this->ecrire('AC', '2025-06-18', 'AV-NB-0612', 'Avoir Niger Bureautique : remise de 5 % sur l\'achat de juin', [
                ['4011', 38_675, 0, 'tiers' => 'F-BUREAU'],
                ['6019', 0, 32_500],
                ['4452', 0, 6_175, 'tva' => 32_500],
            ]);
            $this->ajouter('am-5', $e);
        });

        // Vente à un client qui ne paiera pas : créance douteuse.
        $this->plan('2025-06-10', fn () => $this->vente('2025-06-10', 'tenere', 'C-TENERE', 'Vente de matériel informatique (client qui deviendra douteux)', 0, 1_000_000));
        $this->plan('2025-09-30', function () {
            $e = $this->ecrire('OD', '2025-09-30', 'CONTENTIEUX', 'Transport Ténéré en difficulté : créance reclassée en créances douteuses', [
                ['4161', 1_190_000, 0],
                ['4111', 0, 1_190_000, 'tiers' => 'C-TENERE'],
            ]);
            $this->solder('tenere', $e);
        });

        $this->plan('2025-07-01', fn () => $this->ecrire('BQ', '2025-07-01', 'ASS-2025', 'Assurance du véhicule : prime annuelle du 1er juillet 2025 au 30 juin 2026', [
            ['6252', 480_000, 0],
            ['5211', 0, 480_000],
        ]));

        // Erreur de saisie corrigée par contre-passation (une écriture validée ne se modifie pas).
        $this->plan('2025-07-09', function () {
            $erreur = $this->ecrire('AC', '2025-07-09', 'NB-0709', 'Fournitures de bureau (ERREUR : 650 000 saisi au lieu de 65 000)', [
                ['6055', 650_000, 0],
                ['4452', 123_500, 0, 'tva' => 650_000],
                ['4011', 0, 773_500, 'tiers' => 'F-BUREAU'],
            ]);
            $annulation = $this->contrePasser->handle($erreur, $this->auteur, Carbon::parse('2025-07-09'));
            $this->valider->handle($annulation, $this->auteur);
            $annulation->load('lignes');
            $this->lettrer->handle($this->organisation, [$this->ligne($erreur, '4011'), $this->ligne($annulation, '4011')]);

            $this->achat('2025-07-09', 'fournitures', 'F-BUREAU', 'Fournitures de bureau (écriture corrigée)', '6055', 65_000, 'NB-0709');
            $this->plan('2025-08-25', fn () => $this->regler('fournitures', '2025-08-25', 'Paiement Niger Bureautique : fournitures de bureau'));
        });

        $this->plan('2025-09-30', fn () => $this->ecrire('BQ', '2025-09-30', 'CCA-002', 'Remboursement partiel du compte courant du gérant associé', [
            ['4621', 1_000_000, 0],
            ['5211', 0, 1_000_000],
        ]));
    }

    private function evenements2026(): void
    {
        // Charge constatée d'avance : elle revient en charge au 1er janvier.
        $this->plan('2026-01-01', function () {
            $this->ecrire('OD', '2026-01-01', 'INVENTAIRE', 'Extourne de la charge constatée d\'avance : assurance de janvier à juin 2026', [
                ['6252', 240_000, 0],
                ['476', 0, 240_000],
            ]);
        });

        // La facture attendue à l'inventaire arrive.
        $this->plan('2026-02-16', function () {
            $this->achat('2026-02-16', 'expert', 'F-EXPERT', 'Honoraires de l\'expert-comptable pour les comptes 2025 (facture reçue)', '6324', 500_000, 'EC-2026-008');
            $this->plan('2026-03-05', fn () => $this->regler('expert', '2026-03-05', 'Paiement du cabinet d\'expertise comptable'));
        });

        $this->plan('2026-03-13', fn () => $this->ecrire('BQ', '2026-03-13', 'PATENTE 2026', 'Patente de l\'année 2026', [
            ['6412', 200_000, 0],
            ['5211', 0, 200_000],
        ]));

        // Facture en devise et perte de change au paiement.
        $this->plan('2026-03-10', function () {
            $e = $this->ecrire('AC', '2026-03-10', 'CH-88213', 'Hébergement cloud annuel : 2 000 USD au cours de 600', [
                ['6288', 1_200_000, 0],
                ['4011', 0, 1_200_000, 'tiers' => 'F-CLOUD'],
            ]);
            $this->ouvrir('cloud', '4011', 'F-CLOUD', $e);
        });
        $this->plan('2026-04-10', function () {
            $e = $this->ecrire('BQ', '2026-04-10', 'CH-88213', 'Paiement CloudHost : 2 000 USD au cours de 615, perte de change', [
                ['4011', 1_200_000, 0, 'tiers' => 'F-CLOUD'],
                ['676', 30_000, 0, 'libelle' => 'Perte de change : 2 000 USD x (615 - 600)'],
                ['5211', 0, 1_230_000],
            ]);
            $this->solder('cloud', $e);
        });

        // Impôt sur les bénéfices 2025, puis décision des associés.
        $this->plan('2026-04-30', function () {
            $exercice = $this->exercice('2025');
            $impot = $this->soldeCompte('441', '2026-04-29');

            if ($impot < 0) {
                $this->ecrire('BQ', '2026-04-30', 'ISB 2025', 'Paiement de l\'impôt sur les bénéfices de 2025', [
                    ['441', -$impot, 0],
                    ['5211', 0, -$impot],
                ]);
            }

            $resultat = intdiv($this->cloturer->resultat($exercice), 100);

            if ($resultat <= 0) {
                return;
            }

            $reserve = intdiv($resultat, 10_000) * 1_000;
            $dividendes = intdiv($resultat * 4, 10_000) * 1_000;

            Carbon::setTestNow('2026-04-30 16:00:00');
            $this->affecter->handle($exercice, $this->auteur, Carbon::parse('2026-04-30'), 'Assemblée générale ordinaire du 30 avril 2026', [
                ['compte_id' => $this->compte('111'), 'montant' => $reserve * 100],
                ['compte_id' => $this->compte('465'), 'montant' => $dividendes * 100],
                ['compte_id' => $this->compte('121'), 'montant' => ($resultat - $reserve - $dividendes) * 100],
            ]);

            $retenue = intdiv($dividendes, 10);
            $this->plan('2026-05-15', fn () => $this->ecrire('BQ', '2026-05-15', 'AGO 2026', 'Paiement des dividendes aux associés, retenue à la source de 10 % déduite', [
                ['465', $dividendes, 0],
                ['5211', 0, $dividendes - $retenue],
                ['4478', 0, $retenue, 'libelle' => 'Retenue à la source sur dividendes'],
            ]));
            $this->plan('2026-06-15', fn () => $this->ecrire('BQ', '2026-06-15', 'AGO 2026', 'Reversement à l\'État de la retenue sur dividendes', [
                ['4478', $retenue, 0],
                ['5211', 0, $retenue],
            ]));
        });

        $this->plan('2026-06-01', fn () => $this->ecrire('OD', '2026-06-01', 'AGE 2026', 'Augmentation de capital par incorporation du compte courant d\'associé', [
            ['4621', 2_000_000, 0],
            ['1013', 0, 2_000_000],
        ]));

        // Cession du serveur : amortissement jusqu'à la cession, sortie de l'actif, prix de vente.
        $this->plan('2026-06-30', function () {
            $this->ecrire('OD', '2026-06-30', 'CESSION', 'Serveur cédé : dotation aux amortissements de janvier à juin 2026', [
                ['6813', 150_000, 0],
                ['2844', 0, 150_000],
            ]);
            $this->ecrire('OD', '2026-06-30', 'CESSION', 'Serveur cédé : sortie de l\'actif (valeur d\'origine, amortissements, valeur nette)', [
                ['2844', 450_000, 0, 'libelle' => 'Amortissements cumulés annulés'],
                ['6542', 750_000, 0, 'libelle' => 'Valeur nette comptable du serveur cédé'],
                ['2442', 0, 1_200_000, 'libelle' => 'Valeur d\'origine sortie'],
            ]);
            $cession = $this->ecrire('OD', '2026-06-30', $this->numero('FA', '2026-06-30'), 'Serveur cédé : prix de vente (moins-value de 150 000)', [
                ['4142', 714_000, 0],
                ['7542', 0, 600_000],
                ['4431', 0, 114_000, 'tva' => 600_000],
            ]);
            $this->plan('2026-07-06', function () use ($cession) {
                $e = $this->ecrire('BQ', '2026-07-06', 'VIR-CESSION', 'Encaissement du prix de cession du serveur', [
                    ['5211', 714_000, 0],
                    ['4142', 0, 714_000],
                ]);
                $this->lettrer->handle($this->organisation, [$this->ligne($cession, '4142'), $this->ligne($e, '4142')]);
            });
        });

        $this->plan('2026-07-01', fn () => $this->ecrire('BQ', '2026-07-01', 'ASS-2026', 'Assurance du véhicule : prime annuelle du 1er juillet 2026 au 30 juin 2027', [
            ['6252', 480_000, 0],
            ['5211', 0, 480_000],
        ]));

        // Escompte de 2 % accordé pour paiement comptant (vente de matériel d'août : 1 300 000 HT).
        $this->plan('2026-08-24', function () {
            $e = $this->ecrire('BQ', '2026-08-24', 'VIR-ESCOMPTE', 'Encaissement anticipé avec escompte de 2 % accordé au client', [
                ['5211', 1_516_060, 0],
                ['673', 26_000, 0, 'libelle' => 'Escompte accordé : 2 % de 1 300 000'],
                ['4431', 4_940, 0, 'tva' => 26_000, 'libelle' => 'TVA sur l\'escompte'],
                ['4111', 0, 1_547_000, 'tiers' => 'C-PHARMA'],
            ]);
            $this->solder('vm-19', $e);
        });

        // Dénouement de la créance douteuse : encaissement partiel, perte, reprise de la dépréciation.
        $this->plan('2026-09-15', function () {
            $report = LigneEcriture::query()
                ->whereHas('ecriture', fn ($q) => $q->where('organisation_id', $this->organisation->id)->where('nature', Ecriture::NATURE_A_NOUVEAUX))
                ->where('compte_id', $this->compte('4161'))->value('id');
            $encaissement = $this->ecrire('BQ', '2026-09-15', 'LIQ-TENERE', 'Transport Ténéré en liquidation : dividende de 30 % reçu du liquidateur', [
                ['5211', 357_000, 0],
                ['4161', 0, 357_000],
            ]);
            $perte = $this->ecrire('OD', '2026-09-15', 'LIQ-TENERE', 'Transport Ténéré : perte définitive sur le solde de la créance', [
                ['6511', 700_000, 0, 'libelle' => 'Perte hors taxe'],
                ['4431', 133_000, 0, 'tva' => 700_000, 'libelle' => 'TVA récupérée sur la créance perdue'],
                ['4161', 0, 833_000],
            ]);
            $this->ecrire('OD', '2026-09-15', 'LIQ-TENERE', 'Transport Ténéré : reprise de la dépréciation devenue sans objet', [
                ['4911', 500_000, 0],
                ['7594', 0, 500_000],
            ]);
            $this->lettrer->handle($this->organisation, [$report, $this->ligne($encaissement, '4161'), $this->ligne($perte, '4161')]);
        });

        $this->plan('2026-10-05', function () {
            $this->ecrire('CA', '2026-10-05', 'VERSEMENT', 'Versement de l\'excédent de caisse à la banque', [
                ['585', 400_000, 0],
                ['5711', 0, 400_000],
            ]);
            $this->ecrire('BQ', '2026-10-05', 'VERSEMENT', 'Versement d\'espèces reçu en banque', [
                ['5211', 400_000, 0],
                ['585', 0, 400_000],
            ]);
        });
    }

    /**
     * Travaux d'inventaire au 31 décembre 2025, puis clôture.
     */
    private function cloturer2025(): void
    {
        $date = '2025-12-31';

        $this->ecrire('OD', $date, 'INVENTAIRE', 'Dotations aux amortissements 2025 (linéaire, au prorata du temps)', [
            ['6813', 1_200_000, 0, 'libelle' => 'Postes de travail : 3 600 000 / 3 ans x 12 mois'],
            ['6813', 300_000, 0, 'libelle' => 'Serveur : 1 200 000 / 4 ans x 12 mois'],
            ['6813', 180_000, 0, 'libelle' => 'Mobilier : 1 800 000 / 10 ans x 12 mois'],
            ['2844', 0, 1_680_000, 'libelle' => 'Amortissements du matériel et du mobilier'],
            ['6813', 1_650_000, 0, 'libelle' => 'Véhicule : 9 000 000 / 5 ans x 11 mois'],
            ['2845', 0, 1_650_000, 'libelle' => 'Amortissements du véhicule'],
            ['6812', 400_000, 0, 'libelle' => 'Logiciel : 1 440 000 / 3 ans x 10 mois'],
            ['2813', 0, 400_000, 'libelle' => 'Amortissements du logiciel'],
        ]);
        $this->ecrire('OD', $date, 'INVENTAIRE', 'Stock de marchandises constaté à l\'inventaire physique', [
            ['3111', 1_800_000, 0],
            ['6031', 0, 1_800_000, 'libelle' => 'Variation de stock : diminue le coût des marchandises vendues'],
        ]);
        $this->ecrire('OD', $date, 'INVENTAIRE', 'Charge constatée d\'avance : assurance payée pour janvier à juin 2026', [
            ['476', 240_000, 0],
            ['6252', 0, 240_000],
        ]);
        $attendue = $this->ecrire('OD', $date, 'INVENTAIRE', 'Facture non parvenue : honoraires de l\'expert-comptable pour 2025', [
            ['6324', 500_000, 0],
            ['4081', 0, 500_000],
        ]);
        $this->ecrire('OD', $date, 'INVENTAIRE', 'Dépréciation de la créance douteuse Transport Ténéré (50 % du hors taxe)', [
            ['6594', 500_000, 0],
            ['4911', 0, 500_000],
        ]);

        $exercice = $this->exercice('2025');
        $avantImpot = intdiv($this->cloturer->resultat($exercice), 100);

        if ($avantImpot > 0) {
            $impot = intdiv($avantImpot * 3, 10_000) * 1_000;
            $this->ecrire('OD', $date, 'INVENTAIRE', 'Impôt sur les bénéfices 2025 : 30 % du résultat avant impôt', [
                ['8911', $impot, 0],
                ['441', 0, $impot],
            ]);
        }

        Carbon::setTestNow('2026-02-20 17:00:00');
        $this->cloturer->handle($exercice, $this->auteur);

        $reports = $this->organisation->ecritures()->where('nature', Ecriture::NATURE_A_NOUVEAUX)->firstOrFail();
        $this->reporter($reports);

        // La charge estimée à l'inventaire est annulée : la vraie facture arrive en février.
        Carbon::setTestNow('2026-01-01 09:00:00');
        $extourne = $this->contrePasser->handle($attendue, $this->auteur, Carbon::parse('2026-01-01'));
        $this->valider->handle($extourne, $this->auteur);
        $this->lettrer->handle($this->organisation, [
            $reports->lignes()->where('compte_id', $this->compte('4081'))->value('id'),
            $extourne->lignes()->where('compte_id', $this->compte('4081'))->value('id'),
        ]);
    }

    private function brouillard(): void
    {
        $date = min($this->aujourdhui, '2026-12-08');
        Carbon::setTestNow("$date 11:00:00");

        $this->enregistrer->handle($this->organisation, $this->auteur, [
            'journal_id' => $this->journaux['AC'],
            'date' => Carbon::parse($date),
            'reference' => 'NB-1208',
            'libelle' => 'Achat de câbles et connectique (au brouillard : à vérifier puis valider)',
        ], $this->lignes([
            ['6011', 180_000, 0],
            ['4452', 34_200, 0, 'tva' => 180_000],
            ['4011', 0, 214_200, 'tiers' => 'F-BUREAU'],
        ]));
    }

    // ------------------------------------------------------------------
    // Opérations types
    // ------------------------------------------------------------------

    private function vente(string $date, string $cle, string $client, string $libelle, int $services, int $marchandises, bool $exonere = false): Ecriture
    {
        $ht = $services + $marchandises;
        $tva = $exonere ? 0 : intdiv($ht * self::TVA, 100);
        $lignes = [['4111', $ht + $tva, 0, 'tiers' => $client]];

        if ($services > 0) {
            $lignes[] = ['7061', 0, $services] + ($exonere ? ['exo' => true] : []);
        }

        if ($marchandises > 0) {
            $lignes[] = ['7011', 0, $marchandises] + ($exonere ? ['exo' => true] : []);
        }

        if ($tva > 0) {
            $lignes[] = ['4431', 0, $tva, 'tva' => $ht];
        }

        $e = $this->ecrire('VE', $date, $this->numero('FA', $date), $libelle, $lignes);
        $this->ouvrir($cle, '4111', $client, $e);

        return $e;
    }

    private function achat(string $date, string $cle, string $fournisseur, string $libelle, string $charge, int $ht, ?string $reference = null): Ecriture
    {
        $tva = intdiv($ht * self::TVA, 100);
        $e = $this->ecrire('AC', $date, $reference ?? $this->numero(substr($fournisseur, 2, 3), $date), $libelle, [
            [$charge, $ht, 0],
            ['4452', $tva, 0, 'tva' => $ht],
            ['4011', 0, $ht + $tva, 'tiers' => $fournisseur],
        ]);
        $this->ouvrir($cle, '4011', $fournisseur, $e);

        return $e;
    }

    /**
     * Règle par banque le solde d'un poste ouvert et le lettre.
     */
    private function regler(string $cle, string $date, string $libelle): void
    {
        $poste = $this->ouverts[$cle];
        $groupe = $poste['groupe'];
        $montant = $poste['montant'];
        $tiers = array_search($groupe->tiers, $this->tiers, true);

        $e = $this->ecrire('BQ', $date, null, $libelle, $montant > 0
            ? [['5211', $montant, 0], [$groupe->compte, 0, $montant, 'tiers' => $tiers]]
            : [[$groupe->compte, -$montant, 0, 'tiers' => $tiers], ['5211', 0, -$montant]]);

        $this->solder($cle, $e);
    }

    private function liquiderTva(string $mois): void
    {
        $fin = Carbon::parse("$mois-01")->endOfMonth()->toDateString();
        $periode = Periode::query()
            ->whereHas('exercice', fn ($q) => $q->where('organisation_id', $this->organisation->id))
            ->whereDate('date_debut', "$mois-01")->firstOrFail();

        Carbon::setTestNow("$fin 18:00:00");

        try {
            $e = $this->liquidation->handle($this->organisation, $periode, $this->auteur);
        } catch (ValidationException) {
            return;
        }

        $this->valider->handle($e, $this->auteur);

        $du = (int) round((float) $e->lignes()->where('compte_id', $this->compte('4441'))->sum('credit'));

        if ($du > 0) {
            $echeance = Carbon::parse("$mois-01")->addMonth()->format('Y-m').'-15';
            $nom = Carbon::parse("$mois-01")->locale('fr')->translatedFormat('F Y');
            $this->plan($echeance, fn () => $this->ecrire('BQ', $echeance, "TVA $mois", "Paiement de la TVA de $nom", [
                ['4441', $du, 0],
                ['5211', 0, $du],
            ]));
        }
    }

    // ------------------------------------------------------------------
    // Outils
    // ------------------------------------------------------------------

    /**
     * Enregistre puis valide une écriture. Montants en francs.
     *
     * @param  list<array<int|string, mixed>>  $lignes  [numéro de compte, débit, crédit, 'tiers' => code, 'tva' => base, 'exo' => true, 'libelle' => …]
     */
    private function ecrire(string $journal, string $date, ?string $reference, string $libelle, array $lignes): Ecriture
    {
        Carbon::setTestNow("$date 10:00:00");

        $e = $this->enregistrer->handle($this->organisation, $this->auteur, [
            'journal_id' => $this->journaux[$journal],
            'date' => Carbon::parse($date),
            'reference' => $reference,
            'libelle' => $libelle,
        ], $this->lignes($lignes));

        $this->valider->handle($e, $this->auteur);

        return $e->load('lignes');
    }

    /**
     * @param  list<array<int|string, mixed>>  $lignes
     * @return list<array{compte_id: int, tiers_id: int|null, taxe_id: int|null, base_taxe: int|null, libelle: string|null, debit: int, credit: int}>
     */
    private function lignes(array $lignes): array
    {
        return array_map(function (array $l) {
            $taxe = null;
            $base = null;

            if (isset($l['tva'])) {
                $taxe = $this->taxes['TVA19'];
                $base = $l['tva'] * 100;
            } elseif (isset($l['exo'])) {
                $taxe = $this->taxes['EXO'];
                $base = ($l[1] + $l[2]) * 100;
            }

            return [
                'compte_id' => $this->compte($l[0]),
                'tiers_id' => isset($l['tiers']) ? $this->tiers[$l['tiers']] : null,
                'taxe_id' => $taxe,
                'base_taxe' => $base,
                'libelle' => $l['libelle'] ?? null,
                'debit' => $l[1] * 100,
                'credit' => $l[2] * 100,
            ];
        }, $lignes);
    }

    private function compte(string $numero): int
    {
        return $this->comptes[$numero] ?? throw new RuntimeException("Compte $numero absent du plan ou fermé à la saisie.");
    }

    private function exercice(string $libelle): Exercice
    {
        return $this->organisation->exercices()->whereDate('date_debut', "$libelle-01-01")->firstOrFail();
    }

    /**
     * Première ligne de l'écriture sur ce compte.
     */
    private function ligne(Ecriture $e, string $numero): int
    {
        return $e->lignes->firstWhere('compte_id', $this->compte($numero))->id;
    }

    /**
     * Solde d'un compte à une date, en francs, positif au débit.
     */
    private function soldeCompte(string $numero, string $date): int
    {
        return (int) round((float) DB::table('lignes_ecriture as l')
            ->join('ecritures as e', 'e.id', '=', 'l.ecriture_id')
            ->where('l.compte_id', $this->compte($numero))
            ->where('e.date', '<=', $date)
            // Les à-nouveaux reprennent déjà les soldes de l'exercice précédent.
            ->where('e.exercice_id', $this->exercice(substr($date, 0, 4))->id)
            ->sum(DB::raw('l.debit - l.credit')));
    }

    private function numero(string $prefixe, string $date): string
    {
        $annee = substr($date, 0, 4);
        $n = $this->compteurs["$prefixe-$annee"] = ($this->compteurs["$prefixe-$annee"] ?? 0) + 1;

        return sprintf('%s-%s-%03d', $prefixe, $annee, $n);
    }

    private function plan(string $date, Closure $action, int $priorite = 5): void
    {
        $this->file[] = ['date' => $date, 'priorite' => $priorite, 'ordre' => $this->ordre++, 'action' => $action];
    }

    /**
     * Exécute dans l'ordre chronologique les opérations prévues jusqu'à la
     * date donnée. Une opération peut en planifier d'autres (règlements).
     */
    private function executer(string $jusquau): void
    {
        while (true) {
            $dues = array_filter($this->file, fn (array $o) => $o['date'] <= $jusquau);

            if ($dues === []) {
                return;
            }

            uasort($dues, fn (array $a, array $b) => [$a['date'], $a['priorite'], $a['ordre']] <=> [$b['date'], $b['priorite'], $b['ordre']]);
            $index = array_key_first($dues);
            $operation = $this->file[$index];
            unset($this->file[$index]);
            ($operation['action'])();
        }
    }

    /**
     * Ouvre un poste : la ligne du compte de tiers attend son règlement.
     */
    private function ouvrir(string $cle, string $compte, string $tiers, Ecriture $e): void
    {
        $ligne = $e->lignes->first(fn (LigneEcriture $l) => $l->compte_id === $this->compte($compte) && $l->tiers_id === $this->tiers[$tiers]);
        $montant = (int) round(((float) $ligne->debit - (float) $ligne->credit));

        $this->ouverts[$cle] = [
            'groupe' => (object) ['compte' => $compte, 'tiers' => $this->tiers[$tiers], 'lignes' => [$ligne->id], 'solde' => $montant, 'attendus' => 1],
            'montant' => $montant,
        ];
    }

    /**
     * Rattache une écriture (avoir, acompte) à un poste ouvert, sans le solder.
     */
    private function ajouter(string $cle, Ecriture $e): int
    {
        $groupe = $this->ouverts[$cle]['groupe'];
        $ligne = $e->lignes->first(fn (LigneEcriture $l) => $l->compte_id === $this->compte($groupe->compte) && $l->tiers_id === $groupe->tiers);
        $montant = (int) round(((float) $ligne->debit - (float) $ligne->credit));

        $groupe->lignes[] = $ligne->id;
        $groupe->solde += $montant;
        $this->ouverts[$cle]['montant'] += $montant;

        return $montant;
    }

    /**
     * Rattache le règlement et lettre quand le poste est soldé.
     */
    private function solder(string $cle, Ecriture $e): void
    {
        $this->ajouter($cle, $e);
        $groupe = $this->ouverts[$cle]['groupe'];
        $groupe->attendus--;
        unset($this->ouverts[$cle]);

        if ($groupe->attendus === 0 && $groupe->solde === 0) {
            $this->lettrer->handle($this->organisation, $groupe->lignes);
        }
    }

    /**
     * Après la clôture, les postes encore ouverts se lettrent avec la ligne
     * d'à-nouveaux de leur compte et de leur tiers.
     */
    private function reporter(Ecriture $reports): void
    {
        $groupes = [];

        foreach ($this->ouverts as $cle => $poste) {
            $ancien = $poste['groupe'];
            $id = "{$ancien->compte}|{$ancien->tiers}";

            if (! isset($groupes[$id])) {
                $ligne = $reports->lignes()->where('compte_id', $this->compte($ancien->compte))->where('tiers_id', $ancien->tiers)->firstOrFail();
                $groupes[$id] = (object) ['compte' => $ancien->compte, 'tiers' => $ancien->tiers, 'lignes' => [$ligne->id], 'solde' => 0, 'attendus' => 0,
                    'report' => (int) round((float) $ligne->debit - (float) $ligne->credit)];
            }

            $groupes[$id]->solde += $poste['montant'];
            $groupes[$id]->attendus++;
            $this->ouverts[$cle]['groupe'] = $groupes[$id];
        }

        foreach ($groupes as $id => $groupe) {
            if ($groupe->solde !== $groupe->report) {
                throw new RuntimeException("À-nouveaux incohérents pour $id : {$groupe->report} reporté, {$groupe->solde} attendu.");
            }
        }
    }

    private function bilan(): void
    {
        $o = $this->organisation;
        $this->info("Jeu de démonstration chargé pour {$o->nom}, du 06/01/2025 au ".Carbon::parse($this->aujourdhui)->format('d/m/Y').'.');
        $this->line('Écritures validées : '.$o->ecritures()->whereNotNull('numero')->count().', au brouillard : '.$o->ecritures()->whereNull('numero')->count());
        $this->line('Résultat net 2025 : '.number_format(intdiv($this->cloturer->resultat($this->exercice('2025')), 100), 0, ',', ' ').' FCFA');
        $this->line('Résultat 2026 à ce jour : '.number_format(intdiv($this->cloturer->resultat($this->exercice('2026')), 100), 0, ',', ' ').' FCFA');
    }
}
