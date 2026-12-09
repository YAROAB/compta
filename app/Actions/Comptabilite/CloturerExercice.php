<?php

namespace App\Actions\Comptabilite;

use App\Enums\Referentiel;
use App\Enums\StatutExercice;
use App\Enums\StatutPeriode;
use App\Enums\StatutPiece;
use App\Enums\TypeJournal;
use App\Models\Ecriture;
use App\Models\EvenementExercice;
use App\Models\Exercice;
use App\Models\User;
use App\Queries\Mouvements;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Clôture définitive d'un exercice : reprise des soldes de bilan (classes 1
 * à 5, détaillés par tiers) en à-nouveaux validés au premier jour de
 * l'exercice suivant, résultat net constaté en 131 (bénéfice, excédent) ou
 * 139 (perte, déficit), puis verrouillage de tous les mois. L'affectation
 * du résultat est une opération distincte, sur décision de l'organe
 * compétent (AffecterResultat).
 */
class CloturerExercice
{
    /**
     * Comptes du résultat net de l'exercice : [bénéfice ou excédent, perte
     * ou déficit]. Identiques en SYSCOHADA révisé et en SYCEBNL.
     *
     * @return array{0: string, 1: string}
     */
    public static function comptesResultat(Referentiel $referentiel): array
    {
        return ['131', '139'];
    }

    public function __construct(
        private CreerExercice $creerExercice,
        private EnregistrerEcriture $enregistrer,
        private ValiderEcriture $valider,
    ) {}

    /**
     * Contrôles préalables. Une erreur bloque la clôture, un avertissement
     * non.
     *
     * @return array{resultat: int, suivant: Exercice|null, controles: list<array{libelle: string, ok: bool, bloquant: bool, detail: string|null}>}
     */
    public function controles(Exercice $exercice): array
    {
        $organisation = $exercice->organisation;
        $suivant = $this->suivant($exercice);

        $brouillard = $organisation->ecritures()->where('exercice_id', $exercice->id)
            ->where('statut', StatutPiece::Brouillard)->count();

        $anterieurs = $organisation->exercices()->where('date_fin', '<', $exercice->date_debut)
            ->where('statut', StatutExercice::Ouvert)->pluck('libelle');

        $journal = $this->journalANouveaux($exercice);
        $numerosResultat = array_unique(self::comptesResultat($organisation->referentiel));
        $comptesResultat = $organisation->comptes()->where('regroupement', false)
            ->whereIn('numero', $numerosResultat)->count();

        // Les à-nouveaux annulés par une réouverture (et leur contre-passation)
        // ne comptent pas.
        $anSuivant = $suivant && $journal
            ? $organisation->ecritures()->where('exercice_id', $suivant->id)->where('journal_id', $journal)
                ->whereNull('contrepassation_de_id')->whereDoesntHave('contrepassation')->count()
            : 0;

        $premierMoisOuvert = ! $suivant
            || $suivant->periodes()->first()?->statut === StatutPeriode::Ouverte;

        $attente = $this->soldes($exercice)
            ->filter(fn (array $s) => str_starts_with($s['numero'], '47') && $s['solde'] !== 0)
            ->pluck('numero')->unique()->values();

        $controle = fn (string $libelle, bool $ok, bool $bloquant = true, ?string $detail = null) => compact('libelle', 'ok', 'bloquant', 'detail');

        return [
            'resultat' => $this->resultat($exercice),
            'suivant' => $suivant,
            'controles' => [
                $controle('Exercice ouvert', $exercice->statut === StatutExercice::Ouvert),
                $controle('Exercices antérieurs clôturés', $anterieurs->isEmpty(), true,
                    $anterieurs->isEmpty() ? null : 'À clôturer d\'abord : '.$anterieurs->join(', ')),
                $controle('Aucune écriture au brouillard', $brouillard === 0, true,
                    $brouillard ? "{$brouillard} écriture(s) à valider ou supprimer" : null),
                $controle('Journal des à-nouveaux disponible', $journal !== null),
                $controle('Compte'.(count($numerosResultat) > 1 ? 's ' : ' ').implode(' et ', $numerosResultat).' ouvert'.(count($numerosResultat) > 1 ? 's' : '').' à la saisie', $comptesResultat === count($numerosResultat)),
                $controle("Pas d'à-nouveaux déjà saisis sur l'exercice suivant", $anSuivant === 0, true,
                    $anSuivant ? "{$anSuivant} écriture(s) dans le journal des à-nouveaux de {$suivant?->libelle}" : null),
                $controle("Premier mois de l'exercice suivant ouvert", $premierMoisOuvert),
                $controle("Comptes d'attente (47) soldés", $attente->isEmpty(), false,
                    $attente->isEmpty() ? null : 'Soldes restants : '.$attente->join(', ')),
            ],
        ];
    }

    /**
     * @throws ValidationException
     */
    public function handle(Exercice $exercice, User $auteur): Exercice
    {
        $bloquants = collect($this->controles($exercice)['controles'])
            ->filter(fn (array $c) => $c['bloquant'] && ! $c['ok']);

        if ($bloquants->isNotEmpty()) {
            throw ValidationException::withMessages([
                'cloture' => $bloquants->map(fn (array $c) => $c['detail'] ?? $c['libelle'])->join(' · '),
            ]);
        }

        return DB::transaction(function () use ($exercice, $auteur) {
            $organisation = $exercice->organisation;
            $suivant = $this->suivant($exercice) ?? $this->creerSuivant($exercice);

            $lignes = $this->soldes($exercice)
                ->filter(fn (array $s) => $s['solde'] !== 0)
                ->map(fn (array $s) => [
                    'compte_id' => $s['compte_id'],
                    'tiers_id' => $s['tiers_id'],
                    'libelle' => null,
                    'debit' => max($s['solde'], 0),
                    'credit' => max(-$s['solde'], 0),
                ])->values()->all();

            $resultat = $this->resultat($exercice);

            if ($resultat !== 0) {
                [$benefice, $perte] = self::comptesResultat($organisation->referentiel);
                $compte = $resultat > 0 ? $benefice : $perte;
                $lignes[] = [
                    'compte_id' => $organisation->comptes()->where('numero', $compte)->value('id'),
                    'tiers_id' => null,
                    'libelle' => "Résultat net {$exercice->libelle}",
                    'debit' => max(-$resultat, 0),
                    'credit' => max($resultat, 0),
                ];
            }

            $ecriture = null;

            if (count($lignes) >= 2) {
                $ecriture = $this->enregistrer->handle($organisation, $auteur, [
                    'journal_id' => $this->journalANouveaux($exercice),
                    'date' => Carbon::parse($suivant->date_debut->toDateString()),
                    'reference' => "AN {$exercice->libelle}",
                    'libelle' => "À-nouveaux de l'exercice {$exercice->libelle}",
                    'nature' => Ecriture::NATURE_A_NOUVEAUX,
                    'cle_nature' => (string) $exercice->id,
                ], $lignes);

                $this->valider->handle($ecriture, $auteur);
            }

            $exercice->periodes()->update(['statut' => StatutPeriode::Verrouillee]);
            $exercice->update(['statut' => StatutExercice::Cloture]);
            $exercice->evenements()->create([
                'user_id' => $auteur->id,
                'action' => EvenementExercice::CLOTURE,
                'ecriture_id' => $ecriture?->id,
            ]);

            return $suivant;
        });
    }

    /**
     * Résultat de l'exercice en centimes : positif pour un bénéfice.
     */
    public function resultat(Exercice $exercice): int
    {
        return -$this->mouvements($exercice)
            ->whereBetween('comptes.classe', [6, 8])
            ->get()
            ->sum(fn ($l) => Mouvements::centimesSignes($l->solde));
    }

    /**
     * Soldes de bilan par compte et par tiers, en centimes, positifs au débit.
     *
     * @return Collection<int, array{compte_id: int, tiers_id: int|null, numero: string, solde: int}>
     */
    private function soldes(Exercice $exercice): Collection
    {
        return $this->mouvements($exercice)
            ->whereBetween('comptes.classe', [1, 5])
            ->addSelect('l.compte_id', 'l.tiers_id', 'comptes.numero')
            ->groupBy('l.compte_id', 'l.tiers_id', 'comptes.numero')
            ->orderBy('comptes.numero')->orderBy('l.tiers_id')
            ->get()
            ->map(fn ($l) => [
                'compte_id' => (int) $l->compte_id,
                'tiers_id' => $l->tiers_id === null ? null : (int) $l->tiers_id,
                'numero' => $l->numero,
                'solde' => Mouvements::centimesSignes($l->solde),
            ]);
    }

    private function mouvements(Exercice $exercice): Builder
    {
        return DB::table('lignes_ecriture as l')
            ->join('ecritures as e', 'e.id', '=', 'l.ecriture_id')
            ->join('comptes', 'comptes.id', '=', 'l.compte_id')
            ->where('e.organisation_id', $exercice->organisation_id)
            ->where('e.exercice_id', $exercice->id)
            ->where('e.statut', StatutPiece::Validee->value)
            ->selectRaw('coalesce(sum(l.debit - l.credit), 0)::text as solde');
    }

    private function suivant(Exercice $exercice): ?Exercice
    {
        return $exercice->organisation->exercices()
            ->whereDate('date_debut', $exercice->date_fin->addDay())
            ->first();
    }

    private function creerSuivant(Exercice $exercice): Exercice
    {
        $debut = Carbon::parse($exercice->date_fin->addDay()->toDateString());
        $fin = $debut->copy()->addYear()->subDay();
        $libelle = $debut->year === $fin->year ? (string) $debut->year : "{$debut->year}-{$fin->year}";

        return $this->creerExercice->handle($exercice->organisation, $libelle, $debut, $fin);
    }

    private function journalANouveaux(Exercice $exercice): ?int
    {
        return $exercice->organisation->journaux()->where('actif', true)
            ->where('type', TypeJournal::ANouveaux)->orderBy('code')->value('id');
    }
}
