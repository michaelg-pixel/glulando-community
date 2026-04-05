/**
 * glulando — Service Worker v1.2
 * v1.2: Push action buttons (actions + actionUrls), tag, image support
 * v1.1: Cache-First für Assets, Network-First für API, Push Support
 */
const CACHE = 'gl-v1';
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
    // v1.2: Action buttons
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

  // v1.2: Action-basiertes Routing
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
