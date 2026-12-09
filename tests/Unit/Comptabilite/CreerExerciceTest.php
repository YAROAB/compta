<?php

namespace Tests\Unit\Comptabilite;

use App\Actions\Comptabilite\CreerExercice;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

class CreerExerciceTest extends TestCase
{
    public function test_un_exercice_decale_coupe_les_mois_aux_bornes(): void
    {
        $periodes = (new CreerExercice)->periodes(Carbon::parse('2026-07-15'), Carbon::parse('2027-07-14'));

        $this->assertCount(13, $periodes);
        $this->assertSame(['2026-07-15', '2026-07-31'], [$periodes[0]['date_debut'], $periodes[0]['date_fin']]);
        $this->assertSame(['2027-07-01', '2027-07-14'], [$periodes[12]['date_debut'], $periodes[12]['date_fin']]);
    }

    public function test_fevrier_bissextile(): void
    {
        $periodes = (new CreerExercice)->periodes(Carbon::parse('2028-01-01'), Carbon::parse('2028-12-31'));

        $this->assertSame('2028-02-29', $periodes[1]['date_fin']);
    }
}
