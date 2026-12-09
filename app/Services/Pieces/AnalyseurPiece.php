<?php

namespace App\Services\Pieces;

use App\Enums\TypeTiers;
use App\Models\Organisation;
use App\Models\Tiers;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Repère dans le texte d'une pièce les éléments utiles à l'écriture : date,
 * numéro, tiers, montants hors taxe, TVA et TTC, sens (achat ou vente).
 * Règles simples et explicables : la proposition est toujours vérifiée par
 * l'utilisateur avant enregistrement.
 */
class AnalyseurPiece
{
    private const MOIS = [
        'janvier' => 1, 'fevrier' => 2, 'mars' => 3, 'avril' => 4, 'mai' => 5, 'juin' => 6,
        'juillet' => 7, 'aout' => 8, 'septembre' => 9, 'octobre' => 10, 'novembre' => 11, 'decembre' => 12,
    ];

    /** Nombre : 1 234 567 / 1.234.567 / 1 234,50 / 119000 / 119 000 FCFA. */
    private const NOMBRE = '\d{1,3}(?:[ .\x{00A0}\x{202F}]\d{3})+(?:,\d{1,2})?|\d+(?:[.,]\d{1,2})?';

    /**
     * @return array{type: ?string, date: ?string, numero: ?string, tiers_id: ?int, tiers_nom: ?string, ht: ?int, tva: ?int, ttc: ?int, taux: ?float, indices: list<string>}
     */
    public function analyser(string $texte, Organisation $organisation): array
    {
        $lignes = collect(preg_split('/\R/u', $texte) ?: [])
            ->map(fn (string $l) => trim((string) preg_replace('/[ \t\x{00A0}\x{202F}]+/u', ' ', $l)))
            ->filter()
            ->values()
            ->all();
        $indices = [];

        $tiers = $this->tiers($texte, $organisation);
        $montants = $this->montants($lignes);
        $type = match ($tiers?->type) {
            TypeTiers::Client => 'vente',
            TypeTiers::Fournisseur => 'achat',
            default => $this->sens($texte, $organisation),
        };

        if ($tiers !== null) {
            $indices[] = "Tiers reconnu : {$tiers->nom}.";
        }

        if ($montants['ttc'] === null) {
            $indices[] = 'Montant total non trouvé : saisissez les montants.';
        } elseif ($montants['ht'] !== null && $montants['tva'] !== null && $montants['ttc'] !== $montants['ht'] + $montants['tva']) {
            $indices[] = 'HT + TVA ne donne pas le TTC lu : vérifiez les montants.';
        }

        return [
            'type' => $type,
            'date' => $this->date($lignes),
            'numero' => $this->numero($lignes),
            'tiers_id' => $tiers?->id,
            'tiers_nom' => $tiers?->nom,
            ...$montants,
            'indices' => $indices,
        ];
    }

    /**
     * Montants en centimes, cohérents entre eux quand deux des trois sont lus.
     *
     * @param  list<string>  $lignes
     * @return array{ht: ?int, tva: ?int, ttc: ?int, taux: ?float}
     */
    public function montants(array $lignes): array
    {
        $ttc = $this->montantApres($lignes, '(?:net\s*[àa]\s*payer|total\s*t\.?t\.?c|montant\s*t\.?t\.?c|total\s*[àa]\s*payer|montant\s*total|total\s*g[ée]n[ée]ral)');
        $ht = $this->montantApres($lignes, '(?:total\s*h\.?t|montant\s*h\.?t|hors\s*taxes?|sous[- ]?total)');
        $tva = $this->montantApres($lignes, '(?:t\.?v\.?a)', exclure: '(?:h\.?t|t\.?t\.?c|incluse|non\s*assujetti)');
        $taux = $this->taux($lignes);

        $ttc ??= $this->montantApres($lignes, '(?:total)');

        if ($ttc === null && $ht !== null && $tva !== null) {
            $ttc = $ht + $tva;
        }

        if ($ttc !== null && $ht === null && $tva !== null && $tva < $ttc) {
            $ht = $ttc - $tva;
        }

        if ($ttc !== null && $tva === null && $ht !== null && $ht <= $ttc) {
            $tva = $ttc - $ht;
        }

        if ($ttc !== null && $ht === null && $tva === null && $taux !== null) {
            $ht = (int) round($ttc / (1 + $taux / 100));
            $tva = $ttc - $ht;
        }

        if ($taux === null && $ht && $tva) {
            $taux = round($tva * 100 / $ht, 2);
        }

        return ['ht' => $ht, 'tva' => $tva ?: null, 'ttc' => $ttc, 'taux' => $taux];
    }

    /**
     * Dernier nombre de la ligne portant le mot-clé (ou de la suivante si la
     * ligne n'en porte pas), en centimes.
     *
     * @param  list<string>  $lignes
     */
    private function montantApres(array $lignes, string $motif, ?string $exclure = null): ?int
    {
        $trouve = null;

        foreach ($lignes as $i => $ligne) {
            $minuscule = Str::lower(Str::ascii($ligne));

            if (! preg_match('/\b'.$motif.'\b/u', $minuscule) || ($exclure && preg_match('/'.$exclure.'/u', $minuscule))) {
                continue;
            }

            $apres = (string) preg_replace('/^.*?\b'.$motif.'\b/u', '', $minuscule);
            // Retire un taux (« TVA 19 % ») pour ne pas le prendre pour un montant.
            $apres = (string) preg_replace('/\d+(?:[.,]\d+)?\s*%/u', '', $apres);
            $montant = $this->dernierNombre($apres) ?? $this->dernierNombre($lignes[$i + 1] ?? '');

            if ($montant !== null && $montant > 0) {
                $trouve = $montant;
            }
        }

        return $trouve;
    }

    private function dernierNombre(string $texte): ?int
    {
        $texte = (string) preg_replace('/\b\d{1,2}[\/.-]\d{1,2}[\/.-]\d{2,4}\b/u', '', $texte);

        if (! preg_match_all('/(?<![\d,])('.self::NOMBRE.')(?![\d])/u', $texte, $m)) {
            return null;
        }

        return self::enCentimes(end($m[1]));
    }

    /**
     * « 1 234 567 », « 1.234.567 », « 1 234,50 », « 119000.00 » → centimes.
     */
    public static function enCentimes(string $nombre): ?int
    {
        $nombre = (string) preg_replace('/[\s\x{00A0}\x{202F}]/u', '', $nombre);

        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/', $nombre)) {
            $nombre = str_replace('.', '', $nombre);
        }

        $nombre = str_replace(',', '.', $nombre);

        if (! is_numeric($nombre)) {
            return null;
        }

        return (int) round(((float) $nombre) * 100);
    }

    /**
     * @param  list<string>  $lignes
     */
    private function taux(array $lignes): ?float
    {
        foreach ($lignes as $ligne) {
            if (preg_match('/t\.?v\.?a[^%\d]{0,15}(\d{1,2}(?:[.,]\d{1,2})?)\s*%/iu', $ligne, $m)
                || preg_match('/(\d{1,2}(?:[.,]\d{1,2})?)\s*%[^\d]{0,10}t\.?v\.?a/iu', $ligne, $m)) {
                return (float) str_replace(',', '.', $m[1]);
            }
        }

        return null;
    }

    /**
     * Date de la pièce : de préférence sur une ligne « date » ou « du ».
     *
     * @param  list<string>  $lignes
     */
    public function date(array $lignes): ?string
    {
        $candidates = [];

        foreach ($lignes as $ligne) {
            $minuscule = Str::lower(Str::ascii($ligne));
            $prioritaire = (bool) preg_match('/\b(date|du|le|emise?|facture)\b/u', $minuscule);

            foreach ($this->datesDe($minuscule) as $date) {
                $candidates[] = [$prioritaire ? 0 : 1, $date];
            }
        }

        usort($candidates, fn ($a, $b) => $a[0] <=> $b[0]);

        return $candidates[0][1] ?? null;
    }

    /**
     * @return list<string>
     */
    private function datesDe(string $ligne): array
    {
        $dates = [];

        preg_match_all('/\b(\d{1,2})[\/.-](\d{1,2})[\/.-](\d{4}|\d{2})\b/', $ligne, $m, PREG_SET_ORDER);
        foreach ($m as [, $j, $mo, $a]) {
            $dates[] = $this->valide((int) $j, (int) $mo, strlen($a) === 2 ? 2000 + (int) $a : (int) $a);
        }

        preg_match_all('/\b(\d{4})-(\d{2})-(\d{2})\b/', $ligne, $m, PREG_SET_ORDER);
        foreach ($m as [, $a, $mo, $j]) {
            $dates[] = $this->valide((int) $j, (int) $mo, (int) $a);
        }

        preg_match_all('/\b(\d{1,2})(?:er)?\s+('.implode('|', array_keys(self::MOIS)).')\s+(\d{4})\b/', $ligne, $m, PREG_SET_ORDER);
        foreach ($m as [, $j, $mois, $a]) {
            $dates[] = $this->valide((int) $j, self::MOIS[$mois], (int) $a);
        }

        return array_values(array_filter($dates));
    }

    private function valide(int $jour, int $mois, int $annee): ?string
    {
        return checkdate($mois, $jour, $annee) && $annee >= 2000 && $annee <= 2100
            ? CarbonImmutable::create($annee, $mois, $jour)->toDateString()
            : null;
    }

    /**
     * @param  list<string>  $lignes
     */
    public function numero(array $lignes): ?string
    {
        foreach ($lignes as $ligne) {
            if (preg_match('/\b(?:facture|re[çc]u|bon|ticket|n[°ºo]|num[ée]ro|r[ée]f(?:[ée]rence)?)\s*(?:n[°ºo]\.?\s*)?[:#]?\s*([A-Z0-9][A-Z0-9\/_-]{2,24})\b/iu', $ligne, $m)
                && preg_match('/\d/', $m[1])) {
                return Str::upper($m[1]);
            }
        }

        return null;
    }

    /**
     * Tiers de l'organisation dont le NIF ou le nom figure dans le texte.
     */
    private function tiers(string $texte, Organisation $organisation): ?Tiers
    {
        $normalise = Str::lower(Str::ascii($texte));
        $compact = (string) preg_replace('/[^a-z0-9]/', '', $normalise);
        $candidats = $organisation->tiers()->where('actif', true)->get();

        return $candidats->first(fn (Tiers $t) => $t->nif && str_contains($compact, (string) preg_replace('/[^a-z0-9]/', '', Str::lower($t->nif))))
            ?? $candidats
                ->filter(fn (Tiers $t) => mb_strlen($t->nom) >= 3 && str_contains($normalise, Str::lower(Str::ascii($t->nom))))
                ->sortByDesc(fn (Tiers $t) => mb_strlen($t->nom))
                ->first();
    }

    /**
     * Sans tiers connu : une facture émise par l'organisation elle-même est
     * une vente ; sinon c'est un achat.
     */
    private function sens(string $texte, Organisation $organisation): string
    {
        $nom = Str::lower(Str::ascii($organisation->nom));
        $lignes = array_values(array_filter(array_map(
            fn (string $l) => Str::lower(Str::ascii(trim($l))),
            preg_split('/\R/u', $texte) ?: [],
        )));

        if (mb_strlen($nom) < 3) {
            return 'achat';
        }

        foreach ($lignes as $i => $ligne) {
            if (! str_contains($ligne, $nom)) {
                continue;
            }

            // L'organisation désignée comme client ou destinataire : achat.
            $contexte = $ligne.' '.($lignes[$i - 1] ?? '');
            if (preg_match('/\b(client|doit|destinataire|facture a|adresse a|livre a)\b/u', $contexte)) {
                return 'achat';
            }

            // En-tête de la pièce : l'organisation en est l'émettrice.
            return $i < 3 ? 'vente' : 'achat';
        }

        return 'achat';
    }
}
