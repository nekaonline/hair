/* Service worker فقط دارایی‌های ثابت را کش می‌کند؛ نوبت و پرداخت همیشه شبکه‌محور هستند. */
const CACHE = 'aria-shell-v1';
const SHELL = ['./', './index.php?r=home', './offline.html', './assets/css/app.css', './assets/css/themes.css', './assets/vendor/bootstrap/bootstrap.rtl.min.css', './assets/img/icon-192.png'];
self.addEventListener('install', event => event.waitUntil(caches.open(CACHE).then(cache => cache.addAll(SHELL)).then(() => self.skipWaiting())));
self.addEventListener('activate', event => event.waitUntil(caches.keys().then(keys => Promise.all(keys.filter(key => key !== CACHE).map(key => caches.delete(key)))).then(() => self.clients.claim())));
self.addEventListener('fetch', event => {
  if (event.request.method !== 'GET') return;
  const url = new URL(event.request.url);
  if (url.origin !== location.origin || url.pathname.includes('/admin/') || url.searchParams.has('r') && !['home'].includes(url.searchParams.get('r'))) return;
  event.respondWith(fetch(event.request).then(response => {
    const copy = response.clone(); caches.open(CACHE).then(cache => cache.put(event.request, copy)); return response;
  }).catch(() => caches.match(event.request).then(cached => cached || caches.match('./offline.html'))));
});
