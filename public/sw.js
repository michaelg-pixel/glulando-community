/**
 * glulando — Service Worker v1.6
 * v1.6: Cache bump gl-v4, force refresh after deploy
 * v1.5: notificationclick handles absolute URLs for cross-subdomain push
 */
const CACHE = 'gl-v4';
const SHELL = ['/assets/favicon.svg'];

self.addEventListener('install', e => {
  e.waitUntil(caches.open(CACHE).then(c => c.addAll(SHELL)));
  self.skipWaiting();
});

self.addEventListener('activate', e => {
  e.waitUntil(caches.keys().then(keys =>
    Promise.all(keys.filter(k => k !== CACHE).map(k => caches.delete(k)))
  ));
  self.clients.claim();
});

self.addEventListener('fetch', e => {
  const url = new URL(e.request.url);
  if (url.pathname.startsWith('/api/') || url.pathname.startsWith('/auth/')) return;
  // HTML-Seiten: immer Network-First, nie aus Cache bei navigate
  if (e.request.mode === 'navigate') {
    e.respondWith(
      fetch(e.request).catch(() => caches.match(e.request).then(r => r || new Response('Offline', { status: 503 })))
    );
    return;
  }
  e.respondWith(
    fetch(e.request).then(res => {
      if (res.ok && e.request.method === 'GET') {
        const c = res.clone();
        caches.open(CACHE).then(cache => cache.put(e.request, c));
      }
      return res;
    }).catch(() => caches.match(e.request).then(r => r || new Response('Offline', { status: 503 })))
  );
});

self.addEventListener('push', e => {
  if (!e.data) return;
  try {
    const d = e.data.json();
    const opts = {
      body: d.body || '',
      icon: d.icon || '/assets/icons/icon-192.png',
      badge: '/assets/icons/icon-192.png',
      data: { url: d.url || '/dashboard', actionUrls: d.actionUrls || {} }
    };
    if (d.actions && Array.isArray(d.actions)) opts.actions = d.actions;
    if (d.tag) { opts.tag = d.tag; opts.renotify = true; }
    if (d.image) opts.image = d.image;
    e.waitUntil(self.registration.showNotification(d.title || 'glulando', opts));
  } catch (_) {}
});

self.addEventListener('notificationclick', e => {
  e.notification.close();
  let url = e.notification.data?.url || '/dashboard';
  if (e.action && e.notification.data?.actionUrls) {
    const actionUrl = e.notification.data.actionUrls[e.action];
    if (actionUrl) url = actionUrl;
  }
  if (url.startsWith('/')) {
    url = self.location.origin + url;
  }
  e.waitUntil(
    clients.matchAll({ type: 'window', includeUncontrolled: true }).then(cls => {
      const targetOrigin = new URL(url).origin;
      for (const c of cls) {
        try {
          const cOrigin = new URL(c.url).origin;
          if (cOrigin === targetOrigin && 'focus' in c) {
            c.navigate(url);
            return c.focus();
          }
        } catch (_) {}
      }
      return clients.openWindow(url);
    })
  );
});
