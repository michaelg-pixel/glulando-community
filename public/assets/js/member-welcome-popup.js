/**
 * member-welcome-popup.js v1.1 (13.06.2026)
 *
 * v1.1: Robusteres Triggering. Statt nur EINMAL beim Boot zu pruefen, haengt
 *       sich das Skript zusaetzlich in Router.resolve ein und prueft bei JEDER
 *       SPA-Navigation, ob ein frisch eingeloggter Member das Popup noch sehen
 *       muss. Behebt: beim ersten Login (direkt nach E-Mail-Verify) war
 *       State.user beim Boot noch leer -> Popup kam nie. Mehrfachausloesung
 *       durch Flags verhindert.
 *
 * Einmaliges Begruessungs-Video-Modal beim ersten Login eines MEMBERS
 * (role member|free). Admins/Superadmins sehen es NIE.
 * Backend liefert show:false fuer fremde Tenants -> Popup nur in der
 * Plattform-Community (community.glulando.de).
 *
 * Backend:  MemberWelcomePopupController
 *   GET  /api/v1/member/welcome-popup       -> { show, video }
 *   POST /api/v1/member/welcome-popup/seen  -> member_welcome_seen = 1
 * Video pflegbar: SuperAdmin -> /superadmin/tutorial-videos -> page_key='welcome_member'
 */
(function () {
    'use strict';

    let shown = false;     // Modal aktuell offen / schon angezeigt
    let checking = false;  // laufender API-Check (verhindert Doppelabfrage)
    let done = false;      // fertig (gesehen / kein Video / fremder Tenant) -> nie mehr fragen

    function isMember() {
        const role = (typeof State !== 'undefined' && State.user && State.user.role) || '';
        return role === 'member' || role === 'free';
    }

    async function tryShow() {
        if (shown || done || checking) return;
        if (!isMember()) return;
        if (!window.API || typeof window.API.get !== 'function') return;

        checking = true;
        let res;
        try {
            res = await window.API.get('/member/welcome-popup');
        } catch (e) {
            checking = false;
            return; // still silent — naechste Navigation probiert erneut
        }
        checking = false;

        // Server sagt definitiv "nein" (gesehen / kein Video / fremder Tenant)
        // -> nicht weiter pollen.
        if (!res || res.show !== true || !res.video) {
            done = true;
            return;
        }

        shown = true;
        renderModal(res.video);
    }

    function buildEmbedUrl(video) {
        if (video.video_type === 'vimeo') {
            return `https://player.vimeo.com/video/${video.video_id}?autoplay=1&playsinline=1&title=0&byline=0&portrait=0`;
        }
        if (video.video_type === 'bunny') {
            // video_id Format "{LIB_ID}/{GUID}"
            return `https://iframe.mediadelivery.net/embed/${video.video_id}?autoplay=true&loop=false&muted=false&preload=true&responsive=true`;
        }
        return video.video_url || '';
    }

    function goToFeed() {
        try {
            if (typeof Router !== 'undefined' && typeof Router.navigate === 'function') {
                Router.navigate('/feed');
                return;
            }
        } catch (e) { /* fallthrough */ }
        window.location.href = '/feed';
    }

    function renderModal(video) {
        const existing = document.getElementById('member-welcome-modal');
        if (existing) existing.remove();

        const overlay = document.createElement('div');
        overlay.id = 'member-welcome-modal';
        overlay.setAttribute('role', 'dialog');
        overlay.setAttribute('aria-modal', 'true');
        overlay.setAttribute('aria-labelledby', 'mw-title');

        const title = (video.title || 'Willkommen in der Community!').replace(/[<>]/g, '');
        const desc  = (video.description || '').replace(/[<>]/g, '');
        const embed = buildEmbedUrl(video);

        overlay.innerHTML = `
          <style>
            #member-welcome-modal{position:fixed;inset:0;z-index:99999;display:flex;align-items:center;justify-content:center;background:rgba(15,23,42,.92);backdrop-filter:blur(6px);padding:16px;animation:mwFade .3s ease}
            @keyframes mwFade{from{opacity:0}to{opacity:1}}
            #member-welcome-modal .mw-card{background:#fff;border-radius:16px;max-width:880px;width:100%;max-height:96vh;overflow:hidden;box-shadow:0 25px 60px rgba(0,0,0,.4);display:flex;flex-direction:column}
            #member-welcome-modal .mw-head{padding:18px 22px 12px;border-bottom:1px solid #e5e7eb}
            #member-welcome-modal .mw-head h2{margin:0;font-size:18px;font-weight:700;color:#0f172a;line-height:1.3}
            #member-welcome-modal .mw-head p{margin:6px 0 0;font-size:14px;color:#64748b;line-height:1.5}
            #member-welcome-modal .mw-video{position:relative;width:100%;background:#000;aspect-ratio:16/9}
            #member-welcome-modal .mw-video iframe{position:absolute;inset:0;width:100%;height:100%;border:0}
            #member-welcome-modal .mw-foot{padding:14px 22px;display:flex;align-items:center;justify-content:space-between;gap:12px;border-top:1px solid #e5e7eb;background:#f8fafc}
            #member-welcome-modal .mw-hint{font-size:12px;color:#64748b}
            #member-welcome-modal .mw-btn{appearance:none;border:0;border-radius:10px;padding:11px 22px;font-weight:600;font-size:14px;cursor:pointer;transition:all .2s}
            #member-welcome-modal .mw-btn[disabled]{background:#e2e8f0;color:#94a3b8;cursor:not-allowed}
            #member-welcome-modal .mw-btn:not([disabled]){background:linear-gradient(135deg,#059669,#10b981);color:#fff;box-shadow:0 4px 12px rgba(16,185,129,.35)}
            #member-welcome-modal .mw-btn:not([disabled]):hover{transform:translateY(-1px);box-shadow:0 6px 16px rgba(16,185,129,.45)}
            @media (max-width:640px){
              #member-welcome-modal{padding:0;align-items:stretch}
              #member-welcome-modal .mw-card{border-radius:0;max-width:100%;max-height:100vh;height:100%}
              #member-welcome-modal .mw-head{padding:14px 16px 10px}
              #member-welcome-modal .mw-head h2{font-size:16px}
              #member-welcome-modal .mw-head p{font-size:13px}
              #member-welcome-modal .mw-foot{padding:12px 16px;flex-direction:column;align-items:stretch}
              #member-welcome-modal .mw-btn{width:100%;padding:13px 22px}
              #member-welcome-modal .mw-hint{text-align:center}
            }
          </style>
          <div class="mw-card">
            <div class="mw-head">
              <h2 id="mw-title">${title}</h2>
              ${desc ? `<p>${desc}</p>` : ''}
            </div>
            <div class="mw-video">
              <iframe id="mw-iframe" src="${embed}" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen></iframe>
            </div>
            <div class="mw-foot">
              <span class="mw-hint" id="mw-hint">⏳ Bitte schau dir das Video bis zum Ende an</span>
              <button id="mw-continue" class="mw-btn" disabled>Stell deine erste Frage im Feed →</button>
            </div>
          </div>
        `;

        document.body.appendChild(overlay);
        document.body.style.overflow = 'hidden';

        const blockEsc = (e) => { if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); } };
        document.addEventListener('keydown', blockEsc, true);

        const btn  = overlay.querySelector('#mw-continue');
        const hint = overlay.querySelector('#mw-hint');

        const enableBtn = () => {
            if (!btn.disabled) return;
            btn.disabled = false;
            hint.textContent = '✅ Los geht\'s — stell jetzt deine erste Frage!';
        };

        // 1) Vimeo Player API: 'ended'
        if (video.video_type === 'vimeo') {
            const ensureVimeoSdk = (cb) => {
                if (window.Vimeo && window.Vimeo.Player) return cb();
                const s = document.createElement('script');
                s.src = 'https://player.vimeo.com/api/player.js';
                s.onload = cb;
                s.onerror = () => {};
                document.head.appendChild(s);
            };
            ensureVimeoSdk(() => {
                try {
                    const player = new window.Vimeo.Player(overlay.querySelector('#mw-iframe'));
                    player.on('ended', enableBtn);
                } catch (e) { /* Fallback uebernimmt */ }
            });
        }

        // 2) Bunny: postMessage 'ended'
        if (video.video_type === 'bunny') {
            window.addEventListener('message', (ev) => {
                if (!ev || !ev.data) return;
                const d = typeof ev.data === 'string' ? (() => { try { return JSON.parse(ev.data); } catch(e){ return null; }})() : ev.data;
                if (!d) return;
                const evt = (d.event || d.type || '').toString().toLowerCase();
                if (evt.includes('end')) enableBtn();
            });
        }

        // 3) Fallback: nach 90s freischalten
        setTimeout(enableBtn, 90000);

        // CTA-Klick: als gesehen markieren -> schliessen fuer immer -> Feed
        btn.addEventListener('click', async () => {
            btn.disabled = true;
            done = true;
            try {
                if (window.API && typeof window.API.post === 'function') {
                    await window.API.post('/member/welcome-popup/seen', {});
                }
            } catch (e) { /* trotzdem schliessen */ }
            document.removeEventListener('keydown', blockEsc, true);
            document.body.style.overflow = '';
            overlay.remove();
            goToFeed();
        });
    }

    // --- Trigger 1: Boot-Polling (deckt normalen Login / Reload ab) ---
    function boot() {
        let tries = 0;
        const iv = setInterval(() => {
            tries++;
            if (done || shown) { clearInterval(iv); return; }
            if (isMember() && window.API) {
                clearInterval(iv);
                tryShow();
                return;
            }
            if (tries >= 120) clearInterval(iv); // 60s max
        }, 500);
    }

    // --- Trigger 2: bei JEDER SPA-Navigation erneut pruefen ---
    // Deckt den Fall ab, dass der Login NACH dem Boot passiert (Verify-Flow):
    // sobald der eingeloggte Member irgendwohin navigiert, greift der Check.
    function hookRouter() {
        if (typeof Router === 'undefined' || typeof Router.resolve !== 'function') {
            // Router noch nicht da -> spaeter erneut versuchen
            setTimeout(hookRouter, 500);
            return;
        }
        if (Router.__mwHooked) return;
        Router.__mwHooked = true;
        const orig = Router.resolve;
        Router.resolve = async function () {
            const r = await orig.apply(this, arguments);
            if (!done && !shown) setTimeout(tryShow, 400);
            return r;
        };
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => { boot(); hookRouter(); });
    } else {
        boot();
        hookRouter();
    }

    window.__memberWelcomePopupLoaded = '1.1';
})();
