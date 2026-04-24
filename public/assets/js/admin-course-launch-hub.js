/**
 * glulando.de — Admin Course Launch Hub v1.0
 *
 * Patch: Ersetzt CourseWizard._onPipelineDone() durch eine Wow-Hub-Karte
 * nach Kurs-Erstellung — Stats + Feature-gated Action-Buttons
 * (Verkaufsseite, Dankeseite, Launch-Funnel).
 *
 * Gesperrte Features zeigen einen Lock-Badge + fuehren zur Upgrade-URL.
 */

(function () {
    'use strict';

    function waitFor(check, cb, tries = 40) {
        if (check()) return cb();
        if (tries <= 0) return;
        setTimeout(() => waitFor(check, cb, tries - 1), 120);
    }

    waitFor(() => window.CourseWizard && typeof window.CourseWizard._onPipelineDone === 'function', () => {

        window.CourseWizard._onPipelineDone = async function (data) {
            const courseId = data?.course_id;

            // Verkaufsseiten nachziehen (wie vorher)
            let salesResult = null;
            if (this.state.sales_content && courseId) {
                try {
                    const token = localStorage.getItem('gl_token');
                    const r = await fetch('/api/v1/admin/course-coach/create-pages', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
                        body: JSON.stringify({ state: this.state, course_id: courseId })
                    });
                    const j = await r.json();
                    if (j.success) salesResult = j.data;
                } catch (e) {}
            }

            // Launch-Hub-Daten holen
            let hub = null;
            if (courseId) {
                try {
                    const token = localStorage.getItem('gl_token');
                    const r = await fetch(`/api/v1/admin/course-coach/launch-hub/${courseId}`, {
                        headers: { 'Authorization': 'Bearer ' + token }
                    });
                    const j = await r.json();
                    if (j.success) hub = j.data;
                } catch (e) {}
            }

            this._addMessage('ai', _renderHub(hub, data, salesResult));
            _bindHubClicks(this);

            // Footer-Buttons: nur noch "Schliessen"
            const wrap = document.getElementById('cw-buttons');
            if (wrap) {
                wrap.innerHTML = '';
                const b = document.createElement('button');
                b.className = 'cw-btn cw-btn-primary';
                b.textContent = '📚 Zu meinen Kursen';
                b.onclick = () => { this.close(); if (window.Router) Router.navigate('/admin/courses'); };
                wrap.appendChild(b);
            }
            const inputArea = document.getElementById('cw-input-area');
            if (inputArea) inputArea.style.display = '';
        };
    });

    function _renderHub(hub, data, salesResult) {
        const title = hub?.course?.title || 'Dein Kurs';
        const lessons = hub?.stats?.lessons || data?.chapters_created || '?';
        const mins = hub?.stats?.duration_min || 0;
        const durationTxt = mins > 0 ? `· ⏱ ~${mins} Min.` : '';
        const salesTxt = (hub?.stats?.has_sales || salesResult?.salespage_id) ? '· 📄 Verkaufsseite' : '';
        const actions = hub?.actions || _fallbackActions(salesResult);

        const cards = actions.map((a, i) => _renderActionCard(a, i)).join('');

        return `
            <div class="cl-hub">
                <div class="cl-hub-header">
                    <div class="cl-hub-emoji">🎉</div>
                    <div class="cl-hub-title">${_esc(title)}</div>
                    <div class="cl-hub-stats">${lessons} Lektionen ${durationTxt} ${salesTxt}</div>
                </div>
                <div class="cl-hub-sub">So geht's weiter:</div>
                <div class="cl-hub-actions">${cards}</div>
            </div>`;
    }

    function _renderActionCard(a, idx) {
        const locked = a.locked ? '<span class="cl-lock">🔒</span>' : '';
        const primary = a.primary ? ' cl-action-primary' : '';
        const lockedCls = a.locked ? ' cl-action-locked' : '';
        return `
            <button class="cl-action${primary}${lockedCls}" data-cl-idx="${idx}">
                <span class="cl-action-icon">${a.icon || '✨'}</span>
                <span class="cl-action-body">
                    <span class="cl-action-title">${_esc(a.title)}${locked}</span>
                    <span class="cl-action-sub">${_esc(a.subtitle || '')}</span>
                </span>
                <span class="cl-action-arrow">→</span>
            </button>`;
    }

    function _bindHubClicks(ctx) {
        document.querySelectorAll('.cl-action').forEach(btn => {
            if (btn.dataset.clBound) return;
            btn.dataset.clBound = '1';
            btn.addEventListener('click', () => {
                const idx = parseInt(btn.dataset.clIdx, 10);
                const hubEl = btn.closest('.cl-hub');
                const actions = _readActionsFromDom(hubEl);
                const a = actions[idx];
                if (!a) return;
                _executeAction(ctx, a);
            });
        });
    }

    function _readActionsFromDom(hubEl) {
        // Die Action-Daten sind nicht mehr im DOM — stattdessen greifen wir auf das zuletzt gerenderte Hub-Objekt zu
        return window.__cl_last_actions || [];
    }

    // Wrapper: speichert Actions global fuer Click-Handler
    const _origRender = _renderHub;
    _renderHub = function (hub, data, salesResult) {
        const actions = hub?.actions || _fallbackActions(salesResult);
        window.__cl_last_actions = actions;
        return _origRender({ ...hub, actions }, data, salesResult);
    };

    function _executeAction(ctx, a) {
        if (a.action === 'upgrade' && a.url) {
            // Digistore = extern, interne = SPA
            if (a.url.indexOf('http') === 0) {
                window.open(a.url, '_blank', 'noopener');
            } else {
                ctx.close();
                if (window.Router) Router.navigate(a.url);
            }
            return;
        }
        if (a.action === 'navigate' && a.url) {
            ctx.close();
            if (window.Router) Router.navigate(a.url);
        }
    }

    function _fallbackActions(salesResult) {
        const out = [{
            key: 'view_course', icon: '📚', title: 'Zu meinen Kursen',
            subtitle: 'Alle Lektionen ansehen', action: 'navigate',
            url: '/admin/courses', primary: true, enabled: true, locked: false
        }];
        if (salesResult?.salespage_id) {
            out.push({
                key: 'edit_salespage', icon: '🎨', title: 'Verkaufsseite bearbeiten',
                subtitle: 'Texte & Design anpassen', action: 'navigate',
                url: '/admin/page-builder/' + salesResult.salespage_id,
                enabled: true, locked: false
            });
        }
        return out;
    }

    function _esc(s) {
        return (s || '').toString()
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    // ═══ CSS ═══
    const css = `
.cl-hub{background:linear-gradient(135deg,#FFF8F0 0%,#FFEEDB 100%);border:1px solid #FFD6A5;border-radius:16px;padding:18px;margin:4px 0}
.cl-hub-header{text-align:center;padding-bottom:14px;border-bottom:1px dashed rgba(0,0,0,.08);margin-bottom:14px}
.cl-hub-emoji{font-size:40px;line-height:1;margin-bottom:6px}
.cl-hub-title{font-size:17px;font-weight:700;color:#1F2937;margin-bottom:4px;line-height:1.3}
.cl-hub-stats{font-size:13px;color:#6B7280}
.cl-hub-sub{font-size:13px;font-weight:600;color:#4B5563;margin-bottom:10px}
.cl-hub-actions{display:flex;flex-direction:column;gap:8px}
.cl-action{display:flex;align-items:center;gap:12px;background:#fff;border:1px solid #E5E7EB;border-radius:12px;padding:12px 14px;cursor:pointer;text-align:left;width:100%;transition:all .18s;font-family:inherit}
.cl-action:hover{border-color:#F97316;transform:translateY(-1px);box-shadow:0 4px 12px rgba(249,115,22,.1)}
.cl-action-primary{background:linear-gradient(135deg,#F97316 0%,#EA580C 100%);border-color:#EA580C;color:#fff}
.cl-action-primary:hover{border-color:#C2410C;box-shadow:0 4px 12px rgba(249,115,22,.3)}
.cl-action-primary .cl-action-title,.cl-action-primary .cl-action-sub,.cl-action-primary .cl-action-arrow{color:#fff}
.cl-action-locked{background:#F9FAFB;border-style:dashed}
.cl-action-icon{font-size:22px;flex-shrink:0;width:32px;text-align:center}
.cl-action-body{flex:1;min-width:0;display:flex;flex-direction:column;gap:2px}
.cl-action-title{font-size:14px;font-weight:600;color:#1F2937;display:flex;align-items:center;gap:6px}
.cl-action-sub{font-size:12px;color:#6B7280;line-height:1.3}
.cl-action-arrow{font-size:18px;color:#9CA3AF;flex-shrink:0}
.cl-lock{font-size:12px;opacity:.7}
@media (min-width: 560px){
  .cl-hub-actions{display:grid;grid-template-columns:1fr 1fr;gap:10px}
  .cl-action-primary{grid-column:1/-1}
}`;
    if (!document.getElementById('cl-hub-styles')) {
        const s = document.createElement('style');
        s.id = 'cl-hub-styles';
        s.textContent = css;
        document.head.appendChild(s);
    }
})();
