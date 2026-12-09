<?php

namespace App\Http\Requests\Comptabilite;

use App\Enums\Referentiel;
use App\Enums\RegimeFiscal;
use App\Enums\SystemeComptable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OrganisationRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'assujetti_tva' => $this->boolean('assujetti_tva'),
            'pays' => strtoupper((string) ($this->input('pays') ?: 'NE')),
            'devise' => strtoupper((string) ($this->input('devise') ?: 'XOF')),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'nom' => ['required', 'string', 'max:255'],
            'sigle' => ['nullable', 'string', 'max:50'],
            'forme_juridique' => ['nullable', 'string', 'max:100'],
            'nif' => ['nullable', 'string', 'max:50'],
            'rccm' => ['nullable', 'string', 'max:50'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'ville' => ['nullable', 'string', 'max:100'],
            'pays' => ['required', 'string', 'size:2'],
            'telephone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'referentiel' => ['required', Rule::enum(Referentiel::class)],
            'systeme' => ['required', Rule::enum(SystemeComptable::class)],
            'regime_fiscal' => ['nullable', Rule::enum(RegimeFiscal::class)],
            'assujetti_tva' => ['boolean'],
            'devise' => ['required', 'string', 'size:3'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'nom' => 'nom',
            'nif' => 'NIF',
            'rccm' => 'RCCM',
            'referentiel' => 'référentiel',
            'systeme' => 'système comptable',
            'regime_fiscal' => 'régime fiscal',
        ];
    }
}
