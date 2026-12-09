<?php

namespace App\Http\Requests\Comptabilite;

use App\Models\Organisation;
use App\Models\Taxe;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TaxeRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => strtoupper(trim((string) $this->input('code'))),
            'taux' => str_replace(',', '.', (string) $this->input('taux')),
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
        /** @var Taxe|null $taxe */
        $taxe = $this->route('taxe');

        $compte = fn (string $prefixe) => [
            'required',
            Rule::exists('comptes', 'id')
                ->where('organisation_id', $organisation->id)
                ->where('regroupement', false)
                ->where('actif', true)
                ->where(fn ($q) => $q->where('numero', 'like', $prefixe.'%')),
        ];

        return [
            'code' => [
                'required', 'string', 'max:10', 'regex:/^[A-Z0-9]+$/',
                Rule::unique('taxes', 'code')->where('organisation_id', $organisation->id)->ignore($taxe?->id),
            ],
            'libelle' => ['required', 'string', 'max:100'],
            'taux' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,2', $this->input('categorie') === 'exonere' ? 'in:0,0.0,0.00' : 'gt:0'],
            'categorie' => ['required', Rule::in(array_keys(Taxe::CATEGORIES))],
            'date_debut' => ['nullable', 'date'],
            'date_fin' => ['nullable', 'date', 'after_or_equal:date_debut'],
            'reference_legale' => ['nullable', 'string', 'max:150'],
            'compte_collecte_id' => $compte('443'),
            'compte_deductible_id' => $compte('445'),
            'actif' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.regex' => 'Le code ne contient que des lettres majuscules et des chiffres.',
            'taux.in' => 'Une opération exonérée a un taux de 0 %.',
            'taux.gt' => 'Taux positif attendu ; choisissez « Exonéré » pour 0 %.',
            'compte_collecte_id.exists' => 'Choisissez un compte de TVA facturée (443).',
            'compte_deductible_id.exists' => 'Choisissez un compte de TVA récupérable (445).',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'libelle' => 'libellé',
            'categorie' => 'catégorie',
            'date_debut' => 'début de validité',
            'date_fin' => 'fin de validité',
            'reference_legale' => 'référence légale',
            'compte_collecte_id' => 'compte de TVA facturée',
            'compte_deductible_id' => 'compte de TVA récupérable',
        ];
    }
}
