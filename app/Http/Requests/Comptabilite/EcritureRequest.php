<?php

namespace App\Http\Requests\Comptabilite;

use App\Actions\Comptabilite\ControlerVentilation;
use App\Models\LigneBudgetaire;
use App\Models\Organisation;
use App\Support\Montant;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class EcritureRequest extends FormRequest
{
    public const LIGNES_MAX = 200;

    /**
     * Ventilations analytiques contrôlées, par indice de ligne.
     *
     * @var array<int, list<array{section_id: int, montant: int}>>
     */
    private array $ventilations = [];

    protected function prepareForValidation(): void
    {
        // Les lignes entièrement vides (fin de formulaire) sont ignorées.
        $lignes = collect((array) $this->input('lignes', []))
            ->filter(fn ($l) => is_array($l) && collect($l)->only(['compte_id', 'debit', 'credit'])->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty())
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
            'journal_id' => [
                'required',
                Rule::exists('journaux', 'id')->where('organisation_id', $organisation->id)->where('actif', true),
            ],
            'date' => ['required', 'date_format:Y-m-d'],
            'reference' => ['nullable', 'string', 'max:50'],
            'libelle' => ['required', 'string', 'max:255'],
            'piece_id' => [
                'nullable',
                Rule::exists('pieces_justificatives', 'id')->where('organisation_id', $organisation->id)->whereNull('ecriture_id'),
            ],
            'lignes' => ['required', 'array', 'min:2', 'max:'.self::LIGNES_MAX],
            'lignes.*.compte_id' => [
                'required',
                Rule::exists('comptes', 'id')
                    ->where('organisation_id', $organisation->id)
                    ->where('regroupement', false)
                    ->where('actif', true),
            ],
            'lignes.*.tiers_id' => [
                'nullable',
                Rule::exists('tiers', 'id')->where('organisation_id', $organisation->id)->where('actif', true),
            ],
            'lignes.*.taxe_id' => [
                'nullable',
                Rule::exists('taxes', 'id')->where('organisation_id', $organisation->id)->where('actif', true),
            ],
            'lignes.*.base_taxe' => ['nullable'],
            'lignes.*.projet_id' => [
                'nullable',
                Rule::exists('projets', 'id')->where('organisation_id', $organisation->id)->where('actif', true),
            ],
            'lignes.*.ligne_budgetaire_id' => ['nullable', 'integer'],
            'lignes.*.ventilations' => ['nullable', 'array', 'max:50'],
            'lignes.*.libelle' => ['nullable', 'string', 'max:255'],
            'lignes.*.debit' => ['nullable'],
            'lignes.*.credit' => ['nullable'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'lignes.required' => 'Saisissez au moins deux lignes.',
            'lignes.min' => 'Saisissez au moins deux lignes.',
            'lignes.*.compte_id.required' => 'Choisissez un compte.',
            'lignes.*.compte_id.exists' => 'Ce compte n\'est pas ouvert à la saisie.',
            'lignes.*.tiers_id.exists' => 'Ce tiers est introuvable ou inactif.',
            'lignes.*.taxe_id.exists' => 'Ce code de TVA est introuvable ou inactif.',
            'lignes.*.projet_id.exists' => 'Ce projet est introuvable ou clôturé.',
            'journal_id.exists' => 'Ce journal est introuvable ou inactif.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['journal_id' => 'journal', 'reference' => 'référence', 'libelle' => 'libellé'];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $debit = 0;
                $credit = 0;

                foreach ((array) $this->input('lignes', []) as $i => $ligne) {
                    if (! Montant::estValide($ligne['debit'] ?? null) || ! Montant::estValide($ligne['credit'] ?? null)) {
                        $validator->errors()->add("lignes.$i.debit", 'Montant invalide (deux décimales au plus).');

                        continue;
                    }

                    $d = Montant::enCentimes($ligne['debit'] ?? null);
                    $c = Montant::enCentimes($ligne['credit'] ?? null);

                    if (($d > 0) === ($c > 0)) {
                        $validator->errors()->add("lignes.$i.debit", 'Un montant au débit ou au crédit, pas les deux.');
                    }

                    $debit += $d;
                    $credit += $c;
                }

                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $this->verifierTiers($validator);
                $this->verifierTaxes($validator);
                $this->verifierImputations($validator);
                $this->verifierVentilations($validator);

                if ($debit !== $credit) {
                    $ecart = number_format(abs($debit - $credit) / 100, 2, ',', ' ');
                    $validator->errors()->add('lignes', "L'écriture n'est pas équilibrée : écart de {$ecart}.");
                }
            },
        ];
    }

    /**
     * Un tiers ne se saisit que sur son compte collectif.
     */
    private function verifierTiers(Validator $validator): void
    {
        $lignes = collect((array) $this->input('lignes', []));
        $comptesDesTiers = $this->organisation()->tiers()
            ->whereIn('id', $lignes->pluck('tiers_id')->filter())
            ->pluck('compte_id', 'id');

        foreach ($lignes as $i => $ligne) {
            $tiers = $ligne['tiers_id'] ?? null;

            if ($tiers && (int) $comptesDesTiers->get((int) $tiers) !== (int) $ligne['compte_id']) {
                $validator->errors()->add("lignes.$i.tiers_id", 'Ce tiers est rattaché à un autre compte collectif.');
            }
        }
    }

    /**
     * Une ligne de TVA porte sur le compte de son code et rappelle sa base.
     * Une opération exonérée porte le code sur la ligne hors taxe (classe 2,
     * 6 ou 7), dont la base est le montant. Le code doit être en vigueur à
     * la date de l'écriture.
     */
    private function verifierTaxes(Validator $validator): void
    {
        $lignes = collect((array) $this->input('lignes', []));
        $taxes = $this->organisation()->taxes()
            ->whereIn('id', $lignes->pluck('taxe_id')->filter())
            ->get()
            ->keyBy('id');
        $numeros = $this->organisation()->comptes()
            ->whereIn('id', $lignes->pluck('compte_id')->filter())
            ->pluck('numero', 'id');
        $date = Carbon::hasFormat((string) $this->input('date'), 'Y-m-d') ? $this->dateEcriture() : null;

        foreach ($lignes as $i => $ligne) {
            $taxe = $taxes->get((int) ($ligne['taxe_id'] ?? 0));

            if ($taxe === null) {
                continue;
            }

            if ($date !== null && ! $taxe->applicableLe($date)) {
                $validator->errors()->add("lignes.$i.taxe_id", "Le code {$taxe->code} n'est pas en vigueur à cette date.");
            }

            if (! Montant::estValide($ligne['base_taxe'] ?? null) || Montant::enCentimes($ligne['base_taxe'] ?? null) === 0) {
                $validator->errors()->add("lignes.$i.taxe_id", 'Indiquez la base hors taxe de cette TVA.');

                continue;
            }

            if ($taxe->estExoneree()) {
                $numero = (string) $numeros->get((int) ($ligne['compte_id'] ?? 0), '');
                $montant = Montant::estValide($ligne['debit'] ?? null) && Montant::estValide($ligne['credit'] ?? null)
                    ? Montant::enCentimes($ligne['debit'] ?? null) + Montant::enCentimes($ligne['credit'] ?? null)
                    : null;

                if (! in_array($numero[0] ?? '', ['2', '6', '7'], true)) {
                    $validator->errors()->add("lignes.$i.taxe_id", "L'exonération se porte sur la ligne hors taxe (classe 2, 6 ou 7).");
                } elseif ($montant !== Montant::enCentimes($ligne['base_taxe'])) {
                    $validator->errors()->add("lignes.$i.taxe_id", 'La base exonérée est le montant de la ligne.');
                }

                continue;
            }

            if (! in_array((int) $ligne['compte_id'], [$taxe->compte_collecte_id, $taxe->compte_deductible_id], true)) {
                $validator->errors()->add("lignes.$i.taxe_id", 'La TVA se saisit sur le compte de TVA de ce code.');
            }
        }
    }

    /**
     * Une ligne budgétaire appartient au projet de la ligne d'écriture.
     */
    private function verifierImputations(Validator $validator): void
    {
        $lignes = collect((array) $this->input('lignes', []));
        $projetsDesLignes = LigneBudgetaire::query()
            ->whereIn('id', $lignes->pluck('ligne_budgetaire_id')->filter())
            ->pluck('projet_id', 'id');

        foreach ($lignes as $i => $ligne) {
            $budget = $ligne['ligne_budgetaire_id'] ?? null;

            if ($budget && (int) $projetsDesLignes->get((int) $budget) !== (int) ($ligne['projet_id'] ?? 0)) {
                $validator->errors()->add("lignes.$i.projet_id", 'Cette ligne budgétaire n\'appartient pas au projet.');
            }
        }
    }

    /**
     * Ventilation analytique : comptes de gestion seulement, et chaque plan
     * utilisé reçoit tout le montant de la ligne.
     */
    private function verifierVentilations(Validator $validator): void
    {
        $lignes = collect((array) $this->input('lignes', []));

        if ($lignes->every(fn ($l) => empty($l['ventilations']))) {
            return;
        }

        $controle = app(ControlerVentilation::class);
        $sections = $controle->sections($this->organisation());
        $numeros = $this->organisation()->comptes()
            ->whereIn('id', $lignes->pluck('compte_id')->filter())
            ->pluck('numero', 'id');

        foreach ($lignes as $i => $ligne) {
            $resultat = $controle->handle(
                $ligne['ventilations'] ?? [],
                Montant::enCentimes($ligne['debit'] ?? null) + Montant::enCentimes($ligne['credit'] ?? null),
                (string) $numeros->get((int) ($ligne['compte_id'] ?? 0), ''),
                $sections,
            );

            if ($resultat['erreur'] !== null) {
                $validator->errors()->add("lignes.$i.ventilations", $resultat['erreur']);
            }

            $this->ventilations[$i] = $resultat['ventilations'];
        }
    }

    public function dateEcriture(): Carbon
    {
        return Carbon::createFromFormat('Y-m-d', (string) $this->input('date'))->startOfDay();
    }

    /**
     * Lignes normalisées, montants en centimes.
     *
     * @return list<array{compte_id: int, tiers_id: int|null, taxe_id: int|null, base_taxe: int|null, projet_id: int|null, ligne_budgetaire_id: int|null, libelle: string|null, debit: int, credit: int, ventilations: list<array{section_id: int, montant: int}>}>
     */
    public function lignes(): array
    {
        $lignes = array_values((array) $this->validated('lignes'));

        return array_map(fn (array $l, int $i) => [
            'compte_id' => (int) $l['compte_id'],
            'tiers_id' => isset($l['tiers_id']) && $l['tiers_id'] !== '' ? (int) $l['tiers_id'] : null,
            'taxe_id' => isset($l['taxe_id']) && $l['taxe_id'] !== '' ? (int) $l['taxe_id'] : null,
            'base_taxe' => isset($l['taxe_id']) && $l['taxe_id'] !== '' ? Montant::enCentimes($l['base_taxe'] ?? null) : null,
            'projet_id' => isset($l['projet_id']) && $l['projet_id'] !== '' ? (int) $l['projet_id'] : null,
            'ligne_budgetaire_id' => isset($l['projet_id'], $l['ligne_budgetaire_id']) && $l['projet_id'] !== '' && $l['ligne_budgetaire_id'] !== '' ? (int) $l['ligne_budgetaire_id'] : null,
            'libelle' => isset($l['libelle']) && trim((string) $l['libelle']) !== '' ? trim((string) $l['libelle']) : null,
            'debit' => Montant::enCentimes($l['debit'] ?? null),
            'credit' => Montant::enCentimes($l['credit'] ?? null),
            'ventilations' => $this->ventilations[$i] ?? [],
        ], $lignes, array_keys($lignes));
    }

    private function organisation(): Organisation
    {
        return $this->user()->currentOrganisation;
    }
}
