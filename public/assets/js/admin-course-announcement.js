/**
 * glulando.de — Admin Course Announcement v1.1
 * v1.1: + Hero-Bild-Generator (fal.ai via /course-coach/launch-image/generate)
 *
 * Zeigt nach Klick auf "Community informieren" im Launch-Hub:
 *  1. 2 AI-generierte Varianten (story + launch) — User waehlt + kann editieren
 *  2. Vorselektierte Space-Liste (Smart-Match basierend auf Kurs-Thema)
 *  3. Optional: Hero-Bild generieren (1 Credit) — wird beim Publish mitgegeben
 *  4. Publish-Button -> erstellt Post in allen gewaehlten Spaces
 *
 * Registriert sich als window.CourseAnnouncement.open(courseId, ctx)
 */

(function () {
    'use strict';

    window.CourseAnnouncement = {
        state: {},
        ctx: null,

        async open(courseId, ctx) {
            this.ctx = ctx;
            this.state = {
                courseId,
                selectedVariant: 0,
                editedContent: null,
                spaceIds: [],
                imageUrl: null,
                imageLoading: false,
            };

            ctx._addMessage('ai', '<div class="cl-ann-loading">📣 KI schreibt 2 Varianten + sucht passende Spaces...</div>');
            try {
                const token = localStorage.getItem('gl_token');
                const r = await fetch('/api/v1/admin/course-coach/community-announcement/preview', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
                    body: JSON.stringify({ course_id: courseId })
                });
                const j = await r.json();
                document.querySelector('.cl-ann-loading')?.closest('.cw-msg')?.remove();
                if (!j.success) { ctx._addMessage('ai', '❌ ' + (j.message || 'Fehler')); return; }

                this.state.data = j.data;
                this.state.spaceIds = (j.data.spaces || []).filter(s => s.preselected).map(s => s.id);

                ctx._addMessage('ai', this._renderPreview());
                this._bindEvents();
            } catch (e) {
                document.querySelector('.cl-ann-loading')?.closest('.cw-msg')?.remove();
                ctx._addMessage('ai', '❌ Netzwerkfehler: ' + e.message);
            }
        },

        _renderPreview() {
            const d = this.state.data;
            const variants = d.variants || [];
            const spaces = d.spaces || [];

            const variantTabs = variants.map((v, i) => `
                <button class="cl-ann-tab ${i === this.state.selectedVariant ? 'cl-ann-tab-active' : ''}"
                        data-ann-tab="${i}">${_esc(v.label)}</button>
            `).join('');

            const currentVariant = variants[this.state.selectedVariant] || {};
            const content = this.state.editedContent !== null ? this.state.editedContent : (currentVariant.content || '');

            const spacesHtml = spaces.map(s => {
                const checked = this.state.spaceIds.includes(s.id) ? 'checked' : '';
                const lockIcon = s.access_type !== 'free' ? ' 🔒' : '';
                return `
                    <label class="cl-ann-space">
                        <input type="checkbox" data-ann-space="${s.id}" ${checked}>
                        <span class="cl-ann-space-icon">${_esc(s.icon)}</span>
                        <span class="cl-ann-space-name">${_esc(s.name)}${lockIcon}</span>
                    </label>`;
            }).join('');

            // Hero-Bild-Block (v1.1)
            let imageBlock = '';
            if (this.state.imageLoading) {
                imageBlock = '<div class="cl-ann-img-loading">🎨 Generiere Hero-Bild...</div>';
            } else if (this.state.imageUrl) {
                imageBlock = `
                    <div class="cl-ann-img-wrap">
                        <img src="${_esc(this.state.imageUrl)}" alt="Hero-Bild" class="cl-ann-img">
                        <button class="cl-ann-img-remove" data-ann-action="remove-img" title="Bild entfernen">✕</button>
                    </div>`;
            } else {
                imageBlock = `
                    <button class="cl-ann-img-btn" data-ann-action="gen-img">
                        🎨 Hero-Bild erstellen <span class="cl-ann-img-cost">· 1 Credit</span>
                    </button>`;
            }

            return `
                <div class="cl-ann">
                    <div class="cl-ann-head">📣 Community-Ankuendigung</div>
                    <div class="cl-ann-sub">Waehle eine Variante, passe sie an — dann die Spaces:</div>

                    <div class="cl-ann-tabs">${variantTabs}</div>
                    <textarea class="cl-ann-textarea" id="cl-ann-content" rows="8" placeholder="Post-Text...">${_esc(content)}</textarea>

                    <div class="cl-ann-img-section">${imageBlock}</div>

                    <div class="cl-ann-sub">In welchen Spaces posten?</div>
                    <div class="cl-ann-spaces">${spacesHtml || '<div class="cl-ann-hint">Keine Spaces gefunden.</div>'}</div>

                    <div class="cl-ann-footer">
                        <button class="cl-ann-btn cl-ann-btn-secondary" data-ann-action="cancel">Abbrechen</button>
                        <button class="cl-ann-btn cl-ann-btn-primary" data-ann-action="publish">
                            📣 Jetzt posten
                        </button>
                    </div>
                </div>`;
        },

        _bindEvents() {
            document.querySelectorAll('[data-ann-tab]').forEach(t => {
                t.onclick = () => {
                    const idx = parseInt(t.dataset.annTab, 10);
                    this.state.selectedVariant = idx;
                    this.state.editedContent = null;
                    this._rerenderInPlace();
                };
            });

            const ta = document.getElementById('cl-ann-content');
            if (ta) ta.oninput = () => { this.state.editedContent = ta.value; };

            document.querySelectorAll('[data-ann-space]').forEach(cb => {
                cb.onchange = () => {
                    const id = parseInt(cb.dataset.annSpace, 10);
                    if (cb.checked) {
                        if (!this.state.spaceIds.includes(id)) this.state.spaceIds.push(id);
                    } else {
                        this.state.spaceIds = this.state.spaceIds.filter(x => x !== id);
                    }
                };
            });

            document.querySelectorAll('[data-ann-action]').forEach(b => {
                b.onclick = () => {
                    const a = b.dataset.annAction;
                    if (a === 'cancel') {
                        b.closest('.cl-ann')?.closest('.cw-msg')?.remove();
                    } else if (a === 'publish') {
                        this._publish();
                    } else if (a === 'gen-img') {
                        this._generateImage();
                    } else if (a === 'remove-img') {
                        this.state.imageUrl = null;
                        this._rerenderInPlace();
                    }
                };
            });
        },

        _rerenderInPlace() {
            const existing = document.querySelector('.cl-ann')?.closest('.cw-msg');
            if (!existing) return;
            const bubble = existing.querySelector('.cw-bubble');
            if (bubble) {
                bubble.innerHTML = this._renderPreview();
                this._bindEvents();
            }
        },

        async _generateImage() {
            this.state.imageLoading = true;
            this._rerenderInPlace();

            try {
                const token = localStorage.getItem('gl_token');
                const r = await fetch('/api/v1/admin/course-coach/launch-image/generate', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
                    body: JSON.stringify({
                        course_id: this.state.courseId,
                        context: 'announcement',
                        format: 'instagram_post',
                    })
                });
                const j = await r.json();
                this.state.imageLoading = false;
                if (!j.success) {
                    alert('Bild-Generierung fehlgeschlagen: ' + (j.message || 'Unbekannter Fehler'));
                    this._rerenderInPlace();
                    return;
                }
                this.state.imageUrl = j.data.image_url;
                this._rerenderInPlace();
            } catch (e) {
                this.state.imageLoading = false;
                alert('Netzwerkfehler: ' + e.message);
                this._rerenderInPlace();
            }
        },

        async _publish() {
            const content = (this.state.editedContent !== null)
                ? this.state.editedContent
                : (this.state.data.variants[this.state.selectedVariant]?.content || '');

            if (!content.trim()) { alert('Der Post-Text darf nicht leer sein.'); return; }
            if (this.state.spaceIds.length === 0) { alert('Bitte waehle mindestens einen Space aus.'); return; }

            const btn = document.querySelector('[data-ann-action="publish"]');
            if (btn) { btn.disabled = true; btn.textContent = '⏳ Poste...'; }

            try {
                const token = localStorage.getItem('gl_token');
                const r = await fetch('/api/v1/admin/course-coach/community-announcement/publish', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
                    body: JSON.stringify({
                        course_id: this.state.courseId,
                        content,
                        space_ids: this.state.spaceIds,
                        image_url: this.state.imageUrl || '',
                    })
                });
                const j = await r.json();
                if (!j.success) throw new Error(j.message || 'Fehler');

                document.querySelector('.cl-ann')?.closest('.cw-msg')?.remove();
                const count = j.data.published || 0;
                const imgTxt = j.data.has_image ? ' mit Hero-Bild' : '';
                this.ctx._addMessage('ai', `<div class="cl-ann-success">✅ In <strong>${count}</strong> Space${count === 1 ? '' : 's'}${imgTxt} gepostet!</div>`);
            } catch (e) {
                if (btn) { btn.disabled = false; btn.textContent = '📣 Jetzt posten'; }
                alert('Fehler beim Posten: ' + e.message);
            }
        }
    };

    function _esc(s) {
        return (s || '').toString()
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    // CSS
    const css = `
.cl-ann-loading{padding:14px;text-align:center;color:#6B7280;font-size:14px}
.cl-ann{background:#fff;border:1px solid #E5E7EB;border-radius:14px;padding:16px;margin:4px 0}
.cl-ann-head{font-size:15px;font-weight:700;color:#1F2937;margin-bottom:4px}
.cl-ann-sub{font-size:12px;color:#6B7280;margin:10px 0 8px;font-weight:600}
.cl-ann-tabs{display:flex;gap:6px;margin-bottom:10px;flex-wrap:wrap}
.cl-ann-tab{padding:6px 12px;background:#F3F4F6;border:1px solid transparent;border-radius:8px;font-size:12px;font-weight:600;color:#6B7280;cursor:pointer;font-family:inherit}
.cl-ann-tab-active{background:#FEF3C7;color:#92400E;border-color:#FDE68A}
.cl-ann-textarea{width:100%;min-height:140px;padding:12px;border:1px solid #E5E7EB;border-radius:10px;font-size:13px;line-height:1.5;color:#1F2937;resize:vertical;font-family:inherit;background:#F9FAFB;box-sizing:border-box}
.cl-ann-textarea:focus{outline:none;border-color:#F97316;background:#fff}
.cl-ann-img-section{margin:10px 0}
.cl-ann-img-btn{width:100%;padding:10px;background:linear-gradient(135deg,#EEF2FF 0%,#E0E7FF 100%);border:1px dashed #A5B4FC;border-radius:10px;font-size:13px;font-weight:600;color:#4338CA;cursor:pointer;font-family:inherit;transition:all .15s}
.cl-ann-img-btn:hover{background:linear-gradient(135deg,#E0E7FF 0%,#C7D2FE 100%);border-color:#6366F1}
.cl-ann-img-cost{font-size:11px;font-weight:500;color:#6366F1;margin-left:4px}
.cl-ann-img-loading{padding:30px;text-align:center;color:#6B7280;font-size:13px;background:#F9FAFB;border-radius:10px}
.cl-ann-img-wrap{position:relative;border-radius:10px;overflow:hidden;background:#F3F4F6}
.cl-ann-img{width:100%;max-height:320px;object-fit:cover;display:block}
.cl-ann-img-remove{position:absolute;top:8px;right:8px;width:28px;height:28px;background:rgba(0,0,0,.6);color:#fff;border:none;border-radius:50%;cursor:pointer;font-size:12px;display:flex;align-items:center;justify-content:center;font-family:inherit}
.cl-ann-img-remove:hover{background:rgba(0,0,0,.8)}
.cl-ann-spaces{display:flex;flex-direction:column;gap:6px;max-height:180px;overflow-y:auto;padding:4px;background:#F9FAFB;border-radius:8px}
.cl-ann-space{display:flex;align-items:center;gap:10px;padding:8px 10px;background:#fff;border-radius:8px;cursor:pointer;font-size:13px;border:1px solid transparent}
.cl-ann-space:hover{border-color:#E5E7EB}
.cl-ann-space input{width:16px;height:16px;accent-color:#F97316;cursor:pointer;flex-shrink:0}
.cl-ann-space-icon{font-size:16px;flex-shrink:0}
.cl-ann-space-name{flex:1;color:#1F2937;font-weight:500}
.cl-ann-hint{padding:12px;text-align:center;color:#6B7280;font-size:12px}
.cl-ann-footer{display:flex;gap:8px;margin-top:14px;justify-content:flex-end}
.cl-ann-btn{padding:9px 16px;border-radius:10px;font-size:13px;font-weight:600;cursor:pointer;border:none;font-family:inherit;transition:transform .1s}
.cl-ann-btn:active{transform:scale(.97)}
.cl-ann-btn:disabled{opacity:.6;cursor:not-allowed}
.cl-ann-btn-secondary{background:#F3F4F6;color:#6B7280}
.cl-ann-btn-secondary:hover{background:#E5E7EB}
.cl-ann-btn-primary{background:linear-gradient(135deg,#F97316 0%,#EA580C 100%);color:#fff}
.cl-ann-btn-primary:hover{box-shadow:0 4px 12px rgba(249,115,22,.3)}
.cl-ann-success{background:#ECFDF5;color:#047857;border:1px solid #A7F3D0;border-radius:10px;padding:14px;font-size:14px;text-align:center}
@media (max-width:480px){
  .cl-ann-footer{flex-direction:column-reverse}
  .cl-ann-btn{width:100%}
}`;
    if (!document.getElementById('cl-ann-styles')) {
        const s = document.createElement('style');
        s.id = 'cl-ann-styles';
        s.textContent = css;
        document.head.appendChild(s);
    }
})();
