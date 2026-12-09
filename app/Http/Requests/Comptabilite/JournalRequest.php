<?php

namespace App\Http\Requests\Comptabilite;

use App\Enums\TypeJournal;
use App\Models\Journal;
use App\Models\Organisation;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class JournalRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => strtoupper(trim((string) $this->input('code'))),
            'compte_id' => $this->filled('compte_id') ? $this->input('compte_id') : null,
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
        /** @var Journal|null $journal */
        $journal = $this->route('journal');

        return [
            'code' => [
                'required', 'string', 'max:6', 'regex:/^[A-Z0-9]+$/',
                Rule::unique('journaux', 'code')->where('organisation_id', $organisation->id)->ignore($journal?->id),
            ],
            'libelle' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::enum(TypeJournal::class)],
            'compte_id' => [
                Rule::requiredIf($this->input('type') === TypeJournal::Tresorerie->value),
                'nullable',
                Rule::exists('comptes', 'id')
                    ->where('organisation_id', $organisation->id)
                    ->where('classe', 5)
                    ->where('regroupement', false)
                    ->where('actif', true),
            ],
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
            'compte_id.required' => 'Un journal de trésorerie est rattaché à un compte de banque ou de caisse.',
            'compte_id.exists' => 'Choisissez un compte de trésorerie (classe 5) ouvert à la saisie.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['libelle' => 'libellé', 'compte_id' => 'compte de trésorerie'];
    }
}
