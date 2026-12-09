<?php

namespace App\Actions\Comptabilite;

use App\Enums\TypeCompte;
use App\Models\Compte;
use App\Models\Organisation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Crée un sous-compte sous le compte existant dont le numéro est le plus
 * long préfixe du nouveau numéro. Le compte parent devient un compte de
 * regroupement : la saisie se fait désormais sur ses sous-comptes.
 */
class CreerSousCompte
{
    public function handle(Organisation $organisation, string $numero, string $libelle): Compte
    {
        $parent = $this->parent($organisation, $numero);

        if (! $parent) {
            throw ValidationException::withMessages([
                'numero' => 'Le numéro doit commencer par un compte existant du plan (au moins 2 chiffres).',
            ]);
        }

        if ($parent->tiers()->exists()) {
            throw ValidationException::withMessages([
                'numero' => "Le compte {$parent->numero} sert de compte collectif à des tiers : il ne peut pas être subdivisé.",
            ]);
        }

        return DB::transaction(function () use ($organisation, $parent, $numero, $libelle) {
            $lettrable = $parent->lettrable;
            // Le lettrage se fait sur les comptes de détail : le parent n'est plus lettrable.
            $parent->update(['regroupement' => true, 'lettrable' => false]);

            return $organisation->comptes()->create([
                'parent_id' => $parent->id,
                'numero' => $numero,
                'libelle' => $libelle,
                'classe' => (int) $numero[0],
                'type' => TypeCompte::pourNumero($numero),
                'lettrable' => $lettrable,
                'regroupement' => false,
                'actif' => true,
                'personnalise' => true,
            ]);
        });
    }

    private function parent(Organisation $organisation, string $numero): ?Compte
    {
        $prefixes = [];
        for ($n = strlen($numero) - 1; $n >= 2; $n--) {
            $prefixes[] = substr($numero, 0, $n);
        }

        return $organisation->comptes()
            ->whereIn('numero', $prefixes)
            ->orderByRaw('length(numero) desc')
            ->first();
    }
}
