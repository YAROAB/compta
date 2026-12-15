import { describe, expect, it } from 'vite-plus/test';
import { calculer, estCalcul } from '@/lib/calcul';

describe('calcul dans une case de montant', () => {
    it('reconnaît un calcul d’un simple montant', () => {
        expect(estCalcul('119000')).toBe(false);
        expect(estCalcul('1 500,50')).toBe(false);
        expect(estCalcul('100000*1,19')).toBe(true);
        expect(estCalcul('45000+12500')).toBe(true);
        expect(estCalcul('1000-200')).toBe(true);
    });

    it('calcule en centimes', () => {
        expect(calculer('100000*1,19')).toBe(11900000);
        expect(calculer('45000 + 12500')).toBe(5750000);
        expect(calculer('(2500+700)x3')).toBe(960000);
        expect(calculer('119000/1,19')).toBe(10000000);
        expect(calculer('100000*19%')).toBe(1900000);
        expect(calculer('1000-200*2')).toBe(60000);
        expect(calculer('10/3')).toBe(333);
    });

    it('refuse ce qui est incomplet, illisible ou négatif', () => {
        expect(calculer('100000*')).toBeNull();
        expect(calculer('(100+2')).toBeNull();
        expect(calculer('abc')).toBeNull();
        expect(calculer('10/0')).toBeNull();
        expect(calculer('100-200')).toBeNull();
        expect(calculer('')).toBeNull();
    });
});
