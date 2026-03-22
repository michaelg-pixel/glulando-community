/**
 * glulando.de — Offline Mode v1.0
 * PWA-Cache fuer Bubble: Habits, letzte Chat-Nachrichten, Coach-Avatar.
 * IndexedDB fuer queued Messages + Check-ins. Sync bei Reconnect.
 */
(function() {
  'use strict';

  const DB_NAME = 'gl_offline';
  const DB_VERSION = 1;
  let db = null;

  // ── IndexedDB Setup ──

  function openDB() {
    return new Promise((resolve, reject) => {
      const req = indexedDB.open(DB_NAME, DB_VERSION);
      req.onupgradeneeded = (e) => {
        const d = e.target.result;
        if (!d.objectStoreNames.contains('queue'))
          d.createObjectStore('queue', { keyPath: 'id', autoIncrement: true });
        if (!d.objectStoreNames.contains('cache'))
          d.createObjectStore('cache', { keyPath: 'key' });
      };
      req.onsuccess = () => { db = req.result; resolve(db); };
      req.onerror = () => reject(req.error);
    });
  }

  async function addToQueue(type, data) {
    if (!db) await openDB();
    return new Promise((resolve, reject) => {
      const tx = db.transaction('queue', 'readwrite');
      tx.objectStore('queue').add({ type, data, created: Date.now() });
      tx.oncomplete = resolve;
      tx.onerror = () => reject(tx.error);
    });
  }

  async function getQueue() {
    if (!db) await openDB();
    return new Promise((resolve, reject) => {
      const tx = db.transaction('queue', 'readonly');
      const req = tx.objectStore('queue').getAll();
      req.onsuccess = () => resolve(req.result || []);
      req.onerror = () => reject(req.error);
    });
  }

  async function clearQueue() {
    if (!db) await openDB();
    return new Promise((resolve, reject) => {
      const tx = db.transaction('queue', 'readwrite');
      tx.objectStore('queue').clear();
      tx.oncomplete = resolve;
      tx.onerror = () => reject(tx.error);
    });
  }

  async function cacheSet(key, value) {
    if (!db) await openDB();
    return new Promise((resolve, reject) => {
      const tx = db.transaction('cache', 'readwrite');
      tx.objectStore('cache').put({ key, value, updated: Date.now() });
      tx.oncomplete = resolve;
      tx.onerror = () => reject(tx.error);
    });
  }

  async function cacheGet(key) {
    if (!db) await openDB();
    return new Promise((resolve, reject) => {
      const tx = db.transaction('cache', 'readonly');
      const req = tx.objectStore('cache').get(key);
      req.onsuccess = () => resolve(req.result?.value || null);
      req.onerror = () => reject(req.error);
    });
  }

  // ── Online/Offline Detection ──

  let isOffline = !navigator.onLine;
  let offlineBanner = null;

  function showOfflineBanner() {
    if (offlineBanner) return;
    offlineBanner = document.createElement('div');
    offlineBanner.className = 'gl-offline-banner';
    offlineBanner.style.cssText = [
      'position:fixed', 'top:0', 'left:0', 'right:0', 'z-index:99999',
      'background:#f59e0b', 'color:#000', 'text-align:center',
      'padding:6px 16px', 'font-size:13px', 'font-weight:500',
      'transition:transform 0.3s', 'transform:translateY(-100%)'
    ].join(';');
    offlineBanner.textContent = 'Du bist offline. Aenderungen werden synchronisiert sobald du wieder online bist.';
    document.body.appendChild(offlineBanner);
    requestAnimationFrame(() => offlineBanner.style.transform = 'translateY(0)');

    // Bubble grau faerben
    const bubble = document.querySelector('.gl-bubble-inner, .bubble-inner');
    if (bubble) bubble.style.filter = 'grayscale(0.7) opacity(0.6)';
  }

  function hideOfflineBanner() {
    if (offlineBanner) {
      offlineBanner.style.transform = 'translateY(-100%)';
      setTimeout(() => { offlineBanner?.remove(); offlineBanner = null; }, 300);
    }
    // Bubble wiederherstellen
    const bubble = document.querySelector('.gl-bubble-inner, .bubble-inner');
    if (bubble) bubble.style.filter = '';
  }

  window.addEventListener('offline', () => {
    isOffline = true;
    showOfflineBanner();
    console.log('[Offline] Verbindung verloren');
  });

  window.addEventListener('online', async () => {
    isOffline = false;
    hideOfflineBanner();
    console.log('[Offline] Wieder online — sync gestartet');
    await syncQueue();
    if (typeof Toast !== 'undefined') Toast.success('Wieder online! Alles synchronisiert.');
  });

  // ── Sync Queue ──

  async function syncQueue() {
    try {
      const items = await getQueue();
      if (!items.length) return;

      let synced = 0;
      for (const item of items) {
        try {
          if (item.type === 'chat_message') {
            await fetch('/api/v1/agent/chat', {
              method: 'POST',
              headers: {
                'Content-Type': 'application/json',
                'Authorization': 'Bearer ' + (localStorage.getItem('token') || '')
              },
              body: JSON.stringify(item.data)
            });
          } else if (item.type === 'habit_checkin') {
            await fetch(`/api/v1/member/habits/${item.data.habit_id}/checkin`, {
              method: 'POST',
              headers: {
                'Content-Type': 'application/json',
                'Authorization': 'Bearer ' + (localStorage.getItem('token') || '')
              },
              body: JSON.stringify(item.data)
            });
          }
          synced++;
        } catch (e) {
          console.warn('[Offline] Sync item failed:', e);
        }
      }

      await clearQueue();
      console.log(`[Offline] ${synced}/${items.length} Items synchronisiert`);
    } catch (e) {
      console.error('[Offline] Sync error:', e);
    }
  }

  // ── Caching Helpers ──

  /**
   * Letzte Chat-Nachrichten cachen (nach jedem neuen Message).
   */
  async function cacheMessages(messages) {
    try {
      const last10 = (messages || []).slice(-10);
      await cacheSet('bubble_messages', last10);
    } catch (e) { /* ignore */ }
  }

  /**
   * Habits cachen.
   */
  async function cacheHabits(habits) {
    try { await cacheSet('habits', habits); } catch (e) { /* ignore */ }
  }

  /**
   * Gecachte Daten laden (fuer Offline-Anzeige).
   */
  async function getCachedMessages() { return await cacheGet('bubble_messages') || []; }
  async function getCachedHabits() { return await cacheGet('habits') || []; }

  // ── Queued Operations ──

  async function queueChatMessage(message) {
    await addToQueue('chat_message', { message });
    if (typeof Toast !== 'undefined') Toast.info('Nachricht wird gesendet sobald du online bist.');
  }

  async function queueHabitCheckin(habitId) {
    await addToQueue('habit_checkin', { habit_id: habitId, date: new Date().toISOString().split('T')[0], mood: 'good' });
  }

  // Init
  openDB().catch(e => console.warn('[Offline] IndexedDB init failed:', e));
  if (!navigator.onLine) showOfflineBanner();

  // Global API
  window.GlOffline = {
    isOffline: () => isOffline,
    queueChatMessage,
    queueHabitCheckin,
    cacheMessages,
    cacheHabits,
    getCachedMessages,
    getCachedHabits,
  };

  console.log('[Offline] Offline-Manager geladen');
})();
