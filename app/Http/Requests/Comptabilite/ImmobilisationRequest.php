<?php

namespace App\Http\Requests\Comptabilite;

use App\Enums\ModeAmortissement;
use App\Models\Immobilisation;
use App\Support\Montant;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ImmobilisationRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Immobilisation|null $immobilisation */
        $immobilisation = $this->route('immobilisation');
        $organisation = $this->user()->currentOrganisation->id;
        $amortissable = $this->input('mode') !== ModeAmortissement::NonAmortissable->value;

        $compte = fn (string ...$prefixes) => Rule::exists('comptes', 'id')
            ->where('organisation_id', $organisation)
            ->where('regroupement', false)
            ->where(function ($q) use ($prefixes) {
                foreach ($prefixes as $p) {
                    $q->orWhere('numero', 'like', $p.'%');
                }
            });

        $montant = function (string $attribut, mixed $valeur, Closure $echec) {
            if (! Montant::estValide($valeur)) {
                $echec('Montant invalide.');
            }
        };

        $identification = [
            'code' => [
                'required', 'string', 'max:30', 'regex:/^[A-Za-z0-9_.\/-]+$/',
                Rule::unique('immobilisations', 'code')->where('organisation_id', $organisation)->ignore($immobilisation?->id),
            ],
            'libelle' => ['required', 'string', 'max:255'],
            'localisation' => ['nullable', 'string', 'max:255'],
        ];

        if ($this->verrouillee()) {
            return $identification;
        }

        return [
            ...$identification,
            'compte_id' => ['required', $compte('21', '22', '23', '24')],
            'mode' => ['required', Rule::enum(ModeAmortissement::class)],
            'duree' => $amortissable
                ? ['required', 'integer', 'min:'.($this->input('mode') === ModeAmortissement::Degressif->value ? ModeAmortissement::DUREE_MIN_DEGRESSIF : 1), 'max:100']
                : ['nullable'],
            'compte_amortissement_id' => $amortissable ? ['required', $compte('28')] : ['nullable', $compte('28')],
            'compte_dotation_id' => $amortissable ? ['required', $compte('681')] : ['nullable', $compte('681')],
            'date_acquisition' => ['required', 'date_format:Y-m-d'],
            'date_mise_en_service' => ['required', 'date_format:Y-m-d', 'after_or_equal:date_acquisition'],
            'valeur_origine' => ['required', $montant],
            'valeur_residuelle' => ['nullable', $montant],
        ];
    }

    /**
     * @return array<int, Closure>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($this->verrouillee() || $validator->errors()->hasAny(['valeur_origine', 'valeur_residuelle'])) {
                return;
            }

            $origine = Montant::enCentimes($this->input('valeur_origine'));

            if ($origine <= 0) {
                $validator->errors()->add('valeur_origine', "La valeur d'origine doit être positive.");
            } elseif (Montant::enCentimes($this->input('valeur_residuelle')) >= $origine) {
                $validator->errors()->add('valeur_residuelle', "La valeur résiduelle doit rester inférieure à la valeur d'origine.");
            }
        }];
    }

    /**
     * Fiche avec écritures : seule l'identification se modifie.
     */
    public function verrouillee(): bool
    {
        /** @var Immobilisation|null $immobilisation */
        $immobilisation = $this->route('immobilisation');

        return $this->verrouillage ??= $immobilisation?->estVerrouillee() ?? false;
    }

    private ?bool $verrouillage = null;

    /**
     * @return array{code: string, libelle: string, localisation: string|null, compte_id?: int, compte_amortissement_id?: int|null, compte_dotation_id?: int|null, mode?: string, duree?: int|null, date_acquisition?: string, date_mise_en_service?: string, valeur_origine?: string, valeur_residuelle?: string}
     */
    public function donnees(): array
    {
        $v = $this->validated();

        if ($this->verrouillee()) {
            return ['code' => $v['code'], 'libelle' => $v['libelle'], 'localisation' => $v['localisation'] ?? null];
        }

        $amortissable = $v['mode'] !== ModeAmortissement::NonAmortissable->value;

        return [
            'code' => $v['code'],
            'libelle' => $v['libelle'],
            'localisation' => $v['localisation'] ?? null,
            'compte_id' => (int) $v['compte_id'],
            'compte_amortissement_id' => $amortissable && ! empty($v['compte_amortissement_id']) ? (int) $v['compte_amortissement_id'] : null,
            'compte_dotation_id' => $amortissable && ! empty($v['compte_dotation_id']) ? (int) $v['compte_dotation_id'] : null,
            'mode' => $v['mode'],
            'duree' => $amortissable ? (int) $v['duree'] : null,
            'date_acquisition' => $v['date_acquisition'],
            'date_mise_en_service' => $v['date_mise_en_service'],
            'valeur_origine' => Montant::versDecimal(Montant::enCentimes($v['valeur_origine'])),
            'valeur_residuelle' => Montant::versDecimal(Montant::enCentimes($v['valeur_residuelle'] ?? null)),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.unique' => 'Ce code existe déjà dans le registre.',
            'code.regex' => 'Lettres, chiffres, tirets, points et barres obliques uniquement.',
            'compte_id.exists' => "Choisissez un compte d'immobilisation (21 à 24) ouvert à la saisie.",
            'compte_amortissement_id.exists' => "Choisissez un compte d'amortissement (28) ouvert à la saisie.",
            'compte_dotation_id.exists' => 'Choisissez un compte de dotation (681) ouvert à la saisie.',
            'duree.min' => 'Durée trop courte pour ce mode (3 ans au moins en dégressif).',
            'date_mise_en_service.after_or_equal' => "La mise en service ne peut pas précéder l'acquisition.",
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'libelle' => 'désignation',
            'compte_id' => "compte d'immobilisation",
            'compte_amortissement_id' => "compte d'amortissement",
            'compte_dotation_id' => 'compte de dotation',
            'duree' => 'durée',
            'date_acquisition' => "date d'acquisition",
            'date_mise_en_service' => 'date de mise en service',
            'valeur_origine' => "valeur d'origine",
            'valeur_residuelle' => 'valeur résiduelle',
        ];
    }
}
