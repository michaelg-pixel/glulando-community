/**
 * glulando — Admin Home Setup Status v1.0
 * Zeigt einen Setup-Check oben im Admin-Home.
 * Prueft: AI-Key, DS24-ID, Affiliate-Produkte, Branding, Rechtstexte, AVV.
 * Polling: 1x bei Mount + nach Tab-Switch zurueck zu /admin/home.
 * Wenn alles done -> Erfolgs-Banner (24h dismissed in localStorage).
 */
(function () {
    if (window.__gl_setup_status_v1) return;
    window.__gl_setup_status_v1 = true;

    const CARD_ID = 'gl-setup-status-card';
    const STORE_KEY = 'gl_setup_done_seen_at';
    const DISMISS_HOURS = 24;

    function esc(s) {
        return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c]);
    }

    function isAdminHome() {
        return /^\/admin\/(home|dashboard)\/?$/.test(location.pathname);
    }

    function getMountPoint() {
        return document.querySelector('.admin-home, #admin-home, .home-container, main.app-main, [data-page="admin-home"]')
            || document.querySelector('main')
            || document.body;
    }

    function isDoneSeenRecently() {
        try {
            const ts = parseInt(localStorage.getItem(STORE_KEY) || '0', 10);
            return ts && (Date.now() - ts) < DISMISS_HOURS * 3600 * 1000;
        } catch (_) { return false; }
    }

    function markDoneSeen() {
        try { localStorage.setItem(STORE_KEY, String(Date.now())); } catch (_) {}
    }

    async function fetchStatus() {
        try { return await API.get('/admin/setup-status'); }
        catch (e) { console.warn('[setup-status] fetch failed:', e); return null; }
    }

    function priorityColor(priority, ok) {
        if (ok) return { bg: '#ecfdf5', border: '#10b981', text: '#065f46', icon: '\u2713' };
        if (priority === 'critical') return { bg: '#fef2f2', border: '#ef4444', text: '#991b1b', icon: '!' };
        return { bg: '#fffbeb', border: '#f59e0b', text: '#92400e', icon: '\u25CB' };
    }

    function renderCheckRow(c) {
        const col = priorityColor(c.priority, c.ok);
        const action = c.ok
            ? ''
            : `<a href="${esc(c.action_url)}" class="gl-setup-action" data-action-url="${esc(c.action_url)}"
                  style="display:inline-block;background:${col.border};color:#fff;padding:6px 12px;
                         border-radius:6px;text-decoration:none;font-size:12px;font-weight:600;
                         white-space:nowrap;">
                  ${esc(c.action_text || 'Einrichten')} \u2192
               </a>`;

        return `
        <div class="gl-setup-row" style="
            display:flex;align-items:center;gap:12px;padding:10px 12px;
            background:${col.bg};border-left:3px solid ${col.border};
            border-radius:6px;margin-bottom:8px;flex-wrap:wrap;">
          <div style="
            width:24px;height:24px;border-radius:50%;background:${col.border};
            color:#fff;display:flex;align-items:center;justify-content:center;
            font-weight:700;font-size:13px;flex-shrink:0;">${col.icon}</div>
          <div style="flex:1;min-width:200px;">
            <div style="font-weight:600;color:${col.text};font-size:13px;line-height:1.3;">
              ${esc(c.label)}
            </div>
            <div style="color:${col.text};opacity:.85;font-size:12px;line-height:1.4;margin-top:2px;">
              ${c.hint /* hint kann <strong> enthalten - vom Backend geprueft */}
            </div>
          </div>
          ${action}
        </div>`;
    }

    function renderCard(data) {
        const { all_done, progress, total_checks, done_count, critical_open, recommended_open, checks } = data;

        if (all_done && isDoneSeenRecently()) return '';

        const headerColor = critical_open > 0 ? '#ef4444' : (recommended_open > 0 ? '#f59e0b' : '#10b981');
        const headerIcon = all_done ? '\u{1F389}' : (critical_open > 0 ? '\u26A0\uFE0F' : '\u{1F44B}');
        const headerText = all_done
            ? 'Setup abgeschlossen!'
            : (critical_open > 0
                ? `${critical_open} Pflicht-Schritt${critical_open !== 1 ? 'e' : ''} offen`
                : `${recommended_open} empfohlene${recommended_open !== 1 ? '' : 'r'} Schritt${recommended_open !== 1 ? 'e' : ''}`);

        const subText = all_done
            ? 'Deine Community ist startklar. Trag noch fehlende Affiliate-Produkte ein wenn du Empfehlungen willst.'
            : `${done_count} von ${total_checks} erledigt`;

        const closeBtn = all_done
            ? `<button class="gl-setup-close" type="button" title="Ausblenden"
                  style="background:none;border:none;color:#6b7280;cursor:pointer;
                         font-size:18px;line-height:1;padding:4px 8px;opacity:.6;">\u2715</button>`
            : '';

        const rowsHtml = all_done
            ? ''
            : checks.filter(c => !c.ok).map(renderCheckRow).join('');

        return `
        <div id="${CARD_ID}" style="
            background:#fff;border:1px solid #e5e7eb;border-radius:10px;
            padding:16px;margin:0 0 16px;box-shadow:0 1px 3px rgba(0,0,0,.04);">
          <div style="display:flex;align-items:flex-start;gap:12px;margin-bottom:${all_done ? '0' : '12px'};">
            <div style="font-size:24px;line-height:1;">${headerIcon}</div>
            <div style="flex:1;min-width:0;">
              <div style="font-weight:700;font-size:15px;color:${headerColor};line-height:1.2;">
                ${esc(headerText)}
              </div>
              <div style="font-size:12px;color:#6b7280;margin-top:2px;">${esc(subText)}</div>
              <div style="margin-top:8px;height:6px;background:#f3f4f6;border-radius:3px;overflow:hidden;">
                <div style="width:${progress}%;height:100%;background:${headerColor};
                            transition:width .4s ease;"></div>
              </div>
            </div>
            ${closeBtn}
          </div>
          ${rowsHtml ? `<div style="margin-top:12px;">${rowsHtml}</div>` : ''}
        </div>`;
    }

    function bindEvents(host, allDone) {
        if (allDone) {
            const btn = host.querySelector('.gl-setup-close');
            if (btn) btn.addEventListener('click', () => {
                markDoneSeen();
                host.remove();
            });
        }

        // SPA-Navigation fuer Action-Links
        host.querySelectorAll('.gl-setup-action').forEach(a => {
            a.addEventListener('click', (e) => {
                const url = a.getAttribute('data-action-url');
                if (url && window.Router && typeof window.Router.navigate === 'function') {
                    e.preventDefault();
                    window.Router.navigate(url);
                }
            });
        });
    }

    async function render() {
        if (!isAdminHome()) {
            const old = document.getElementById(CARD_ID);
            if (old) old.remove();
            return;
        }

        const data = await fetchStatus();
        if (!data) return;

        const html = renderCard(data);

        const old = document.getElementById(CARD_ID);
        if (old) old.remove();

        if (!html) return;

        const mount = getMountPoint();
        const wrapper = document.createElement('div');
        wrapper.innerHTML = html;
        const card = wrapper.firstElementChild;
        mount.insertBefore(card, mount.firstChild);

        bindEvents(card, data.all_done);
    }

    let routeWatchHandle = null;
    let lastPath = location.pathname;

    function startRouteWatch() {
        if (routeWatchHandle) return;
        routeWatchHandle = setInterval(() => {
            if (location.pathname !== lastPath) {
                lastPath = location.pathname;
                if (isAdminHome()) setTimeout(render, 300);
            }
        }, 800);
    }

    function boot() {
        if (isAdminHome()) setTimeout(render, 500);
        startRouteWatch();
        window.addEventListener('popstate', () => setTimeout(render, 300));
    }

    window.glSetupStatus = { refresh: render };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }

    console.log('[gl-setup-status v1] Loaded');
})();
