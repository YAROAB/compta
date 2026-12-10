<?php

namespace App\Support;

use App\Enums\ModeAmortissement;
use Carbon\CarbonImmutable;

/**
 * Plan d'amortissement d'un bien, en centimes, découpé en années
 * d'amortissement calées sur la date de clôture des exercices.
 *
 * - Linéaire : prorata temporis au jour près depuis la mise en service
 *   (jours réels / jours de l'année ; à confirmer : base 360 jours).
 * - Dégressif : à partir du premier jour du mois de mise en service, prorata
 *   en mois la première année ; taux = taux linéaire × coefficient, puis
 *   bascule en linéaire dès que l'annuité linéaire sur la durée restante
 *   dépasse l'annuité dégressive.
 *
 * Les annuités s'arrondissent à l'unité monétaire ($unite = 100 centimes
 * pour le franc CFA).
 *
 * Entre deux dates de clôture, le cumul s'interpole au jour près : c'est ce
 * qui donne la dotation d'un exercice décalé ou celle d'une sortie en cours d'année.
 */
final class PlanAmortissement
{
    private const EPSILON = 1e-9;

    /** @var list<array{debut: CarbonImmutable, fin: CarbonImmutable, dotation: int, cumul: int, vnc: int}> */
    public readonly array $annuites;

    public function __construct(
        public readonly int $base,
        public readonly ModeAmortissement $mode,
        public readonly ?int $duree,
        public readonly CarbonImmutable $miseEnService,
        public readonly int $moisCloture = 12,
        private readonly int $unite = 1,
    ) {
        $this->annuites = match (true) {
            $mode === ModeAmortissement::NonAmortissable, $duree === null, $duree < 1, $base <= 0 => [],
            $mode === ModeAmortissement::Degressif => $this->degressif(),
            default => $this->lineaire(),
        };
    }

    /**
     * Taux annuel appliqué, en pourcentage.
     */
    public function taux(): ?float
    {
        if ($this->annuites === []) {
            return null;
        }

        $lineaire = 100 / $this->duree;

        return round($this->mode === ModeAmortissement::Degressif
            ? $lineaire * ModeAmortissement::coefficientDegressif($this->duree)
            : $lineaire, 2);
    }

    /**
     * Amortissements cumulés au soir de la date donnée.
     */
    public function cumulAu(CarbonImmutable $date): int
    {
        $cumul = 0;

        foreach ($this->annuites as $a) {
            if ($date->lt($a['debut'])) {
                return $cumul;
            }

            if ($date->gte($a['fin'])) {
                $cumul = $a['cumul'];

                continue;
            }

            $jours = $this->jours($a['debut'], $a['fin']) + 1;
            $ecoules = $this->jours($a['debut'], $date) + 1;

            return $cumul + $this->arrondir($a['dotation'] * $ecoules / $jours);
        }

        return $cumul;
    }

    /**
     * Dotation de la période [debut, fin], bornes incluses.
     */
    public function dotationEntre(CarbonImmutable $debut, CarbonImmutable $fin): int
    {
        return $this->cumulAu($fin) - $this->cumulAu($debut->subDay());
    }

    /**
     * Date de clôture qui suit (ou est) la date donnée.
     */
    private function cloture(CarbonImmutable $date): CarbonImmutable
    {
        $fin = $date->startOfMonth()->month($this->moisCloture)->endOfMonth()->startOfDay();

        return $fin->lt($date) ? $fin->startOfMonth()->addYear()->endOfMonth()->startOfDay() : $fin;
    }

    /**
     * @return list<array{debut: CarbonImmutable, fin: CarbonImmutable, dotation: int, cumul: int, vnc: int}>
     */
    private function lineaire(): array
    {
        $debut = $this->miseEnService->startOfDay();
        $finAmortissement = $debut->addYears($this->duree)->subDay();
        $fin = $this->cloture($debut);
        $joursAnnee = $this->jours($fin->subYear(), $fin);
        $fraction = ($this->jours($debut, $fin) + 1) / $joursAnnee;

        $annuites = [];
        $ecoule = 0.0;
        $precedent = 0;

        while ($precedent < $this->base) {
            $ecoule += $fraction;
            $cumul = $ecoule >= $this->duree - self::EPSILON || $fin->gte($finAmortissement)
                ? $this->base
                : $this->arrondir($this->base * $ecoule / $this->duree);

            $annuites[] = $this->annuite($debut, $fin->min($finAmortissement), $cumul - $precedent, $cumul);
            $precedent = $cumul;

            $debut = $fin->addDay();
            $fin = $this->cloture($debut);
            $fraction = min(1.0, $this->duree - $ecoule);
        }

        return $annuites;
    }

    /**
     * @return list<array{debut: CarbonImmutable, fin: CarbonImmutable, dotation: int, cumul: int, vnc: int}>
     */
    private function degressif(): array
    {
        $taux = ModeAmortissement::coefficientDegressif($this->duree) / $this->duree;
        $debut = $this->miseEnService->startOfMonth();
        $fin = $this->cloture($debut);
        $fraction = ((int) round($debut->diffInMonths($fin->addDay()))) / 12;

        $annuites = [];
        $ecoule = 0.0;
        $vnc = $this->base;

        while ($vnc > 0) {
            $restant = $this->duree - $ecoule;

            if ($fraction >= $restant - self::EPSILON) {
                $dotation = $vnc;
            } else {
                $dotation = min($vnc, $this->arrondir(max($vnc * $taux * $fraction, $vnc * $fraction / $restant)));
            }

            $vnc -= $dotation;
            $annuites[] = $this->annuite($debut, $fin, $dotation, $this->base - $vnc);
            $ecoule += $fraction;

            $debut = $fin->addDay();
            $fraction = min(1.0, $this->duree - $ecoule);
            $fin = $fraction < 1 - self::EPSILON
                ? $debut->addMonths((int) round($fraction * 12))->subDay()
                : $this->cloture($debut);
        }

        return $annuites;
    }

    /**
     * Arrondi à l'unité monétaire : le franc CFA n'a pas de centimes.
     */
    private function arrondir(float $centimes): int
    {
        return (int) round($centimes / $this->unite) * $this->unite;
    }

    private function jours(CarbonImmutable $de, CarbonImmutable $a): int
    {
        return (int) round($de->diffInDays($a));
    }

    /**
     * @return array{debut: CarbonImmutable, fin: CarbonImmutable, dotation: int, cumul: int, vnc: int}
     */
    private function annuite(CarbonImmutable $debut, CarbonImmutable $fin, int $dotation, int $cumul): array
    {
        return ['debut' => $debut, 'fin' => $fin, 'dotation' => $dotation, 'cumul' => $cumul, 'vnc' => $this->base - $cumul];
    }
}
