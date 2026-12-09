<?php

namespace App\Actions\Comptabilite;

use App\Enums\StatutPiece;
use App\Models\LigneEcriture;
use App\Models\Organisation;
use App\Support\Montant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Lettre des lignes validées d'un même compte (et d'un même tiers) dont
 * les débits égalent les crédits : facture et règlement, par exemple.
 */
class Lettrer
{
    /**
     * @param  list<int>  $ids
     *
     * @throws ValidationException
     */
    public function handle(Organisation $organisation, array $ids): string
    {
        return DB::transaction(function () use ($organisation, $ids) {
            /** @var Collection<int, LigneEcriture> $lignes */
            $lignes = LigneEcriture::query()
                ->with(['compte', 'ecriture:id,organisation_id,statut'])
                ->whereIn('id', $ids)
                ->lockForUpdate()
                ->get();

            $this->verifier($organisation, $lignes, count(array_unique($ids)));

            $compteId = $lignes->first()->compte_id;
            $code = $this->prochainCode($compteId);

            LigneEcriture::whereIn('id', $lignes->pluck('id'))->update([
                'lettrage' => $code,
                'lettree_le' => now(),
            ]);

            return $code;
        });
    }

    /**
     * @param  Collection<int, LigneEcriture>  $lignes
     */
    private function verifier(Organisation $organisation, Collection $lignes, int $attendu): void
    {
        $erreur = match (true) {
            $lignes->count() < 2 || $lignes->count() !== $attendu => 'Sélectionnez au moins deux lignes.',
            $lignes->contains(fn (LigneEcriture $l) => $l->ecriture->organisation_id !== $organisation->id) => 'Lignes introuvables.',
            $lignes->contains(fn (LigneEcriture $l) => $l->ecriture->statut !== StatutPiece::Validee) => 'Seules les écritures validées se lettrent.',
            $lignes->pluck('compte_id')->unique()->count() > 1 => 'Les lignes doivent porter sur le même compte.',
            ! $lignes->first()->compte->lettrable => "Le compte {$lignes->first()->compte->numero} n'est pas lettrable.",
            $lignes->pluck('tiers_id')->unique()->count() > 1 => 'Les lignes doivent concerner le même tiers.',
            $lignes->contains(fn (LigneEcriture $l) => $l->lettrage !== null) => 'Une des lignes est déjà lettrée.',
            default => null,
        };

        if ($erreur === null) {
            $solde = $lignes->sum(fn (LigneEcriture $l) => Montant::enCentimes($l->debit) - Montant::enCentimes($l->credit));

            if ($solde !== 0) {
                $ecart = number_format(abs($solde) / 100, 2, ',', ' ');
                $erreur = "Les lignes ne se soldent pas : écart de {$ecart}.";
            }
        }

        if ($erreur !== null) {
            throw ValidationException::withMessages(['lignes' => $erreur]);
        }
    }

    /**
     * Code suivant du compte : AA, AB… AZ, BA… ZZ, puis AAA.
     */
    private function prochainCode(int $compteId): string
    {
        $codes = LigneEcriture::where('compte_id', $compteId)
            ->whereNotNull('lettrage')
            ->distinct()
            ->pluck('lettrage');

        $max = $codes->map(fn (string $code) => self::versNombre($code))->max() ?? self::versNombre('AA') - 1;

        return self::versCode($max + 1);
    }

    public static function versNombre(string $code): int
    {
        // AA vaut 0 ; les codes plus longs viennent après tous les plus courts.
        $longueur = strlen($code);
        $decalage = 0;

        for ($n = 2; $n < $longueur; $n++) {
            $decalage += 26 ** $n;
        }

        $valeur = 0;

        foreach (str_split($code) as $lettre) {
            $valeur = $valeur * 26 + (ord($lettre) - 65);
        }

        return $decalage + $valeur;
    }

    public static function versCode(int $nombre): string
    {
        $longueur = 2;

        while ($nombre >= 26 ** $longueur) {
            $nombre -= 26 ** $longueur;
            $longueur++;
        }

        $code = '';

        for ($i = 0; $i < $longueur; $i++) {
            $code = chr(65 + $nombre % 26).$code;
            $nombre = intdiv($nombre, 26);
        }

        return $code;
    }
}
