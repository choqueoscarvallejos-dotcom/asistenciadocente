const CACHE_NAME = 'asistencia-pwa-v27';
const APP_SHELL = [
  './styles.css?v=49',
  './asistencia-print.css?v=1',
  './admin.js?v=18',
  './pwa.js',
  './offline.html',
  './app.webmanifest',
  './assets/pwa-icon.svg'
];

self.addEventListener('install', event => {
  event.waitUntil(
    caches.open(CACHE_NAME).then(cache => cache.addAll(APP_SHELL)).then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', event => {
  event.waitUntil(
    caches.keys()
      .then(keys => Promise.all(keys.filter(key => key !== CACHE_NAME).map(key => caches.delete(key))))
      .then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', event => {
  const request = event.request;
  if (request.method !== 'GET') return;

  const url = new URL(request.url);
  const isNavigation = request.mode === 'navigate';
  const isStaticAsset = /\.(?:css|js|svg|png|jpg|jpeg|webp|gif|manifest)$/i.test(url.pathname);

  if (isNavigation || url.pathname.endsWith('.php')) {
    event.respondWith(
      fetch(request)
        .catch(() => caches.match('./offline.html'))
    );
    return;
  }

  if (isStaticAsset) {
    event.respondWith(
      caches.match(request).then(cached => cached || fetch(request).then(response => {
        const copy = response.clone();
        caches.open(CACHE_NAME).then(cache => cache.put(request, copy));
        return response;
      }))
    );
  }
});
