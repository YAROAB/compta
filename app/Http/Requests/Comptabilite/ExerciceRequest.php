<?php

namespace App\Http\Requests\Comptabilite;

use App\Models\Organisation;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

class ExerciceRequest extends FormRequest
{
    /**
     * Durée maximale d'un exercice : 12 mois en règle générale, jusqu'à
     * 18 mois pour un premier exercice (Acte uniforme OHADA, art. 7).
     */
    public const DUREE_MAX_MOIS = 18;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'libelle' => ['required', 'string', 'max:100'],
            'date_debut' => ['required', 'date'],
            'date_fin' => ['required', 'date', 'after:date_debut'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'libelle' => 'libellé',
            'date_debut' => 'date de début',
            'date_fin' => 'date de fin',
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $debut = $this->debut();
                $fin = $this->fin();

                if ($debut->copy()->addMonthsNoOverflow(self::DUREE_MAX_MOIS)->lte($fin)) {
                    $validator->errors()->add('date_fin', 'Un exercice ne peut pas dépasser 18 mois.');

                    return;
                }

                /** @var Organisation $organisation */
                $organisation = $this->user()->currentOrganisation;

                $chevauche = $organisation->exercices()
                    ->whereDate('date_debut', '<=', $fin)
                    ->whereDate('date_fin', '>=', $debut)
                    ->exists();

                if ($chevauche) {
                    $validator->errors()->add('date_debut', 'Ces dates chevauchent un exercice existant.');
                }
            },
        ];
    }

    public function debut(): Carbon
    {
        return Carbon::parse($this->string('date_debut'))->startOfDay();
    }

    public function fin(): Carbon
    {
        return Carbon::parse($this->string('date_fin'))->startOfDay();
    }
}
