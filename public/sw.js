/**
 * glulando — Service Worker v1.3
 * v1.3: Network-First f\u00fcr JS (Cache-Bug fix), Cache-Bump gl-v2
 * v1.2: Push action buttons (actions + actionUrls), tag, image support
 * v1.1: Cache-First f\u00fcr Assets, Network-First f\u00fcr API, Push Support
 */
const CACHE = 'gl-v2';
const SHELL = ['/assets/css/app.css', '/assets/favicon.svg'];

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

  /* JS-Dateien: Network-First (verhindert alte cached Versionen) */
  if (url.pathname.endsWith('.js') || url.pathname.endsWith('.json')) {
    e.respondWith(
      fetch(e.request).then(res => {
        if (res.ok) {
          const c = res.clone();
          caches.open(CACHE).then(cache => cache.put(e.request, c));
        }
        return res;
      }).catch(() => caches.match(e.request).then(r => r || new Response('', { status: 503 })))
    );
    return;
  }

  /* CSS, Bilder, Icons: Cache-First (aendern sich selten) */
  if (url.pathname.startsWith('/assets/')) {
    e.respondWith(caches.match(e.request).then(r => r || fetch(e.request).then(res => {
      if (res.ok) { const c = res.clone(); caches.open(CACHE).then(cache => cache.put(e.request, c)); }
      return res;
    })));
    return;
  }

  if (e.request.mode === 'navigate') {
    e.respondWith(fetch(e.request).catch(() => caches.match('/') || new Response('Offline', { status: 503 })));
  }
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
    if (d.actions && Array.isArray(d.actions)) {
      opts.actions = d.actions;
    }
    if (d.tag) {
      opts.tag = d.tag;
      opts.renotify = true;
    }
    if (d.image) {
      opts.image = d.image;
    }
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
  e.waitUntil(clients.matchAll({ type: 'window' }).then(cls => {
    for (const c of cls) {
      if (c.url.includes(url) && 'focus' in c) return c.focus();
    }
    return clients.openWindow(url);
  }));
});
