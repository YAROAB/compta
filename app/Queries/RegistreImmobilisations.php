<?php

namespace App\Queries;

use App\Models\Exercice;
use App\Models\Immobilisation;
use App\Models\Organisation;
use App\Support\Montant;
use Carbon\CarbonImmutable;

/**
 * Registre des immobilisations sur un exercice : amortissements théoriques
 * (plan) et dotations déjà passées en écriture. Montants en centimes.
 */
class RegistreImmobilisations
{
    /**
     * Mois de clôture des exercices de l'organisation (décembre par défaut).
     */
    public static function moisCloture(Organisation $organisation): int
    {
        $fin = $organisation->exercices()->value('date_fin');

        return $fin ? CarbonImmutable::parse($fin)->month : 12;
    }

    /**
     * @return array{
     *     lignes: list<array{immobilisation: Immobilisation, cumul_debut: int, dotation: int, cumul_fin: int, vnc: int, comptabilise: int, a_comptabiliser: int, sortie: bool}>,
     *     totaux: array{valeur_origine: int, cumul_debut: int, dotation: int, cumul_fin: int, vnc: int, a_comptabiliser: int}
     * }
     */
    public function handle(Organisation $organisation, Exercice $exercice): array
    {
        $debut = $exercice->date_debut->toImmutable();
        $fin = $exercice->date_fin->toImmutable();
        $mois = self::moisCloture($organisation);

        $immobilisations = $organisation->immobilisations()
            ->with(['compte:id,numero,libelle', 'ecritureSortie.contrepassation'])
            ->withSum(['dotations as comptabilise' => fn ($q) => $q->where('exercice_id', $exercice->id)], 'montant')
            ->whereDate('date_mise_en_service', '<=', $fin)
            ->get()
            ->each(fn (Immobilisation $i) => $i->setRelation('organisation', $organisation));

        $lignes = [];

        foreach ($immobilisations as $i) {
            $sortie = $i->ecritureSortie !== null && $i->ecritureSortie->contrepassation === null;
            $dateSortie = $sortie ? $i->date_sortie?->toImmutable() : null;

            if ($dateSortie?->lt($debut)) {
                continue;
            }

            $plan = $i->plan($mois);
            $cumulDebut = $plan->cumulAu($debut->subDay());
            $dotation = $plan->dotationEntre($debut, $dateSortie ?? $fin);
            $comptabilise = Montant::enCentimes($i->comptabilise ?? 0);

            $lignes[] = [
                'immobilisation' => $i,
                'cumul_debut' => $cumulDebut,
                'dotation' => $dotation,
                'cumul_fin' => $cumulDebut + $dotation,
                'vnc' => Montant::enCentimes($i->valeur_origine) - $cumulDebut - $dotation,
                'comptabilise' => $comptabilise,
                'a_comptabiliser' => max(0, $dotation - $comptabilise),
                'sortie' => $sortie,
            ];
        }

        usort($lignes, fn ($a, $b) => [$a['immobilisation']->compte->numero, $a['immobilisation']->code] <=> [$b['immobilisation']->compte->numero, $b['immobilisation']->code]);

        $somme = fn (string $cle) => array_sum(array_column($lignes, $cle));

        return [
            'lignes' => $lignes,
            'totaux' => [
                'valeur_origine' => array_sum(array_map(fn ($l) => Montant::enCentimes($l['immobilisation']->valeur_origine), $lignes)),
                'cumul_debut' => $somme('cumul_debut'),
                'dotation' => $somme('dotation'),
                'cumul_fin' => $somme('cumul_fin'),
                'vnc' => $somme('vnc'),
                'a_comptabiliser' => $somme('a_comptabiliser'),
            ],
        ];
    }
}
