/**
 * member-tutorial-video-dashboard-patch.js v1.0
 *
 * Tutorial-Video-Banner oben im Member-Feed auf /dashboard.
 * Konfiguration: SuperAdmin -> /superadmin/tutorial-videos -> page_key='/dashboard'
 * Backend:       GET /api/v1/tutorial-videos/page?page=/dashboard
 *
 * UX:
 *  - Banner erscheint nur fuer Member-Rolle und nur auf /dashboard
 *  - Einklappbar (User-State in localStorage gespeichert)
 *  - 16:9 Vimeo/Bunny iframe, lazy-loaded (erst bei Aufklappen)
 *  - Mobile-optimiert, fuegt sich oberhalb des "Neuen Beitrag erstellen"-Cards ein
 *  - Wenn kein Video gepflegt -> kein Banner (silent)
 */
(function () {
    'use strict';

    const STORAGE_KEY = 'mtv_dashboard_collapsed';
    const BANNER_ID = 'mtv-dashboard-banner';
    let injecting = false;

    function isMember() {
        return typeof State !== 'undefined' && State.user && State.user.role === 'member';
    }

    function isDashboard() {
        return location.pathname === '/dashboard' || location.pathname === '/';
    }

    function buildEmbedUrl(video) {
        if (video.video_type === 'vimeo') {
            return 'https://player.vimeo.com/video/' + video.video_id +
                   '?title=0&byline=0&portrait=0&playsinline=1';
        }
        if (video.video_type === 'bunny') {
            return 'https://iframe.mediadelivery.net/embed/' + video.video_id +
                   '?autoplay=false&loop=false&muted=false&preload=true&responsive=true';
        }
        return video.video_url || '';
    }

    function findAnchor() {
        // Einfuege-Punkte (in Praeferenz-Reihenfolge):
        //  1) Composer "Neuen Beitrag erstellen" -> davor
        //  2) Feed-Container -> als erstes Kind
        return document.querySelector('.composer-trigger, [data-composer-trigger]')
            || document.querySelector('.feed-composer')
            || document.querySelector('.community-feed')
            || document.querySelector('#community-feed')
            || document.querySelector('.feed-list');
    }

    function injectStyles() {
        if (document.getElementById('mtv-dashboard-css')) return;
        const css = document.createElement('style');
        css.id = 'mtv-dashboard-css';
        css.textContent = `
        #${BANNER_ID}{margin:0 0 14px;border-radius:12px;background:linear-gradient(135deg,#eef2ff,#dbeafe);
            border:1px solid #c7d2fe;overflow:hidden;animation:mtvIn .25s ease}
        #${BANNER_ID}.mtv-dark{background:linear-gradient(135deg,#1e293b,#0f172a);border-color:#334155}
        @keyframes mtvIn{from{opacity:0;transform:translateY(-4px)}to{opacity:1;transform:translateY(0)}}
        #${BANNER_ID} .mtv-head{display:flex;align-items:center;gap:10px;padding:11px 14px;cursor:pointer;
            user-select:none}
        #${BANNER_ID} .mtv-icon{width:30px;height:30px;border-radius:50%;background:#1E40AF;color:#fff;
            display:flex;align-items:center;justify-content:center;flex-shrink:0;font-size:14px}
        #${BANNER_ID} .mtv-text{flex:1;min-width:0}
        #${BANNER_ID} .mtv-title{font-weight:700;font-size:14px;color:#0f172a;line-height:1.3}
        #${BANNER_ID}.mtv-dark .mtv-title{color:#f1f5f9}
        #${BANNER_ID} .mtv-sub{font-size:12px;color:#64748b;margin-top:2px}
        #${BANNER_ID}.mtv-dark .mtv-sub{color:#94a3b8}
        #${BANNER_ID} .mtv-toggle{flex-shrink:0;background:none;border:0;color:#1E40AF;font-size:13px;
            font-weight:600;cursor:pointer;padding:6px 10px;border-radius:8px;transition:background .15s}
        #${BANNER_ID} .mtv-toggle:hover{background:rgba(30,64,175,.08)}
        #${BANNER_ID}.mtv-dark .mtv-toggle{color:#93c5fd}
        #${BANNER_ID} .mtv-toggle svg{width:14px;height:14px;vertical-align:middle;transition:transform .2s}
        #${BANNER_ID}.mtv-open .mtv-toggle svg{transform:rotate(180deg)}
        #${BANNER_ID} .mtv-body{display:none;padding:0 14px 14px;background:#fff}
        #${BANNER_ID}.mtv-dark .mtv-body{background:#0f172a}
        #${BANNER_ID}.mtv-open .mtv-body{display:block}
        #${BANNER_ID} .mtv-video{position:relative;width:100%;background:#000;aspect-ratio:16/9;
            border-radius:8px;overflow:hidden;margin-top:12px}
        #${BANNER_ID} .mtv-video iframe{position:absolute;inset:0;width:100%;height:100%;border:0}
        #${BANNER_ID} .mtv-desc{font-size:13px;color:#475569;margin-top:10px;line-height:1.5}
        #${BANNER_ID}.mtv-dark .mtv-desc{color:#cbd5e1}
        @media(max-width:640px){
            #${BANNER_ID}{margin:0 0 12px;border-radius:10px}
            #${BANNER_ID} .mtv-head{padding:10px 12px}
            #${BANNER_ID} .mtv-title{font-size:13px}
            #${BANNER_ID} .mtv-sub{font-size:11px}
            #${BANNER_ID} .mtv-toggle{font-size:12px;padding:5px 8px}
            #${BANNER_ID} .mtv-body{padding:0 10px 10px}
        }`;
        document.head.appendChild(css);
    }

    function render(video, anchor) {
        if (document.getElementById(BANNER_ID)) return;

        const wrap = document.createElement('div');
        wrap.id = BANNER_ID;
        if (document.documentElement.classList.contains('dark') ||
            document.body.classList.contains('dark')) {
            wrap.classList.add('mtv-dark');
        }

        const collapsed = localStorage.getItem(STORAGE_KEY) === '1';
        if (!collapsed) wrap.classList.add('mtv-open');

        const title = (video.title || 'So funktioniert deine Community').replace(/[<>]/g, '');
        const desc  = (video.description || '').replace(/[<>]/g, '');
        const embed = buildEmbedUrl(video);

        wrap.innerHTML = `
            <div class="mtv-head" role="button" aria-expanded="${collapsed ? 'false' : 'true'}">
                <div class="mtv-icon" aria-hidden="true">▶</div>
                <div class="mtv-text">
                    <div class="mtv-title">${title}</div>
                    <div class="mtv-sub">Kurz-Tutorial — so nutzt du die Community</div>
                </div>
                <button class="mtv-toggle" type="button">
                    <span class="mtv-toggle-label">${collapsed ? 'Ansehen' : 'Einklappen'}</span>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                        <polyline points="6 9 12 15 18 9"></polyline>
                    </svg>
                </button>
            </div>
            <div class="mtv-body">
                <div class="mtv-video">
                    <iframe data-mtv-src="${embed}"
                        allow="autoplay; fullscreen; picture-in-picture"
                        allowfullscreen loading="lazy"></iframe>
                </div>
                ${desc ? `<div class="mtv-desc">${desc}</div>` : ''}
            </div>
        `;

        anchor.parentNode.insertBefore(wrap, anchor);

        // Lazy-load iframe-src nur wenn aufgeklappt
        const iframe = wrap.querySelector('iframe[data-mtv-src]');
        const lazyLoad = () => {
            if (iframe && !iframe.src && wrap.classList.contains('mtv-open')) {
                iframe.src = iframe.dataset.mtvSrc;
            }
        };
        lazyLoad();

        const head   = wrap.querySelector('.mtv-head');
        const toggle = wrap.querySelector('.mtv-toggle');
        const label  = wrap.querySelector('.mtv-toggle-label');

        const toggleFn = (e) => {
            e.preventDefault();
            e.stopPropagation();
            const open = wrap.classList.toggle('mtv-open');
            head.setAttribute('aria-expanded', open ? 'true' : 'false');
            label.textContent = open ? 'Einklappen' : 'Ansehen';
            localStorage.setItem(STORAGE_KEY, open ? '0' : '1');
            lazyLoad();
        };

        head.addEventListener('click', toggleFn);
        toggle.addEventListener('click', toggleFn);
    }

    async function tryInject() {
        if (injecting) return;
        if (!isMember() || !isDashboard()) return;
        if (document.getElementById(BANNER_ID)) return;
        if (!window.API || typeof window.API.get !== 'function') return;

        const anchor = findAnchor();
        if (!anchor) return;

        injecting = true;
        try {
            const res = await window.API.get('/tutorial-videos/page?page=/dashboard');
            const video = res && res.video;
            if (!video) return;
            injectStyles();
            render(video, anchor);
        } catch (e) {
            // silent — naechster Page-Load probiert es erneut
        } finally {
            injecting = false;
        }
    }

    function startObserver() {
        const target = document.getElementById('page-content') || document.body;
        if (target.dataset.mtvObserverAttached === '1') return;
        target.dataset.mtvObserverAttached = '1';
        const obs = new MutationObserver(() => {
            clearTimeout(target._mtvDebounce);
            target._mtvDebounce = setTimeout(tryInject, 300);
        });
        obs.observe(target, { childList: true, subtree: true });
    }

    function boot() {
        let tries = 0;
        const iv = setInterval(() => {
            tries++;
            if (isMember() && window.API) {
                clearInterval(iv);
                startObserver();
                // Gestaffelte initiale Versuche fuer langsam rendernde Pages
                [200, 800, 2000].forEach(d => setTimeout(tryInject, d));
                return;
            }
            if (tries >= 60) clearInterval(iv); // 30s max
        }, 500);

        window.addEventListener('popstate', () => setTimeout(tryInject, 250));
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }

    window.__memberTutorialDashboardLoaded = '1.0';
})();
