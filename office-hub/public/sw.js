// Office Hub service worker: caches the app shell so it opens instantly
// and shows a friendly page when offline. Pages are always fetched fresh
// (network-first) so numbers are never stale.
const CACHE = 'oh-v1';
const SHELL = ['/css/app.css', '/js/app.js', '/icons/icon-192.png', '/offline.html'];

self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(CACHE).then((c) => c.addAll(SHELL)).then(() => self.skipWaiting()));
});
self.addEventListener('activate', (e) => {
  e.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim()));
});
self.addEventListener('fetch', (e) => {
  const req = e.request;
  if (req.method !== 'GET' || new URL(req.url).origin !== location.origin || req.url.includes('/api/')) return;
  if (req.mode === 'navigate') {
    e.respondWith(fetch(req).catch(() => caches.match('/offline.html')));
    return;
  }
  const path = new URL(req.url).pathname;
  if (SHELL.includes(path)) {
    e.respondWith(caches.match(req, { ignoreSearch: true }).then((hit) => {
      const net = fetch(req).then((res) => { caches.open(CACHE).then((c) => c.put(path, res.clone())); return res; });
      return hit || net;
    }));
  }
});
