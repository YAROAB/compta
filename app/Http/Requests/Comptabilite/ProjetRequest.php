<?php

namespace App\Http\Requests\Comptabilite;

use App\Models\Projet;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProjetRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Projet|null $projet */
        $projet = $this->route('projet');

        return [
            'code' => [
                'required', 'string', 'max:20', 'regex:/^[A-Za-z0-9_.-]+$/',
                Rule::unique('projets', 'code')
                    ->where('organisation_id', $this->user()->currentOrganisation->id)
                    ->ignore($projet?->id),
            ],
            'intitule' => ['required', 'string', 'max:255'],
            'bailleur' => ['nullable', 'string', 'max:255'],
            'convention' => ['nullable', 'string', 'max:100'],
            'compte_tresorerie_id' => [
                'nullable',
                Rule::exists('comptes', 'id')
                    ->where('organisation_id', $this->user()->currentOrganisation->id)
                    ->where('regroupement', false)
                    ->where(fn ($q) => $q->where('numero', 'like', '5%')),
            ],
            'date_debut' => ['required', 'date_format:Y-m-d'],
            'date_fin' => ['required', 'date_format:Y-m-d', 'after:date_debut'],
            'actif' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.unique' => 'Ce code de projet existe déjà.',
            'code.regex' => 'Lettres, chiffres, tirets et points uniquement.',
            'date_fin.after' => 'La date de fin doit suivre la date de début.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['compte_tresorerie_id' => 'compte de trésorerie', 'intitule' => 'intitulé', 'date_debut' => 'date de début', 'date_fin' => 'date de fin'];
    }
}
