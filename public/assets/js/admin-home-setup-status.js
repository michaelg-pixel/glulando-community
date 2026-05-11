/**
 * glulando.de — Admin Home Setup Status v1.6 (LITE Phase 3.6)
 *
 * v1.6 (2026-05-11):
 *   - Sub-Text aufgeteilt — Pflicht/Empfehlung/Erledigt getrennt sichtbar.
 *     Vorher: "1 Pflicht-Schritt offen / 2 von 6 erledigt" (verwirrend, weil
 *     6 = Pflicht + Empfehlung gemischt). Jetzt klar getrennt:
 *     "1 Pflicht offen · 3 Empfehlungen offen · 2 erledigt".
 *
 * v1.5: Retry-Interval (alle 8s).
 * v1.4: Multi-Community Support (?webapp_id=X + 'community-switch' Event).
 * v1.3: Erledigte ausblenden, Karte verschwindet bei all_done.
 * v1.0-1.2: Initial + Wait-for-Mount.
 */
(function () {
    if (window.__gl_setup_status_v1) return;
    window.__gl_setup_status_v1 = true;

    const CARD_ID = 'gl-setup-status-card';
    const MOUNT_SELECTOR = '.ask-feed';

    function esc(s) {
        return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c]);
    }

    function isAdminHome() {
        return location.pathname === '/admin/home';
    }

    function removeCard() {
        const old = document.getElementById(CARD_ID);
        if (old) old.remove();
    }

    function getActiveWebappId() {
        try {
            if (typeof State !== 'undefined' && State.webapp && State.webapp.id) {
                return parseInt(State.webapp.id, 10);
            }
        } catch (_) {}
        return null;
    }

    async function fetchStatus() {
        try {
            const wid = getActiveWebappId();
            const url = wid ? `/admin/setup-status?webapp_id=${wid}` : '/admin/setup-status';
            return await API.get(url);
        }
        catch (e) { console.warn('[setup-status] fetch failed:', e); return null; }
    }

    function priorityColor(priority) {
        if (priority === 'critical') return { bg: '#fef2f2', border: '#ef4444', text: '#991b1b', icon: '!' };
        return { bg: '#fffbeb', border: '#f59e0b', text: '#92400e', icon: '\u25CB' };
    }

    function renderCheckRow(c) {
        const col = priorityColor(c.priority);
        const action = `<a href="${esc(c.action_url)}" class="gl-setup-action" data-action-url="${esc(c.action_url)}"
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
              ${c.hint}
            </div>
          </div>
          ${action}
        </div>`;
    }

    /**
     * v1.6: Klar getrennte Status-Pills statt vermischter "X von Y erledigt".
     */
    function buildSubText(critical_open, recommended_open, done_count) {
        const parts = [];
        if (critical_open > 0) {
            parts.push(`<span style="color:#991b1b;font-weight:600;">${critical_open} Pflicht offen</span>`);
        }
        if (recommended_open > 0) {
            parts.push(`<span style="color:#92400e;">${recommended_open} Empfehlung${recommended_open !== 1 ? 'en' : ''} offen</span>`);
        }
        if (done_count > 0) {
            parts.push(`<span style="color:#15803d;">${done_count} erledigt</span>`);
        }
        return parts.join(' &middot; ');
    }

    function renderCard(data) {
        const { all_done, progress, total_checks, done_count, critical_open, recommended_open, checks } = data;
        if (all_done) return '';

        const headerColor = critical_open > 0 ? '#ef4444' : '#f59e0b';
        const headerIcon = critical_open > 0 ? '\u26A0\uFE0F' : '\u{1F44B}';
        const headerText = critical_open > 0
            ? `${critical_open} Pflicht-Schritt${critical_open !== 1 ? 'e' : ''} offen`
            : `${recommended_open} empfohlene${recommended_open !== 1 ? '' : 'r'} Schritt${recommended_open !== 1 ? 'e' : ''}`;

        const subText = buildSubText(critical_open, recommended_open, done_count);
        const openChecks = checks.filter(c => !c.ok);
        const rowsHtml = openChecks.map(renderCheckRow).join('');

        return `
        <div id="${CARD_ID}" style="
            background:#fff;border:1px solid #e2e8f0;border-radius:12px;
            padding:16px;margin:0 0 16px;box-shadow:0 1px 3px rgba(0,0,0,.04);">
          <div style="display:flex;align-items:flex-start;gap:12px;margin-bottom:12px;">
            <div style="font-size:24px;line-height:1;">${headerIcon}</div>
            <div style="flex:1;min-width:0;">
              <div style="font-weight:700;font-size:15px;color:${headerColor};line-height:1.2;">
                ${esc(headerText)}
              </div>
              <div style="font-size:12px;color:#64748b;margin-top:4px;line-height:1.4;">${subText}</div>
              <div style="margin-top:8px;height:6px;background:#f1f5f9;border-radius:3px;overflow:hidden;">
                <div style="width:${progress}%;height:100%;background:${headerColor};
                            transition:width .4s ease;"></div>
              </div>
            </div>
          </div>
          ${rowsHtml ? `<div style="margin-top:12px;">${rowsHtml}</div>` : ''}
        </div>`;
    }

    function bindEvents(host) {
        host.querySelectorAll('.gl-setup-action').forEach(a => {
            a.addEventListener('click', (e) => {
                const url = a.getAttribute('data-action-url');
                if (url && typeof Router !== 'undefined' && typeof Router.navigate === 'function') {
                    e.preventDefault();
                    Router.navigate(url);
                }
            });
        });
    }

    function waitForMount(callback, attempts) {
        attempts = attempts || 0;
        const mount = document.querySelector(MOUNT_SELECTOR);
        if (mount) return callback(mount);
        if (attempts >= 20 || !isAdminHome()) return;
        setTimeout(() => waitForMount(callback, attempts + 1), 200);
    }

    let _renderInFlight = false;
    async function render() {
        if (!isAdminHome()) { removeCard(); return; }
        if (_renderInFlight) return;
        _renderInFlight = true;
        try {
            const data = await fetchStatus();
            if (!data || !isAdminHome()) return;

            const html = renderCard(data);
            removeCard();
            if (!html) return;

            waitForMount((mount) => {
                if (document.getElementById(CARD_ID)) return;
                const wrapper = document.createElement('div');
                wrapper.innerHTML = html;
                const card = wrapper.firstElementChild;
                if (!card) return;
                mount.insertBefore(card, mount.firstChild);
                bindEvents(card);
            });
        } finally {
            _renderInFlight = false;
        }
    }

    let lastPath = location.pathname;

    function startRouteWatch() {
        setInterval(() => {
            if (location.pathname !== lastPath) {
                lastPath = location.pathname;
                setTimeout(render, 400);
            }
        }, 800);
    }

    function startRetryWatch() {
        setInterval(() => {
            if (!isAdminHome()) return;
            if (document.getElementById(CARD_ID)) return;
            if (_renderInFlight) return;
            render();
        }, 8000);
    }

    function bindCommunitySwitch() {
        window.addEventListener('community-switch', () => {
            setTimeout(render, 150);
        });
    }

    function boot() {
        if (isAdminHome()) setTimeout(render, 800);
        startRouteWatch();
        startRetryWatch();
        bindCommunitySwitch();
        window.addEventListener('popstate', () => setTimeout(render, 400));
    }

    window.glSetupStatus = { refresh: render };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }

    console.log('[gl-setup-status v1.6] Loaded');
})();
