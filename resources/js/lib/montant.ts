/**
 * Montants saisis en centimes entiers, comme côté serveur : la somme des
 * lignes doit tomber juste, sans erreur d'arrondi des flottants.
 */
const MONTANT = /^\d{1,16}([.,]\d{1,2})?$/;

function nettoyer(saisie: string): string {
    return saisie.replace(/[\s  ]/g, '');
}

export function montantValide(saisie: string): boolean {
    const valeur = nettoyer(saisie);

    return valeur === '' || MONTANT.test(valeur);
}

export function enCentimes(saisie: string): number {
    const valeur = nettoyer(saisie);

    if (valeur === '' || !MONTANT.test(valeur)) {
        return 0;
    }

    const [entier, decimales = ''] = valeur.replace(',', '.').split('.');

    return Number(entier) * 100 + Number(decimales.padEnd(2, '0'));
}

/** Centimes vers la valeur à mettre dans un champ de saisie. */
export function versSaisie(centimes: number): string {
    const entier = Math.trunc(centimes / 100);
    const reste = Math.abs(centimes % 100);

    return reste === 0
        ? String(entier)
        : `${entier},${String(reste).padStart(2, '0')}`;
}
