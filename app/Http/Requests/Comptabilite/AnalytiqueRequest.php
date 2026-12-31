<?php

namespace App\Http\Requests\Comptabilite;

use App\Models\PlanAnalytique;
use App\Models\SectionAnalytique;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Code et intitulé d'un plan analytique ou d'une de ses sections.
 */
class AnalytiqueRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => strtoupper(trim((string) $this->input('code'))),
            'actif' => $this->has('actif') ? $this->boolean('actif') : true,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var PlanAnalytique|null $plan */
        $plan = $this->route('plan');
        /** @var SectionAnalytique|null $section */
        $section = $this->route('section');
        $deSection = $section !== null || $this->routeIs('plans-analytiques.sections.store');

        $unique = $deSection
            ? Rule::unique('sections_analytiques', 'code')
                ->where('plan_analytique_id', $section?->plan_analytique_id ?? $plan?->id)
                ->ignore($section?->id)
            : Rule::unique('plans_analytiques', 'code')
                ->where('organisation_id', $this->user()->currentOrganisation->id)
                ->ignore($plan?->id);

        return [
            'code' => ['required', 'string', 'max:'.($deSection ? 20 : 10), 'regex:/^[A-Z0-9._-]+$/', $unique],
            'intitule' => ['required', 'string', 'max:100'],
            'actif' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.regex' => 'Le code ne contient que des lettres, des chiffres, des points et des tirets.',
            'code.unique' => 'Ce code est déjà utilisé.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['intitule' => 'intitulé'];
    }
}
