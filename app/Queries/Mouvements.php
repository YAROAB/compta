<?php

namespace App\Queries;

use App\Enums\StatutPiece;
use App\Enums\TypeJournal;
use App\Support\Montant;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Lecture des lignes d'écritures pour le grand livre et la balance.
 *
 * Le solde d'ouverture d'une période regroupe les à-nouveaux et les
 * écritures de l'exercice antérieures à la date de début.
 */
class Mouvements
{
    /**
     * Lignes de l'exercice, jointes à leur écriture et leur journal.
     */
    public function lignes(PeriodeConsultation $periode): Builder
    {
        return DB::table('lignes_ecriture as l')
            ->join('ecritures as e', 'e.id', '=', 'l.ecriture_id')
            ->join('journaux as j', 'j.id', '=', 'e.journal_id')
            ->where('e.exercice_id', $periode->exercice->id)
            ->where('e.date', '<=', $periode->au->toDateString())
            ->when(! $periode->brouillard, fn (Builder $q) => $q->where('e.statut', StatutPiece::Validee->value));
    }

    /**
     * Expression SQL vraie pour une ligne d'ouverture.
     */
    private function ouverture(PeriodeConsultation $periode): string
    {
        return sprintf(
            "(j.type = '%s' OR e.date < '%s')",
            TypeJournal::ANouveaux->value,
            $periode->du->toDateString(),
        );
    }

    /**
     * Balance à six colonnes : ouverture, mouvements et clôture, par compte.
     *
     * Montants en centimes, soldes positifs au débit.
     *
     * @return Collection<int, array{compte_id: int, numero: string, libelle: string, classe: int, ouverture: int, debit: int, credit: int, solde: int}>
     */
    public function balance(PeriodeConsultation $periode): Collection
    {
        $ouverture = $this->ouverture($periode);

        return $this->lignes($periode)
            ->join('comptes as c', 'c.id', '=', 'l.compte_id')
            ->groupBy('c.id', 'c.numero', 'c.libelle', 'c.classe')
            ->orderBy('c.numero')
            ->select('c.id as compte_id', 'c.numero', 'c.libelle', 'c.classe')
            ->selectRaw("coalesce(sum(case when $ouverture then l.debit - l.credit else 0 end), 0) as ouverture")
            ->selectRaw("coalesce(sum(case when $ouverture then 0 else l.debit end), 0) as debit")
            ->selectRaw("coalesce(sum(case when $ouverture then 0 else l.credit end), 0) as credit")
            ->get()
            ->map(function ($r) {
                $ouverture = self::centimesSignes((string) $r->ouverture);
                $debit = Montant::enCentimes((string) $r->debit);
                $credit = Montant::enCentimes((string) $r->credit);

                return [
                    'compte_id' => (int) $r->compte_id,
                    'numero' => $r->numero,
                    'libelle' => $r->libelle,
                    'classe' => (int) $r->classe,
                    'ouverture' => $ouverture,
                    'debit' => $debit,
                    'credit' => $credit,
                    'solde' => $ouverture + $debit - $credit,
                ];
            });
    }

    /**
     * Solde d'ouverture d'un compte (positif au débit), en centimes.
     */
    public function soldeOuverture(PeriodeConsultation $periode, int $compteId): int
    {
        $ouverture = $this->ouverture($periode);

        $solde = $this->lignes($periode)
            ->where('l.compte_id', $compteId)
            ->whereRaw($ouverture)
            ->selectRaw('coalesce(sum(l.debit - l.credit), 0) as solde')
            ->value('solde');

        return self::centimesSignes((string) $solde);
    }

    /**
     * Lignes de la période (hors ouverture) d'un compte, dans l'ordre du
     * grand livre.
     */
    public function lignesDuCompte(PeriodeConsultation $periode, int $compteId): Builder
    {
        return $this->lignes($periode)
            ->leftJoin('tiers as t', 't.id', '=', 'l.tiers_id')
            ->where('l.compte_id', $compteId)
            ->whereRaw('NOT '.$this->ouverture($periode))
            ->orderBy('e.date')
            ->orderBy('j.code')
            ->orderBy('e.numero')
            ->orderBy('e.id')
            ->orderBy('l.ordre')
            ->select([
                'l.id', 'l.ecriture_id', 'l.libelle as libelle_ligne', 'l.debit', 'l.credit', 'l.lettrage',
                'e.date', 'e.numero', 'e.libelle', 'e.reference', 'e.statut', 'j.code as journal', 't.code as tiers',
            ]);
    }

    /**
     * Montant SQL éventuellement négatif vers centimes.
     */
    public static function centimesSignes(string $valeur): int
    {
        $negatif = str_starts_with($valeur, '-');
        $centimes = Montant::enCentimes(ltrim($valeur, '-'));

        return $negatif ? -$centimes : $centimes;
    }
}
