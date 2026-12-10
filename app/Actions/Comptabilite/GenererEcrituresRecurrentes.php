<?php

namespace App\Actions\Comptabilite;

use App\Enums\ActionAudit;
use App\Models\Ecriture;
use App\Models\LigneModeleEcriture;
use App\Models\ModeleEcriture;
use App\Models\Organisation;
use App\Models\User;
use App\Support\Montant;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Génère au brouillard les échéances des abonnements arrivées à terme, en
 * rattrapant celles qui ont été manquées. Rien n'est validé : le numéro
 * définitif n'est attribué qu'à la validation, ce qui préserve la suite sans
 * trou de chaque journal. Une échéance déjà générée (même supprimée depuis)
 * n'est jamais refaite : l'échéance suivante avance avec chaque génération.
 */
class GenererEcrituresRecurrentes
{
    /** Garde-fou contre un rattrapage démesuré (dix ans de mensualités). */
    public const RATTRAPAGE_MAX = 120;

    public function __construct(
        private TrouverPeriodeOuverte $periodes,
        private EnregistrerEcriture $enregistrer,
        private Tracer $tracer,
    ) {}

    /**
     * @param  User|null  $auteur  null : l'auteur du modèle (tâche planifiée)
     * @return array{generees: list<Ecriture>, erreurs: list<string>}
     */
    public function handle(Organisation $organisation, CarbonInterface $jusquau, ?User $auteur = null, ?ModeleEcriture $seul = null): array
    {
        $generees = [];
        $erreurs = [];

        $modeles = ModeleEcriture::query()
            ->where('organisation_id', $organisation->id)
            ->where('actif', true)
            ->whereNotNull('periodicite')
            ->whereDate('prochaine_echeance', '<=', $jusquau)
            ->when($seul, fn ($q) => $q->whereKey($seul->id))
            ->orderBy('prochaine_echeance')
            ->pluck('id');

        foreach ($modeles as $id) {
            DB::transaction(function () use ($id, $organisation, $jusquau, $auteur, &$generees, &$erreurs) {
                $modele = ModeleEcriture::whereKey($id)->lockForUpdate()->with('lignes.compte', 'auteur')->first();
                $redacteur = $auteur ?? $modele?->auteur;

                if ($modele === null || $redacteur === null) {
                    $erreurs[] = "{$modele?->nom} : auteur introuvable, générez l'échéance depuis l'application.";

                    return;
                }

                for ($n = 0; $n < self::RATTRAPAGE_MAX && $modele->estDu($jusquau); $n++) {
                    $echeance = CarbonImmutable::parse($modele->prochaine_echeance);
                    $erreur = $this->controler($organisation, $modele, $echeance);

                    if ($erreur !== null) {
                        $erreurs[] = "{$modele->nom} ({$echeance->format('d/m/Y')}) : {$erreur}";

                        break;
                    }

                    $cle = $modele->cleEcheance($echeance);

                    if (! $organisation->ecritures()->where('nature', ModeleEcriture::NATURE)->where('cle_nature', $cle)->exists()) {
                        $ecriture = $this->enregistrer->handle($organisation, $redacteur, [
                            'journal_id' => $modele->journal_id,
                            'date' => $echeance,
                            'reference' => $modele->reference,
                            'libelle' => mb_substr($modele->libelle.' '.$echeance->format('m/Y'), 0, 255),
                            'nature' => ModeleEcriture::NATURE,
                            'cle_nature' => $cle,
                        ], $this->lignes($modele));

                        // Auteur null : tâche planifiée, affichée « Système » dans la piste.
                        $this->tracer->handle($organisation, $auteur, ActionAudit::EcritureCreee,
                            "Écriture récurrente générée au brouillard (modèle {$modele->nom}) : {$ecriture->libelle}",
                            $ecriture, [
                                'modele' => $modele->nom,
                                'echeance' => $echeance->toDateString(),
                                'origine' => $auteur ? 'génération manuelle' : 'tâche planifiée',
                                'montant' => (string) $ecriture->montant,
                            ]);

                        $generees[] = $ecriture;
                    }

                    $modele->update(['prochaine_echeance' => $modele->echeanceApres($echeance)]);
                }
            });
        }

        return ['generees' => $generees, 'erreurs' => $erreurs];
    }

    /**
     * Motif qui empêche de générer l'échéance, ou null.
     */
    private function controler(Organisation $organisation, ModeleEcriture $modele, CarbonImmutable $echeance): ?string
    {
        try {
            $this->periodes->handle($organisation, $echeance);
        } catch (ValidationException $e) {
            return $e->validator->errors()->first();
        }

        if (! $modele->journal()->where('actif', true)->exists()) {
            return 'le journal est inactif.';
        }

        $inutilisable = $modele->lignes->first(fn (LigneModeleEcriture $l) => ! $l->compte->actif || $l->compte->regroupement);

        return $inutilisable ? "le compte {$inutilisable->compte->numero} n'est plus ouvert à la saisie." : null;
    }

    /**
     * @return list<array{compte_id: int, tiers_id: int|null, taxe_id: int|null, projet_id: int|null, ligne_budgetaire_id: int|null, base_taxe: int|null, libelle: string|null, debit: int, credit: int}>
     */
    private function lignes(ModeleEcriture $modele): array
    {
        return $modele->lignes->map(fn (LigneModeleEcriture $l) => [
            'compte_id' => $l->compte_id,
            'tiers_id' => $l->tiers_id,
            'taxe_id' => $l->taxe_id,
            'projet_id' => $l->projet_id,
            'ligne_budgetaire_id' => $l->ligne_budgetaire_id,
            'base_taxe' => $l->base_taxe !== null ? Montant::enCentimes($l->base_taxe) : null,
            'libelle' => $l->libelle,
            'debit' => Montant::enCentimes($l->debit),
            'credit' => Montant::enCentimes($l->credit),
        ])->values()->all();
    }
}
