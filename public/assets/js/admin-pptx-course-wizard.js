/**
 * glulando.de — PPTX Course Wizard v1.4
 * v1.4: Slide-Bild-Status anzeigen, Re-Parse-Button wenn Bilder fehlen
 * v1.3: Token per getValidToken() bei JEDEM Request frisch gelesen
 * v1.2: Slide-by-Slide Script-Generierung (kein Timeout), Wort-Counter
 */

window.PptxCourseWizard = {
    jobId: null, slides: [], courseTitle: '', imagesExtracted: 0,

    open() { this.jobId = null; this.slides = []; this.courseTitle = ''; this.imagesExtracted = 0; this._renderOverlay(); },

    close() {
        const o = document.getElementById('pcw-overlay');
        if (o) { o.classList.remove('pcw-visible'); setTimeout(() => o.remove(), 300); }
    },

    _token() {
        return (typeof window.getValidToken === 'function')
            ? window.getValidToken()
            : (typeof State !== 'undefined' && State.token) || localStorage.getItem('gl_token') || '';
    },

    _renderOverlay() {
        document.getElementById('pcw-overlay')?.remove();
        const o = document.createElement('div'); o.id = 'pcw-overlay';
        o.innerHTML = `<div class="pcw-panel"><div class="pcw-header">
            <div class="pcw-header-left"><span style="font-size:20px">&#128202;</span><span>Kurs aus PowerPoint</span></div>
            <button class="pcw-close" onclick="PptxCourseWizard.close()">&times;</button>
        </div><div class="pcw-body" id="pcw-body"></div></div>`;
        document.body.appendChild(o);
        requestAnimationFrame(() => o.classList.add('pcw-visible'));
        this._showUploadStep();
    },

    _showUploadStep() {
        const body = document.getElementById('pcw-body');
        body.innerHTML = `<div class="pcw-upload-zone" id="pcw-dropzone">
            <div class="pcw-upload-icon">&#128193;</div>
            <p><strong>PowerPoint-Datei hochladen</strong></p>
            <p class="pcw-hint">PPTX-Datei hierher ziehen oder klicken</p>
            <input type="file" id="pcw-file" accept=".pptx,.ppt" style="display:none">
            <button class="pcw-btn pcw-btn-primary" onclick="document.getElementById('pcw-file').click()">Datei w&auml;hlen</button>
        </div>
        <div id="pcw-upload-progress" style="display:none" class="pcw-progress-wrap">
            <div class="pcw-progress-bar"><div id="pcw-prog-fill" class="pcw-progress-fill"></div></div>
            <p id="pcw-prog-text" class="pcw-hint">Wird hochgeladen...</p>
        </div>`;
        const dz = document.getElementById('pcw-dropzone'), fi = document.getElementById('pcw-file');
        dz.addEventListener('dragover', e => { e.preventDefault(); dz.classList.add('pcw-drag'); });
        dz.addEventListener('dragleave', () => dz.classList.remove('pcw-drag'));
        dz.addEventListener('drop', e => { e.preventDefault(); dz.classList.remove('pcw-drag'); if (e.dataTransfer.files[0]) this._uploadFile(e.dataTransfer.files[0]); });
        fi.addEventListener('change', () => { if (fi.files[0]) this._uploadFile(fi.files[0]); });
    },

    async _uploadFile(file) {
        if (!file.name.toLowerCase().endsWith('.pptx') && !file.name.toLowerCase().endsWith('.ppt')) { window.showToast?.('Nur PPTX-Dateien erlaubt','error'); return; }
        document.getElementById('pcw-dropzone').style.display = 'none';
        document.getElementById('pcw-upload-progress').style.display = 'block';
        const fill = document.getElementById('pcw-prog-fill'), text = document.getElementById('pcw-prog-text');
        const fd = new FormData(); fd.append('file', file);
        try {
            const xhr = new XMLHttpRequest();
            xhr.upload.onprogress = e => { if (e.lengthComputable) { const p = Math.round(e.loaded/e.total*100); fill.style.width=p+'%'; text.textContent=`Upload: ${p}%`; } };
            const resp = await new Promise((res, rej) => {
                xhr.onload = () => { try { res(JSON.parse(xhr.responseText)); } catch (e) { rej(new Error('Server-Antwort nicht lesbar')); } };
                xhr.onerror = () => rej(new Error('Upload fehlgeschlagen'));
                xhr.open('POST', '/api/v1/admin/pptx-course/upload');
                xhr.setRequestHeader('Authorization', 'Bearer ' + this._token());
                xhr.send(fd);
            });
            if (!resp.success) throw new Error(resp.message || 'Fehler');
            this.jobId = resp.data.job_id;
            this.slides = resp.data.slides || [];
            this.courseTitle = resp.data.course_title || 'Neuer Kurs';
            this.imagesExtracted = resp.data.images_extracted || 0;
            fill.style.width = '100%';
            text.textContent = `${this.slides.length} Folien erkannt` + (this.imagesExtracted > 0 ? ` \u00b7 ${this.imagesExtracted} Bilder` : '');
            setTimeout(() => this._showSlidesStep(), 800);
        } catch (e) { text.textContent = '\u274c ' + e.message; document.getElementById('pcw-dropzone').style.display = ''; }
    },

    _showSlidesStep() {
        const body = document.getElementById('pcw-body'), n = this.slides.length;
        const hasImages = this.slides.some(s => s.slide_image_url);
        let html = `<div class="pcw-step-header">
            <input type="text" id="pcw-title" class="pcw-title-input" value="${this._esc(this.courseTitle)}" placeholder="Kurstitel">
            <span class="pcw-badge">${n} Folien</span>
        </div>`;

        // v1.4: Warnung wenn keine Slide-Bilder
        if (!hasImages) {
            html += `<div id="pcw-img-warn" style="background:var(--card-bg,#1e293b);border:1px solid #f59e0b;border-radius:10px;padding:12px 16px;margin:0 0 12px;font-size:13px">
                <strong style="color:#f59e0b">&#9888; Keine Slide-Bilder extrahiert</strong>
                <p class="pcw-hint" style="margin:4px 0 8px">Die Videos verwenden dann generierte Hintergrundbilder statt der Original-Folien.</p>
                <button class="pcw-btn pcw-btn-secondary" style="font-size:12px;padding:6px 14px" onclick="PptxCourseWizard._reParse()">&#128260; Bilder neu generieren</button>
                <span id="pcw-reparse-status" class="pcw-hint" style="margin-left:8px"></span>
            </div>`;
        }

        html += `<div class="pcw-actions-row" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
            <select id="pcw-word-target" class="pcw-input-sm" style="min-width:130px">
                <option value="1500">~1.500 W. (~10 Min)</option>
                <option value="3000" selected>~3.000 W. (~20 Min)</option>
                <option value="5000">~5.000 W. (~35 Min)</option>
                <option value="8000">~8.000 W. (~55 Min)</option>
            </select>
            <button class="pcw-btn pcw-btn-secondary" id="pcw-gen-btn" onclick="PptxCourseWizard._generateScriptsSlideBySlide()">&#x1F916; Scripts generieren</button>
        </div>
        <div id="pcw-gen-progress" style="display:none;margin:8px 0">
            <div class="pcw-progress-bar"><div id="pcw-gen-fill" class="pcw-progress-fill" style="width:0%;transition:width .3s"></div></div>
            <p id="pcw-gen-status" class="pcw-hint" style="margin:4px 0 0;font-size:12px"></p>
        </div>
        <p id="pcw-word-info" class="pcw-hint" style="margin:4px 0 12px;font-size:12px"></p>
        <div class="pcw-slides-list" id="pcw-slides">`;
        this.slides.forEach((s, i) => {
            const notes = s.tts_script || s.speaker_notes || '';
            const title = s.lesson_title || s.title || `Folie ${i+1}`;
            const modTitle = s.module_title || 'Modul 1';
            const wc = notes ? notes.split(/\s+/).filter(w=>w).length : 0;
            const hasImg = !!s.slide_image_url;
            html += `<div class="pcw-slide-card" data-idx="${i}">
                <div class="pcw-slide-header">
                    <span class="pcw-slide-num">${i+1}</span>
                    <input type="text" class="pcw-slide-title" value="${this._esc(title)}" data-field="lesson_title" data-id="${s.id}">
                    ${hasImg ? '<span style="font-size:11px;color:#22c55e" title="Slide-Bild vorhanden">&#127912;</span>' : '<span style="font-size:11px;color:#f59e0b" title="Kein Slide-Bild">&#9888;</span>'}
                    ${wc > 0 ? `<span class="pcw-badge" style="font-size:11px;margin-left:auto" data-wc="${i}">${wc} W.</span>` : ''}
                </div>
                ${hasImg ? `<img src="${s.slide_image_url}" class="pcw-slide-img" alt="Folie ${i+1}" loading="lazy">` : ''}
                <div class="pcw-slide-fields">
                    <label>Modul</label>
                    <input type="text" class="pcw-input-sm" value="${this._esc(modTitle)}" data-field="module_title" data-id="${s.id}">
                    <label>Voiceover-Script</label>
                    <textarea class="pcw-script-area" rows="${wc > 100 ? 6 : 3}" data-field="tts_script" data-id="${s.id}" placeholder="Text f&uuml;r das Voiceover...">${this._esc(notes)}</textarea>
                </div>
            </div>`;
        });
        html += `</div><div class="pcw-bottom-bar">
            <button class="pcw-btn" onclick="PptxCourseWizard._saveSlides()">&#128190; Speichern</button>
            <button class="pcw-btn pcw-btn-primary" onclick="PptxCourseWizard._createCourse()">&#127891; Kurs erstellen</button>
        </div>`;
        body.innerHTML = html;
        this._updateWordInfo();
    },

    /** v1.4: Re-Parse — Slide-Bilder nachgenerieren */
    async _reParse() {
        const status = document.getElementById('pcw-reparse-status');
        if (status) status.textContent = 'Generiere Bilder...';
        try {
            const r = await fetch(`/api/v1/admin/pptx-course/re-parse/${this.jobId}`, {
                method: 'POST', headers: { 'Authorization': 'Bearer ' + this._token() }
            });
            const j = await r.json();
            if (!j.success) throw new Error(j.message || 'Fehler');
            const updated = j.data?.updated || 0;
            if (updated > 0) {
                window.showToast?.(`${updated} Slide-Bilder generiert!`, 'success');
                // Slides neu laden
                const sr = await fetch(`/api/v1/admin/pptx-course/slides/${this.jobId}`, {
                    headers: { 'Authorization': 'Bearer ' + this._token() }
                });
                const sj = await sr.json();
                if (sj.success) { this.slides = sj.data.slides || []; this._showSlidesStep(); }
            } else {
                if (status) status.textContent = 'Keine Bilder erstellt. LibreOffice/Pillow installiert?';
                window.showToast?.('Keine Bilder generiert. Pr\u00fcfe Server-Pakete.', 'warning');
            }
        } catch (e) {
            if (status) status.textContent = '\u274c ' + e.message;
        }
    },

    _updateWordInfo() {
        const info = document.getElementById('pcw-word-info'); if (!info) return;
        let total = 0;
        document.querySelectorAll('[data-field="tts_script"]').forEach(ta => { total += (ta.value || '').split(/\s+/).filter(w => w).length; });
        info.textContent = total > 0 ? `Aktuell: ${total.toLocaleString('de')} W\u00f6rter (~${Math.round(total / 150)} Min Sprechzeit)` : '';
    },

    async _generateScriptsSlideBySlide() {
        const btn = document.getElementById('pcw-gen-btn');
        const progWrap = document.getElementById('pcw-gen-progress');
        const progFill = document.getElementById('pcw-gen-fill');
        const progStatus = document.getElementById('pcw-gen-status');
        if (btn) { btn.disabled = true; btn.textContent = '\u23f3 Generiere...'; }
        if (progWrap) progWrap.style.display = 'block';
        const totalWords = parseInt(document.getElementById('pcw-word-target')?.value || '3000');
        const n = this.slides.length, wps = Math.round(totalWords / n);
        let totalGen = 0, done = 0, failed = 0;
        for (let i = 0; i < n; i++) {
            const slideNum = this.slides[i].slide_number || (i + 1);
            if (progStatus) progStatus.textContent = `Folie ${slideNum}/${n} wird generiert...`;
            if (progFill) progFill.style.width = Math.round((i / n) * 100) + '%';
            const currentToken = this._token();
            try {
                let r = await fetch(`/api/v1/admin/pptx-course/generate-script-single/${this.jobId}/${slideNum}`, {
                    method: 'POST', headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + currentToken },
                    body: JSON.stringify({ tone: 'professionell', language: 'de', words_per_slide: wps })
                });
                if (r.status === 401) {
                    if (typeof API !== 'undefined') await API.refreshToken().catch(() => {});
                    r = await fetch(`/api/v1/admin/pptx-course/generate-script-single/${this.jobId}/${slideNum}`, {
                        method: 'POST', headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + this._token() },
                        body: JSON.stringify({ tone: 'professionell', language: 'de', words_per_slide: wps })
                    });
                }
                const j = await r.json();
                if (j.success && j.data?.script) {
                    const ta = document.querySelector(`[data-field="tts_script"][data-id="${this.slides[i].id}"]`);
                    if (ta) { ta.value = j.data.script; ta.rows = Math.max(3, Math.ceil(j.data.script.length / 200)); }
                    totalGen += j.data.word_count || 0;
                    this.slides[i].tts_script = j.data.script;
                    done++;
                } else { failed++; }
            } catch (e) { failed++; }
        }
        if (progFill) progFill.style.width = '100%';
        if (progStatus) progStatus.textContent = `Fertig! ${totalGen.toLocaleString('de')} W\u00f6rter` + (failed > 0 ? ` (${failed} fehlgeschlagen)` : '');
        if (btn) { btn.disabled = false; btn.textContent = '\uD83E\uDD16 Scripts neu generieren'; }
        this._updateWordInfo();
        window.showToast?.(`${done}/${n} Scripts (~${totalGen.toLocaleString('de')} W.)`, failed > 0 ? 'warning' : 'success');
    },

    async _saveSlides() {
        const cards = document.querySelectorAll('.pcw-slide-card'), updates = [];
        cards.forEach((card, i) => {
            const id = card.querySelector('[data-id]')?.dataset.id;
            updates.push({ id: parseInt(id), slide_number: i + 1,
                lesson_title: card.querySelector('[data-field="lesson_title"]')?.value || '',
                module_title: card.querySelector('[data-field="module_title"]')?.value || '',
                tts_script: card.querySelector('[data-field="tts_script"]')?.value || '' });
        });
        try {
            const r = await fetch(`/api/v1/admin/pptx-course/slides/${this.jobId}`, {
                method: 'PUT', headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + this._token() },
                body: JSON.stringify({ slides: updates })
            });
            const j = await r.json(); if (!j.success) throw new Error(j.message);
            window.showToast?.('Gespeichert!', 'success');
        } catch (e) { window.showToast?.(e.message, 'error'); }
    },

    async _createCourse() {
        await this._saveSlides();
        const title = document.getElementById('pcw-title')?.value || this.courseTitle;
        try {
            const r = await fetch(`/api/v1/admin/pptx-course/create-course/${this.jobId}`, {
                method: 'POST', headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + this._token() },
                body: JSON.stringify({ title })
            });
            const j = await r.json(); if (!j.success) throw new Error(j.message);
            this._showDoneStep(j.data);
        } catch (e) { window.showToast?.(e.message, 'error'); }
    },

    _showDoneStep(data) {
        document.getElementById('pcw-body').innerHTML = `<div class="pcw-done">
            <div style="font-size:48px;margin-bottom:12px">&#127881;</div>
            <h3>Kurs erstellt!</h3><p><strong>${this._esc(data.title || this.courseTitle)}</strong></p>
            <p class="pcw-hint">${data.modules} Module &middot; ${data.lessons} Lektionen</p>
            <div class="pcw-done-actions"><button class="pcw-btn pcw-btn-primary" onclick="PptxCourseWizard.close();Router.navigate('/admin/courses')">&#128218; Zu meinen Kursen</button></div>
        </div>`;
    },

    _esc(s) { return (s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
};
