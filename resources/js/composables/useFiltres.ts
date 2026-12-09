import { router } from '@inertiajs/vue3';
import { useDebounceFn } from '@vueuse/core';

/**
 * Recharge la page courante avec de nouveaux filtres, sans perdre le
 * défilement ni ajouter d'entrée à l'historique à chaque frappe.
 */
export function useFiltres(url: string) {
    const appliquer = (filtres: Record<string, string | number | null>) => {
        const query = Object.fromEntries(
            Object.entries(filtres).filter(
                ([, valeur]) => valeur !== null && valeur !== '',
            ),
        );

        router.get(url, query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    return { appliquer, appliquerPlusTard: useDebounceFn(appliquer, 300) };
}
