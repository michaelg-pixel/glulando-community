/**
 * glulando — Member Push Settings v1.0
 * Injects push notification settings card into /profile page.
 * Shows current push status + toggle to unsubscribe/resubscribe.
 *
 * 20260414-v001
 */
(function() {
'use strict';

if (typeof Router === 'undefined') return;

var API_BASE = '/api/v1/push';

function authHeaders() {
    var h = { 'Content-Type': 'application/json' };
    var t = (typeof State !== 'undefined' && State.token) || localStorage.getItem('gl_token');
    if (t) h['Authorization'] = 'Bearer ' + t;
    return h;
}

function urlB64ToUint8(base64String) {
    var padding = '='.repeat((4 - base64String.length % 4) % 4);
    var base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
    var raw = atob(base64);
    var arr = new Uint8Array(raw.length);
    for (var i = 0; i < raw.length; i++) arr[i] = raw.charCodeAt(i);
    return arr;
}

async function getPushStatus() {
    if (!('serviceWorker' in navigator) || !('PushManager' in window)) {
        return { supported: false };
    }
    var perm = typeof Notification !== 'undefined' ? Notification.permission : 'denied';
    if (perm === 'denied') return { supported: true, permission: 'denied', subscribed: false };
    if (perm === 'default') return { supported: true, permission: 'default', subscribed: false };

    try {
        var reg = await navigator.serviceWorker.getRegistration('/');
        if (!reg) return { supported: true, permission: 'granted', subscribed: false };
        var sub = await reg.pushManager.getSubscription();
        return { supported: true, permission: 'granted', subscribed: !!sub, subscription: sub };
    } catch (e) {
        return { supported: true, permission: 'granted', subscribed: false };
    }
}

async function unsubscribePush(sub) {
    try {
        // Server-side unsubscribe
        await fetch(API_BASE + '/unsubscribe', {
            method: 'POST', headers: authHeaders(),
            body: JSON.stringify({ endpoint: sub.endpoint })
        });
        // Browser-side unsubscribe
        await sub.unsubscribe();
        return true;
    } catch (e) {
        console.warn('[PushSettings] unsubscribe error', e);
        return false;
    }
}

async function resubscribePush() {
    try {
        var reg = await navigator.serviceWorker.register('/sw.js', { scope: '/' });
        var vr = await fetch(API_BASE + '/vapid-key');
        var vd = await vr.json();
        if (!vd.publicKey) return false;
        var sub = await reg.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: urlB64ToUint8(vd.publicKey)
        });
        var json = sub.toJSON();
        var res = await fetch(API_BASE + '/subscribe', {
            method: 'POST', headers: authHeaders(),
            body: JSON.stringify({ endpoint: json.endpoint, keys: json.keys })
        });
        return res.ok;
    } catch (e) {
        console.warn('[PushSettings] resubscribe error', e);
        return false;
    }
}

function injectPushCard() {
    // Wait for the profile page to render
    var target = document.querySelector('#telephony-consent-panel');
    if (!target) {
        // Fallback: find the DSGVO card and insert before it
        var cards = document.querySelectorAll('.card.mt-4');
        for (var i = 0; i < cards.length; i++) {
            var h3 = cards[i].querySelector('h3');
            if (h3 && h3.textContent.includes('Datenschutz')) {
                target = cards[i];
                break;
            }
        }
    }
    if (!target) return;
    if (document.getElementById('push-settings-card')) return;

    var card = document.createElement('div');
    card.id = 'push-settings-card';
    card.className = 'card mt-4';
    card.innerHTML =
        '<div class="card-body">' +
        '<h3 style="margin:0 0 16px;font-size:16px;">\uD83D\uDD14 Push-Benachrichtigungen</h3>' +
        '<div id="push-settings-content" style="color:var(--text-muted);font-size:14px;">Lade...</div>' +
        '</div>';
    target.parentNode.insertBefore(card, target);

    renderPushStatus();
}

async function renderPushStatus() {
    var container = document.getElementById('push-settings-content');
    if (!container) return;

    var status = await getPushStatus();

    if (!status.supported) {
        container.innerHTML =
            '<div style="display:flex;align-items:center;gap:10px;padding:12px;background:var(--bg-secondary);border-radius:8px;">' +
            '<span style="font-size:20px;">\u26A0\uFE0F</span>' +
            '<span>Dein Browser unterst\u00FCtzt keine Push-Benachrichtigungen.</span>' +
            '</div>';
        return;
    }

    if (status.permission === 'denied') {
        container.innerHTML =
            '<div style="display:flex;align-items:center;gap:10px;padding:12px;background:#FEF2F2;border:1px solid #FECACA;border-radius:8px;">' +
            '<span style="font-size:20px;">\uD83D\uDEAB</span>' +
            '<div><div style="font-weight:600;color:#DC2626;margin-bottom:2px;">Push blockiert</div>' +
            '<div style="font-size:13px;color:#991B1B;">Push-Benachrichtigungen wurden im Browser blockiert. ' +
            '\u00D6ffne die Browser-Einstellungen f\u00FCr diese Seite, um Push wieder zu erlauben.</div></div>' +
            '</div>';
        return;
    }

    if (status.subscribed) {
        container.innerHTML =
            '<div style="display:flex;align-items:center;gap:12px;padding:12px;background:#F0FDF4;border:1px solid #BBF7D0;border-radius:8px;flex-wrap:wrap;">' +
            '<span style="font-size:20px;">\u2705</span>' +
            '<div style="flex:1;min-width:180px;"><div style="font-weight:600;color:#16A34A;margin-bottom:2px;">Push aktiv</div>' +
            '<div style="font-size:13px;color:#166534;">Du erh\u00E4ltst Benachrichtigungen \u00FCber Kurse, Webinare und Community-Updates.</div></div>' +
            '<button id="push-unsub-btn" class="btn btn-secondary btn-sm" style="flex-shrink:0;">\uD83D\uDD15 Deaktivieren</button>' +
            '</div>';
        document.getElementById('push-unsub-btn').addEventListener('click', async function() {
            var btn = this;
            btn.disabled = true; btn.textContent = '...';
            var ok = await unsubscribePush(status.subscription);
            if (ok) {
                if (typeof Toast !== 'undefined') Toast.success('Push deaktiviert');
                localStorage.removeItem('gl_push_asked');
                renderPushStatus();
            } else {
                btn.disabled = false; btn.textContent = '\uD83D\uDD15 Deaktivieren';
                if (typeof Toast !== 'undefined') Toast.error('Fehler beim Deaktivieren');
            }
        });
    } else {
        container.innerHTML =
            '<div style="display:flex;align-items:center;gap:12px;padding:12px;background:var(--bg-secondary);border:1px solid var(--border);border-radius:8px;flex-wrap:wrap;">' +
            '<span style="font-size:20px;">\uD83D\uDD15</span>' +
            '<div style="flex:1;min-width:180px;"><div style="font-weight:600;margin-bottom:2px;">Push inaktiv</div>' +
            '<div style="font-size:13px;color:var(--text-muted);">Aktiviere Push, um \u00FCber neue Inhalte und wichtige Updates informiert zu werden.</div></div>' +
            '<button id="push-resub-btn" class="btn btn-primary btn-sm" style="flex-shrink:0;">\uD83D\uDD14 Aktivieren</button>' +
            '</div>';
        document.getElementById('push-resub-btn').addEventListener('click', async function() {
            var btn = this;
            btn.disabled = true; btn.textContent = '...';
            if (status.permission === 'default') {
                var perm = await Notification.requestPermission();
                if (perm !== 'granted') {
                    btn.disabled = false; btn.textContent = '\uD83D\uDD14 Aktivieren';
                    if (typeof Toast !== 'undefined') Toast.error('Push wurde nicht erlaubt');
                    renderPushStatus();
                    return;
                }
            }
            var ok = await resubscribePush();
            if (ok) {
                localStorage.setItem('gl_push_asked', 'yes');
                if (typeof Toast !== 'undefined') Toast.success('Push aktiviert!');
                renderPushStatus();
            } else {
                btn.disabled = false; btn.textContent = '\uD83D\uDD14 Aktivieren';
                if (typeof Toast !== 'undefined') Toast.error('Fehler beim Aktivieren');
            }
        });
    }
}

// Watch for profile page navigation
var obs = new MutationObserver(function() {
    var path = location.hash ? location.hash.replace('#', '') : location.pathname;
    if (path === '/profile' && !document.getElementById('push-settings-card')) {
        setTimeout(injectPushCard, 300);
    }
});
obs.observe(document.body, { childList: true, subtree: true });

// Also check on initial load
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function() { setTimeout(injectPushCard, 800); });
} else {
    setTimeout(injectPushCard, 800);
}
})();
