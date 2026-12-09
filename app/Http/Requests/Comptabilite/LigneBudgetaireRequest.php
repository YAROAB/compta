<?php

namespace App\Http\Requests\Comptabilite;

use App\Models\LigneBudgetaire;
use App\Models\Projet;
use App\Support\Montant;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class LigneBudgetaireRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var LigneBudgetaire|null $ligne */
        $ligne = $this->route('ligne');
        /** @var Projet $projet */
        $projet = $this->route('projet') ?? $ligne?->projet;

        return [
            'code' => [
                'required', 'string', 'max:20',
                Rule::unique('lignes_budgetaires', 'code')->where('projet_id', $projet->id)->ignore($ligne?->id),
            ],
            'libelle' => ['required', 'string', 'max:255'],
            'montant' => ['required'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['code.unique' => 'Ce code existe déjà dans le budget du projet.'];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if (! Montant::estValide($this->input('montant'))) {
                    $validator->errors()->add('montant', 'Montant invalide (deux décimales au plus).');
                }
            },
        ];
    }

    /**
     * @return array{code: string, libelle: string, montant: string}
     */
    public function donnees(): array
    {
        return [
            'code' => trim((string) $this->input('code')),
            'libelle' => trim((string) $this->input('libelle')),
            'montant' => Montant::versDecimal(Montant::enCentimes($this->input('montant'))),
        ];
    }
}
