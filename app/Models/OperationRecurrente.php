<?php

namespace App\Models;

use App\Enums\FrequenceRecurrence;
use App\Enums\SensFlux;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Encaissement ou décaissement qui revient à date fixe (loyer, salaires,
 * abonnement, subvention trimestrielle…), repris dans la prévision de
 * trésorerie. Ce n'est pas une écriture : rien n'est comptabilisé.
 *
 * @property int $id
 * @property int $organisation_id
 * @property string $libelle
 * @property SensFlux $sens
 * @property string $montant
 * @property FrequenceRecurrence $frequence
 * @property CarbonImmutable $date_debut
 * @property CarbonImmutable|null $date_fin
 * @property bool $actif
 */
#[Fillable(['organisation_id', 'libelle', 'sens', 'montant', 'frequence', 'date_debut', 'date_fin', 'actif'])]
class OperationRecurrente extends Model
{
    protected $table = 'operations_recurrentes';

    protected function casts(): array
    {
        return [
            'sens' => SensFlux::class,
            'montant' => 'decimal:2',
            'frequence' => FrequenceRecurrence::class,
            'date_debut' => 'date',
            'date_fin' => 'date',
            'actif' => 'boolean',
        ];
    }

    /**
     * Échéances comprises entre deux dates (incluses). Le jour de la
     * première échéance est conservé, ramené au dernier jour des mois plus
     * courts (31 → 28 février).
     *
     * @return list<CarbonImmutable>
     */
    public function echeances(CarbonImmutable $du, CarbonImmutable $au): array
    {
        $debut = CarbonImmutable::parse($this->date_debut->toDateString());
        $fin = $this->date_fin ? CarbonImmutable::parse($this->date_fin->toDateString())->min($au) : $au;
        $dates = [];

        for ($i = 0; ; $i += $this->frequence->mois()) {
            $date = $debut->addMonthsNoOverflow($i);
            if ($date->greaterThan($fin)) {
                break;
            }
            if ($date->greaterThanOrEqualTo($du)) {
                $dates[] = $date;
            }
        }

        return $dates;
    }
}
