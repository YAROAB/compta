<?php

namespace App\Exports;

use App\Models\Organisation;
use Carbon\CarbonImmutable;

/**
 * État prêt à exporter : en-tête de l'organisation, titre, période et un ou
 * plusieurs tableaux. Indépendant du format (Excel ou PDF).
 */
final class Document
{
    /** @var list<Section> */
    private array $sections = [];

    public readonly CarbonImmutable $genereLe;

    public function __construct(
        public readonly Organisation $organisation,
        public readonly string $titre,
        public readonly string $sousTitre,
        public readonly string $nomFichier,
        public readonly bool $paysage = false,
    ) {
        $this->genereLe = CarbonImmutable::now();
    }

    public function ajouter(Section $section): Section
    {
        $this->sections[] = $section;

        return $section;
    }

    /**
     * @return list<Section>
     */
    public function sections(): array
    {
        return $this->sections;
    }

    public function nombreDeLignes(): int
    {
        return array_sum(array_map(fn (Section $s) => $s->nombreDeLignes(), $this->sections));
    }

    /**
     * Lignes d'identification de l'organisation, sous son nom.
     *
     * @return list<string>
     */
    public function identification(): array
    {
        $o = $this->organisation;

        return array_values(array_filter([
            implode(' · ', array_filter([$o->sigle, $o->forme_juridique])),
            implode(' · ', array_filter([$o->nif ? "NIF {$o->nif}" : null, $o->rccm ? "RCCM {$o->rccm}" : null])),
            implode(', ', array_filter([$o->adresse, $o->ville, $o->pays])),
            implode(' · ', array_filter([$o->telephone, $o->email])),
        ]));
    }

    /**
     * Décimales affichées : aucune pour le franc CFA.
     */
    public function decimales(): int
    {
        return in_array($this->organisation->devise, ['XOF', 'XAF'], true) ? 0 : 2;
    }

    /**
     * Montant en centimes, écrit à la française (espaces des milliers).
     */
    public function montant(?int $centimes): string
    {
        if ($centimes === null) {
            return '';
        }

        return number_format($centimes / 100, $this->decimales(), ',', "\u{00A0}");
    }
}
