<?php

namespace App\Queries;

use App\Enums\RoleOrganisation;
use App\Enums\StatutExercice;
use App\Enums\StatutPiece;
use App\Models\Ecriture;
use App\Models\Organisation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Vue d'ensemble des dossiers (organisations) suivis par un utilisateur,
 * typiquement un cabinet d'expertise comptable : saisie en retard,
 * brouillards non validés, échéances fiscales et état du rapprochement.
 *
 * Chaque indicateur est calculé en une requête groupée par organisation,
 * pour rester rapide avec une centaine de dossiers.
 */
class TableauDeBordDossiers
{
    public const RETARD = 'retard';

    public const ATTENTION = 'attention';

    public const A_JOUR = 'a_jour';

    private const ORDRE = [self::RETARD => 0, self::ATTENTION => 1, self::A_JOUR => 2];

    /**
     * @return list<array<string, mixed>>
     */
    public function handle(User $user, ?CarbonImmutable $aujourdhui = null): array
    {
        $aujourdhui ??= CarbonImmutable::today();

        // Un client du cabinet ne voit pas la comptabilité de ses dossiers.
        $organisations = $user->organisations()
            ->wherePivot('role', '!=', RoleOrganisation::Client->value)
            ->orderBy('nom')
            ->get();
        $ids = $organisations->modelKeys();

        if ($ids === []) {
            return [];
        }

        $brouillards = $this->brouillards($ids);
        $saisies = $this->dernieresSaisies($ids);
        $exercices = $this->exercices($ids);
        $liquidations = $this->liquidationsTva($ids, $aujourdhui);
        $releves = $this->releves($ids);

        $dossiers = $organisations->map(fn (Organisation $o) => $this->dossier(
            $o,
            $aujourdhui,
            $brouillards->get($o->id),
            $saisies->get($o->id),
            $exercices->get($o->id, collect()),
            $liquidations->get($o->id),
            $releves->get($o->id),
        ))->all();

        usort($dossiers, fn ($a, $b) => [self::ORDRE[$a['niveau']], -count($a['alertes']), $a['nom']]
            <=> [self::ORDRE[$b['niveau']], -count($b['alertes']), $b['nom']]);

        return $dossiers;
    }

    /**
     * @param  Collection<int, object>  $exercices
     * @return array<string, mixed>
     */
    private function dossier(
        Organisation $o,
        CarbonImmutable $aujourdhui,
        ?object $brouillard,
        ?object $saisie,
        Collection $exercices,
        ?object $liquidation,
        ?object $releve,
    ): array {
        $alertes = [];

        // Brouillard.
        $nombreBrouillard = (int) ($brouillard->nombre ?? 0);
        $plusAncien = $brouillard?->plus_ancien ? CarbonImmutable::parse($brouillard->plus_ancien) : null;

        if ($nombreBrouillard > 0) {
            $vieux = $plusAncien && $plusAncien->lt($aujourdhui->subDays((int) config('dossiers.brouillard_jours')));
            $alertes[] = $this->alerte(
                'brouillard',
                $vieux ? self::RETARD : self::ATTENTION,
                $nombreBrouillard.' écriture'.($nombreBrouillard > 1 ? 's' : '').' au brouillard'
                    .($vieux ? ', la plus ancienne du '.$plusAncien->format('d/m/Y') : ''),
            );
        }

        // Saisie.
        $derniereSaisie = $saisie?->derniere ? CarbonImmutable::parse($saisie->derniere) : null;

        if ($derniereSaisie === null) {
            $alertes[] = $this->alerte('saisie', self::ATTENTION, 'Aucune écriture saisie');
        } elseif ($derniereSaisie->lt($aujourdhui->subDays((int) config('dossiers.saisie_jours')))) {
            $alertes[] = $this->alerte('saisie', self::RETARD, 'Aucune saisie depuis le '.$derniereSaisie->format('d/m/Y'));
        }

        // Exercices : en cours, et exercices terminés non clôturés.
        $enCours = $exercices->first(fn ($e) => $e->date_debut <= $aujourdhui->toDateString() && $e->date_fin >= $aujourdhui->toDateString());

        if ($exercices->isEmpty()) {
            $alertes[] = $this->alerte('exercice', self::ATTENTION, 'Aucun exercice ouvert');
        } elseif ($enCours === null) {
            $alertes[] = $this->alerte('exercice', self::ATTENTION, "Pas d'exercice couvrant la date du jour");
        }

        $echeances = [];

        foreach ($exercices as $e) {
            $fin = CarbonImmutable::parse($e->date_fin);

            if ($e->statut !== StatutExercice::Ouvert->value || $fin->gte($aujourdhui)) {
                continue;
            }

            $limite = $fin->addMonthsNoOverflow((int) config('dossiers.etats_financiers_mois'));
            $depassee = $limite->lt($aujourdhui);
            $echeances[] = $this->echeance('etats_financiers', "États financiers {$e->libelle}", $limite, $aujourdhui, $depassee ? self::RETARD : self::ATTENTION);
            $alertes[] = $this->alerte(
                'cloture',
                $depassee ? self::RETARD : self::ATTENTION,
                "Exercice {$e->libelle} terminé, non clôturé".($depassee ? ' (échéance dépassée)' : ''),
            );
        }

        // TVA du mois précédent.
        $tva = null;

        if ($o->assujetti_tva) {
            $mois = $aujourdhui->subMonthNoOverflow()->startOfMonth();
            $limite = $mois->addMonthNoOverflow()->setDay((int) config('dossiers.tva_jour_limite'));
            $statut = match ($liquidation?->statut) {
                StatutPiece::Validee->value => 'liquidee',
                StatutPiece::Brouillard->value => 'brouillard',
                default => 'a_faire',
            };
            $libelleMois = ucfirst($mois->locale('fr')->translatedFormat('F Y'));

            if ($statut !== 'liquidee') {
                $niveau = $limite->lt($aujourdhui) ? self::RETARD : self::ATTENTION;
                $echeances[] = $this->echeance('tva', "TVA {$libelleMois}", $limite, $aujourdhui, $niveau);
                $alertes[] = $this->alerte('tva', $niveau, "TVA {$libelleMois} ".($statut === 'brouillard' ? 'liquidée au brouillard' : 'non liquidée'));
            }

            $tva = ['mois' => $libelleMois, 'echeance' => $limite->toDateString(), 'statut' => $statut];
        }

        // Rapprochement.
        $rapprochement = null;

        if ($releve !== null) {
            $dernier = CarbonImmutable::parse($releve->dernier);
            $nonRapprochees = (int) $releve->non_rapprochees;
            $rapprochement = ['dernier_releve' => $dernier->toDateString(), 'non_rapprochees' => $nonRapprochees];

            if ($dernier->lt($aujourdhui->subDays((int) config('dossiers.releve_jours')))) {
                $alertes[] = $this->alerte('rapprochement', self::RETARD, 'Dernier relevé au '.$dernier->format('d/m/Y'));
            }

            if ($nonRapprochees > 0) {
                $alertes[] = $this->alerte('rapprochement', self::ATTENTION, $nonRapprochees.' ligne'.($nonRapprochees > 1 ? 's' : '').' de relevé à rapprocher');
            }
        }

        usort($echeances, fn ($a, $b) => $a['date'] <=> $b['date']);

        $niveaux = array_column($alertes, 'niveau');
        $niveau = in_array(self::RETARD, $niveaux, true) ? self::RETARD
            : (in_array(self::ATTENTION, $niveaux, true) ? self::ATTENTION : self::A_JOUR);

        return [
            'id' => $o->id,
            'nom' => $o->nom,
            'sigle' => $o->sigle,
            'referentiel' => $o->referentiel->label(),
            'role' => RoleOrganisation::from($o->pivot->role)->label(),
            'niveau' => $niveau,
            'alertes' => $alertes,
            'brouillard' => ['nombre' => $nombreBrouillard, 'plus_ancien' => $plusAncien?->toDateString()],
            'derniere_saisie' => $derniereSaisie?->toDateString(),
            'exercice' => $enCours ? ['libelle' => $enCours->libelle, 'date_fin' => $enCours->date_fin] : null,
            'tva' => $tva,
            'rapprochement' => $rapprochement,
            'echeances' => $echeances,
        ];
    }

    /**
     * @return array{type: string, niveau: string, message: string}
     */
    private function alerte(string $type, string $niveau, string $message): array
    {
        return compact('type', 'niveau', 'message');
    }

    /**
     * @return array{type: string, libelle: string, date: string, jours: int, niveau: string}
     */
    private function echeance(string $type, string $libelle, CarbonImmutable $date, CarbonImmutable $aujourdhui, string $niveau): array
    {
        return [
            'type' => $type,
            'libelle' => $libelle,
            'date' => $date->toDateString(),
            'jours' => (int) $aujourdhui->diffInDays($date, false),
            'niveau' => $niveau,
        ];
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, object>
     */
    private function brouillards(array $ids): Collection
    {
        return DB::table('ecritures')
            ->whereIn('organisation_id', $ids)
            ->where('statut', StatutPiece::Brouillard->value)
            ->groupBy('organisation_id')
            ->selectRaw('organisation_id, count(*) as nombre, min(date) as plus_ancien')
            ->get()
            ->keyBy('organisation_id');
    }

    /**
     * Date de la dernière saisie, d'après la création des écritures.
     *
     * @param  list<int>  $ids
     * @return Collection<int, object>
     */
    private function dernieresSaisies(array $ids): Collection
    {
        return DB::table('ecritures')
            ->whereIn('organisation_id', $ids)
            ->groupBy('organisation_id')
            ->selectRaw('organisation_id, max(created_at) as derniere')
            ->get()
            ->keyBy('organisation_id');
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, Collection<int, object>>
     */
    private function exercices(array $ids): Collection
    {
        return DB::table('exercices')
            ->whereIn('organisation_id', $ids)
            ->orderBy('date_debut')
            ->get(['organisation_id', 'libelle', 'date_debut', 'date_fin', 'statut'])
            ->groupBy('organisation_id');
    }

    /**
     * Liquidation de TVA du mois précédent, la plus avancée par organisation.
     *
     * @param  list<int>  $ids
     * @return Collection<int, object>
     */
    private function liquidationsTva(array $ids, CarbonImmutable $aujourdhui): Collection
    {
        return DB::table('ecritures')
            ->whereIn('organisation_id', $ids)
            ->where('nature', Ecriture::NATURE_LIQUIDATION_TVA)
            ->where('cle_nature', $aujourdhui->subMonthNoOverflow()->format('Y-m'))
            ->orderByRaw('case when statut = ? then 0 else 1 end', [StatutPiece::Validee->value])
            ->get(['organisation_id', 'statut'])
            ->unique('organisation_id')
            ->keyBy('organisation_id');
    }

    /**
     * Date du dernier relevé importé et lignes de relevé non rapprochées.
     *
     * @param  list<int>  $ids
     * @return Collection<int, object>
     */
    private function releves(array $ids): Collection
    {
        $nonRapprochees = DB::table('lignes_releve')
            ->whereIn('organisation_id', $ids)
            ->whereNull('rapprochement_id')
            ->groupBy('organisation_id')
            ->selectRaw('organisation_id, count(*) as nombre')
            ->pluck('nombre', 'organisation_id');

        return DB::table('releves')
            ->whereIn('organisation_id', $ids)
            ->groupBy('organisation_id')
            ->selectRaw('organisation_id, max(date_fin) as dernier')
            ->get()
            ->each(fn ($r) => $r->non_rapprochees = (int) ($nonRapprochees[$r->organisation_id] ?? 0))
            ->keyBy('organisation_id');
    }
}
