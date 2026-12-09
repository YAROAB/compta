<?php

namespace App\Http\Requests\Comptabilite;

use App\Enums\TypeTiers;
use App\Models\Organisation;
use App\Models\Tiers;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TiersRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => $this->filled('code') ? strtoupper(trim((string) $this->input('code'))) : null,
            'actif' => $this->has('actif') ? $this->boolean('actif') : true,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Organisation $organisation */
        $organisation = $this->user()->currentOrganisation;
        /** @var Tiers|null $tiers */
        $tiers = $this->route('tiers');

        return [
            'type' => ['required', Rule::enum(TypeTiers::class)],
            'code' => [
                'nullable', 'string', 'max:20', 'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('tiers', 'code')->where('organisation_id', $organisation->id)->ignore($tiers?->id),
            ],
            'nom' => ['required', 'string', 'max:255'],
            'compte_id' => [
                'required',
                Rule::exists('comptes', 'id')
                    ->where('organisation_id', $organisation->id)
                    ->where('classe', 4)
                    ->where('regroupement', false)
                    ->where('actif', true),
            ],
            'nif' => ['nullable', 'string', 'max:50'],
            'rccm' => ['nullable', 'string', 'max:50'],
            'telephone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'ville' => ['nullable', 'string', 'max:100'],
            'actif' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.regex' => 'Le code ne peut contenir que des lettres, chiffres, tirets et tirets bas.',
            'compte_id.exists' => 'Choisissez un compte de tiers (classe 4) ouvert à la saisie.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['compte_id' => 'compte collectif', 'nif' => 'NIF', 'rccm' => 'RCCM'];
    }
}
