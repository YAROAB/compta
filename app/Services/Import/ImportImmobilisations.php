<?php

namespace App\Services\Import;

use App\Enums\ModeAmortissement;
use App\Models\Exercice;
use App\Models\Organisation;
use App\Models\User;
use App\Queries\ComptesImmobilisation;
use Illuminate\Support\Facades\DB;

/**
 * Reprend le registre des immobilisations tenu ailleurs. Une fiche dont le
 * code existe déjà n'est pas modifiée. Aucune écriture n'est passée : les
 * valeurs d'origine et les amortissements antérieurs viennent de la balance,
 * le plan d'amortissement est recalculé depuis la mise en service.
 */
class ImportImmobilisations extends Importateur
{
    public function __construct(private ComptesImmobilisation $comptesProposes) {}

    public function champs(): array
    {
        return [
            'code' => ['code', 'codeimmobilisation', 'codeimmo', 'numero', 'numeroimmobilisation', 'nimmobilisation', 'reference', 'ref', 'codebien', 'nfiche'],
            'libelle' => ['libelle', 'designation', 'intitule', 'nom', 'description', 'libelleimmobilisation', 'nature'],
            'compte' => [...self::ALIAS_COMPTE, 'compteimmobilisation', 'comptedimmobilisation', 'compteactif', 'comptedactif', 'ncompteimmobilisation'],
            'acquisition' => ['dateacquisition', 'datedacquisition', 'dateachat', 'datedachat', 'acquisition', 'date'],
            'service' => ['datemiseenservice', 'datedemiseenservice', 'miseenservice', 'datedebutamortissement', 'debutamortissement', 'dateservice'],
            'valeur' => ['valeurorigine', 'valeurdorigine', 'valeuracquisition', 'valeurdacquisition', 'valeurbrute', 'valeurdachat', 'prixacquisition', 'prixdacquisition', 'coutdacquisition', 'montant', 'valeur', 'base', 'baseamortissable'],
            'residuelle' => ['valeurresiduelle', 'residuelle', 'valeurderebut'],
            'mode' => ['mode', 'modeamortissement', 'modedamortissement', 'typeamortissement', 'typedamortissement', 'methode'],
            'duree' => ['duree', 'dureeamortissement', 'dureedamortissement', 'dureeans', 'dureeenannees', 'dureedevie', 'dureedutilisation', 'nombredannees'],
            'taux' => ['taux', 'tauxamortissement', 'tauxdamortissement', 'tauxlineaire'],
            'amortissement' => ['compteamortissement', 'comptedamortissement', 'compteamortissements', 'ncompteamortissement'],
            'dotation' => ['comptedotation', 'comptededotation', 'comptedotations', 'ncomptedotation'],
            'localisation' => ['localisation', 'lieu', 'emplacement', 'site', 'affectation', 'service'],
        ];
    }

    protected function requis(): array
    {
        return [
            'libelle' => 'Libellé',
            'compte' => 'Compte d\'immobilisation',
            'acquisition' => 'Date d\'acquisition',
            'valeur' => 'Valeur d\'origine',
        ];
    }

    /**
     * Mode écrit en clair (« Linéaire », « L », « Dégressif »…).
     */
    public static function mode(string $valeur): ?ModeAmortissement
    {
        return match (Valeurs::cle($valeur)) {
            'lineaire', 'l', 'lin', 'constant' => ModeAmortissement::Lineaire,
            'degressif', 'd', 'deg' => ModeAmortissement::Degressif,
            'nonamortissable', 'non', 'aucun', 'n', 'na', 'sans' => ModeAmortissement::NonAmortissable,
            default => null,
        };
    }

    protected function analyserLignes(Organisation $organisation, Tableau $tableau, ?Exercice $exercice, Analyse $analyse): void
    {
        $comptes = new ResolveurComptes($organisation);
        $proposes = collect($this->comptesProposes->actifs($organisation))->keyBy('value');
        $existants = $organisation->immobilisations()->pluck('code')->map(fn ($c) => strtoupper($c))->flip();
        $vus = [];
        $ignores = 0;
        $total = 0;
        $suivant = 1;

        // Compte fourni dans le fichier : imputable et de la bonne famille.
        $compteFourni = function (int $ligne, string $brut, string $prefixe, string $nom) use ($comptes, $analyse): int|false {
            $numero = Valeurs::numeroCompte($brut);
            $compte = $numero === null ? null : $comptes->trouver($numero);

            if (! ResolveurComptes::imputable($compte) || ! str_starts_with($compte['numero'], $prefixe)) {
                $analyse->erreur($ligne, "Compte {$nom} « {$brut} » : il faut un compte {$prefixe} du plan, ouvert à la saisie.");

                return false;
            }

            return $compte['id'];
        };

        foreach ($tableau->lignes() as $ligne => $v) {
            $libelle = Valeurs::texte($v['libelle']);

            if ($libelle === null || preg_match('/^(total|sous-?total)/i', $libelle) === 1) {
                continue;
            }

            $code = strtoupper(preg_replace('/\s+/', '', (string) Valeurs::texte($v['code'] ?? null)) ?? '');

            if ($code === '') {
                do {
                    $code = sprintf('IMM%04d', $suivant++);
                } while (isset($existants[$code]) || isset($vus[$code]));
            } elseif (preg_match('/^[A-Z0-9_.\/-]{1,30}$/', $code) !== 1) {
                $analyse->erreur($ligne, "Code « {$code} » invalide : 30 caractères au plus, lettres, chiffres, tirets, points et barres obliques.");

                continue;
            }

            if (isset($vus[$code])) {
                $analyse->erreur($ligne, "Code {$code} en double (déjà ligne {$vus[$code]}).");

                continue;
            }

            $vus[$code] = $ligne;

            if (isset($existants[$code])) {
                $ignores++;
                $analyse->apercevoir(['ligne' => $ligne, 'code' => $code, 'libelle' => $libelle, 'action' => 'Déjà présent']);

                continue;
            }

            if (mb_strlen($libelle) > 255) {
                $analyse->erreur($ligne, "{$code} : libellé trop long (255 caractères au plus).");

                continue;
            }

            $numero = Valeurs::numeroCompte($v['compte']);
            $compte = $numero === null ? null : $comptes->trouver($numero);

            if ($compte === null) {
                $analyse->erreur($ligne, "{$code} : compte « {$v['compte']} » absent du plan. Importez d'abord le plan de comptes.");

                continue;
            }

            if (! ResolveurComptes::imputable($compte) || ! in_array(substr($compte['numero'], 0, 2), ComptesImmobilisation::PREFIXES_ACTIF, true)) {
                $analyse->erreur($ligne, "{$code} : le compte {$compte['numero']} n'est pas un compte d'immobilisation (21 à 24) ouvert à la saisie.");

                continue;
            }

            $acquisition = Valeurs::date($v['acquisition']);
            $serviceBrut = Valeurs::texte($v['service'] ?? null);
            $service = $serviceBrut === null ? $acquisition : Valeurs::date($serviceBrut);

            if ($acquisition === null || $service === null) {
                $analyse->erreur($ligne, "{$code} : date illisible (JJ/MM/AAAA ou AAAA-MM-JJ).");

                continue;
            }

            if ($service->lessThan($acquisition)) {
                $analyse->erreur($ligne, "{$code} : la mise en service ({$service->format('d/m/Y')}) précède l'acquisition ({$acquisition->format('d/m/Y')}).");

                continue;
            }

            $valeur = Valeurs::montant($v['valeur']);
            $residuelle = Valeurs::montant($v['residuelle'] ?? '');

            if ($valeur === null || $valeur <= 0 || $residuelle === null || $residuelle < 0 || $residuelle >= $valeur) {
                $analyse->erreur($ligne, "{$code} : valeur d'origine positive attendue, et valeur résiduelle inférieure à celle-ci.");

                continue;
            }

            // Durée en années, ou déduite du taux (20 % → 5 ans).
            $duree = null;
            $dureeBrute = Valeurs::texte($v['duree'] ?? null);
            $tauxBrut = Valeurs::texte($v['taux'] ?? null);

            if ($dureeBrute !== null) {
                $duree = preg_match('/^(\d{1,3})(\s*ans?)?$/i', $dureeBrute, $m) === 1 ? (int) $m[1] : -1;
            } elseif ($tauxBrut !== null) {
                $taux = (float) str_replace([',', '%', ' '], ['.', '', ''], $tauxBrut);
                // « 0,2 » comme « 20 % ».
                $taux = $taux > 0 && $taux <= 1 ? $taux * 100 : $taux;
                $duree = $taux > 0 ? (int) round(100 / $taux) : 0;
            }

            if ($duree !== null && ($duree < 0 || $duree > 100)) {
                $analyse->erreur($ligne, "{$code} : durée « {$dureeBrute} » illisible (nombre d'années, 100 au plus).");

                continue;
            }

            $modeBrut = Valeurs::texte($v['mode'] ?? null);
            $mode = $modeBrut === null
                ? ($duree ? ModeAmortissement::Lineaire : ModeAmortissement::NonAmortissable)
                : self::mode($modeBrut);

            if ($mode === null) {
                $analyse->erreur($ligne, "{$code} : mode « {$modeBrut} » inconnu (Linéaire, Dégressif ou Non amortissable).");

                continue;
            }

            $amortissable = $mode !== ModeAmortissement::NonAmortissable;

            if ($amortissable && ! $duree) {
                $analyse->erreur($ligne, "{$code} : indiquez la durée d'amortissement en années (ou le taux).");

                continue;
            }

            if ($mode === ModeAmortissement::Degressif && $duree < ModeAmortissement::DUREE_MIN_DEGRESSIF) {
                $analyse->erreur($ligne, "{$code} : le dégressif demande une durée d'au moins ".ModeAmortissement::DUREE_MIN_DEGRESSIF.' ans.');

                continue;
            }

            if ($modeBrut === null && ! $amortissable) {
                $analyse->avertissement($ligne, "{$code} : sans durée ni mode, le bien est repris comme non amortissable.");
            }

            $amortissement = null;
            $dotation = null;

            if ($amortissable) {
                $propose = $proposes->get((string) $compte['id']);
                $amortissementBrut = Valeurs::texte($v['amortissement'] ?? null);
                $dotationBrute = Valeurs::texte($v['dotation'] ?? null);

                $amortissement = $amortissementBrut !== null
                    ? $compteFourni($ligne, $amortissementBrut, '28', 'd\'amortissement')
                    : (isset($propose['amortissement']) ? (int) $propose['amortissement'] : null);
                $dotation = $dotationBrute !== null
                    ? $compteFourni($ligne, $dotationBrute, '681', 'de dotation')
                    : (isset($propose['dotation']) ? (int) $propose['dotation'] : null);

                if ($amortissement === false || $dotation === false) {
                    continue;
                }

                if ($amortissement === null || $dotation === null) {
                    $analyse->erreur($ligne, "{$code} : aucun compte d'amortissement (28) ou de dotation (681) ne correspond au compte {$compte['numero']}. Ajoutez les colonnes « Compte amortissement » et « Compte dotation ».");

                    continue;
                }
            }

            $localisation = Valeurs::texte($v['localisation'] ?? null);

            $analyse->operations[] = [
                'code' => $code,
                'libelle' => $libelle,
                'localisation' => $localisation === null ? null : mb_substr($localisation, 0, 255),
                'compte_id' => $compte['id'],
                'compte_amortissement_id' => $amortissement,
                'compte_dotation_id' => $dotation,
                'mode' => $mode->value,
                'duree' => $amortissable ? $duree : null,
                'date_acquisition' => $acquisition->toDateString(),
                'date_mise_en_service' => $service->toDateString(),
                'valeur_origine' => self::decimal($valeur),
                'valeur_residuelle' => self::decimal($residuelle),
            ];
            $total += $valeur;

            $analyse->apercevoir([
                'ligne' => $ligne,
                'code' => $code,
                'libelle' => $libelle,
                'compte' => $compte['numero'],
                'service' => $service->format('d/m/Y'),
                'valeur' => self::formater($valeur),
                'amortissement' => $amortissable ? "{$mode->label()}, {$duree} an(s)" : $mode->label(),
                'action' => 'À créer',
            ]);
        }

        $analyse->colonnesApercu = [
            ['cle' => 'code', 'libelle' => 'Code'],
            ['cle' => 'libelle', 'libelle' => 'Libellé'],
            ['cle' => 'compte', 'libelle' => 'Compte'],
            ['cle' => 'service', 'libelle' => 'Mise en service'],
            ['cle' => 'valeur', 'libelle' => 'Valeur d\'origine'],
            ['cle' => 'amortissement', 'libelle' => 'Amortissement'],
            ['cle' => 'action', 'libelle' => 'Action'],
        ];
        $analyse->resume = [
            'Fiches à créer' => self::nombre(count($analyse->operations)),
            'Déjà présentes (ignorées)' => self::nombre($ignores),
            'Valeur d\'origine totale' => self::formater($total),
        ];

        if ($analyse->operations !== []) {
            $analyse->avertissement(null, 'Aucune écriture n\'est passée : les valeurs d\'origine (comptes 2) et les amortissements antérieurs (comptes 28) se reprennent par la balance. Rapprochez ensuite le registre de ces soldes.');
        }
    }

    public function importer(Organisation $organisation, User $auteur, Analyse $analyse, ?Exercice $exercice): array
    {
        DB::transaction(function () use ($organisation, $analyse) {
            foreach ($analyse->operations as $fiche) {
                $organisation->immobilisations()->create($fiche);
            }
        });

        return [
            'message' => count($analyse->operations).' immobilisation(s) ajoutée(s) au registre.',
            'url' => route('immobilisations.index'),
        ];
    }
}
