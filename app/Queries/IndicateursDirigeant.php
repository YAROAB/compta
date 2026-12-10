<?php

namespace App\Queries;

use App\Enums\Referentiel;
use App\Enums\TypeJournal;
use Carbon\CarbonImmutable;

/**
 * Indicateurs du tableau de bord dirigeant, sur un exercice et jusqu'à une
 * date : activité, produits, charges, résultat, trésorerie nette, créances
 * et dettes, puis évolution mois par mois.
 *
 * Conventions (à confirmer par l'expert-comptable) :
 * - activité : comptes 70 (chiffre d'affaires en SYSCOHADA, revenus en
 *   SYCEBNL), nets des rabais 709 ;
 * - charges : classe 6 et comptes HAO impairs (81, 83, 85, 87, 89) ;
 *   produits : classe 7 et comptes HAO pairs (82, 84, 86, 88) ; le résultat
 *   est donc celui de CloturerExercice (classes 6 à 8) ;
 * - trésorerie nette : comptes 50 à 58 (les concours bancaires 56 s'y
 *   déduisent), comme dans le tableau des flux ;
 * - créances clients : solde débiteur des comptes 41 ; dettes fournisseurs :
 *   solde créditeur des comptes 40 ; dettes fiscales et sociales : 42 à 44.
 *
 * Montants en centimes.
 */
class IndicateursDirigeant
{
    private const CHARGE = "(c.classe = 6 OR (c.classe = 8 AND substr(c.numero, 2, 1) IN ('1','3','5','7','9')))";

    private const PRODUIT = "(c.classe = 7 OR (c.classe = 8 AND substr(c.numero, 2, 1) IN ('2','4','6','8')))";

    private const TRESORERIE = "(substr(c.numero, 1, 2) BETWEEN '50' AND '58')";

    public function __construct(private Mouvements $mouvements) {}

    /**
     * @return array{
     *     activite: int, produits: int, charges: int, resultat: int, tresorerie: int,
     *     creances_clients: int, dettes_fournisseurs: int, dettes_fiscales_sociales: int,
     *     mois: list<array{mois: string, produits: int, charges: int, resultat: int, tresorerie: int}>
     * }
     */
    public function handle(PeriodeConsultation $periode): array
    {
        $an = TypeJournal::ANouveaux->value;
        $charge = self::CHARGE;
        $produit = self::PRODUIT;
        $tresorerie = self::TRESORERIE;

        $totaux = $this->mouvements->lignes($periode)
            ->join('comptes as c', 'c.id', '=', 'l.compte_id')
            ->selectRaw("coalesce(sum(case when j.type <> '$an' and substr(c.numero, 1, 2) = '70' then l.credit - l.debit else 0 end), 0)::text as activite")
            ->selectRaw("coalesce(sum(case when j.type <> '$an' and $produit then l.credit - l.debit else 0 end), 0)::text as produits")
            ->selectRaw("coalesce(sum(case when j.type <> '$an' and $charge then l.debit - l.credit else 0 end), 0)::text as charges")
            ->selectRaw("coalesce(sum(case when $tresorerie then l.debit - l.credit else 0 end), 0)::text as tresorerie")
            ->selectRaw("coalesce(sum(case when substr(c.numero, 1, 2) = '41' then l.debit - l.credit else 0 end), 0)::text as clients")
            ->selectRaw("coalesce(sum(case when substr(c.numero, 1, 2) = '40' then l.credit - l.debit else 0 end), 0)::text as fournisseurs")
            ->selectRaw("coalesce(sum(case when substr(c.numero, 1, 2) IN ('42','43','44') then l.credit - l.debit else 0 end), 0)::text as fiscales")
            ->first();

        $produits = Mouvements::centimesSignes($totaux->produits);
        $charges = Mouvements::centimesSignes($totaux->charges);

        return [
            'activite' => Mouvements::centimesSignes($totaux->activite),
            'produits' => $produits,
            'charges' => $charges,
            'resultat' => $produits - $charges,
            'tresorerie' => Mouvements::centimesSignes($totaux->tresorerie),
            'creances_clients' => Mouvements::centimesSignes($totaux->clients),
            'dettes_fournisseurs' => Mouvements::centimesSignes($totaux->fournisseurs),
            'dettes_fiscales_sociales' => Mouvements::centimesSignes($totaux->fiscales),
            'mois' => $this->mois($periode),
        ];
    }

    /**
     * Libellé de l'indicateur d'activité selon le référentiel.
     */
    public static function libelleActivite(Referentiel $referentiel): string
    {
        return match ($referentiel) {
            Referentiel::Syscohada => "Chiffre d'affaires",
            Referentiel::Sycebnl => 'Revenus',
        };
    }

    /**
     * Produits et charges de chaque mois, trésorerie nette en fin de mois.
     *
     * @return list<array{mois: string, produits: int, charges: int, resultat: int, tresorerie: int}>
     */
    private function mois(PeriodeConsultation $periode): array
    {
        $an = TypeJournal::ANouveaux->value;
        $charge = self::CHARGE;
        $produit = self::PRODUIT;
        $tresorerie = self::TRESORERIE;
        $debut = $periode->exercice->date_debut->toDateString();

        // Les à-nouveaux sont rattachés au premier mois de l'exercice.
        $parMois = $this->mouvements->lignes($periode)
            ->join('comptes as c', 'c.id', '=', 'l.compte_id')
            ->selectRaw("to_char(greatest(e.date, date '$debut'), 'YYYY-MM') as mois")
            ->selectRaw("coalesce(sum(case when j.type <> '$an' and $produit then l.credit - l.debit else 0 end), 0)::text as produits")
            ->selectRaw("coalesce(sum(case when j.type <> '$an' and $charge then l.debit - l.credit else 0 end), 0)::text as charges")
            ->selectRaw("coalesce(sum(case when $tresorerie then l.debit - l.credit else 0 end), 0)::text as tresorerie")
            ->groupByRaw('1')
            ->get()
            ->keyBy('mois');

        $mois = [];
        $cumul = 0;
        $courant = CarbonImmutable::parse($debut)->startOfMonth();
        $fin = $periode->au->startOfMonth();

        while ($courant <= $fin) {
            $ligne = $parMois->get($courant->format('Y-m'));
            $produits = $ligne ? Mouvements::centimesSignes($ligne->produits) : 0;
            $charges = $ligne ? Mouvements::centimesSignes($ligne->charges) : 0;
            $cumul += $ligne ? Mouvements::centimesSignes($ligne->tresorerie) : 0;

            $mois[] = [
                'mois' => $courant->toDateString(),
                'produits' => $produits,
                'charges' => $charges,
                'resultat' => $produits - $charges,
                'tresorerie' => $cumul,
            ];

            $courant = $courant->addMonth();
        }

        return $mois;
    }
}
