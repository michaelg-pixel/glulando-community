/**
 * glulando — Pre-Launch Push Gate v1.0
 * All-in-One: 5 aggressive push opt-in strategies for pre-launch phase
 *
 * 1. Onboarding Gate — Fullscreen push step before KI-Chat starts
 * 2. Exklusiv-Vorteil — "Nur mit Push bekommst du den Early-Bird-Preis"
 * 3. Countdown — "In X Tagen ist Launch — Push = Sneak Peeks"
 * 4. Aggressive Reminder — Banner bei JEDEM Login, kein 7-Tage-Cooldown
 * 5. Social Proof — "Bereits X Members haben Push aktiviert"
 *
 * 20260412-v001
 */
(function() {
'use strict';

if (!('serviceWorker' in navigator) || !('PushManager' in window)) return;

/* ══════════════════════════════════════════════════════════
   CONFIG — Launch-Datum hier anpassen
   ══════════════════════════════════════════════════════════ */
const LAUNCH_DATE = new Date('2026-06-01T10:00:00+02:00');
const PRE_LAUNCH  = Date.now() < LAUNCH_DATE.getTime();

function daysUntilLaunch() {
    const diff = LAUNCH_DATE.getTime() - Date.now();
    return Math.max(0, Math.ceil(diff / 86400000));
}

function isPushGranted() {
    return 'Notification' in window && Notification.permission === 'granted';
}

function authHeaders() {
    const h = { 'Content-Type': 'application/json' };
    const t = (typeof State !== 'undefined' && State.token) || localStorage.getItem('gl_token');
    if (t) h['Authorization'] = 'Bearer ' + t;
    return h;
}

async function fetchSubCount() {
    try {
        const r = await fetch('/api/v1/push/subscriber-count', { headers: authHeaders() });
        const d = await r.json();
        return d?.count || 0;
    } catch { return 0; }
}

async function doActivatePush() {
    const perm = await Notification.requestPermission();
    if (perm !== 'granted') return false;
    localStorage.setItem('gl_push_asked', 'yes');
    try {
        const reg = await navigator.serviceWorker.register('/sw.js', { scope: '/' });
        const vr = await fetch('/api/v1/push/vapid-key');
        const vd = await vr.json();
        if (!vd.publicKey) return true;
        const pad = '='.repeat((4 - vd.publicKey.length % 4) % 4);
        const b64 = (vd.publicKey + pad).replace(/-/g, '+').replace(/_/g, '/');
        const raw = atob(b64);
        const arr = new Uint8Array(raw.length);
        for (let i = 0; i < raw.length; i++) arr[i] = raw.charCodeAt(i);
        const sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: arr });
        const json = sub.toJSON();
        await fetch('/api/v1/push/subscribe', {
            method: 'POST', headers: authHeaders(),
            body: JSON.stringify({ endpoint: json.endpoint, keys: json.keys })
        });
    } catch (e) { console.warn('[PushGate] subscribe error', e); }
    return true;
}

/* ══════════════════════════════════════════════════════════
   1. ONBOARDING GATE — Fullscreen Push Step
   ══════════════════════════════════════════════════════════ */

function injectOnboardingGate() {
    if (!PRE_LAUNCH || isPushGranted()) return;

    const origRoute = window.PageOnboardingV3;
    // Watch for onboarding page render
    const obs = new MutationObserver(() => {
        const path = location.hash?.replace('#','') || location.pathname;
        if (!path.includes('/onboarding')) return;
        const header = document.querySelector('.gl-onboard-header');
        if (!header || document.getElementById('push-gate-overlay')) return;
        showPushGate();
    });
    obs.observe(document.body, { childList: true, subtree: true });
}

async function showPushGate() {
    const days = daysUntilLaunch();
    const count = await fetchSubCount();
    const communityName = (typeof State !== 'undefined' && State.webapp?.name)
        || (typeof State !== 'undefined' && State.tenant?.name) || 'der Community';

    const overlay = document.createElement('div');
    overlay.id = 'push-gate-overlay';
    overlay.innerHTML = `
    <style>
    #push-gate-overlay{position:fixed;inset:0;z-index:999999;background:linear-gradient(135deg,#0f172a 0%,#1e1b4b 50%,#0f172a 100%);
        display:flex;align-items:center;justify-content:center;padding:20px;}
    .pg-card{max-width:420px;width:100%;text-align:center;color:#e2e8f0;}
    .pg-icon{font-size:64px;margin-bottom:16px;animation:pgBounce 2s ease infinite;}
    @keyframes pgBounce{0%,100%{transform:translateY(0)}50%{transform:translateY(-8px)}}
    .pg-title{font-size:22px;font-weight:800;margin-bottom:8px;color:#fff;}
    .pg-sub{font-size:15px;line-height:1.6;color:#94a3b8;margin-bottom:20px;}
    .pg-benefit{display:flex;align-items:center;gap:10px;text-align:left;padding:10px 14px;
        background:rgba(99,102,241,.12);border:1px solid rgba(99,102,241,.25);border-radius:10px;margin-bottom:8px;font-size:14px;}
    .pg-benefit-icon{font-size:20px;flex-shrink:0;}
    .pg-btn{width:100%;padding:16px;border:none;border-radius:12px;font-size:16px;font-weight:700;
        cursor:pointer;margin-top:16px;transition:all .2s;}
    .pg-btn-primary{background:linear-gradient(135deg,#6366f1,#8b5cf6);color:#fff;
        box-shadow:0 4px 20px rgba(99,102,241,.4);}
    .pg-btn-primary:hover{transform:translateY(-2px);box-shadow:0 6px 28px rgba(99,102,241,.5);}
    .pg-social{margin-top:14px;font-size:13px;color:#6366f1;font-weight:600;}
    .pg-countdown{background:rgba(251,191,36,.12);border:1px solid rgba(251,191,36,.3);
        border-radius:8px;padding:8px 14px;margin-bottom:16px;font-size:14px;color:#fbbf24;font-weight:600;}
    .pg-skip{margin-top:14px;font-size:12px;color:#475569;cursor:pointer;border:none;background:none;
        opacity:0;transition:opacity .5s;pointer-events:none;}
    .pg-skip.visible{opacity:1;pointer-events:auto;}
    </style>
    <div class="pg-card">
        <div class="pg-icon">\uD83D\uDD14</div>
        <div class="pg-title">Einen Moment noch!</div>
        <div class="pg-sub">Bevor es losgeht \u2014 aktiviere Push-Benachrichtigungen,
            damit du nichts Wichtiges verpasst.</div>
        ${days > 0 ? `<div class="pg-countdown">\uD83D\uDE80 Launch in ${days} Tagen \u2014 Sneak Peeks & Countdown direkt aufs Handy!</div>` : ''}
        <div class="pg-benefit"><span class="pg-benefit-icon">\uD83C\uDFF7\uFE0F</span>
            <span><strong>Early-Bird-Preis</strong> \u2014 Nur wer Push aktiviert hat, bekommt den exklusiven Launch-Rabatt!</span></div>
        <div class="pg-benefit"><span class="pg-benefit-icon">\uD83D\uDD12</span>
            <span><strong>Exklusive Inhalte</strong> \u2014 Behind-the-Scenes, Previews & Bonus-Material per Push</span></div>
        <div class="pg-benefit"><span class="pg-benefit-icon">\uD83D\uDCF5</span>
            <span><strong>Keine Werbung</strong> \u2014 Nur pers\u00f6nliche Updates, max. 2x pro Tag</span></div>
        <button class="pg-btn pg-btn-primary" id="pg-activate">\uD83D\uDD14 Push jetzt aktivieren</button>
        ${count > 3 ? `<div class="pg-social">\u2705 Bereits ${count} Members haben Push aktiviert</div>` : ''}
        <button class="pg-skip" id="pg-skip">\u00dcberspringen</button>
    </div>`;
    document.body.appendChild(overlay);

    // Skip-Button nach 10 Sekunden sichtbar
    setTimeout(() => {
        const skip = document.getElementById('pg-skip');
        if (skip) skip.classList.add('visible');
    }, 10000);

    document.getElementById('pg-activate').addEventListener('click', async function() {
        this.textContent = '\u23F3 Aktiviere...';
        this.disabled = true;
        const ok = await doActivatePush();
        if (ok) {
            this.textContent = '\u2705 Aktiviert!';
            setTimeout(() => overlay.remove(), 1200);
        } else {
            this.textContent = '\u274C Browser hat blockiert';
            this.disabled = false;
            const skip = document.getElementById('pg-skip');
            if (skip) skip.classList.add('visible');
        }
    });

    document.getElementById('pg-skip').addEventListener('click', () => {
        overlay.remove();
        sessionStorage.setItem('gl_push_gate_skipped', '1');
    });
}

/* ══════════════════════════════════════════════════════════
   4. AGGRESSIVE REMINDER — Banner bei jedem Login
   ══════════════════════════════════════════════════════════ */

function overrideBannerCooldown() {
    if (!PRE_LAUNCH || isPushGranted()) return;

    // Remove the 7-day cooldown — show banner every session
    const asked = localStorage.getItem('gl_push_asked');
    if (asked === 'later') {
        localStorage.removeItem('gl_push_asked');
    }

    // Override "Nein danke" to only hide for current session (not 7 days)
    const origSetItem = localStorage.setItem.bind(localStorage);
    const origLS = Storage.prototype.setItem;
    Storage.prototype.setItem = function(key, val) {
        if (key === 'gl_push_asked' && val === 'later') {
            sessionStorage.setItem('gl_push_asked_session', '1');
            return; // Don't persist to localStorage
        }
        return origLS.call(this, key, val);
    };
}

/* ══════════════════════════════════════════════════════════
   5. SOCIAL PROOF — Inject counter into existing push banner
   ══════════════════════════════════════════════════════════ */

function injectSocialProof() {
    if (!PRE_LAUNCH || isPushGranted()) return;

    const obs = new MutationObserver(async () => {
        const bar = document.getElementById('gl-push-bar');
        if (!bar || bar.dataset.socialDone) return;
        bar.dataset.socialDone = '1';

        const count = await fetchSubCount();
        if (count < 3) return;

        const days = daysUntilLaunch();
        const textEl = bar.querySelector('div[style*="flex:1"]');
        if (!textEl) return;

        // Append countdown + social proof
        const extra = document.createElement('div');
        extra.style.cssText = 'margin-top:6px;font-size:12px;opacity:.9;display:flex;flex-wrap:wrap;gap:8px;';
        let html = '';
        if (days > 0) html += `<span>\uD83D\uDE80 Launch in ${days} Tagen</span>`;
        html += `<span>\u2705 ${count} Members haben Push aktiviert</span>`;
        extra.innerHTML = html;
        textEl.appendChild(extra);
    });
    obs.observe(document.body, { childList: true, subtree: true });
}

/* ══════════════════════════════════════════════════════════
   3. DASHBOARD REMINDER — Sticky mini-bar on dashboard
   ══════════════════════════════════════════════════════════ */

function injectDashboardReminder() {
    if (!PRE_LAUNCH || isPushGranted()) return;

    const check = setInterval(() => {
        const path = location.hash?.replace('#', '') || location.pathname;
        if (!path.includes('/dashboard')) return;
        if (document.getElementById('push-dash-remind')) return;
        if (Notification.permission === 'granted') { clearInterval(check); return; }

        const bar = document.createElement('div');
        bar.id = 'push-dash-remind';
        bar.style.cssText = 'background:linear-gradient(90deg,#4f46e5,#7c3aed);color:#fff;padding:10px 16px;' +
            'display:flex;align-items:center;gap:10px;flex-wrap:wrap;border-radius:10px;margin-bottom:12px;' +
            'box-shadow:0 2px 12px rgba(79,70,229,.3);font-size:13px;';
        const days = daysUntilLaunch();
        bar.innerHTML = `<span style="font-size:18px">\uD83D\uDD14</span>
            <span style="flex:1;min-width:180px;">
                <strong>Push ist noch nicht aktiv!</strong>
                ${days > 0 ? ' Noch ' + days + ' Tage bis zum Launch.' : ''}
                Aktiviere jetzt, um den Early-Bird-Preis zu sichern.
            </span>
            <button id="push-dash-btn" style="background:#fff;color:#4f46e5;border:none;padding:8px 18px;
                border-radius:8px;font-weight:700;font-size:13px;cursor:pointer;white-space:nowrap;
                flex-shrink:0;">\uD83D\uDD14 Aktivieren</button>
            <button id="push-dash-x" style="background:none;border:none;color:rgba(255,255,255,.5);
                cursor:pointer;font-size:16px;padding:4px;">\u2715</button>`;

        const main = document.querySelector('#app-content') || document.querySelector('.dashboard-content')
            || document.querySelector('.page-content');
        if (main && main.firstChild) main.insertBefore(bar, main.firstChild);
        else { clearInterval(check); return; }

        document.getElementById('push-dash-btn').addEventListener('click', async function() {
            this.textContent = '...';
            const ok = await doActivatePush();
            if (ok) { bar.innerHTML = '<span style="padding:8px;">\u2705 Push aktiviert! Du bist dabei.</span>';
                setTimeout(() => bar.remove(), 3000); }
            else this.textContent = '\u274C Blockiert';
        });
        document.getElementById('push-dash-x').addEventListener('click', () => bar.remove());
    }, 2000);
}

/* ══════════════════════════════════════════════════════════
   INIT
   ══════════════════════════════════════════════════════════ */

function init() {
    if (!PRE_LAUNCH) return;
    if (isPushGranted()) return;

    overrideBannerCooldown();
    injectSocialProof();
    injectOnboardingGate();
    injectDashboardReminder();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => setTimeout(init, 500));
} else {
    setTimeout(init, 500);
}

})();
