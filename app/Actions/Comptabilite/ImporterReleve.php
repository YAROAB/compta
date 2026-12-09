<?php

namespace App\Actions\Comptabilite;

use App\Models\Compte;
use App\Models\LigneReleve;
use App\Models\Organisation;
use App\Models\Releve;
use App\Models\User;
use App\Services\Releves\LigneLue;
use App\Support\Montant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Enregistre les opérations lues dans un relevé, pour un compte de
 * trésorerie (classe 5). Une opération déjà importée (même empreinte) est
 * ignorée : on peut réimporter un relevé ou des relevés qui se chevauchent.
 */
class ImporterReleve
{
    /**
     * @param  list<LigneLue>  $lignes
     * @param  int|null  $soldeFinal  centimes signés (+ = disponible)
     *
     * @throws ValidationException
     */
    public function handle(Organisation $organisation, Compte $compte, array $lignes, string $source, ?string $fichier = null, ?int $soldeFinal = null, ?User $auteur = null): Releve
    {
        if ($compte->organisation_id !== $organisation->id || $compte->classe !== 5 || $compte->regroupement) {
            throw ValidationException::withMessages(['compte_id' => 'Choisissez un compte de trésorerie (classe 5) de l\'organisation.']);
        }

        if ($lignes === []) {
            throw ValidationException::withMessages(['fichier' => 'Le relevé ne contient aucune opération.']);
        }

        $empreintes = $this->empreintes($lignes, $source);

        return DB::transaction(function () use ($organisation, $compte, $lignes, $source, $fichier, $soldeFinal, $auteur, $empreintes) {
            $existantes = LigneReleve::where('compte_id', $compte->id)
                ->whereIn('empreinte', $empreintes)
                ->pluck('empreinte')
                ->flip();

            $dates = array_map(fn (LigneLue $l) => $l->date, $lignes);

            $releve = Releve::create([
                'organisation_id' => $organisation->id,
                'compte_id' => $compte->id,
                'user_id' => $auteur?->id,
                'source' => $source,
                'fichier' => $fichier !== null ? mb_substr($fichier, 0, 255) : null,
                'date_debut' => min($dates)->toDateString(),
                'date_fin' => max($dates)->toDateString(),
                'solde_final' => $soldeFinal === null ? null : $this->decimal($soldeFinal),
                'nombre_lignes' => 0,
                'nombre_doublons' => 0,
            ]);

            $nouvelles = [];

            foreach ($lignes as $i => $ligne) {
                if (isset($existantes[$empreintes[$i]])) {
                    continue;
                }

                $nouvelles[] = [
                    'organisation_id' => $organisation->id,
                    'compte_id' => $compte->id,
                    'releve_id' => $releve->id,
                    'date' => $ligne->date->toDateString(),
                    'libelle' => $ligne->libelle,
                    'reference' => $ligne->reference,
                    'montant' => $this->decimal($ligne->montant),
                    'frais' => $ligne->frais,
                    'empreinte' => $empreintes[$i],
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            foreach (array_chunk($nouvelles, 500) as $paquet) {
                LigneReleve::insert($paquet);
            }

            $releve->update([
                'nombre_lignes' => count($nouvelles),
                'nombre_doublons' => count($lignes) - count($nouvelles),
            ]);

            return $releve;
        });
    }

    /**
     * Empreinte de chaque opération : source et référence si le relevé en
     * donne une, sinon date, libellé, montant et rang parmi les opérations
     * identiques du fichier (deux frais de 500 le même jour restent deux).
     *
     * @param  list<LigneLue>  $lignes
     * @return list<string>
     */
    private function empreintes(array $lignes, string $source): array
    {
        $occurrences = [];
        $empreintes = [];

        foreach ($lignes as $ligne) {
            $cle = $ligne->reference !== null
                ? "{$source}|ref|{$ligne->reference}|{$ligne->montant}"
                : "{$source}|{$ligne->date->toDateString()}|".mb_strtolower($ligne->libelle)."|{$ligne->montant}";
            $occurrences[$cle] = ($occurrences[$cle] ?? 0) + 1;
            $empreintes[] = hash('sha256', $cle.'|'.$occurrences[$cle]);
        }

        return $empreintes;
    }

    private function decimal(int $centimes): string
    {
        return ($centimes < 0 ? '-' : '').Montant::versDecimal(abs($centimes));
    }
}
