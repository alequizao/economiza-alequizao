/*
 * Economiza Alequizão · Desenvolvido por Alequizao <alequizao.dev@gmail.com>
 * https://github.com/alequizao · © 2026 Alequizao. Todos os direitos reservados.
 */
/* Service Worker - Economiza Alequizão (PWA) */
const VERSION = '2.0.0'; // mantido em sincronia com versao.json pelo publicar.sh
const CACHE = 'economiza-al-' + VERSION;
const BASE = '/economizaalagoas/';

// App shell (estático). As APIs (api.php, app.php, status.php, versao.json) NUNCA são cacheadas.
const SHELL = [
  BASE,
  BASE + 'manifest.json',
  BASE + 'vendor/tailwind.css?v=' + VERSION,
  BASE + 'vendor/phosphor/phosphor.css?v=' + VERSION,
  BASE + 'assets/fonts.css?v=' + VERSION,
  BASE + 'assets/app.css?v=' + VERSION,
  BASE + 'assets/app.js?v=' + VERSION,
  BASE + 'assets/fonts/PlusJakartaSans.woff2',
  BASE + 'vendor/phosphor/bold/Phosphor-Bold.woff2',
  BASE + 'vendor/phosphor/fill/Phosphor-Fill.woff2',
  BASE + 'icons/icon-192.png',
  BASE + 'icons/icon-512.png',
  BASE + 'favicon.ico',
];

self.addEventListener('install', (e) => {
  e.waitUntil(
    caches.open(CACHE).then((c) => c.addAll(SHELL).catch(() => {})).then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (e) => {
  e.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k)))
    ).then(() => self.clients.claim())
  );
});

self.addEventListener('message', (e) => {
  if (e.data && e.data.type === 'SKIP_WAITING') self.skipWaiting();
});

self.addEventListener('fetch', (e) => {
  const req = e.request;
  if (req.method !== 'GET') return; // não intercepta POST (APIs)

  const url = new URL(req.url);
  if (url.origin !== location.origin) return; // externos: rede normal

  // APK: nunca interceptar (sempre rede)
  if (url.pathname.indexOf(BASE + 'apk') === 0) return;

  // Nunca cachear endpoints dinâmicos nem controle de versão
  if (/\/(api|app|coletar|status|admin)\.php/.test(url.pathname) || url.pathname.endsWith('/versao.json') || url.search.includes('consulta=')) {
    return;
  }

  // Navegação (HTML): network-first, com fallback ao cache
  if (req.mode === 'navigate') {
    e.respondWith(
      fetch(req).then((res) => {
        const copy = res.clone();
        caches.open(CACHE).then((c) => c.put(BASE, copy)).catch(() => {});
        return res;
      }).catch(() => caches.match(req).then((m) => m || caches.match(BASE)))
    );
    return;
  }

  // Estáticos (já versionados por ?v=): cache-first com atualização em segundo plano
  e.respondWith(
    caches.match(req).then((cached) => {
      const net = fetch(req).then((res) => {
        if (res && res.ok) {
          const copy = res.clone();
          caches.open(CACHE).then((c) => c.put(req, copy)).catch(() => {});
        }
        return res;
      }).catch(() => cached);
      return cached || net;
    })
  );
});
