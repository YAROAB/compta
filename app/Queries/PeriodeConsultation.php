<?php

namespace App\Queries;

use App\Models\Exercice;
use App\Models\Organisation;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Exercice et intervalle de dates consultés, communs au grand livre et à la
 * balance. Par défaut : l'exercice en cours, du premier au dernier jour.
 */
final readonly class PeriodeConsultation
{
    public function __construct(
        public Exercice $exercice,
        public CarbonImmutable $du,
        public CarbonImmutable $au,
        public bool $brouillard,
    ) {}

    public static function depuis(Request $request, Organisation $organisation): ?self
    {
        /** @var Collection<int, Exercice> $exercices */
        $exercices = $organisation->exercices()->get();

        $exercice = $exercices->firstWhere('id', (int) $request->query('exercice'))
            ?? $exercices->first(fn (Exercice $e) => today()->between($e->date_debut, $e->date_fin))
            ?? $exercices->first();

        if ($exercice === null) {
            return null;
        }

        $du = self::date($request->query('du')) ?? $exercice->date_debut->toImmutable();
        $au = self::date($request->query('au')) ?? $exercice->date_fin->toImmutable();

        // Les bornes restent dans l'exercice.
        $du = $du->max($exercice->date_debut)->min($exercice->date_fin);
        $au = $au->min($exercice->date_fin)->max($du);

        return new self($exercice, $du, $au, $request->boolean('brouillard'));
    }

    private static function date(mixed $valeur): ?CarbonImmutable
    {
        if (! is_string($valeur) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $valeur) !== 1) {
            return null;
        }

        return CarbonImmutable::createFromFormat('Y-m-d', $valeur)->startOfDay();
    }

    /**
     * @return array{exercice: int, du: string, au: string, brouillard: bool}
     */
    public function filtres(): array
    {
        return [
            'exercice' => $this->exercice->id,
            'du' => $this->du->toDateString(),
            'au' => $this->au->toDateString(),
            'brouillard' => $this->brouillard,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function query(): array
    {
        return array_filter([
            'exercice' => (string) $this->exercice->id,
            'du' => $this->du->toDateString(),
            'au' => $this->au->toDateString(),
            'brouillard' => $this->brouillard ? '1' : null,
        ]);
    }
}
