<?php

namespace App\Http\Requests\Comptabilite;

use App\Actions\Ventes\CalculerTotaux;
use App\Enums\TypeDocumentVente;
use App\Models\Organisation;
use App\Support\Montant;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class DocumentVenteRequest extends FormRequest
{
    public const LIGNES_MAX = 100;

    protected function prepareForValidation(): void
    {
        // Les lignes entièrement vides (fin de formulaire) sont ignorées.
        $lignes = collect((array) $this->input('lignes', []))
            ->filter(fn ($l) => is_array($l) && collect($l)->only(['designation', 'prix_unitaire'])->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty())
            ->values()
            ->all();

        $this->merge(['lignes' => $lignes]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $organisation = $this->organisation();

        return [
            'type' => [$this->isMethod('post') ? 'required' : 'prohibited', Rule::enum(TypeDocumentVente::class)],
            'tiers_id' => [
                'required',
                Rule::exists('tiers', 'id')->where('organisation_id', $organisation->id)->where('actif', true),
            ],
            'date' => ['required', 'date_format:Y-m-d'],
            'date_echeance' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date'],
            'objet' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lignes' => ['required', 'array', 'min:1', 'max:'.self::LIGNES_MAX],
            'lignes.*.designation' => ['required', 'string', 'max:255'],
            'lignes.*.quantite' => ['required'],
            'lignes.*.prix_unitaire' => ['required'],
            'lignes.*.taxe_id' => [
                'nullable',
                Rule::exists('taxes', 'id')->where('organisation_id', $organisation->id)->where('actif', true),
            ],
            'lignes.*.compte_id' => [
                'required',
                Rule::exists('comptes', 'id')
                    ->where('organisation_id', $organisation->id)
                    ->where('classe', 7)
                    ->where('regroupement', false)
                    ->where('actif', true),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'tiers_id.required' => 'Choisissez le client.',
            'tiers_id.exists' => 'Ce client est introuvable ou inactif.',
            'date_echeance.after_or_equal' => 'L\'échéance suit la date du document.',
            'lignes.required' => 'Ajoutez au moins une ligne.',
            'lignes.min' => 'Ajoutez au moins une ligne.',
            'lignes.*.designation.required' => 'Décrivez l\'article ou la prestation.',
            'lignes.*.quantite.required' => 'Indiquez la quantité.',
            'lignes.*.prix_unitaire.required' => 'Indiquez le prix unitaire.',
            'lignes.*.taxe_id.exists' => 'Ce code de TVA est introuvable ou inactif.',
            'lignes.*.compte_id.required' => 'Choisissez le compte de produit.',
            'lignes.*.compte_id.exists' => 'Choisissez un compte de produit (classe 7) ouvert à la saisie.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['tiers_id' => 'client', 'date_echeance' => 'échéance'];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $lignes = (array) $this->input('lignes', []);
                $taxes = $this->organisation()->taxes()
                    ->whereIn('id', collect($lignes)->pluck('taxe_id')->filter())
                    ->get()->keyBy('id');
                $date = Carbon::hasFormat((string) $this->input('date'), 'Y-m-d')
                    ? Carbon::createFromFormat('Y-m-d', (string) $this->input('date'))
                    : null;

                foreach ($lignes as $i => $ligne) {
                    if (! CalculerTotaux::quantiteValide($ligne['quantite'] ?? null)) {
                        $validator->errors()->add("lignes.$i.quantite", 'Quantité positive, trois décimales au plus.');
                    }

                    if (! Montant::estValide($ligne['prix_unitaire'] ?? null)) {
                        $validator->errors()->add("lignes.$i.prix_unitaire", 'Montant invalide (deux décimales au plus).');
                    }

                    $taxe = $taxes->get((int) ($ligne['taxe_id'] ?? 0));

                    if ($taxe !== null && ! $this->organisation()->assujetti_tva) {
                        $validator->errors()->add("lignes.$i.taxe_id", 'L\'organisation n\'est pas assujettie à la TVA.');
                    } elseif ($taxe !== null && $date !== null && ! $taxe->applicableLe($date)) {
                        $validator->errors()->add("lignes.$i.taxe_id", "Le code {$taxe->code} n'est pas en vigueur à cette date.");
                    }
                }
            },
        ];
    }

    /**
     * @return array{tiers_id: int, date: Carbon, date_echeance: Carbon|null, objet: string|null, notes: string|null}
     */
    public function entete(): array
    {
        $donnees = $this->validated();

        return [
            'tiers_id' => (int) $donnees['tiers_id'],
            'date' => Carbon::createFromFormat('Y-m-d', $donnees['date'])->startOfDay(),
            'date_echeance' => isset($donnees['date_echeance']) ? Carbon::createFromFormat('Y-m-d', $donnees['date_echeance'])->startOfDay() : null,
            'objet' => $donnees['objet'] ?? null,
            'notes' => $donnees['notes'] ?? null,
        ];
    }

    /**
     * @return list<array{designation: string, quantite: string, prix_unitaire: int, taxe_id: int|null, compte_id: int}>
     */
    public function lignes(): array
    {
        return array_map(fn (array $l) => [
            'designation' => trim($l['designation']),
            'quantite' => (string) $l['quantite'],
            'prix_unitaire' => Montant::enCentimes($l['prix_unitaire']),
            'taxe_id' => isset($l['taxe_id']) && $l['taxe_id'] !== '' ? (int) $l['taxe_id'] : null,
            'compte_id' => (int) $l['compte_id'],
        ], array_values($this->validated('lignes')));
    }

    private function organisation(): Organisation
    {
        return $this->user()->currentOrganisation;
    }
}
