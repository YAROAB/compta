/**
 * Enregistre le service worker en production uniquement : en développement,
 * le cache gênerait le rechargement à chaud de Vite.
 */
export function registerServiceWorker(): void {
    if (!import.meta.env.PROD || !('serviceWorker' in navigator)) {
        return;
    }

    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {
            // Navigateur sans support complet : l'application reste utilisable.
        });
    });
}
