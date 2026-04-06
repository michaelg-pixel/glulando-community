/**
 * glulando — Member Community Discover Overlay v1.1
 * v1.1: i18n DE/EN — Sprache kommt aus API-Response (webapps.language)
 * Trigger: Automatisch 3s nach erstem Dashboard-Load fuer neue User.
 */
(function() {
    'use strict';

    const KEY = 'gl_discover_shown';
    const DELAY_MS = 3000;
    let overlay = null;

    const I18N = {
        de: {
            title: 'Entdecke Communities f\u00fcr dich',
            sub: 'Basierend auf deinen Interessen \u2014 mit einem Klick beitreten.',
            joinAll: 'Alle beitreten',
            later: 'Sp\u00e4ter',
            join: 'Beitreten',
            joining: 'Wird beigetreten...',
            joined: 'beigetreten!',
            footer: 'Kostenlos & jederzeit wieder verlassen',
            error: 'Fehler',
            member: 'Member',
            members: 'Members'
        },
        en: {
            title: 'Discover communities for you',
            sub: 'Based on your interests \u2014 join with one click.',
            joinAll: 'Join all',
            later: 'Maybe later',
            join: 'Join',
            joining: 'Joining...',
            joined: 'joined!',
            footer: 'Free & you can leave anytime',
            error: 'Error',
            member: 'Member',
            members: 'Members'
        }
    };

    function getLang() { return window.GL_LANG || 'de'; }
    function t(key) { const l = getLang(); return (I18N[l] || I18N.en)[key] || (I18N.en)[key] || key; }

    function shouldShow() {
        if (sessionStorage.getItem(KEY)) return false;
        const role = window.GL_USER?.role || '';
        if (role === 'admin' || role === 'superadmin') return false;
        const created = window.GL_USER?.created_at;
        if (!created) return false;
        const ageH = (Date.now() - new Date(created).getTime()) / 3600000;
        return ageH < 48;
    }

    function init() {
        if (!shouldShow()) {
            if (location.hash === '#discover-communities') showOverlay();
            return;
        }
        setTimeout(showOverlay, DELAY_MS);
    }

    async function showOverlay() {
        sessionStorage.setItem(KEY, '1');
        try {
            const res = await API.get('/api/v1/cross-community/recommendations');
            const recs = res?.data?.recommendations || [];
            if (recs.length === 0) return;
            // Sprache aus API-Response setzen
            if (res?.data?.lang) window.GL_LANG = res.data.lang;
            renderOverlay(recs);
        } catch (e) {
            console.warn('[Discover] Fehler:', e);
        }
    }

    function renderOverlay(recs) {
        overlay = document.createElement('div');
        overlay.id = 'gl-discover-overlay';
        overlay.innerHTML = `
            <div class="gd-backdrop"></div>
            <div class="gd-panel">
                <div class="gd-header">
                    <div class="gd-icon">\u{1F31F}</div>
                    <h2 class="gd-title">${t('title')}</h2>
                    <p class="gd-sub">${t('sub')}</p>
                </div>
                <div class="gd-list" id="gd-rec-list"></div>
                <div class="gd-actions">
                    <button class="gd-btn gd-btn-primary" id="gd-join-all">${t('joinAll')}</button>
                    <button class="gd-btn gd-btn-ghost" id="gd-close">${t('later')}</button>
                </div>
                <div class="gd-footer">${t('footer')}</div>
            </div>`;
        document.body.appendChild(overlay);
        injectStyles();

        const list = document.getElementById('gd-rec-list');
        recs.forEach(r => list.appendChild(createCard(r)));

        document.getElementById('gd-join-all').onclick = () => joinAll();
        document.getElementById('gd-close').onclick = () => close();
        overlay.querySelector('.gd-backdrop').onclick = () => close();

        requestAnimationFrame(() => overlay.classList.add('gd-visible'));
    }

    function createCard(r) {
        const el = document.createElement('div');
        el.className = 'gd-card';
        el.dataset.wid = r.target_webapp_id;
        const logo = r.logo_url
            ? `<img src="${esc(r.logo_url)}" class="gd-card-logo" alt="">`
            : `<div class="gd-card-logo gd-logo-placeholder" style="background:${esc(r.primary_color || '#6366f1')}">${r.emoji || r.name?.charAt(0) || '?'}</div>`;
        const members = Number(r.member_count || 0);
        const mLabel = members === 1 ? `1 ${t('member')}` : `${members} ${t('members')}`;
        const niche = r.niche ? `<span class="gd-tag">${esc(r.niche)}</span>` : '';
        const reason = r.match_reason ? `<span class="gd-reason">${esc(r.match_reason)}</span>` : '';

        el.innerHTML = `
            <div class="gd-card-left">
                ${logo}
                <div class="gd-card-info">
                    <div class="gd-card-name">${esc(r.name)}</div>
                    <div class="gd-card-meta">${mLabel} ${niche}</div>
                    ${reason}
                </div>
            </div>
            <button class="gd-card-btn" data-wid="${r.target_webapp_id}">${t('join')}</button>`;

        el.querySelector('.gd-card-btn').onclick = (e) => {
            e.stopPropagation();
            joinOne(r.target_webapp_id, el);
        };
        return el;
    }

    async function joinOne(wid, cardEl) {
        const btn = cardEl.querySelector('.gd-card-btn');
        btn.textContent = '...';
        btn.disabled = true;
        try {
            await API.post(`/api/v1/cross-community/join/${wid}`);
            btn.textContent = '\u2713';
            btn.classList.add('gd-joined');
            cardEl.classList.add('gd-card-joined');
        } catch (e) {
            btn.textContent = t('error');
            setTimeout(() => { btn.textContent = t('join'); btn.disabled = false; }, 2000);
        }
    }

    async function joinAll() {
        const btn = document.getElementById('gd-join-all');
        btn.textContent = t('joining');
        btn.disabled = true;
        try {
            const res = await API.post('/api/v1/cross-community/join-all');
            const count = res?.data?.count || 0;
            document.querySelectorAll('.gd-card-btn').forEach(b => {
                b.textContent = '\u2713';
                b.classList.add('gd-joined');
                b.disabled = true;
            });
            document.querySelectorAll('.gd-card').forEach(c => c.classList.add('gd-card-joined'));
            btn.textContent = `${count} ${t('joined')}`;
            if (window.showToast) showToast(`${count} Communities ${t('joined')}`, 'success');
            setTimeout(close, 1800);
        } catch (e) {
            btn.textContent = t('joinAll');
            btn.disabled = false;
        }
    }

    function close() {
        if (!overlay) return;
        overlay.classList.remove('gd-visible');
        setTimeout(() => { overlay?.remove(); overlay = null; }, 350);
        if (location.hash === '#discover-communities') {
            history.replaceState(null, '', location.pathname);
        }
    }

    function esc(s) { const d = document.createElement('div'); d.textContent = s || ''; return d.innerHTML; }

    function injectStyles() {
        if (document.getElementById('gd-discover-css')) return;
        const s = document.createElement('style');
        s.id = 'gd-discover-css';
        s.textContent = `
#gl-discover-overlay{position:fixed;inset:0;z-index:10000;display:flex;align-items:flex-end;justify-content:center;opacity:0;transition:opacity .3s}
#gl-discover-overlay.gd-visible{opacity:1}
.gd-backdrop{position:absolute;inset:0;background:rgba(0,0,0,.6);backdrop-filter:blur(4px)}
.gd-panel{position:relative;width:100%;max-width:480px;max-height:88vh;overflow-y:auto;background:#1e293b;border-radius:20px 20px 0 0;padding:28px 20px 24px;transform:translateY(100%);transition:transform .35s cubic-bezier(.22,1,.36,1)}
.gd-visible .gd-panel{transform:translateY(0)}
.gd-header{text-align:center;margin-bottom:20px}
.gd-icon{font-size:36px;margin-bottom:8px}
.gd-title{font-size:20px;font-weight:800;color:#f8fafc;margin:0 0 6px}
.gd-sub{font-size:14px;color:#94a3b8;margin:0;line-height:1.5}
.gd-list{display:flex;flex-direction:column;gap:10px;margin-bottom:20px}
.gd-card{display:flex;align-items:center;justify-content:space-between;padding:12px 14px;background:#0f172a;border-radius:14px;transition:opacity .3s,transform .3s}
.gd-card-joined{opacity:.7}
.gd-card-left{display:flex;align-items:center;gap:12px;min-width:0;flex:1}
.gd-card-logo{width:44px;height:44px;border-radius:12px;object-fit:cover;flex-shrink:0}
.gd-logo-placeholder{display:flex;align-items:center;justify-content:center;font-size:20px;color:#fff;font-weight:700}
.gd-card-info{min-width:0}
.gd-card-name{font-size:15px;font-weight:700;color:#f1f5f9;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.gd-card-meta{font-size:12px;color:#64748b;display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-top:2px}
.gd-tag{background:#6366f122;color:#818cf8;padding:1px 7px;border-radius:8px;font-size:11px;font-weight:600}
.gd-reason{display:block;font-size:11px;color:#94a3b8;margin-top:2px}
.gd-card-btn{padding:8px 16px;background:#6366f1;color:#fff;border:none;border-radius:10px;font-size:13px;font-weight:700;cursor:pointer;white-space:nowrap;transition:background .2s}
.gd-card-btn:hover{background:#4f46e5}
.gd-card-btn.gd-joined{background:#22c55e;cursor:default}
.gd-card-btn:disabled{opacity:.7;cursor:default}
.gd-actions{display:flex;flex-direction:column;gap:8px}
.gd-btn{width:100%;padding:14px;border:none;border-radius:12px;font-size:16px;font-weight:700;cursor:pointer;transition:transform .15s,opacity .15s}
.gd-btn:active{transform:scale(.98)}
.gd-btn-primary{background:#6366f1;color:#fff}
.gd-btn-primary:hover{background:#4f46e5}
.gd-btn-ghost{background:transparent;color:#94a3b8;font-size:14px}
.gd-btn-ghost:hover{color:#e2e8f0}
.gd-btn:disabled{opacity:.6;cursor:default}
.gd-footer{text-align:center;margin-top:12px;font-size:12px;color:#475569}
@media(min-width:640px){.gd-panel{border-radius:20px;margin-bottom:24px;max-height:85vh}}`;
        document.head.appendChild(s);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => setTimeout(init, 500));
    } else {
        setTimeout(init, 500);
    }
})();
