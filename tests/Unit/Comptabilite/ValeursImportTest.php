<?php

namespace Tests\Unit\Comptabilite;

use App\Services\Import\LecteurTableur;
use App\Services\Import\Tableau;
use App\Services\Import\Valeurs;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ValeursImportTest extends TestCase
{
    /**
     * @return array<string, array{string, int|null}>
     */
    public static function montants(): array
    {
        return [
            'vide' => ['', 0],
            'entier' => ['1500000', 150_000_000],
            'espaces' => ['1 500 000', 150_000_000],
            'insécable' => ["1\u{202F}500\u{00A0}000", 150_000_000],
            'virgule décimale' => ['1500,5', 150_050],
            'point décimal' => ['1500.50', 150_050],
            'milliers à la française' => ['1.500.000,25', 150_000_025],
            'milliers à l\'anglaise' => ['1,500,000.25', 150_000_025],
            'point de milliers seul' => ['1.500', 150_000],
            'négatif' => ['-250', -25_000],
            'parenthèses' => ['(250)', -25_000],
            'signe à droite' => ['250-', -25_000],
            'valeur brute Excel' => ['1234.5600000000001', 123_456],
            'devise' => ['15 000 FCFA', 1_500_000],
            'texte' => ['abc', null],
        ];
    }

    #[DataProvider('montants')]
    public function test_montant(string $valeur, ?int $attendu): void
    {
        $this->assertSame($attendu, Valeurs::montant($valeur));
    }

    public function test_dates(): void
    {
        $this->assertSame('2026-01-15', Valeurs::date('15/01/2026')?->toDateString());
        $this->assertSame('2026-01-15', Valeurs::date('2026-01-15')?->toDateString());
        $this->assertSame('2026-01-15', Valeurs::date('20260115')?->toDateString());
        $this->assertSame('2026-01-15', Valeurs::date('15/01/26')?->toDateString());
        $this->assertSame('2026-01-15', Valeurs::date('15.01.2026')?->toDateString());
        $this->assertSame('2026-01-15', Valeurs::date('46037')?->toDateString());
        $this->assertNull(Valeurs::date('31/02/2026'));
        $this->assertNull(Valeurs::date('demain'));
    }

    public function test_numero_de_compte(): void
    {
        $this->assertSame('401100', Valeurs::numeroCompte('401 100'));
        $this->assertSame('4011', Valeurs::numeroCompte('4011'));
        $this->assertNull(Valeurs::numeroCompte('0401'));
        $this->assertNull(Valeurs::numeroCompte('401ABC'));
    }

    public function test_csv_windows_1252_au_point_virgule(): void
    {
        $contenu = mb_convert_encoding("N° compte;Intitulé\n521101;Banque générale\n", 'Windows-1252', 'UTF-8');

        $lignes = (new LecteurTableur)->lireTexte($contenu);

        $this->assertSame([['N° compte', 'Intitulé'], ['521101', 'Banque générale']], $lignes);
    }

    public function test_fec_a_tabulations_et_association_des_colonnes(): void
    {
        $lignes = (new LecteurTableur)->lireTexte("\xEF\xBB\xBFJournalCode\tEcritureDate\tCompteNum\tDebit\tInconnue\nVE\t20260115\t41110000\t1000,00\tx\n");
        $tableau = Tableau::depuis($lignes, [
            'journal' => ['journalcode'],
            'date' => ['ecrituredate'],
            'compte' => ['comptenum'],
            'debit' => ['debit'],
        ]);

        $this->assertSame(['Inconnue'], $tableau->ignorees);
        $this->assertSame([2 => ['journal' => 'VE', 'date' => '20260115', 'compte' => '41110000', 'debit' => '1000,00']], iterator_to_array($tableau->lignes()));
    }
}
