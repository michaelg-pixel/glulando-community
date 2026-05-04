/**
 * admin-welcome-popup.js v1.0
 *
 * Einmaliges Welcome-Tutorial-Video als nicht-schliessbares Modal beim
 * ersten Login eines neuen Admins (DS24-Kunde nach Kauf).
 *
 * Konfiguration: SuperAdmin -> /superadmin/tutorial-videos -> page_key='welcome_popup'
 * Backend:       WelcomePopupController (welcome_seen Flag in users-Tabelle)
 *
 * UX:
 *  - Modal erscheint vor allem anderen Content, mittig, ueberdeckt komplett
 *  - Kein Schliessen-X, kein Backdrop-Click, ESC blockiert
 *  - Video startet automatisch (Vimeo oder Bunny iframe)
 *  - "Weiter"-Button erst aktiv wenn Video durch ist (oder nach 90s Fallback)
 *  - Mobile-optimiert (16:9, full-width)
 */
(function () {
    'use strict';

    let shown = false;

    function isAdmin() {
        return typeof State !== 'undefined' && State.user && State.user.role === 'admin';
    }

    async function tryShow() {
        if (shown) return;
        if (!isAdmin()) return;
        if (!window.API || typeof window.API.get !== 'function') return;

        let res;
        try {
            res = await window.API.get('/admin/welcome-popup');
        } catch (e) {
            return; // still silent — auf naechsten Page-Load probieren
        }

        if (!res || !res.show || !res.video) return;
        shown = true;
        renderModal(res.video);
    }

    function buildEmbedUrl(video) {
        if (video.video_type === 'vimeo') {
            // video_id ist die reine Vimeo-ID
            return `https://player.vimeo.com/video/${video.video_id}?autoplay=1&playsinline=1&title=0&byline=0&portrait=0`;
        }
        if (video.video_type === 'bunny') {
            // video_id Format "{LIB_ID}/{GUID}"
            return `https://iframe.mediadelivery.net/embed/${video.video_id}?autoplay=true&loop=false&muted=false&preload=true&responsive=true`;
        }
        return video.video_url || '';
    }

    function renderModal(video) {
        // Bestehendes Modal entfernen, falls vorhanden
        const existing = document.getElementById('welcome-popup-modal');
        if (existing) existing.remove();

        const overlay = document.createElement('div');
        overlay.id = 'welcome-popup-modal';
        overlay.setAttribute('role', 'dialog');
        overlay.setAttribute('aria-modal', 'true');
        overlay.setAttribute('aria-labelledby', 'welcome-popup-title');

        const title = (video.title || 'Willkommen bei Glulando').replace(/[<>]/g, '');
        const desc  = (video.description || '').replace(/[<>]/g, '');
        const embed = buildEmbedUrl(video);

        overlay.innerHTML = `
          <style>
            #welcome-popup-modal{position:fixed;inset:0;z-index:99999;display:flex;align-items:center;justify-content:center;background:rgba(15,23,42,.92);backdrop-filter:blur(6px);padding:16px;animation:wpFade .3s ease}
            @keyframes wpFade{from{opacity:0}to{opacity:1}}
            #welcome-popup-modal .wp-card{background:#fff;border-radius:16px;max-width:880px;width:100%;max-height:96vh;overflow:hidden;box-shadow:0 25px 60px rgba(0,0,0,.4);display:flex;flex-direction:column}
            #welcome-popup-modal .wp-head{padding:18px 22px 12px;border-bottom:1px solid #e5e7eb}
            #welcome-popup-modal .wp-head h2{margin:0;font-size:18px;font-weight:700;color:#0f172a;line-height:1.3}
            #welcome-popup-modal .wp-head p{margin:6px 0 0;font-size:14px;color:#64748b;line-height:1.5}
            #welcome-popup-modal .wp-video{position:relative;width:100%;background:#000;aspect-ratio:16/9}
            #welcome-popup-modal .wp-video iframe{position:absolute;inset:0;width:100%;height:100%;border:0}
            #welcome-popup-modal .wp-foot{padding:14px 22px;display:flex;align-items:center;justify-content:space-between;gap:12px;border-top:1px solid #e5e7eb;background:#f8fafc}
            #welcome-popup-modal .wp-hint{font-size:12px;color:#64748b}
            #welcome-popup-modal .wp-btn{appearance:none;border:0;border-radius:10px;padding:11px 22px;font-weight:600;font-size:14px;cursor:pointer;transition:all .2s}
            #welcome-popup-modal .wp-btn[disabled]{background:#e2e8f0;color:#94a3b8;cursor:not-allowed}
            #welcome-popup-modal .wp-btn:not([disabled]){background:linear-gradient(135deg,#1E40AF,#3b82f6);color:#fff;box-shadow:0 4px 12px rgba(30,64,175,.35)}
            #welcome-popup-modal .wp-btn:not([disabled]):hover{transform:translateY(-1px);box-shadow:0 6px 16px rgba(30,64,175,.45)}
            @media (max-width:640px){
              #welcome-popup-modal{padding:0;align-items:stretch}
              #welcome-popup-modal .wp-card{border-radius:0;max-width:100%;max-height:100vh;height:100%}
              #welcome-popup-modal .wp-head{padding:14px 16px 10px}
              #welcome-popup-modal .wp-head h2{font-size:16px}
              #welcome-popup-modal .wp-head p{font-size:13px}
              #welcome-popup-modal .wp-foot{padding:12px 16px;flex-direction:column;align-items:stretch}
              #welcome-popup-modal .wp-btn{width:100%;padding:13px 22px}
              #welcome-popup-modal .wp-hint{text-align:center}
            }
          </style>
          <div class="wp-card">
            <div class="wp-head">
              <h2 id="welcome-popup-title">${title}</h2>
              ${desc ? `<p>${desc}</p>` : ''}
            </div>
            <div class="wp-video">
              <iframe id="wp-iframe" src="${embed}" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen></iframe>
            </div>
            <div class="wp-foot">
              <span class="wp-hint" id="wp-hint">⏳ Bitte schau dir das Video bis zum Ende an</span>
              <button id="wp-continue" class="wp-btn" disabled>Weiter</button>
            </div>
          </div>
        `;

        document.body.appendChild(overlay);
        document.body.style.overflow = 'hidden';

        // ESC blockieren so lange Modal sichtbar
        const blockEsc = (e) => { if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); } };
        document.addEventListener('keydown', blockEsc, true);

        const btn  = overlay.querySelector('#wp-continue');
        const hint = overlay.querySelector('#wp-hint');

        const enableBtn = () => {
            if (!btn.disabled) return;
            btn.disabled = false;
            hint.textContent = '✅ Du kannst jetzt fortfahren';
        };

        // 1) Vimeo Player API: 'ended'-Event
        if (video.video_type === 'vimeo') {
            const ensureVimeoSdk = (cb) => {
                if (window.Vimeo && window.Vimeo.Player) return cb();
                const s = document.createElement('script');
                s.src = 'https://player.vimeo.com/api/player.js';
                s.onload = cb;
                s.onerror = () => {}; // Fallback uebernimmt
                document.head.appendChild(s);
            };
            ensureVimeoSdk(() => {
                try {
                    const player = new window.Vimeo.Player(overlay.querySelector('#wp-iframe'));
                    player.on('ended', enableBtn);
                } catch (e) { /* Fallback uebernimmt */ }
            });
        }

        // 2) Bunny: postMessage Event 'ended'
        if (video.video_type === 'bunny') {
            window.addEventListener('message', (ev) => {
                if (!ev || !ev.data) return;
                const d = typeof ev.data === 'string' ? (() => { try { return JSON.parse(ev.data); } catch(e){ return null; }})() : ev.data;
                if (!d) return;
                const evt = (d.event || d.type || '').toString().toLowerCase();
                if (evt.includes('end')) enableBtn();
            });
        }

        // 3) Fallback: nach 90s Button auf jeden Fall freischalten
        setTimeout(enableBtn, 90000);

        // Continue-Click: markieren + schliessen
        btn.addEventListener('click', async () => {
            btn.disabled = true;
            try {
                if (window.API && typeof window.API.post === 'function') {
                    await window.API.post('/admin/welcome-popup/seen', {});
                }
            } catch (e) { /* trotzdem schliessen */ }
            document.removeEventListener('keydown', blockEsc, true);
            document.body.style.overflow = '';
            overlay.remove();
        });
    }

    // Boot — wartet auf State.user und ruft tryShow() einmalig auf
    function boot() {
        let tries = 0;
        const iv = setInterval(() => {
            tries++;
            if (isAdmin() && window.API) {
                clearInterval(iv);
                tryShow();
                return;
            }
            if (tries >= 60) clearInterval(iv); // 30s max
        }, 500);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }

    window.__welcomePopupLoaded = '1.0';
})();
