<?php

namespace App\Exports;

use App\Enums\Referentiel;
use App\Etats\EtatsFinanciers;
use App\Etats\TableauFluxTresorerie;
use App\Models\Projet;
use App\Queries\Mouvements;
use App\Queries\PeriodeConsultation;
use App\Queries\RecettesDepenses;
use App\Queries\SuiviProjet;
use App\Support\Montant;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Construit, pour chaque état consultable, le document à exporter en Excel
 * ou en PDF. Les montants restent en centimes : le format les met en forme.
 */
class EtatsExportables
{
    public function __construct(
        private Mouvements $mouvements,
        private EtatsFinanciers $etats,
        private TableauFluxTresorerie $tft,
        private RecettesDepenses $recettesDepenses,
        private SuiviProjet $suivi,
    ) {}

    public function balance(PeriodeConsultation $periode): Document
    {
        $document = $this->document($periode, 'Balance générale', 'balance', paysage: true);
        $section = $document->ajouter(new Section('Balance', [
            Colonne::texte('Compte', 10),
            Colonne::texte('Libellé', 36),
            Colonne::montant('Ouverture débit'),
            Colonne::montant('Ouverture crédit'),
            Colonne::montant('Mouvements débit'),
            Colonne::montant('Mouvements crédit'),
            Colonne::montant('Solde débit'),
            Colonne::montant('Solde crédit'),
        ]));

        $soldes = $this->mouvements->balance($periode);
        $colonnes = fn (iterable $comptes) => [
            collect($comptes)->sum(fn ($c) => max($c['ouverture'], 0)),
            collect($comptes)->sum(fn ($c) => max(-$c['ouverture'], 0)),
            collect($comptes)->sum('debit'),
            collect($comptes)->sum('credit'),
            collect($comptes)->sum(fn ($c) => max($c['solde'], 0)),
            collect($comptes)->sum(fn ($c) => max(-$c['solde'], 0)),
        ];
        $vide = fn (array $montants) => array_map(fn (int $m) => $m ?: null, $montants);

        foreach ($soldes->groupBy('classe') as $classe => $comptes) {
            $section->intertitre("Classe {$classe}");

            foreach ($comptes as $c) {
                $section->ligne([$c['numero'], $c['libelle'], ...$vide($colonnes([$c]))]);
            }

            $section->total(["Total classe {$classe}", '', ...$colonnes($comptes)]);
        }

        $section->total(['TOTAL GÉNÉRAL', '', ...$colonnes($soldes)]);

        return $document;
    }

    public function grandLivre(PeriodeConsultation $periode, ?int $compteId): Document
    {
        $organisation = $periode->exercice->organisation;
        $seul = $compteId ? $organisation->comptes()->find($compteId) : null;
        $comptes = $seul
            ? collect([$seul])
            : $organisation->comptes()->whereIn('id', $this->mouvements->balance($periode)->pluck('compte_id'))->orderBy('numero')->get();

        $document = $this->document(
            $periode,
            $seul ? "Grand livre du compte {$seul->numero}" : 'Grand livre',
            $seul ? "grand-livre-{$seul->numero}" : 'grand-livre',
            paysage: true,
        );
        $section = $document->ajouter(new Section('Grand livre', [
            Colonne::date('Date'),
            Colonne::texte('Journal', 8),
            Colonne::texte('N° écriture', 12),
            Colonne::texte('Pièce', 12),
            Colonne::texte('Libellé', 34),
            Colonne::texte('Tiers', 10),
            Colonne::montant('Débit'),
            Colonne::montant('Crédit'),
            Colonne::montant('Solde'),
            Colonne::texte('Lettrage', 8),
        ]));

        $totalDebit = 0;
        $totalCredit = 0;

        foreach ($comptes as $compte) {
            $section->intertitre("{$compte->numero} {$compte->libelle}");
            $solde = $this->mouvements->soldeOuverture($periode, $compte->id);
            $debitCompte = 0;
            $creditCompte = 0;
            $section->ligne([$periode->du->toDateString(), '', '', '', 'Solde à nouveau', '', null, null, $solde, '']);

            foreach ($this->mouvements->lignesDuCompte($periode, $compte->id)->cursor() as $l) {
                $debit = Montant::enCentimes($l->debit);
                $credit = Montant::enCentimes($l->credit);
                $solde += $debit - $credit;
                $debitCompte += $debit;
                $creditCompte += $credit;

                $section->ligne([
                    (string) $l->date, $l->journal, $this->numero($l->journal, $l->numero),
                    $l->reference, $l->libelle_ligne ?? $l->libelle, $l->tiers,
                    $debit ?: null, $credit ?: null, $solde, $l->lettrage,
                ]);
            }

            $section->total(['', '', '', '', "Total {$compte->numero}", '', $debitCompte, $creditCompte, $solde, '']);
            $totalDebit += $debitCompte;
            $totalCredit += $creditCompte;
        }

        if (! $seul) {
            $section->total(['', '', '', '', 'TOTAL GÉNÉRAL', '', $totalDebit, $totalCredit, null, '']);
        }

        return $document;
    }

    /**
     * Journaux : écritures datées dans la période, regroupées par journal.
     */
    public function journal(PeriodeConsultation $periode, ?int $journalId): Document
    {
        $journal = $journalId ? $periode->exercice->organisation->journaux()->find($journalId) : null;
        $document = $this->document(
            $periode,
            $journal ? "Journal {$journal->code} · {$journal->libelle}" : 'Journal général',
            $journal ? "journal-{$journal->code}" : 'journal-general',
            paysage: true,
        );
        $section = $document->ajouter(new Section('Journal', [
            Colonne::date('Date'),
            Colonne::texte('N° écriture', 12),
            Colonne::texte('Pièce', 12),
            Colonne::texte('Compte', 10),
            Colonne::texte('Libellé', 40),
            Colonne::texte('Tiers', 10),
            Colonne::montant('Débit'),
            Colonne::montant('Crédit'),
        ]));

        $lignes = $this->mouvements->lignes($periode)
            ->join('comptes as c', 'c.id', '=', 'l.compte_id')
            ->leftJoin('tiers as t', 't.id', '=', 'l.tiers_id')
            ->where('e.date', '>=', $periode->du->toDateString())
            ->when($journal, fn ($q) => $q->where('j.id', $journal->id))
            ->orderBy('j.code')->orderBy('e.date')->orderBy('e.numero')->orderBy('e.id')->orderBy('l.ordre')
            ->select([
                'j.code as journal', 'j.libelle as journal_libelle', 'e.date', 'e.numero', 'e.reference', 'e.libelle',
                'l.libelle as libelle_ligne', 'l.debit', 'l.credit', 'c.numero as compte', 't.code as tiers',
            ]);

        $courant = null;
        $debitJournal = 0;
        $creditJournal = 0;
        $totalDebit = 0;
        $totalCredit = 0;
        $fermer = function () use (&$courant, &$debitJournal, &$creditJournal, $section) {
            if ($courant !== null) {
                $section->total(['', '', '', '', "Total journal {$courant}", '', $debitJournal, $creditJournal]);
            }
        };

        foreach ($lignes->cursor() as $l) {
            if ($l->journal !== $courant) {
                $fermer();
                $courant = $l->journal;
                $debitJournal = 0;
                $creditJournal = 0;
                $section->intertitre("{$l->journal} · {$l->journal_libelle}");
            }

            $debit = Montant::enCentimes($l->debit);
            $credit = Montant::enCentimes($l->credit);
            $debitJournal += $debit;
            $creditJournal += $credit;
            $totalDebit += $debit;
            $totalCredit += $credit;

            $section->ligne([
                (string) $l->date, $this->numero($l->journal, $l->numero), $l->reference, $l->compte,
                $l->libelle_ligne ?? $l->libelle, $l->tiers, $debit ?: null, $credit ?: null,
            ]);
        }

        $fermer();

        if (! $journal) {
            $section->total(['', '', '', '', 'TOTAL GÉNÉRAL', '', $totalDebit, $totalCredit]);
        }

        return $document;
    }

    public function etatsFinanciers(PeriodeConsultation $periode): Document
    {
        $organisation = $periode->exercice->organisation;
        $precedent = $organisation->exercices()
            ->whereDate('date_fin', '<', $periode->exercice->date_debut)
            ->reorder('date_fin', 'desc')
            ->first();
        $periodeN1 = $precedent ? new PeriodeConsultation(
            $precedent,
            CarbonImmutable::parse($precedent->date_debut),
            CarbonImmutable::parse($precedent->date_fin),
            false,
        ) : null;

        $n = $this->etats->handle($periode);
        $n1 = $periodeN1 ? $this->etats->handle($periodeN1) : null;
        $tft = $this->tft->handle($periode);
        $tftN1 = $periodeN1 ? $this->tft->handle($periodeN1) : null;
        $norme = $organisation->referentiel === Referentiel::Sycebnl ? 'SYCEBNL' : 'SYSCOHADA révisé';

        $document = new Document(
            $organisation,
            "États financiers · {$norme}",
            "Exercice {$periode->exercice->libelle}, arrêté au {$periode->au->format('d/m/Y')}"
                .($precedent ? " · comparatif {$precedent->libelle}" : '')
                .($periode->brouillard ? ' · brouillard inclus' : ''),
            "etats-financiers-{$periode->au->toDateString()}",
        );
        $libelleN1 = $precedent ? "Net {$precedent->libelle}" : 'Net N-1';

        $actif = $document->ajouter(new Section('Bilan actif', [
            Colonne::texte('Réf.', 6), Colonne::texte('Actif', 46),
            Colonne::montant('Brut'), Colonne::montant('Amort./Dépréc.'), Colonne::montant('Net'), Colonne::montant($libelleN1),
        ]));
        $n1Actif = collect($n1['actif'] ?? [])->keyBy('ref');

        foreach ($n['actif'] as $l) {
            $actif->ligne(
                [$l['ref'], $l['libelle'], $l['brut'], $l['amort'], $l['net'], $n1 ? ($n1Actif->get($l['ref'])['net'] ?? 0) : null],
                $l['total'] ? Section::TOTAL : Section::NORMAL,
            );
        }

        $this->sectionSimple($document, 'Bilan passif', 'Passif', $n['passif'], $n1['passif'] ?? null, 'net', $libelleN1);
        $this->sectionSimple($document, 'Compte de résultat', 'Libellé', $n['resultat'], $n1['resultat'] ?? null, 'net', $libelleN1);
        $this->sectionSimple($document, 'Flux de trésorerie', 'Libellé', $tft, $tftN1, 'valeur', $libelleN1);

        return $document;
    }

    public function recettesDepenses(PeriodeConsultation $periode): Document
    {
        $r = $this->recettesDepenses->handle($periode);
        $document = $this->document($periode, 'Recettes et dépenses', 'recettes-depenses');
        $section = $document->ajouter(new Section('Recettes et dépenses', [
            Colonne::texte('Rubrique', 10), Colonne::texte('Libellé', 44), Colonne::montant('Recettes'), Colonne::montant('Dépenses'),
        ]));

        $section->ligne(['', 'Trésorerie au début de la période', $r['ouverture'], null]);
        $section->intertitre('Recettes');

        foreach ($r['recettes'] as $l) {
            $section->ligne([$l['rubrique'], $l['libelle'], $l['montant'], null]);
        }

        $section->intertitre('Dépenses');

        foreach ($r['depenses'] as $l) {
            $section->ligne([$l['rubrique'], $l['libelle'], null, $l['montant']]);
        }

        $section->total(['TOTAL', '', $r['total_recettes'], $r['total_depenses']]);
        $section->total(['', 'Trésorerie à la fin de la période', $r['cloture'], null]);

        return $document;
    }

    public function projet(Projet $projet, CarbonInterface $du, CarbonInterface $au, bool $brouillard, ?int $releve): Document
    {
        $execution = $this->suivi->execution($projet, $du, $au, $brouillard);
        $re = $this->suivi->ressourcesEmplois($projet, $du, $au, $brouillard);
        $rt = $this->suivi->reconciliation($projet, $du, $au, $brouillard, $releve);

        $document = new Document(
            $projet->organisation,
            "Rapport financier du projet {$projet->code}",
            $projet->intitule.($projet->bailleur ? " · bailleur {$projet->bailleur}" : '')
                .' · du '.$du->format('d/m/Y').' au '.$au->format('d/m/Y').($brouillard ? ' · brouillard inclus' : ''),
            "projet-{$projet->code}-{$au->toDateString()}",
            paysage: true,
        );

        $budget = $document->ajouter(new Section('Exécution budgétaire', [
            Colonne::texte('Code', 8), Colonne::texte('Ligne budgétaire', 36), Colonne::montant('Prévu'),
            Colonne::montant('Réalisé période'), Colonne::montant('Réalisé cumulé'), Colonne::montant('Écart'), Colonne::texte('Taux', 8),
        ]));

        foreach ([...$execution['lignes'], $execution['total']] as $i => $l) {
            $budget->ligne(
                [$l['code'], $l['libelle'], $l['prevu'], $l['periode'], $l['cumul'], $l['ecart'], $l['taux'] === null ? '' : str_replace('.', ',', (string) $l['taux']).' %'],
                $i === count($execution['lignes']) ? Section::TOTAL : Section::NORMAL,
            );
        }

        $emplois = $document->ajouter(new Section('Ressources et emplois', [
            Colonne::texte('N°', 8), Colonne::texte('Libellé', 44), Colonne::montant('Période'), Colonne::montant('Cumul'),
        ]));
        $emplois->intertitre('Ressources');

        foreach ($re['ressources'] as $l) {
            $emplois->ligne([$l['numero'], $l['libelle'], $l['periode'], $l['cumul']]);
        }

        $emplois->total(['', 'Total ressources', $re['total_ressources']['periode'], $re['total_ressources']['cumul']]);
        $emplois->intertitre('Emplois');

        foreach ($re['emplois'] as $l) {
            $emplois->ligne([$l['numero'], $l['libelle'], $l['periode'], $l['cumul']]);
        }

        $emplois->total(['', 'Total emplois', $re['total_emplois']['periode'], $re['total_emplois']['cumul']]);
        $emplois->total(['', 'Solde (fonds disponibles)', $re['solde']['periode'], $re['solde']['cumul']]);

        if ($rt !== null) {
            $tresorerie = $document->ajouter(new Section('Réconciliation de trésorerie', [
                Colonne::texte($rt['compte'], 50), Colonne::montant('Montant'),
            ]));
            $tresorerie->ligne(['Solde au '.$du->format('d/m/Y'), $rt['ouverture']]);
            $tresorerie->ligne(['Encaissements', $rt['encaissements']]);
            $tresorerie->ligne(['Décaissements', $rt['decaissements']]);
            $tresorerie->total(['Solde comptable au '.$au->format('d/m/Y'), $rt['cloture']]);

            if ($rt['releve'] !== null) {
                $tresorerie->ligne(['Solde selon le relevé', $rt['releve']]);
                $tresorerie->ligne(['Écart à justifier', $rt['ecart_releve']]);
            }

            $tresorerie->ligne(['Fonds disponibles (ressources - emplois)', $rt['disponible']]);
            $tresorerie->total(['Différence avec la trésorerie', $rt['ecart_disponible']]);
        }

        return $document;
    }

    /**
     * Section à deux montants : exercice et exercice précédent.
     *
     * @param  list<array<string, mixed>>  $lignes
     * @param  list<array<string, mixed>>|null  $lignesN1
     */
    private function sectionSimple(Document $document, string $titre, string $libelle, array $lignes, ?array $lignesN1, string $cle, string $libelleN1): void
    {
        $section = $document->ajouter(new Section($titre, [
            Colonne::texte('Réf.', 6), Colonne::texte($libelle, 56), Colonne::montant('Exercice'), Colonne::montant($libelleN1),
        ]));
        $precedent = collect($lignesN1 ?? [])->keyBy('ref');

        foreach ($lignes as $l) {
            $section->ligne(
                [$l['ref'], $l['libelle'], $l[$cle], $lignesN1 === null ? null : ($precedent->get($l['ref'])[$cle] ?? 0)],
                $l['total'] ? Section::TOTAL : Section::NORMAL,
            );
        }
    }

    private function document(PeriodeConsultation $periode, string $titre, string $fichier, bool $paysage = false): Document
    {
        return new Document(
            $periode->exercice->organisation,
            $titre,
            'Exercice '.$periode->exercice->libelle.' · du '.$periode->du->format('d/m/Y').' au '.$periode->au->format('d/m/Y')
                .($periode->brouillard ? ' · brouillard inclus' : ''),
            "{$fichier}-{$periode->du->toDateString()}-{$periode->au->toDateString()}",
            $paysage,
        );
    }

    private function numero(string $journal, ?int $numero): string
    {
        return $numero ? $journal.'-'.str_pad((string) $numero, 5, '0', STR_PAD_LEFT) : 'Brouillard';
    }
}
