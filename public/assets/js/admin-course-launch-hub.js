/**
 * glulando.de — Admin Course Launch Hub v1.4
 * v1.4: + launch_plan Action (delegiert an window.CourseLaunchPlan)
 * v1.3: + Announcement-Action (delegiert an window.CourseAnnouncement)
 * v1.2: + E-Mail-Sequenz-Flow — API-Call + Preview-Karte mit 5 Mails inkl. Provider-Info
 * v1.1: Code-Cleanup — sauberer State statt doppeltem Render-Override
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

            const actions = (hub && hub.actions) ? hub.actions : _fallbackActions(salesResult);
            this._addMessage('ai', _renderHub(hub, data, salesResult, actions));
            _bindHubClicks(this, actions, courseId);

            const wrap = document.getElementById('cw-buttons');
            if (wrap) {
                wrap.innerHTML = '';
                const b = document.createElement('button');
                b.className = 'cw-btn cw-btn-primary';
                b.textContent = '✅ Fertig';
                b.onclick = () => this.close();
                wrap.appendChild(b);
            }
            const inputArea = document.getElementById('cw-input-area');
            if (inputArea) inputArea.style.display = '';
        };
    });

    function _renderHub(hub, data, salesResult, actions) {
        const title = hub?.course?.title || 'Dein Kurs';
        const lessons = hub?.stats?.lessons || data?.chapters_created || '?';
        const mins = hub?.stats?.duration_min || 0;
        const durationTxt = mins > 0 ? `· ⏱ ~${mins} Min.` : '';
        const salesTxt = (hub?.stats?.has_sales || salesResult?.salespage_id) ? '· 📄 Verkaufsseite' : '';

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

    function _bindHubClicks(ctx, actions, courseId) {
        document.querySelectorAll('.cl-action').forEach(btn => {
            if (btn.dataset.clBound) return;
            btn.dataset.clBound = '1';
            btn.addEventListener('click', () => {
                const idx = parseInt(btn.dataset.clIdx, 10);
                const a = actions[idx];
                if (a) _executeAction(ctx, a, courseId);
            });
        });
    }

    async function _executeAction(ctx, a, courseId) {
        const cid = courseId || a.course_id;
        if (a.action === 'email_sequence') {
            await _startEmailSequence(ctx, cid);
            return;
        }
        if (a.action === 'announcement') {
            if (window.CourseAnnouncement && typeof window.CourseAnnouncement.open === 'function') {
                await window.CourseAnnouncement.open(cid, ctx);
            } else {
                ctx._addMessage('ai', '❌ Announcement-Modul nicht geladen.');
            }
            return;
        }
        // v1.4: 7-Tage-Launch-Plan via separate Modul
        if (a.action === 'launch_plan') {
            if (window.CourseLaunchPlan && typeof window.CourseLaunchPlan.open === 'function') {
                await window.CourseLaunchPlan.open(cid, ctx);
            } else {
                ctx._addMessage('ai', '❌ Launch-Plan-Modul nicht geladen.');
            }
            return;
        }
        if (a.action === 'upgrade' && a.url) {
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

    async function _startEmailSequence(ctx, courseId) {
        if (!courseId) return;
        ctx._addMessage('ai', '<div class="cl-seq-loading">📧 KI erstellt deine 5 Launch-Mails...</div>');
        try {
            const token = localStorage.getItem('gl_token');
            const r = await fetch('/api/v1/admin/course-coach/email-sequence/generate', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
                body: JSON.stringify({ course_id: courseId })
            });
            const j = await r.json();
            document.querySelector('.cl-seq-loading')?.closest('.cw-msg')?.remove();
            if (!j.success) {
                ctx._addMessage('ai', '❌ ' + (j.message || 'Fehler beim Erstellen'));
                return;
            }
            ctx._addMessage('ai', _renderSequencePreview(j.data));
        } catch (e) {
            document.querySelector('.cl-seq-loading')?.closest('.cw-msg')?.remove();
            ctx._addMessage('ai', '❌ Netzwerkfehler: ' + e.message);
        }
    }

    function _renderSequencePreview(d) {
        const steps = d.steps || [];
        const provider = d.provider || {};
        const headerNote = d.mode === 'existing'
            ? '📧 Diese Launch-Serie existiert bereits:'
            : '✅ 5 Launch-Mails erstellt!';

        let providerBlock = '';
        if (provider.configured && provider.direct_send) {
            providerBlock = `<div class="cl-seq-provider cl-seq-provider-ok">✓ Wird automatisch via <strong>${_esc(provider.name)}</strong> versendet</div>`;
        } else if (provider.configured) {
            providerBlock = `<div class="cl-seq-provider cl-seq-provider-warn">⚠️ Fuer <strong>${_esc(provider.name)}</strong>: Kopiere die Mails manuell in dein Tool. <a href="${_esc(d.manage_url)}" class="cl-seq-link">Einstellungen →</a></div>`;
        } else {
            providerBlock = `<div class="cl-seq-provider cl-seq-provider-warn">⚠️ Noch kein E-Mail-Provider konfiguriert. <a href="${_esc(d.manage_url)}" class="cl-seq-link">Jetzt einrichten →</a></div>`;
        }

        const stepsHtml = steps.map(s => `
            <div class="cl-seq-step">
                <div class="cl-seq-step-meta">
                    <span class="cl-seq-step-num">${s.step}</span>
                    <span class="cl-seq-step-delay">${_esc(s.delay)}</span>
                </div>
                <div class="cl-seq-step-body">
                    <div class="cl-seq-step-subject">${_esc(s.subject)}</div>
                    <div class="cl-seq-step-preview">${_esc(s.preview)}</div>
                </div>
            </div>`).join('');

        return `
            <div class="cl-seq">
                <div class="cl-seq-header">${headerNote}</div>
                <div class="cl-seq-sub">Trigger: <strong>${_esc(d.trigger)}</strong></div>
                ${providerBlock}
                <div class="cl-seq-steps">${stepsHtml}</div>
            </div>`;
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
}
.cl-seq-loading{padding:14px;text-align:center;color:#6B7280;font-size:14px}
.cl-seq{background:#fff;border:1px solid #E5E7EB;border-radius:14px;padding:16px;margin:4px 0}
.cl-seq-header{font-size:15px;font-weight:700;color:#1F2937;margin-bottom:4px}
.cl-seq-sub{font-size:12px;color:#6B7280;margin-bottom:12px}
.cl-seq-provider{padding:10px 12px;border-radius:10px;font-size:12px;margin-bottom:14px;line-height:1.5}
.cl-seq-provider-ok{background:#ECFDF5;color:#047857;border:1px solid #A7F3D0}
.cl-seq-provider-warn{background:#FFF7ED;color:#9A3412;border:1px solid #FED7AA}
.cl-seq-link{color:inherit;text-decoration:underline;font-weight:600}
.cl-seq-steps{display:flex;flex-direction:column;gap:8px}
.cl-seq-step{display:flex;gap:10px;padding:10px;background:#F9FAFB;border-radius:10px}
.cl-seq-step-meta{display:flex;flex-direction:column;align-items:center;min-width:42px;flex-shrink:0}
.cl-seq-step-num{width:28px;height:28px;border-radius:50%;background:#F97316;color:#fff;font-weight:700;font-size:12px;display:flex;align-items:center;justify-content:center}
.cl-seq-step-delay{font-size:10px;color:#6B7280;margin-top:3px;font-weight:600}
.cl-seq-step-body{flex:1;min-width:0}
.cl-seq-step-subject{font-size:13px;font-weight:600;color:#1F2937;margin-bottom:3px;line-height:1.3}
.cl-seq-step-preview{font-size:12px;color:#6B7280;line-height:1.4;overflow:hidden;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical}`;
    if (!document.getElementById('cl-hub-styles')) {
        const s = document.createElement('style');
        s.id = 'cl-hub-styles';
        s.textContent = css;
        document.head.appendChild(s);
    }
})();
