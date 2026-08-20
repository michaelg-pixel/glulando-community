/**
 * glulando — Member Push Settings v2.2 (Lite)
 * v2.2: MutationObserver auf document.body mit subtree:true entfernt.
 *  Der Observer feuerte bei JEDER DOM-Aenderung der gesamten SPA — Feed-Render,
 *  Chat-Nachrichten, Toasts — und lief dabei jedes Mal durch location + einen
 *  getElementById. Auf schwaecheren Mobilgeraeten summiert sich das zu
 *  spuerbaren Rucklern; im Projekt ist dieses Muster deshalb verboten.
 *  Ersetzt durch setInterval (1s) mit Idempotenz-Guard: gleiche Wirkung,
 *  konstante und vorhersagbare Last, unabhaengig davon wie aktiv das UI ist.
 * v2.1: BUGFIXES
 *  - Lokaler Prefs-State + Save-Queue verhindern Race Condition bei Multi-Toggle
 *  - Toast nur einmal alle 1.5s (kein Spam bei mehreren Toggles)
 * v2.0: Per-Trigger-Toggles (replies / auto_posts / admin_pushes / affiliate)
 * v1.0: Globaler An/Aus-Toggle
 *
 * Cache-bust: 20260820-v220
 */
(function() {
'use strict';

if (typeof Router === 'undefined') return;

var API_BASE = '/api/v1/push';

var TRIGGERS = [
    { key: 'replies',      icon: '\uD83D\uDCAC', label: 'Antworten',         desc: 'Wenn jemand auf deinen Post oder Kommentar antwortet.' },
    { key: 'auto_posts',   icon: '\uD83D\uDCE2', label: 'Neue Beiträge',     desc: 'Auto-Posts vom KI-Coach und KI-Experten (max. 3/Tag).' },
    { key: 'admin_pushes', icon: '\uD83D\uDD14', label: 'Wichtige Updates',  desc: 'Manuelle Push-Nachrichten vom Coach.' },
    { key: 'affiliate',    icon: '\uD83C\uDFAF', label: 'Empfehlungen',      desc: 'Produkt-Empfehlungen von KI-Experten in der Community.' }
];

var DEFAULTS = { replies: true, auto_posts: true, admin_pushes: true, affiliate: true };

// v2.1: Lokaler State + Save-Queue (verhindert Race Conditions)
var _localPrefs = null;     // letzter bekannter State
var _saveInflight = false;  // gerade läuft ein Save
var _savePending = false;   // weiterer Save eingeplant
var _lastToastAt = 0;       // throttle für Toasts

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

function throttledToast(kind, msg) {
    var now = Date.now();
    if (now - _lastToastAt < 1500) return;
    _lastToastAt = now;
    if (typeof Toast === 'undefined') return;
    if (kind === 'success') Toast.success(msg); else Toast.error(msg);
}

async function getPushStatus() {
    if (!('serviceWorker' in navigator) || !('PushManager' in window)) return { supported: false };
    var perm = typeof Notification !== 'undefined' ? Notification.permission : 'denied';
    if (perm === 'denied')  return { supported: true, permission: 'denied',  subscribed: false };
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
        await fetch(API_BASE + '/unsubscribe', {
            method: 'POST', headers: authHeaders(),
            body: JSON.stringify({ endpoint: sub.endpoint })
        });
        await sub.unsubscribe();
        return true;
    } catch (e) { return false; }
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
    } catch (e) { return false; }
}

async function loadPrefs() {
    try {
        var res = await fetch(API_BASE + '/preferences', { headers: authHeaders() });
        if (!res.ok) return null;
        var d = await res.json();
        return (d && d.data && d.data.preferences) || (d && d.preferences) || null;
    } catch (e) { return null; }
}

/**
 * v2.1: Atomarer Save-Queue
 * Während ein Save läuft, werden weitere Toggle-Änderungen nur im _localPrefs
 * gemerkt. Nach Abschluss wird genau EIN nächster Save mit dem aktuellsten
 * Stand getriggert. Damit gehen keine Toggles mehr verloren.
 */
async function persistLocalPrefs() {
    if (_saveInflight) { _savePending = true; return; }
    _saveInflight = true;
    try {
        var snapshot = Object.assign({}, _localPrefs);
        var res = await fetch(API_BASE + '/preferences', {
            method: 'POST', headers: authHeaders(),
            body: JSON.stringify({ preferences: snapshot })
        });
        if (res.ok) throttledToast('success', 'Gespeichert');
        else throttledToast('error', 'Fehler beim Speichern');
    } catch (e) {
        throttledToast('error', 'Fehler beim Speichern');
    } finally {
        _saveInflight = false;
        if (_savePending) {
            _savePending = false;
            persistLocalPrefs(); // erneuter Lauf mit aktuellstem _localPrefs
        }
    }
}

function injectStyles() {
    if (document.getElementById('push-settings-styles')) return;
    var s = document.createElement('style');
    s.id = 'push-settings-styles';
    s.textContent =
        '.ps-row{display:flex;align-items:flex-start;gap:12px;padding:12px 0;border-top:1px solid var(--border)}' +
        '.ps-row:first-child{border-top:none}' +
        '.ps-icon{font-size:22px;flex-shrink:0;width:28px;text-align:center;line-height:1.4}' +
        '.ps-info{flex:1;min-width:0}' +
        '.ps-label{font-weight:600;font-size:14px;margin-bottom:2px;color:var(--text)}' +
        '.ps-desc{font-size:12px;color:var(--text-muted);line-height:1.4}' +
        '.ps-toggle{position:relative;width:42px;height:24px;flex-shrink:0;margin-top:2px}' +
        '.ps-toggle input{opacity:0;width:0;height:0;position:absolute}' +
        '.ps-slider{position:absolute;inset:0;background:#cbd5e1;border-radius:24px;cursor:pointer;transition:.2s}' +
        '.ps-slider:before{content:"";position:absolute;height:18px;width:18px;left:3px;top:3px;background:#fff;border-radius:50%;transition:.2s;box-shadow:0 1px 3px rgba(0,0,0,.2)}' +
        '.ps-toggle input:checked + .ps-slider{background:var(--primary,#3b82f6)}' +
        '.ps-toggle input:checked + .ps-slider:before{transform:translateX(18px)}' +
        '.ps-toggle input:disabled + .ps-slider{opacity:.5;cursor:not-allowed}' +
        '.ps-triggers{margin-top:14px;padding-top:14px;border-top:1px solid var(--border)}' +
        '.ps-triggers-title{font-size:13px;font-weight:600;color:var(--text-muted);margin-bottom:4px;text-transform:uppercase;letter-spacing:.04em}' +
        '@media(max-width:480px){.ps-icon{font-size:20px;width:24px}.ps-label{font-size:13.5px}.ps-desc{font-size:11.5px}}';
    document.head.appendChild(s);
}

function renderTriggerRow(t, value, disabled) {
    return (
        '<div class="ps-row">' +
            '<div class="ps-icon">' + t.icon + '</div>' +
            '<div class="ps-info">' +
                '<div class="ps-label">' + t.label + '</div>' +
                '<div class="ps-desc">' + t.desc + '</div>' +
            '</div>' +
            '<label class="ps-toggle">' +
                '<input type="checkbox" data-trigger="' + t.key + '"' +
                    (value ? ' checked' : '') + (disabled ? ' disabled' : '') + '>' +
                '<span class="ps-slider"></span>' +
            '</label>' +
        '</div>'
    );
}

function injectPushCard() {
    var target = document.querySelector('#telephony-consent-panel');
    if (!target) {
        var cards = document.querySelectorAll('.card.mt-4');
        for (var i = 0; i < cards.length; i++) {
            var h3 = cards[i].querySelector('h3');
            if (h3 && h3.textContent.indexOf('Datenschutz') >= 0) { target = cards[i]; break; }
        }
    }
    if (!target) return;
    if (document.getElementById('push-settings-card')) return;

    injectStyles();
    var card = document.createElement('div');
    card.id = 'push-settings-card';
    card.className = 'card mt-4';
    card.innerHTML =
        '<div class="card-body">' +
        '<h3 style="margin:0 0 12px;font-size:16px;">\uD83D\uDD14 Push-Benachrichtigungen</h3>' +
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
            '<span>Dein Browser unterstützt keine Push-Benachrichtigungen.</span></div>';
        return;
    }

    if (status.permission === 'denied') {
        container.innerHTML =
            '<div style="display:flex;align-items:center;gap:10px;padding:12px;background:#FEF2F2;border:1px solid #FECACA;border-radius:8px;">' +
            '<span style="font-size:20px;">\uD83D\uDEAB</span>' +
            '<div><div style="font-weight:600;color:#DC2626;margin-bottom:2px;">Push blockiert</div>' +
            '<div style="font-size:13px;color:#991B1B;">Push-Benachrichtigungen wurden im Browser blockiert. ' +
            'Öffne die Browser-Einstellungen für diese Seite, um Push wieder zu erlauben.</div></div></div>';
        return;
    }

    var headerHtml;
    if (status.subscribed) {
        headerHtml =
            '<div style="display:flex;align-items:center;gap:12px;padding:12px;background:#F0FDF4;border:1px solid #BBF7D0;border-radius:8px;flex-wrap:wrap;">' +
            '<span style="font-size:20px;">\u2705</span>' +
            '<div style="flex:1;min-width:160px;"><div style="font-weight:600;color:#16A34A;margin-bottom:2px;">Push aktiv</div>' +
            '<div style="font-size:13px;color:#166534;">Wähle unten genau aus, wofür du benachrichtigt werden willst.</div></div>' +
            '<button id="push-unsub-btn" class="btn btn-secondary btn-sm" style="flex-shrink:0;">\uD83D\uDD15 Alle aus</button></div>';
    } else {
        headerHtml =
            '<div style="display:flex;align-items:center;gap:12px;padding:12px;background:var(--bg-secondary);border:1px solid var(--border);border-radius:8px;flex-wrap:wrap;">' +
            '<span style="font-size:20px;">\uD83D\uDD15</span>' +
            '<div style="flex:1;min-width:160px;"><div style="font-weight:600;margin-bottom:2px;">Push inaktiv</div>' +
            '<div style="font-size:13px;color:var(--text-muted);">Aktiviere Push, um deine Einstellungen unten zu nutzen.</div></div>' +
            '<button id="push-resub-btn" class="btn btn-primary btn-sm" style="flex-shrink:0;">\uD83D\uDD14 Aktivieren</button></div>';
    }

    // v2.1: Lokalen State frisch laden, aber NICHT überschreiben falls schon initialisiert
    // (Tab-Wechsel/Re-Render würde sonst pending Toggles verlieren)
    var serverPrefs = await loadPrefs();
    if (!_localPrefs) {
        _localPrefs = serverPrefs ? Object.assign({}, DEFAULTS, serverPrefs) : Object.assign({}, DEFAULTS);
    }
    var disabled = !status.subscribed;

    var rowsHtml = '<div class="ps-triggers"><div class="ps-triggers-title">Was willst du erhalten?</div>';
    for (var i = 0; i < TRIGGERS.length; i++) {
        rowsHtml += renderTriggerRow(TRIGGERS[i], !!_localPrefs[TRIGGERS[i].key], disabled);
    }
    rowsHtml += '</div>';

    container.innerHTML = headerHtml + rowsHtml;

    var unsubBtn = document.getElementById('push-unsub-btn');
    if (unsubBtn) unsubBtn.addEventListener('click', async function() {
        this.disabled = true; this.textContent = '...';
        var ok = await unsubscribePush(status.subscription);
        if (ok) {
            if (typeof Toast !== 'undefined') Toast.success('Push deaktiviert');
            localStorage.removeItem('gl_push_asked');
        } else if (typeof Toast !== 'undefined') Toast.error('Fehler beim Deaktivieren');
        renderPushStatus();
    });
    var resubBtn = document.getElementById('push-resub-btn');
    if (resubBtn) resubBtn.addEventListener('click', async function() {
        this.disabled = true; this.textContent = '...';
        if (status.permission === 'default') {
            var perm = await Notification.requestPermission();
            if (perm !== 'granted') {
                if (typeof Toast !== 'undefined') Toast.error('Push wurde nicht erlaubt');
                renderPushStatus(); return;
            }
        }
        var ok = await resubscribePush();
        if (ok) {
            localStorage.setItem('gl_push_asked', 'yes');
            if (typeof Toast !== 'undefined') Toast.success('Push aktiviert!');
        } else if (typeof Toast !== 'undefined') Toast.error('Fehler beim Aktivieren');
        renderPushStatus();
    });

    // v2.1: Toggle-Handler nutzen lokalen State + Save-Queue (keine Race-Condition)
    var inputs = container.querySelectorAll('input[data-trigger]');
    inputs.forEach(function(inp) {
        inp.addEventListener('change', function() {
            _localPrefs[this.dataset.trigger] = this.checked;
            persistLocalPrefs();
        });
    });
}

/**
 * v2.2: Route-Watcher ohne MutationObserver.
 * Vorher lief ein Observer auf document.body mit subtree:true — er feuerte bei
 * jeder DOM-Aenderung irgendwo in der App. Jetzt ein fester 1s-Takt mit
 * Idempotenz-Guard; die Card-ID verhindert doppeltes Einfuegen.
 */
var _injecting = false;
setInterval(function() {
    if (_injecting) return;
    var path = location.hash ? location.hash.replace('#', '') : location.pathname;
    if (path !== '/profile') return;
    if (document.getElementById('push-settings-card')) return;
    _injecting = true;
    setTimeout(function() {
        try { injectPushCard(); } catch (e) {}
        _injecting = false;
    }, 300);
}, 1000);

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function() { setTimeout(injectPushCard, 800); });
} else {
    setTimeout(injectPushCard, 800);
}
})();
