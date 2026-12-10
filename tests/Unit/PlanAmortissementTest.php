<?php

namespace Tests\Unit;

use App\Enums\ModeAmortissement;
use App\Support\PlanAmortissement;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class PlanAmortissementTest extends TestCase
{
    private function plan(int $francs, ModeAmortissement $mode, ?int $duree, string $miseEnService, int $moisCloture = 12): PlanAmortissement
    {
        return new PlanAmortissement($francs * 100, $mode, $duree, CarbonImmutable::parse($miseEnService), $moisCloture, 100);
    }

    /**
     * @return list<int> annuités en francs
     */
    private function annuites(PlanAmortissement $plan): array
    {
        return array_map(fn ($a) => intdiv($a['dotation'], 100), $plan->annuites);
    }

    public function test_lineaire_prorata_au_jour_pres(): void
    {
        $plan = $this->plan(12_000_000, ModeAmortissement::Lineaire, 5, '2026-07-01');

        // 184 jours sur 365 la première année, le reliquat la sixième.
        $this->assertSame([1_209_863, 2_400_000, 2_400_000, 2_400_000, 2_400_000, 1_190_137], $this->annuites($plan));
        $this->assertSame('2031-06-30', $plan->annuites[array_key_last($plan->annuites)]['fin']->toDateString());
        $this->assertSame(20.0, $plan->taux());
        $this->assertSame(0, $plan->annuites[array_key_last($plan->annuites)]['vnc']);
    }

    public function test_lineaire_annee_pleine(): void
    {
        $plan = $this->plan(5_000_000, ModeAmortissement::Lineaire, 4, '2026-01-01');

        $this->assertSame([1_250_000, 1_250_000, 1_250_000, 1_250_000], $this->annuites($plan));
    }

    public function test_degressif_bascule_en_lineaire(): void
    {
        // 5 ans : coefficient 2, taux 40 %, 9 mois la première année (avril à décembre).
        $plan = $this->plan(10_000_000, ModeAmortissement::Degressif, 5, '2026-04-15');

        $this->assertSame([3_000_000, 2_800_000, 1_680_000, 1_120_000, 1_120_000, 280_000], $this->annuites($plan));
        $this->assertSame('2026-04-01', $plan->annuites[0]['debut']->toDateString());
        $this->assertSame('2031-03-31', $plan->annuites[array_key_last($plan->annuites)]['fin']->toDateString());
        $this->assertSame(40.0, $plan->taux());
    }

    public function test_cumul_interpole_et_dotation_d_une_periode(): void
    {
        $plan = $this->plan(12_000_000, ModeAmortissement::Lineaire, 5, '2026-07-01');

        $this->assertSame(0, $plan->cumulAu(CarbonImmutable::parse('2026-06-30')));
        // 92 jours sur 184 de la première annuité.
        $this->assertSame(604_932_00, $plan->cumulAu(CarbonImmutable::parse('2026-09-30')));
        $this->assertSame(2_400_000_00, $plan->dotationEntre(CarbonImmutable::parse('2027-01-01'), CarbonImmutable::parse('2027-12-31')));
        $this->assertSame(12_000_000_00, $plan->cumulAu(CarbonImmutable::parse('2040-01-01')));
    }

    public function test_exercice_decale_clos_en_juin(): void
    {
        $plan = $this->plan(3_600_000, ModeAmortissement::Lineaire, 3, '2026-07-01', 6);

        $this->assertSame([1_200_000, 1_200_000, 1_200_000], $this->annuites($plan));
        $this->assertSame('2027-06-30', $plan->annuites[0]['fin']->toDateString());
    }

    public function test_non_amortissable(): void
    {
        $plan = $this->plan(50_000_000, ModeAmortissement::NonAmortissable, null, '2026-01-01');

        $this->assertSame([], $plan->annuites);
        $this->assertSame(0, $plan->cumulAu(CarbonImmutable::parse('2030-12-31')));
        $this->assertNull($plan->taux());
    }
}
