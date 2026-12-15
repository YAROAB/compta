import { describe, expect, it } from 'vite-plus/test';
import { controler, prefixesSuggeres, sensProbable } from '@/lib/assistance';
import type { Contexte } from '@/lib/assistance';
import type { LigneSaisie, TaxeSaisie, TiersSaisie } from '@/types';

const numeros = new Map([
    [1, '6011'],
    [2, '4452'],
    [3, '4011'],
    [4, '7011'],
    [5, '4111'],
    [6, '4431'],
    [7, '5211'],
    [8, '6611'],
]);

const tva19: TaxeSaisie = {
    id: 1,
    code: 'TVA19',
    libelle: 'TVA 19 %',
    taux: 19,
    exoneree: false,
    date_debut: null,
    date_fin: null,
    compte_collecte_id: 6,
    compte_deductible_id: 2,
};

function ligne(
    compte_id: number,
    debit: string,
    credit: string,
    extra: Partial<LigneSaisie> = {},
): LigneSaisie {
    return { compte_id, tiers_id: null, libelle: '', debit, credit, ...extra };
}

function contexte(
    typeJournal: string,
    lignes: LigneSaisie[],
    tiers: TiersSaisie[] = [],
): Contexte {
    return {
        typeJournal,
        date: '2026-12-10',
        lignes,
        numeros,
        taxes: [tva19],
        tiers,
    };
}

describe('journal d’achats', () => {
    it('accepte une facture classique', () => {
        const c = contexte('achats', [
            ligne(1, '100000', ''),
            ligne(2, '19000', ''),
            ligne(3, '', '119000'),
        ]);

        expect(controler(c)).toEqual([]);
    });

    it('signale un produit et renvoie vers le journal des ventes', () => {
        const c = contexte('achats', [
            ligne(4, '100000', ''),
            ligne(3, '', '100000'),
        ]);
        const avertissements = controler(c);

        expect(avertissements).toHaveLength(1);
        expect(avertissements[0].ligne).toBe(0);
        expect(avertissements[0].message).toContain('journal des ventes');
    });

    it('signale un règlement saisi dans le journal d’achats', () => {
        const c = contexte('achats', [
            ligne(1, '100000', ''),
            ligne(7, '', '100000'),
        ]);

        expect(controler(c)[0].message).toContain('trésorerie');
    });

    it('propose de corriger une ligne saisie du mauvais côté', () => {
        const c = contexte('achats', [
            ligne(1, '100000', ''),
            ligne(3, '100000', ''),
        ]);
        const [avertissement] = controler(c);

        expect(avertissement.ligne).toBe(1);
        expect(avertissement.message).toContain('4011 est au débit');

        avertissement.correction?.appliquer(c.lignes);

        expect(c.lignes[1]).toMatchObject({ debit: '', credit: '100000' });
        expect(controler(c)).toEqual([]);
    });

    it('reconnaît un avoir et propose d’échanger débits et crédits', () => {
        const c = contexte('achats', [
            ligne(3, '119000', ''),
            ligne(1, '', '100000'),
            ligne(2, '', '19000'),
        ]);
        const avertissements = controler(c);

        expect(avertissements).toHaveLength(1);
        expect(avertissements[0].ligne).toBeNull();
        expect(avertissements[0].message).toContain('avoir');

        avertissements[0].correction?.appliquer(c.lignes);

        expect(controler(c)).toEqual([]);
    });

    it('signale une charge inhabituelle sans proposer de correction', () => {
        const c = contexte('achats', [
            ligne(8, '100000', ''),
            ligne(3, '', '100000'),
        ]);
        const [avertissement] = controler(c);

        expect(avertissement.message).toContain('6611 est inhabituel');
        expect(avertissement.correction).toBeUndefined();
    });
});

describe('journal de ventes', () => {
    it('accepte une facture classique', () => {
        const c = contexte('ventes', [
            ligne(5, '119000', ''),
            ligne(4, '', '100000'),
            ligne(6, '', '19000'),
        ]);

        expect(controler(c)).toEqual([]);
    });

    it('signale une charge et un compte fournisseur', () => {
        const c = contexte('ventes', [
            ligne(3, '100000', ''),
            ligne(1, '', '100000'),
        ]);
        const messages = controler(c).map((a) => a.message);

        expect(messages[0]).toContain('compte fournisseur');
        expect(messages[1]).toContain('journal des achats');
    });
});

describe('journal de trésorerie', () => {
    it('exige un compte de banque ou de caisse', () => {
        const sans = contexte('tresorerie', [
            ligne(3, '100000', ''),
            ligne(5, '', '100000'),
        ]);
        const avec = contexte('tresorerie', [
            ligne(3, '100000', ''),
            ligne(7, '', '100000'),
        ]);

        expect(controler(sans)[0].message).toContain('classe 5');
        expect(controler(avec)).toEqual([]);
    });
});

describe('TVA saisie à la main', () => {
    it('signale un montant incohérent et le recalcule', () => {
        const c = contexte('achats', [
            ligne(1, '100000', ''),
            ligne(2, '1900', ''),
            ligne(3, '', '101900'),
        ]);
        const [avertissement] = controler(c);

        expect(avertissement.ligne).toBe(1);
        expect(avertissement.message).toContain('19 %');

        avertissement.correction?.appliquer(c.lignes);

        expect(c.lignes[1].debit).toBe('19000');
    });

    it('ne juge pas une TVA calculée par le formulaire', () => {
        const c = contexte('achats', [
            ligne(1, '100000', '', { cle: 'l1' }),
            ligne(2, '19000', '', { cle: 'l2', source: 'l1', taxe_id: 1 }),
            ligne(3, '', '119000'),
        ]);

        expect(controler(c)).toEqual([]);
    });
});

describe('cohérence d’une facture', () => {
    // La vente mal saisie : produit au TTC, client au hors taxe, TVA
    // récupérable au débit.
    const venteFausse = () => [
        ligne(4, '', '119000'),
        ligne(5, '100000', '', { tiers_id: 1 }),
        ligne(2, '19000', '', { taxe_id: 1, base_taxe: '100000' }),
    ];

    it('se corrige pas à pas dans un journal de ventes', () => {
        const c = contexte('ventes', venteFausse());
        let avertissements = controler(c);
        const messages = avertissements.map((a) => a.message).join(' | ');

        expect(messages).toContain('TVA récupérable des achats');
        expect(messages).toContain('Hors taxe et TTC inversés');
        // La TVA n'est expliquée qu'une fois.
        expect(avertissements.filter((a) => a.ligne === 2)).toHaveLength(1);

        // Trois corrections au plus : compte de TVA, côté, montants.
        for (let passe = 0; passe < 3; passe++) {
            avertissements = controler(c);
            avertissements
                .find((a) => a.correction)
                ?.correction?.appliquer(c.lignes);
        }

        expect(controler(c)).toEqual([]);
        expect(c.lignes[0]).toMatchObject({ debit: '', credit: '100000' });
        expect(c.lignes[1]).toMatchObject({ debit: '119000', credit: '' });
        expect(c.lignes[2]).toMatchObject({
            compte_id: 6,
            debit: '',
            credit: '19000',
        });
    });

    it('se détecte aussi dans un journal d’opérations diverses', () => {
        const c = contexte('operations_diverses', venteFausse());
        const messages = controler(c).map((a) => a.message);

        expect(messages).toHaveLength(3);
        expect(messages[1]).toContain('du même côté que le montant hors taxe');
    });

    it('accepte une facture d’achat avec TVA liée', () => {
        const c = contexte('achats', [
            ligne(1, '100000', '', { cle: 'l1' }),
            ligne(2, '19000', '', { cle: 'l2', source: 'l1', taxe_id: 1 }),
            ligne(3, '', '119000', { tiers_id: 1 }),
        ]);

        expect(controler(c)).toEqual([]);
    });
});

describe('tiers', () => {
    const tiers: TiersSaisie[] = [
        { id: 9, code: 'F001', nom: 'Sahel Fournitures', compte_id: 3 },
    ];

    it('signale un compte fournisseur sans tiers et propose le seul possible', () => {
        const c = contexte(
            'achats',
            [ligne(1, '100000', ''), ligne(3, '', '100000')],
            tiers,
        );
        const [avertissement] = controler(c);

        expect(avertissement.ligne).toBe(1);
        expect(avertissement.correction?.libelle).toBe(
            'Choisir Sahel Fournitures',
        );

        avertissement.correction?.appliquer(c.lignes);

        expect(c.lignes[1].tiers_id).toBe(9);
        expect(controler(c)).toEqual([]);
    });
});

describe('suggestions de comptes', () => {
    it('propose les comptes attendus selon le journal et le côté', () => {
        expect(prefixesSuggeres('achats', 'credit')).toEqual(['40', '481']);
        expect(prefixesSuggeres('ventes', 'debit')).toEqual(['41']);
        expect(prefixesSuggeres('operations_diverses', 'debit')).toEqual([]);
    });

    it('devine le côté d’une ligne vide d’après l’écart à combler', () => {
        const vide = ligne(0, '', '');

        expect(sensProbable(vide, 100000)).toBe('credit');
        expect(sensProbable(vide, 0)).toBe('debit');
        expect(sensProbable(ligne(1, '', '500'), 100000)).toBe('credit');
    });
});
