/**
 * Assistance à la saisie : ce qu'on attend d'une écriture selon le type de
 * son journal, et les anomalies probables avec leur correction.
 *
 * Ce sont des avertissements, jamais des blocages : un avoir, une
 * régularisation ou une opération particulière peuvent légitimement s'écarter
 * du schéma habituel. Seul l'équilibre débit = crédit est imposé.
 *
 * À confirmer par l'expert-comptable : les préfixes de comptes attendus par
 * journal (identiques ici pour le SYSCOHADA révisé et le SYCEBNL).
 */
import { formatMontant } from '@/lib/format';
import { enCentimes, versSaisie } from '@/lib/montant';
import type { LigneSaisie, TaxeSaisie, TiersSaisie } from '@/types';

export type Sens = 'debit' | 'credit';

export type RegleJournal = {
    /** Rappel affiché sous le choix du journal. */
    conseil: string;
    /** Préfixes de comptes attendus de chaque côté, les plus courants d'abord. */
    debit: string[];
    credit: string[];
    /** Explication quand un compte d'une autre famille est utilisé. */
    ailleurs: { prefixe: string; message: string }[];
    /** Nom du journal dans les messages : « un journal d'achats ». */
    nom: string;
};

const REGLEMENT =
    'Un règlement (classe 5) se saisit dans un journal de trésorerie ; ici on constate seulement la facture.';

export const regles: Record<string, RegleJournal> = {
    achats: {
        nom: "un journal d'achats",
        conseil:
            "Facture d'achat : débitez ce que vous achetez (charge de classe 6 ou immobilisation de classe 2) et la TVA récupérable (445), créditez le fournisseur (401) du montant TTC.",
        debit: ['60', '61', '62', '63', '65', '21', '22', '23', '24', '445'],
        credit: ['40', '481'],
        ailleurs: [
            {
                prefixe: '7',
                message:
                    'Un produit (classe 7) se saisit au journal des ventes.',
            },
            {
                prefixe: '41',
                message:
                    'Le 411 est un compte client : pour un achat, créditez le fournisseur (401).',
            },
            {
                prefixe: '443',
                message:
                    'La TVA facturée (443) concerne les ventes : sur un achat, utilisez la TVA récupérable (445).',
            },
            { prefixe: '5', message: REGLEMENT },
        ],
    },
    ventes: {
        nom: 'un journal de ventes',
        conseil:
            'Facture de vente : débitez le client (411) du montant TTC, créditez le produit (classe 7) du montant hors taxe et la TVA facturée (443).',
        debit: ['41'],
        credit: ['70', '71', '75', '443'],
        ailleurs: [
            {
                prefixe: '6',
                message:
                    'Une charge (classe 6) se saisit au journal des achats.',
            },
            {
                prefixe: '40',
                message:
                    'Le 401 est un compte fournisseur : pour une vente, débitez le client (411).',
            },
            {
                prefixe: '445',
                message:
                    'La TVA récupérable (445) concerne les achats : sur une vente, utilisez la TVA facturée (443).',
            },
            { prefixe: '5', message: REGLEMENT },
        ],
    },
    tresorerie: {
        nom: 'un journal de trésorerie',
        conseil:
            'Encaissement : débitez la banque ou la caisse (classe 5), créditez le client (411) ou le produit. Décaissement : créditez la banque ou la caisse, débitez le fournisseur (401) ou la charge.',
        debit: [],
        credit: [],
        ailleurs: [],
    },
};

const commencePar = (numero: string, prefixes: string[]) =>
    prefixes.some((p) => numero.startsWith(p));

const montant = (ligne: LigneSaisie) =>
    enCentimes(ligne.debit) || enCentimes(ligne.credit);

function sensSaisi(ligne: LigneSaisie): Sens | null {
    if (enCentimes(ligne.debit) > 0) {
        return 'debit';
    }

    return enCentimes(ligne.credit) > 0 ? 'credit' : null;
}

/**
 * Côté probable d'une ligne : celui de son montant, sinon celui qui manque
 * pour équilibrer l'écriture (écart = débit − crédit, en centimes).
 */
export function sensProbable(ligne: LigneSaisie, ecart: number): Sens {
    return sensSaisi(ligne) ?? (ecart > 0 ? 'credit' : 'debit');
}

/** Préfixes à proposer en premier dans le choix du compte. */
export function prefixesSuggeres(typeJournal: string, sens: Sens): string[] {
    return regles[typeJournal]?.[sens] ?? [];
}

export type Avertissement = {
    /** Index de la ligne concernée, ou null pour l'écriture entière. */
    ligne: number | null;
    message: string;
    correction?: {
        libelle: string;
        /** Modifie les lignes en place. */
        appliquer: (lignes: LigneSaisie[]) => void;
    };
};

export type Contexte = {
    typeJournal: string;
    /** Date de l'écriture (aaaa-mm-jj) : choisit les taux en vigueur. */
    date: string;
    lignes: LigneSaisie[];
    /** Numéro de compte par identifiant. */
    numeros: Map<number, string>;
    taxes: TaxeSaisie[];
    tiers: TiersSaisie[];
};

function inverser(ligne: LigneSaisie) {
    [ligne.debit, ligne.credit] = [ligne.credit, ligne.debit];
}

/** Montant de TVA arrondi au franc, en centimes. */
export function calculerTva(base: number, taux: number): number {
    return Math.round((base * taux) / 100 / 100) * 100;
}

function controlerSens(c: Contexte, regle: RegleJournal): Avertissement[] {
    type Classee = { index: number; etat: 'attendu' | 'inverse' | 'ailleurs' };
    const classees: Classee[] = [];

    c.lignes.forEach((ligne, index) => {
        const numero = c.numeros.get(ligne.compte_id ?? 0);
        const sens = sensSaisi(ligne);

        // Une ligne de TVA liée suit déjà sa ligne hors taxe.
        if (!numero || !sens || ligne.source) {
            return;
        }

        const autre = sens === 'debit' ? 'credit' : 'debit';

        classees.push({
            index,
            etat: commencePar(numero, regle[sens])
                ? 'attendu'
                : commencePar(numero, regle[autre])
                  ? 'inverse'
                  : 'ailleurs',
        });
    });

    const inverses = classees.filter((l) => l.etat === 'inverse');

    // Tout est à l'envers : probablement un avoir, sinon une erreur de sens.
    if (inverses.length >= 2 && !classees.some((l) => l.etat === 'attendu')) {
        return [
            {
                ligne: null,
                message: `Écriture inversée par rapport à une facture : c'est correct pour un avoir, sinon les débits et les crédits sont à échanger.`,
                correction: {
                    libelle: 'Échanger débits et crédits',
                    appliquer: (lignes) => lignes.forEach(inverser),
                },
            },
            ...controlerAilleurs(c, regle, classees),
        ];
    }

    return [
        ...inverses.map(({ index }): Avertissement => {
            const ligne = c.lignes[index];
            const numero = c.numeros.get(ligne.compte_id ?? 0) ?? '';
            const sens = sensSaisi(ligne) === 'debit' ? 'débit' : 'crédit';
            const attendu = sens === 'débit' ? 'crédit' : 'débit';

            return {
                ligne: index,
                message: `Le compte ${numero} est au ${sens} : dans ${regle.nom}, il se saisit d'habitude au ${attendu}.`,
                correction: {
                    libelle: `Passer au ${attendu}`,
                    appliquer: (lignes) => inverser(lignes[index]),
                },
            };
        }),
        ...controlerAilleurs(c, regle, classees),
    ];
}

function controlerAilleurs(
    c: Contexte,
    regle: RegleJournal,
    classees: { index: number; etat: string }[],
): Avertissement[] {
    return classees
        .filter((l) => l.etat === 'ailleurs')
        .map(({ index }) => {
            const numero = c.numeros.get(c.lignes[index].compte_id ?? 0) ?? '';
            const explication = regle.ailleurs.find((a) =>
                numero.startsWith(a.prefixe),
            );

            return {
                ligne: index,
                message:
                    explication?.message ??
                    `Le compte ${numero} est inhabituel dans ${regle.nom} : vérifiez le compte ou le journal.`,
            };
        });
}

/** Un journal de trésorerie mouvemente toujours la banque ou la caisse. */
function controlerTresorerie(c: Contexte): Avertissement[] {
    const saisies = c.lignes.filter(
        (l) => c.numeros.get(l.compte_id ?? 0) && sensSaisi(l),
    );

    if (
        saisies.length < 2 ||
        saisies.some((l) =>
            (c.numeros.get(l.compte_id ?? 0) ?? '').startsWith('5'),
        )
    ) {
        return [];
    }

    return [
        {
            ligne: null,
            message:
                'Aucun compte de banque ou de caisse (classe 5) : une écriture de trésorerie en mouvemente toujours un. Sinon, choisissez un autre journal.',
        },
    ];
}

/**
 * TVA saisie à la main : son montant doit correspondre à un taux en vigueur
 * appliqué aux montants hors taxe du même côté.
 */
function controlerTva(c: Contexte): Avertissement[] {
    const estTva = (ligne: LigneSaisie) =>
        commencePar(c.numeros.get(ligne.compte_id ?? 0) ?? '', ['443', '445']);
    const taux = [
        ...new Set(
            c.taxes
                .filter(
                    (t) =>
                        !t.exoneree &&
                        t.taux > 0 &&
                        (!t.date_debut || t.date_debut <= c.date) &&
                        (!t.date_fin || t.date_fin >= c.date),
                )
                .map((t) => t.taux),
        ),
    ];

    if (taux.length === 0) {
        return [];
    }

    return (['debit', 'credit'] as Sens[]).flatMap((sens) => {
        const manuelles = c.lignes
            .map((ligne, index) => ({ ligne, index }))
            .filter(
                ({ ligne }) =>
                    estTva(ligne) && !ligne.source && sensSaisi(ligne) === sens,
            );
        const exonerees = new Set(
            c.taxes.filter((t) => t.exoneree).map((t) => t.id),
        );
        const base = c.lignes
            .filter(
                (l) =>
                    sensSaisi(l) === sens &&
                    !exonerees.has(l.taxe_id ?? 0) &&
                    // Les lignes dont la TVA est déjà calculée à part.
                    !c.lignes.some((t) => t.source && t.source === l.cle) &&
                    commencePar(c.numeros.get(l.compte_id ?? 0) ?? '', [
                        '2',
                        '6',
                        '7',
                    ]),
            )
            .reduce((somme, l) => somme + montant(l), 0);

        // Plusieurs lignes de TVA : ventilation que l'on ne sait pas juger.
        if (manuelles.length !== 1 || base === 0) {
            return [];
        }

        const { ligne, index } = manuelles[0];
        const saisi = montant(ligne);

        if (taux.some((t) => calculerTva(base, t) === saisi)) {
            return [];
        }

        const propre = c.taxes.find((t) => t.id === ligne.taxe_id)?.taux;
        const retenu =
            propre && taux.includes(propre)
                ? propre
                : taux.reduce((a, b) =>
                      Math.abs(calculerTva(base, a) - saisi) <=
                      Math.abs(calculerTva(base, b) - saisi)
                          ? a
                          : b,
                  );
        const attendu = calculerTva(base, retenu);

        return [
            {
                ligne: index,
                message: `TVA incohérente : ${formatTaux(retenu)} % de ${formatMontant(base / 100)} font ${formatMontant(attendu / 100)}, et non ${formatMontant(saisi / 100)}.`,
                correction: {
                    libelle: `Mettre ${formatMontant(attendu / 100)}`,
                    appliquer: (lignes) => {
                        lignes[index][sens] = versSaisie(attendu);
                    },
                },
            },
        ];
    });
}

const formatTaux = (taux: number) => String(taux).replace('.', ',');

/** Un compte fournisseur ou client sans tiers ne se lettre ni ne se relance. */
function controlerTiers(c: Contexte): Avertissement[] {
    return c.lignes.flatMap((ligne, index): Avertissement[] => {
        const candidats = c.tiers.filter(
            (t) => t.compte_id === ligne.compte_id,
        );

        if (candidats.length === 0 || ligne.tiers_id || !sensSaisi(ligne)) {
            return [];
        }

        const seul = candidats.length === 1 ? candidats[0] : null;

        return [
            {
                ligne: index,
                message:
                    'Tiers non renseigné : sans lui, la ligne ne figurera ni dans son compte individuel ni dans la balance âgée.',
                correction: seul
                    ? {
                          libelle: `Choisir ${seul.nom}`,
                          appliquer: (lignes) => {
                              lignes[index].tiers_id = seul.id;
                          },
                      }
                    : undefined,
            },
        ];
    });
}

export function controler(c: Contexte): Avertissement[] {
    const regle = regles[c.typeJournal];

    return [
        ...(regle && c.typeJournal !== 'tresorerie'
            ? controlerSens(c, regle)
            : []),
        ...(c.typeJournal === 'tresorerie' ? controlerTresorerie(c) : []),
        ...controlerTva(c),
        ...controlerTiers(c),
    ];
}
