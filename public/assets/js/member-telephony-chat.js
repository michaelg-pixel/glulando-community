/**
 * member-telephony-chat.js — 📞 Button im Chat v1.1
 * v1.1: Retell Web SDK dynamisch laden + verbesserte Error-Handling
 * v1.0: Injiziert Telefon-Button in chat-v2.js Input-Bar
 * Flow: Consent-Check → Credit-Check → WebRTC Call via Retell SDK
 */

window.TelephonyChat = (() => {
    const API_BASE = '/api/v1/telephony';
    let isInCall = false;
    let retellClient = null;
    let sdkLoaded = false;
    let sdkLoading = false;

    async function api(method, path, body) {
        const opts = { method, headers: { 'Content-Type': 'application/json' } };
        const token = localStorage.getItem('gl_token') || localStorage.getItem('token');
        if (token) opts.headers['Authorization'] = 'Bearer ' + token;
        if (body) opts.body = JSON.stringify(body);
        const r = await fetch(API_BASE + path, opts);
        return r.json();
    }

    // v1.1: Retell Web SDK lazy-load
    function loadRetellSDK() {
        if (sdkLoaded || sdkLoading) return Promise.resolve(sdkLoaded);
        sdkLoading = true;
        return new Promise((resolve) => {
            const s = document.createElement('script');
            s.src = 'https://cdn.retellai.com/retell-web-client/1.x/retell-web-client.min.js';
            s.async = true;
            s.onload = () => { sdkLoaded = true; sdkLoading = false; resolve(true); };
            s.onerror = () => {
                sdkLoading = false;
                console.warn('Retell SDK konnte nicht geladen werden');
                resolve(false);
            };
            document.head.appendChild(s);
        });
    }

    function injectPhoneButton() {
        const bar = document.querySelector('.chat-input-bar');
        if (!bar || bar.querySelector('#chat-phone-btn')) return;

        const btn = document.createElement('button');
        btn.id = 'chat-phone-btn';
        btn.className = 'btn btn-ghost';
        btn.title = 'KI-Coach anrufen';
        btn.style.cssText = 'padding:8px;flex-shrink:0;font-size:18px;position:relative;';
        btn.innerHTML = '📞';
        const textarea = bar.querySelector('textarea, .form-input');
        if (textarea) bar.insertBefore(btn, textarea);
        else bar.prepend(btn);

        btn.addEventListener('click', handlePhoneClick);

        // v1.1: SDK im Hintergrund vorladen wenn Button sichtbar
        loadRetellSDK();
    }

    async function handlePhoneClick() {
        if (isInCall) { endCall(); return; }

        // 1. Consent check
        const consents = await api('GET', '/consents');
        const list = consents?.data?.consents || [];
        const hasInbound = list.find(c => c.consent_type === 'inbound_calls' && c.granted);

        if (!hasInbound) {
            showConsentDialog();
            return;
        }

        startCall();
    }

    function showConsentDialog() {
        if (document.getElementById('tc-call-dialog')) return;
        const overlay = document.createElement('div');
        overlay.id = 'tc-call-dialog';
        overlay.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;display:flex;align-items:center;justify-content:center;padding:1rem;';
        overlay.innerHTML = `
        <div style="background:var(--bg-card,#fff);border-radius:16px;padding:1.5rem;max-width:400px;width:100%;box-shadow:0 20px 60px rgba(0,0,0,.2);">
            <h3 style="margin:0 0 .5rem;font-size:1.1rem;">📞 KI-Telefonie aktivieren</h3>
            <p style="font-size:.85rem;color:var(--text-secondary,#666);margin:0 0 1rem;">
                Um den KI-Coach per Telefon zu erreichen, benötigen wir deine Einwilligung.
                Der Anruf kostet <strong>4 Credits/Min</strong>. Du kannst die Einwilligung jederzeit widerrufen.
            </p>
            <label style="display:flex;align-items:flex-start;gap:.5rem;margin-bottom:1rem;cursor:pointer;font-size:.85rem;">
                <input type="checkbox" id="tc-consent-check" style="margin-top:3px;accent-color:var(--primary);">
                <span>Ich willige ein, dass eine KI mich anruft. Dieser Anruf wird <strong>nicht aufgezeichnet</strong>, sofern ich das nicht separat aktiviere. <em>(Art. 6 Abs. 1 lit. a DSGVO)</em></span>
            </label>
            <div style="display:flex;gap:.5rem;justify-content:flex-end;">
                <button class="btn btn-ghost btn-sm" id="tc-cancel">Abbrechen</button>
                <button class="btn btn-primary btn-sm" id="tc-accept" disabled>Zustimmen & Anrufen</button>
            </div>
        </div>`;
        document.body.appendChild(overlay);

        document.getElementById('tc-cancel').onclick = () => overlay.remove();
        overlay.addEventListener('click', (e) => { if (e.target === overlay) overlay.remove(); });

        const check = document.getElementById('tc-consent-check');
        const acceptBtn = document.getElementById('tc-accept');
        check.onchange = () => { acceptBtn.disabled = !check.checked; };
        acceptBtn.onclick = async () => {
            acceptBtn.disabled = true;
            acceptBtn.textContent = 'Wird gespeichert…';
            await api('POST', '/consents', { consent_type: 'inbound_calls', granted: true });
            overlay.remove();
            startCall();
        };
    }

    async function startCall() {
        const btn = document.getElementById('chat-phone-btn');
        if (!btn) return;
        btn.innerHTML = '⏳';
        btn.disabled = true;

        // v1.1: SDK sicherstellen
        await loadRetellSDK();

        const res = await api('POST', '/call');
        if (res?.error || !res?.data?.call_id) {
            btn.innerHTML = '📞';
            btn.disabled = false;
            const msg = res?.message || 'Anruf fehlgeschlagen';
            if (window.Toast) Toast.error(msg);
            else alert(msg);
            return;
        }

        isInCall = true;
        btn.innerHTML = '🔴';
        btn.disabled = false;
        btn.title = 'Anruf beenden';
        btn.classList.add('tc-calling');

        showCallUI(res.data);

        // v1.1: Retell WebRTC mit geladenem SDK
        if (window.RetellWebClient && res.data.access_token) {
            try {
                retellClient = new RetellWebClient();
                await retellClient.startCall({ accessToken: res.data.access_token });
                retellClient.on('call_ended', () => endCall());
                retellClient.on('error', (err) => {
                    console.warn('Retell error:', err);
                    endCall();
                });
            } catch (e) {
                console.warn('Retell SDK:', e);
                if (window.Toast) Toast.error('WebRTC-Verbindung fehlgeschlagen');
            }
        }
    }

    function showCallUI(data) {
        if (document.getElementById('tc-call-bar')) return;
        const bar = document.createElement('div');
        bar.id = 'tc-call-bar';
        bar.style.cssText = `position:fixed;bottom:80px;left:50%;transform:translateX(-50%);
            background:var(--primary,#6366f1);color:#fff;padding:.6rem 1.25rem;border-radius:999px;
            display:flex;align-items:center;gap:.75rem;z-index:9998;box-shadow:0 4px 20px rgba(99,102,241,.4);
            font-size:.85rem;animation:tcSlideUp .3s ease;max-width:90vw;`;
        bar.innerHTML = `
            <span class="tc-pulse-dot"></span>
            <span id="tc-call-timer">00:00</span>
            <span style="opacity:.7;">· ${data.credits_used || 4} Cr/Min</span>
            <button onclick="TelephonyChat.endCall()" style="background:rgba(255,255,255,.2);border:none;color:#fff;
                padding:4px 12px;border-radius:999px;cursor:pointer;font-size:.8rem;">Auflegen</button>`;
        document.body.appendChild(bar);

        let sec = 0;
        bar._timer = setInterval(() => {
            sec++;
            const m = String(Math.floor(sec/60)).padStart(2,'0');
            const s = String(sec%60).padStart(2,'0');
            const timerEl = document.getElementById('tc-call-timer');
            if (timerEl) timerEl.textContent = `${m}:${s}`;
        }, 1000);
    }

    function endCall() {
        isInCall = false;
        if (retellClient) { try { retellClient.stopCall(); } catch(e){} retellClient = null; }
        const btn = document.getElementById('chat-phone-btn');
        if (btn) { btn.innerHTML = '📞'; btn.title = 'KI-Coach anrufen'; btn.classList.remove('tc-calling'); }
        const bar = document.getElementById('tc-call-bar');
        if (bar) { clearInterval(bar._timer); bar.remove(); }
        if (window.Toast) Toast.success('Anruf beendet');
    }

    function injectStyles() {
        if (document.getElementById('tc-chat-styles')) return;
        const s = document.createElement('style');
        s.id = 'tc-chat-styles';
        s.textContent = `
        .tc-calling{animation:tcPulse 1.5s infinite}
        @keyframes tcPulse{0%,100%{transform:scale(1)}50%{transform:scale(1.15)}}
        @keyframes tcSlideUp{from{opacity:0;transform:translateX(-50%) translateY(20px)}to{opacity:1;transform:translateX(-50%) translateY(0)}}
        .tc-pulse-dot{width:8px;height:8px;background:#4ade80;border-radius:50%;animation:tcDot 1s infinite}
        @keyframes tcDot{0%,100%{opacity:1}50%{opacity:.3}}
        `;
        document.head.appendChild(s);
    }

    function observe() {
        const observer = new MutationObserver(() => {
            if (document.querySelector('.chat-input-bar') && !document.getElementById('chat-phone-btn')) {
                injectPhoneButton();
            }
        });
        observer.observe(document.body, { childList: true, subtree: true });
        if (document.querySelector('.chat-input-bar')) injectPhoneButton();
    }

    injectStyles();
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', observe);
    } else {
        observe();
    }

    return { endCall, injectPhoneButton };
})();
