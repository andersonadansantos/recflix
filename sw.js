const CACHE_NAME = 'recflix-shell-v60';
// CSS e JS entram no cache pelo primeiro acesso, com a versao na URL.
const SHELL = [
  './',
  './index.html',
  './site.webmanifest',
  './assets/img/icon-192.png',
  './assets/img/icon-512.png',
];

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_NAME).then((cache) => cache.addAll(SHELL)).catch(() => {})
  );
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(keys.filter((k) => k !== CACHE_NAME).map((k) => caches.delete(k)))
    )
  );
  self.clients.claim();
});

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;
  // Nunca cachear a API (sessao/CSRF e dados mudam a cada requisicao),
  // inclusive quando o app esta publicado em subdiretorio (ex.: /recflix/api.php).
  if (url.pathname.endsWith('/api.php') || url.pathname.includes('/api/')) return;
  // Login social (Google/Facebook): deixar a navegacao e os 302 acontecerem no
  // navegador/WebView, sem passar por fetch() do Service Worker. Assim os
  // cookies de sessao e o redirect para accounts.google.com/facebook.com ficam
  // no mesmo WebView e nao caem no fallback de index.html.
  if (url.pathname.includes('/auth/')) return;

  // HTML sempre vem da rede: o cache so entra quando nao ha internet.
  // Assim uma atualizacao do site chega na primeira visita.
  const isDocument = req.mode === 'navigate' || req.destination === 'document';
  if (isDocument) {
    event.respondWith(
      fetch(req)
        .then((res) => {
          if (res && res.status === 200) {
            const copy = res.clone();
            caches.open(CACHE_NAME).then((cache) => cache.put(req, copy));
          }
          return res;
        })
        .catch(() => caches.match(req).then((c) => c || caches.match('./index.html')))
    );
    return;
  }

  event.respondWith(
    caches.match(req).then((cached) => {
      const network = fetch(req)
        .then((res) => {
          if (res && res.status === 200) {
            const copy = res.clone();
            caches.open(CACHE_NAME).then((cache) => cache.put(req, copy));
          }
          return res;
        })
        .catch(() => cached);
      return cached || network;
    })
  );
});
