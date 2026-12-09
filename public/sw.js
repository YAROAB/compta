/*
 * Service worker de Compta OHADA.
 * - Fichiers compilés (/build/) et icônes : cache d'abord, ils sont versionnés.
 * - Pages : réseau d'abord, page hors connexion en secours.
 * Les requêtes autres que GET (saisies) ne sont jamais mises en cache.
 */
const VERSION = 'v1';
const CACHE_STATIQUE = `statique-${VERSION}`;
const PRECACHE = [
    '/offline.html',
    '/icons/icon-192.png',
    '/favicon.svg',
    '/manifest.webmanifest',
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_STATIQUE).then((cache) => cache.addAll(PRECACHE)),
    );
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((cles) =>
                Promise.all(
                    cles
                        .filter((cle) => cle !== CACHE_STATIQUE)
                        .map((cle) => caches.delete(cle)),
                ),
            ),
    );
    self.clients.claim();
});

self.addEventListener('fetch', (event) => {
    const requete = event.request;
    const url = new URL(requete.url);

    if (requete.method !== 'GET' || url.origin !== self.location.origin) {
        return;
    }

    if (
        url.pathname.startsWith('/build/') ||
        url.pathname.startsWith('/icons/')
    ) {
        event.respondWith(
            caches.match(requete).then(
                (enCache) =>
                    enCache ||
                    fetch(requete).then((reponse) => {
                        if (reponse.ok) {
                            const copie = reponse.clone();
                            caches
                                .open(CACHE_STATIQUE)
                                .then((cache) => cache.put(requete, copie));
                        }
                        return reponse;
                    }),
            ),
        );
        return;
    }

    if (requete.mode === 'navigate') {
        event.respondWith(
            fetch(requete).catch(() => caches.match('/offline.html')),
        );
    }
});
