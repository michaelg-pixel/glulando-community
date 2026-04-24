/**
 * glulando.de — Admin Course Launch Content v1.0
 *
 * 7-Tage-Launch-Plan nach Kurs-Erstellung.
 *
 * Flow:
 *  1. Klick im Launch-Hub -> Preview ueber /launch-content/preview
 *  2. UI zeigt 7 Post-Karten (Tag 1-7) + Plattform-Switch + Startdatum
 *  3. Publish -> /launch-content/schedule -> Posts in content_calendar eingeplant
 *
 * Registriert sich als window.CourseLaunchPlan.open(courseId, ctx)
 */

(function () {
    'use strict';

    const PLATFORMS = [
        { id: 'instagram', label: 'Instagram' },
        { id: 'linkedin',  label: 'LinkedIn' },
        { id: 'facebook',  label: 'Facebook' },
        { id: 'twitter',   label: 'Twitter/X' },
        { id: 'tiktok',    label: 'TikTok' },
    ];

    window.CourseLaunchPlan = {
        state: {},
        ctx: null,

        async open(courseId, ctx) {
            this.ctx = ctx;
            this.state = {
                courseId,
                platform: 'instagram',
                startDate: _tomorrowISO(),
                postTime: '10:00',
                posts: [],
            };

            ctx._addMessage('ai', '<div class="cl-plan-loading">📱 KI schreibt deinen 7-Tage-Launch-Plan...</div>');
            await this._loadPreview();
        },

        async _loadPreview() {
            try {
                const token = localStorage.getItem('gl_token');
                const r = await fetch('/api/v1/admin/course-coach/launch-content/preview', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
                    body: JSON.stringify({
                        course_id: this.state.courseId,
                        platform: this.state.platform,
                    })
                });
                const j = await r.json();
                document.querySelector('.cl-plan-loading')?.closest('.cw-msg')?.remove();
                if (!j.success) { this.ctx._addMessage('ai', '❌ ' + (j.message || 'Fehler')); return; }

                this.state.posts = j.data.posts || [];
                this.state.alreadyPlanned = j.data.already_planned;
                this.state.courseTitle = j.data.course_title;
                this.ctx._addMessage('ai', this._render());
                this._bind();
            } catch (e) {
                document.querySelector('.cl-plan-loading')?.closest('.cw-msg')?.remove();
                this.ctx._addMessage('ai', '❌ Netzwerkfehler: ' + e.message);
            }
        },

        _render() {
            const alreadyBadge = this.state.alreadyPlanned
                ? '<div class="cl-plan-exists">⚠️ Fuer diesen Kurs existieren bereits geplante Posts. Erneutes Planen erzeugt Dubletten.</div>'
                : '';

            const platformOpts = PLATFORMS.map(p => `
                <button class="cl-plan-pf ${p.id === this.state.platform ? 'cl-plan-pf-active' : ''}"
                        data-plan-pf="${p.id}">${_esc(p.label)}</button>`).join('');

            const postsHtml = this.state.posts.map((p, i) => `
                <div class="cl-plan-post" data-plan-idx="${i}">
                    <div class="cl-plan-post-head">
                        <span class="cl-plan-post-day">${p.icon || '📌'} Tag ${p.day}</span>
                        <span class="cl-plan-post-label">${_esc(p.label)}</span>
                    </div>
                    <input class="cl-plan-post-title" data-plan-field="title" value="${_esc(p.title)}" placeholder="Post-Titel">
                    <textarea class="cl-plan-post-content" data-plan-field="content" rows="4" placeholder="Post-Text">${_esc(p.content)}</textarea>
                    <div class="cl-plan-post-tags">${(p.hashtags||[]).slice(0,10).map(t => `<span class="cl-plan-tag">${_esc(t)}</span>`).join('')}</div>
                </div>`).join('');

            return `
                <div class="cl-plan">
                    <div class="cl-plan-head">📱 7-Tage-Launch-Plan</div>
                    <div class="cl-plan-sub">fuer <strong>${_esc(this.state.courseTitle)}</strong></div>
                    ${alreadyBadge}

                    <div class="cl-plan-controls">
                        <label class="cl-plan-label">Plattform</label>
                        <div class="cl-plan-pfs">${platformOpts}</div>

                        <div class="cl-plan-dates">
                            <label class="cl-plan-field">
                                <span class="cl-plan-label">Start ab</span>
                                <input type="date" id="cl-plan-start" value="${_esc(this.state.startDate)}" min="${_esc(_todayISO())}">
                            </label>
                            <label class="cl-plan-field">
                                <span class="cl-plan-label">Uhrzeit</span>
                                <input type="time" id="cl-plan-time" value="${_esc(this.state.postTime)}">
                            </label>
                        </div>
                    </div>

                    <div class="cl-plan-posts">${postsHtml}</div>

                    <div class="cl-plan-footer">
                        <button class="cl-plan-btn cl-plan-btn-secondary" data-plan-action="cancel">Abbrechen</button>
                        <button class="cl-plan-btn cl-plan-btn-primary" data-plan-action="schedule">
                            📅 In ContentFlow einplanen
                        </button>
                    </div>
                </div>`;
        },

        _bind() {
            // Plattform wechseln -> KI neu generieren
            document.querySelectorAll('[data-plan-pf]').forEach(b => {
                b.onclick = async () => {
                    const newPf = b.dataset.planPf;
                    if (newPf === this.state.platform) return;
                    // Editierungen erhalten? Nein — Plattform-Wechsel = neuer Plan
                    if (this._hasEdits() && !confirm('Plattform wechseln verwirft deine Aenderungen. Weiter?')) return;
                    this.state.platform = newPf;
                    document.querySelector('.cl-plan')?.closest('.cw-msg')?.remove();
                    this.ctx._addMessage('ai', '<div class="cl-plan-loading">📱 Neuer Plan fuer ' + _esc(newPf) + '...</div>');
                    await this._loadPreview();
                };
            });

            // Date / Time
            const ds = document.getElementById('cl-plan-start');
            const ts = document.getElementById('cl-plan-time');
            if (ds) ds.onchange = () => { this.state.startDate = ds.value; };
            if (ts) ts.onchange = () => { this.state.postTime = ts.value; };

            // Post-Felder editieren
            document.querySelectorAll('.cl-plan-post').forEach(card => {
                const idx = parseInt(card.dataset.planIdx, 10);
                card.querySelectorAll('[data-plan-field]').forEach(el => {
                    el.oninput = () => {
                        const field = el.dataset.planField;
                        if (this.state.posts[idx]) this.state.posts[idx][field] = el.value;
                    };
                });
            });

            // Footer
            document.querySelectorAll('[data-plan-action]').forEach(b => {
                b.onclick = () => {
                    if (b.dataset.planAction === 'cancel') {
                        b.closest('.cl-plan')?.closest('.cw-msg')?.remove();
                    } else if (b.dataset.planAction === 'schedule') {
                        this._schedule();
                    }
                };
            });
        },

        _hasEdits() {
            // Vereinfacht: immer false zurueck — Tab-Wechsel regeneriert frisch
            return false;
        },

        async _schedule() {
            const posts = (this.state.posts || []).filter(p => p.title?.trim() && p.content?.trim());
            if (posts.length === 0) { alert('Keine Posts zum Einplanen.'); return; }

            const btn = document.querySelector('[data-plan-action="schedule"]');
            if (btn) { btn.disabled = true; btn.textContent = '⏳ Plane...'; }

            try {
                const token = localStorage.getItem('gl_token');
                const r = await fetch('/api/v1/admin/course-coach/launch-content/schedule', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
                    body: JSON.stringify({
                        course_id:  this.state.courseId,
                        platform:   this.state.platform,
                        start_date: this.state.startDate,
                        post_time:  this.state.postTime,
                        posts,
                    })
                });
                const j = await r.json();
                if (!j.success) throw new Error(j.message || 'Fehler');

                document.querySelector('.cl-plan')?.closest('.cw-msg')?.remove();
                const count = j.data.scheduled_count || 0;
                const calUrl = j.data.calendar_url || '/admin/contentflow';
                this.ctx._addMessage('ai', `
                    <div class="cl-plan-success">
                        <div class="cl-plan-success-icon">✅</div>
                        <div><strong>${count}</strong> Posts eingeplant!</div>
                        <a href="${_esc(calUrl)}" class="cl-plan-success-link" onclick="CourseWizard?.close?.(); return true;">
                            → In ContentFlow ansehen
                        </a>
                    </div>`);
            } catch (e) {
                if (btn) { btn.disabled = false; btn.textContent = '📅 In ContentFlow einplanen'; }
                alert('Fehler: ' + e.message);
            }
        }
    };

    function _esc(s) {
        return (s || '').toString()
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function _todayISO() { return new Date().toISOString().slice(0, 10); }
    function _tomorrowISO() {
        const d = new Date(); d.setDate(d.getDate() + 1);
        return d.toISOString().slice(0, 10);
    }

    // CSS
    const css = `
.cl-plan-loading{padding:14px;text-align:center;color:#6B7280;font-size:14px}
.cl-plan{background:#fff;border:1px solid #E5E7EB;border-radius:14px;padding:16px;margin:4px 0}
.cl-plan-head{font-size:15px;font-weight:700;color:#1F2937;margin-bottom:2px}
.cl-plan-sub{font-size:12px;color:#6B7280;margin-bottom:12px}
.cl-plan-exists{background:#FFFBEB;border:1px solid #FCD34D;color:#92400E;padding:9px 12px;border-radius:8px;font-size:12px;margin-bottom:12px}
.cl-plan-controls{background:#F9FAFB;border-radius:10px;padding:12px;margin-bottom:12px}
.cl-plan-label{font-size:11px;font-weight:700;color:#6B7280;text-transform:uppercase;letter-spacing:.5px;display:block;margin-bottom:6px}
.cl-plan-pfs{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:12px}
.cl-plan-pf{padding:6px 12px;background:#fff;border:1px solid #E5E7EB;border-radius:8px;font-size:12px;font-weight:600;color:#6B7280;cursor:pointer;font-family:inherit}
.cl-plan-pf-active{background:#FEF3C7;color:#92400E;border-color:#FDE68A}
.cl-plan-dates{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.cl-plan-field input{width:100%;padding:8px 10px;border:1px solid #E5E7EB;border-radius:8px;font-size:13px;font-family:inherit;background:#fff;box-sizing:border-box}
.cl-plan-field input:focus{outline:none;border-color:#F97316}
.cl-plan-posts{display:flex;flex-direction:column;gap:10px;max-height:400px;overflow-y:auto;padding:4px 2px 4px 0}
.cl-plan-post{border:1px solid #E5E7EB;border-radius:10px;padding:10px;background:#FAFAFA}
.cl-plan-post-head{display:flex;align-items:center;justify-content:space-between;gap:6px;margin-bottom:8px;font-size:12px;font-weight:600}
.cl-plan-post-day{color:#1F2937}
.cl-plan-post-label{color:#6B7280;font-weight:500;font-size:11px;text-transform:uppercase;letter-spacing:.4px}
.cl-plan-post-title{width:100%;padding:7px 10px;border:1px solid #E5E7EB;border-radius:7px;font-size:13px;font-weight:600;color:#1F2937;font-family:inherit;background:#fff;margin-bottom:6px;box-sizing:border-box}
.cl-plan-post-title:focus,.cl-plan-post-content:focus{outline:none;border-color:#F97316}
.cl-plan-post-content{width:100%;padding:8px 10px;border:1px solid #E5E7EB;border-radius:7px;font-size:12px;line-height:1.5;color:#374151;font-family:inherit;background:#fff;resize:vertical;min-height:72px;box-sizing:border-box}
.cl-plan-post-tags{display:flex;flex-wrap:wrap;gap:4px;margin-top:6px}
.cl-plan-tag{font-size:10px;color:#6B7280;background:#fff;border:1px solid #E5E7EB;padding:2px 6px;border-radius:10px}
.cl-plan-footer{display:flex;gap:8px;margin-top:14px;justify-content:flex-end}
.cl-plan-btn{padding:9px 16px;border-radius:10px;font-size:13px;font-weight:600;cursor:pointer;border:none;font-family:inherit;transition:transform .1s}
.cl-plan-btn:active{transform:scale(.97)}
.cl-plan-btn:disabled{opacity:.6;cursor:not-allowed}
.cl-plan-btn-secondary{background:#F3F4F6;color:#6B7280}
.cl-plan-btn-secondary:hover{background:#E5E7EB}
.cl-plan-btn-primary{background:linear-gradient(135deg,#F97316 0%,#EA580C 100%);color:#fff}
.cl-plan-btn-primary:hover{box-shadow:0 4px 12px rgba(249,115,22,.3)}
.cl-plan-success{background:#ECFDF5;border:1px solid #A7F3D0;color:#047857;border-radius:12px;padding:16px;text-align:center}
.cl-plan-success-icon{font-size:32px;margin-bottom:6px}
.cl-plan-success-link{display:inline-block;margin-top:8px;color:#047857;font-weight:600;text-decoration:underline;font-size:13px}
@media (max-width:480px){
  .cl-plan-dates{grid-template-columns:1fr}
  .cl-plan-footer{flex-direction:column-reverse}
  .cl-plan-btn{width:100%}
}`;
    if (!document.getElementById('cl-plan-styles')) {
        const s = document.createElement('style');
        s.id = 'cl-plan-styles';
        s.textContent = css;
        document.head.appendChild(s);
    }
})();
