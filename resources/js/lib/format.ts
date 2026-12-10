/**
 * Formats d'affichage français (Niger) : dates jj/mm/aaaa, montants
 * séparés par des espaces, sans décimales pour le franc CFA.
 */
const dateFormatter = new Intl.DateTimeFormat('fr-FR', { timeZone: 'UTC' });

export function formatDate(iso: string): string {
    return dateFormatter.format(new Date(`${iso}T00:00:00Z`));
}

const moisFormatter = new Intl.DateTimeFormat('fr-FR', {
    month: 'long',
    year: 'numeric',
    timeZone: 'UTC',
});

export function formatMois(iso: string): string {
    return moisFormatter.format(new Date(`${iso}T00:00:00Z`));
}

export function formatMontant(valeur: number | string, devise = 'XOF'): string {
    const decimales = devise === 'XOF' || devise === 'XAF' ? 0 : 2;

    return new Intl.NumberFormat('fr-FR', {
        minimumFractionDigits: decimales,
        maximumFractionDigits: decimales,
    }).format(Number(valeur));
}

/** Date du jour au format aaaa-mm-jj, dans le fuseau de l'appareil. */
export function aujourdhui(): string {
    const d = new Date();

    return [
        d.getFullYear(),
        String(d.getMonth() + 1).padStart(2, '0'),
        String(d.getDate()).padStart(2, '0'),
    ].join('-');
}

/** Date et heure courtes, à l'heure de l'appareil : 09/12/2026 21:18. */
export function formatDateHeure(iso: string): string {
    return new Intl.DateTimeFormat('fr-FR', {
        dateStyle: 'short',
        timeStyle: 'short',
    }).format(new Date(iso));
}
