<?php

namespace App\Services\Import;

use App\Enums\TypeTiers;
use App\Models\Exercice;
use App\Models\Organisation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Crée les clients, fournisseurs et autres tiers absents. Un tiers dont le
 * code existe déjà n'est pas modifié.
 */
class ImportTiers extends Importateur
{
    public function champs(): array
    {
        return [
            'code' => ['code', 'codetiers', 'numerotiers', 'ntiers', 'notiers', 'numero', 'compauxnum', 'comptetiers', 'compteauxiliaire', 'auxiliaire', 'reference', 'ref', 'codeclient', 'codefournisseur', 'ncomptetiers', 'numerocomptetiers', 'nocomptetiers'],
            'nom' => ['nom', 'raisonsociale', 'intitule', 'compauxlib', 'libelle', 'denomination', 'designation', 'nomtiers', 'nomouraisonsociale'],
            'type' => ['type', 'typetiers', 'categorie', 'nature'],
            'compte' => ['comptecollectif', 'collectif', 'compte', 'comptegeneral', 'comptenum', 'ncompte', 'numerocompte', 'compteprincipal', 'ncompteprincipal', 'ncomptegeneral', 'ncomptecollectif'],
            'nif' => ['nif', 'numeroidentificationfiscale', 'identifiantfiscal', 'numerofiscal', 'ifu', 'ninea', 'nfiscal'],
            'rccm' => ['rccm', 'registreducommerce', 'rc', 'nrccm'],
            'telephone' => ['telephone', 'tel', 'phone', 'portable', 'mobile', 'ntelephone'],
            'email' => ['email', 'mail', 'courriel', 'adresseemail', 'emailaddress'],
            'adresse' => ['adresse', 'address', 'adresse1', 'rue'],
            'ville' => ['ville', 'localite', 'city', 'commune'],
        ];
    }

    protected function requis(): array
    {
        return ['nom' => 'Nom'];
    }

    /**
     * Type de tiers écrit en clair (« Client », « Fournisseur », « F »…).
     */
    public static function type(string $valeur): ?TypeTiers
    {
        return match (Valeurs::cle($valeur)) {
            'client', 'clients', 'c', 'cli', 'adherent', 'usager' => TypeTiers::Client,
            'fournisseur', 'fournisseurs', 'f', 'frs', 'fourn' => TypeTiers::Fournisseur,
            'salarie', 'salaries', 'personnel', 'employe', 's', 'sal' => TypeTiers::Salarie,
            'autre', 'autres', 'divers', 'a' => TypeTiers::Autre,
            default => null,
        };
    }

    public static function typeDuCompte(string $numero): TypeTiers
    {
        return match (substr($numero, 0, 2)) {
            '40' => TypeTiers::Fournisseur,
            '41' => TypeTiers::Client,
            '42' => TypeTiers::Salarie,
            default => TypeTiers::Autre,
        };
    }

    protected function analyserLignes(Organisation $organisation, Tableau $tableau, ?Exercice $exercice, Analyse $analyse): void
    {
        $comptes = new ResolveurComptes($organisation);
        $existants = $organisation->tiers()->pluck('code')->flip();
        $vus = [];
        $ignores = 0;

        foreach ($tableau->lignes() as $ligne => $v) {
            $nom = Valeurs::texte($v['nom'] ?? null);
            $code = Valeurs::texte($v['code'] ?? null);
            $code = $code === null ? null : strtoupper(preg_replace('/\s+/', '', $code) ?? '');

            if ($nom === null || mb_strlen($nom) > 255) {
                $analyse->erreur($ligne, 'Nom manquant ou trop long (255 caractères au plus).');

                continue;
            }

            if ($code !== null && preg_match('/^[A-Z0-9_-]{1,20}$/', $code) !== 1) {
                $analyse->erreur($ligne, "Code « {$code} » invalide : 20 lettres, chiffres, tirets ou tirets bas au plus.");

                continue;
            }

            if ($code !== null && isset($vus[$code])) {
                $analyse->erreur($ligne, "Code {$code} en double (déjà ligne {$vus[$code]}).");

                continue;
            }

            if ($code !== null) {
                $vus[$code] = $ligne;
            }

            if ($code !== null && $existants->has($code)) {
                $ignores++;
                $analyse->apercevoir(['ligne' => $ligne, 'code' => $code, 'nom' => $nom, 'type' => '', 'compte' => '', 'action' => 'Déjà présent']);

                continue;
            }

            $type = null;
            if (Valeurs::texte($v['type'] ?? null) !== null) {
                $type = self::type($v['type']);

                if ($type === null) {
                    $analyse->erreur($ligne, "Type « {$v['type']} » inconnu : Client, Fournisseur, Salarié ou Autre.");

                    continue;
                }
            }

            $compte = null;
            $numero = Valeurs::texte($v['compte'] ?? null);

            if ($numero !== null) {
                $trouve = Valeurs::numeroCompte($numero) ? $comptes->trouver((string) Valeurs::numeroCompte($numero)) : null;

                // « 401 » ou « 401000 » (regroupement) : on prend le collectif par défaut qui en dépend.
                if ($trouve !== null && ! ResolveurComptes::imputable($trouve)) {
                    $defaut = $this->collectif($comptes, $type ?? self::typeDuCompte($trouve['numero']));
                    $trouve = $defaut !== null && str_starts_with($defaut['numero'], $trouve['numero']) ? $defaut : $trouve;
                }

                if ($trouve === null || ! ResolveurComptes::imputable($trouve) || $trouve['classe'] !== 4) {
                    $analyse->erreur($ligne, "Compte collectif {$numero} : choisissez un compte de tiers (classe 4) ouvert à la saisie.");

                    continue;
                }

                $compte = $trouve;
                $type ??= self::typeDuCompte($compte['numero']);
            }

            $type ??= TypeTiers::Client;
            $compte ??= $this->collectif($comptes, $type);

            if ($compte === null) {
                $analyse->erreur($ligne, "Aucun compte collectif {$type->compteCollectif()} dans le plan : indiquez le compte du tiers.");

                continue;
            }

            $email = Valeurs::texte($v['email'] ?? null);
            if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $analyse->avertissement($ligne, "Adresse e-mail « {$email} » invalide : elle ne sera pas reprise.");
                $email = null;
            }

            $donnees = [
                'code' => $code,
                'nom' => $nom,
                'type' => $type->value,
                'compte_id' => $compte['id'],
                'nif' => Valeurs::texte($v['nif'] ?? null),
                'rccm' => Valeurs::texte($v['rccm'] ?? null),
                'telephone' => Valeurs::texte($v['telephone'] ?? null),
                'email' => $email,
                'adresse' => Valeurs::texte($v['adresse'] ?? null),
                'ville' => Valeurs::texte($v['ville'] ?? null),
            ];

            foreach (['nif' => 50, 'rccm' => 50, 'telephone' => 30, 'adresse' => 255, 'ville' => 100] as $champ => $max) {
                if ($donnees[$champ] !== null && mb_strlen($donnees[$champ]) > $max) {
                    $analyse->avertissement($ligne, ucfirst($champ)." tronqué à {$max} caractères.");
                    $donnees[$champ] = mb_substr($donnees[$champ], 0, $max);
                }
            }

            $analyse->operations[] = $donnees;
            $analyse->apercevoir([
                'ligne' => $ligne,
                'code' => $code ?? '(automatique)',
                'nom' => $nom,
                'type' => $type->label(),
                'compte' => $compte['numero'],
                'action' => 'Créé',
            ]);
        }

        $analyse->colonnesApercu = [
            ['cle' => 'code', 'libelle' => 'Code'],
            ['cle' => 'nom', 'libelle' => 'Nom'],
            ['cle' => 'type', 'libelle' => 'Type'],
            ['cle' => 'compte', 'libelle' => 'Compte'],
            ['cle' => 'action', 'libelle' => 'Action'],
        ];
        $analyse->resume = [
            'Tiers à créer' => self::nombre(count($analyse->operations)),
            'Déjà présents (ignorés)' => self::nombre($ignores),
        ];
    }

    /**
     * Compte collectif par défaut du type, ou à défaut son compte parent
     * imputable (en SYCEBNL, 411 « Adhérents » n'a pas de sous-compte 4111).
     *
     * @return array{id: int, numero: string, libelle: string, classe: int, regroupement: bool, actif: bool}|null
     */
    private function collectif(ResolveurComptes $comptes, TypeTiers $type): ?array
    {
        for ($numero = $type->compteCollectif(); strlen($numero) >= 2; $numero = substr($numero, 0, -1)) {
            $compte = $comptes->existe($numero) ? $comptes->trouver($numero) : null;

            if (ResolveurComptes::imputable($compte)) {
                return $compte;
            }
        }

        return null;
    }

    public function importer(Organisation $organisation, User $auteur, Analyse $analyse, ?Exercice $exercice): array
    {
        DB::transaction(function () use ($organisation, $analyse) {
            $compteurs = [];

            foreach ($analyse->operations as $donnees) {
                $type = TypeTiers::from($donnees['type']);
                $donnees['code'] ??= $this->prochainCode($organisation, $type, $compteurs);
                $organisation->tiers()->create([...$donnees, 'actif' => true]);
            }
        });

        return ['message' => count($analyse->operations).' tiers créé(s).', 'url' => route('tiers.index')];
    }

    /**
     * Code suivant pour le type : CLI0001, CLI0002…
     *
     * @param  array<string, int>  $compteurs
     */
    private function prochainCode(Organisation $organisation, TypeTiers $type, array &$compteurs): string
    {
        $prefixe = $type->prefixe();

        do {
            $compteurs[$prefixe] ??= $organisation->tiers()
                ->where('code', 'like', $prefixe.'%')
                ->pluck('code')
                ->map(fn (string $code) => (int) preg_replace('/\D/', '', substr($code, strlen($prefixe))))
                ->max() ?? 0;
            $code = $prefixe.str_pad((string) ++$compteurs[$prefixe], 4, '0', STR_PAD_LEFT);
        } while ($organisation->tiers()->where('code', $code)->exists());

        return $code;
    }
}
