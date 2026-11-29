/* Service worker: CSS e JS sempre vêm do servidor primeiro (nunca fica preso em versão velha);
   imagens ficam guardadas para abrir rápido. As telas nunca são guardadas. */
const CACHE = 'escala-bvj-v3';
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', e => {
  e.waitUntil(caches.keys().then(ks => Promise.all(ks.filter(k => k !== CACHE).map(k => caches.delete(k)))).then(() => self.clients.claim()));
});
self.addEventListener('fetch', e => {
  const u = new URL(e.request.url);
  if (e.request.method !== 'GET' || u.origin !== location.origin || !u.pathname.includes('/assets/')) return;
  if (u.pathname.includes('/assets/img/')) {
    e.respondWith(caches.match(e.request).then(r => r || fetch(e.request).then(res => {
      const c = res.clone(); caches.open(CACHE).then(k => k.put(e.request, c)); return res;
    })));
  } else {
    e.respondWith(fetch(e.request).catch(() => caches.match(e.request)));
  }
});
