/**
 * glulando.de — PPTX Course Wizard v1.1
 * v1.1: ~3000 Woerter Script-Generierung, Wortanzahl konfigurierbar
 * Upload PowerPoint → Preview Slides → Edit Scripts → Generate Course
 */

window.PptxCourseWizard = {
    jobId: null,
    slides: [],
    courseTitle: '',

    open() {
        this.jobId = null; this.slides = []; this.courseTitle = '';
        this._renderOverlay();
    },

    close() {
        const o = document.getElementById('pcw-overlay');
        if (o) { o.classList.remove('pcw-visible'); setTimeout(() => o.remove(), 300); }
    },

    _renderOverlay() {
        document.getElementById('pcw-overlay')?.remove();
        const o = document.createElement('div'); o.id = 'pcw-overlay';
        o.innerHTML = `
        <div class="pcw-panel">
            <div class="pcw-header">
                <div class="pcw-header-left"><span style="font-size:20px">&#128202;</span><span>Kurs aus PowerPoint</span></div>
                <button class="pcw-close" onclick="PptxCourseWizard.close()">&times;</button>
            </div>
            <div class="pcw-body" id="pcw-body"></div>
        </div>`;
        document.body.appendChild(o);
        requestAnimationFrame(() => o.classList.add('pcw-visible'));
        this._showUploadStep();
    },

    // ─── Step 1: Upload ───
    _showUploadStep() {
        const body = document.getElementById('pcw-body');
        body.innerHTML = `
        <div class="pcw-upload-zone" id="pcw-dropzone">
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
        const dz = document.getElementById('pcw-dropzone');
        const fi = document.getElementById('pcw-file');
        dz.addEventListener('dragover', e => { e.preventDefault(); dz.classList.add('pcw-drag'); });
        dz.addEventListener('dragleave', () => dz.classList.remove('pcw-drag'));
        dz.addEventListener('drop', e => { e.preventDefault(); dz.classList.remove('pcw-drag'); if (e.dataTransfer.files[0]) this._uploadFile(e.dataTransfer.files[0]); });
        fi.addEventListener('change', () => { if (fi.files[0]) this._uploadFile(fi.files[0]); });
    },

    async _uploadFile(file) {
        if (!file.name.toLowerCase().endsWith('.pptx') && !file.name.toLowerCase().endsWith('.ppt')) {
            window.showToast?.('Nur PPTX-Dateien erlaubt', 'error'); return;
        }
        document.getElementById('pcw-dropzone').style.display = 'none';
        document.getElementById('pcw-upload-progress').style.display = 'block';
        const fill = document.getElementById('pcw-prog-fill');
        const text = document.getElementById('pcw-prog-text');
        const fd = new FormData(); fd.append('file', file);
        try {
            const xhr = new XMLHttpRequest();
            xhr.upload.onprogress = e => { if (e.lengthComputable) { const p = Math.round(e.loaded / e.total * 100); fill.style.width = p + '%'; text.textContent = `Upload: ${p}%`; } };
            const resp = await new Promise((resolve, reject) => {
                xhr.onload = () => resolve(JSON.parse(xhr.responseText));
                xhr.onerror = () => reject(new Error('Upload fehlgeschlagen'));
                xhr.open('POST', '/api/v1/admin/pptx-course/upload');
                xhr.setRequestHeader('Authorization', 'Bearer ' + localStorage.getItem('gl_token'));
                xhr.send(fd);
            });
            if (!resp.success) throw new Error(resp.message || 'Fehler');
            this.jobId = resp.data.job_id;
            this.slides = resp.data.slides || [];
            this.courseTitle = resp.data.course_title || 'Neuer Kurs';
            fill.style.width = '100%'; text.textContent = `${this.slides.length} Folien erkannt!`;
            setTimeout(() => this._showSlidesStep(), 800);
        } catch (e) {
            text.textContent = '\u274c ' + e.message;
            document.getElementById('pcw-dropzone').style.display = '';
        }
    },

    // ─── Step 2: Slides Preview + Script Editing ───
    _showSlidesStep() {
        const body = document.getElementById('pcw-body');
        const n = this.slides.length;
        const wps = n > 0 ? Math.round(3000 / n) : 300;
        let html = `
        <div class="pcw-step-header">
            <input type="text" id="pcw-title" class="pcw-title-input" value="${this._esc(this.courseTitle)}" placeholder="Kurstitel">
            <span class="pcw-badge">${n} Folien</span>
        </div>
        <div class="pcw-actions-row" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
            <select id="pcw-word-target" class="pcw-input-sm" style="min-width:130px" title="Gesamt-Wortanzahl f&uuml;r alle Scripts">
                <option value="1500">~1.500 W&ouml;rter (~10 Min)</option>
                <option value="3000" selected>~3.000 W&ouml;rter (~20 Min)</option>
                <option value="5000">~5.000 W&ouml;rter (~35 Min)</option>
                <option value="8000">~8.000 W&ouml;rter (~55 Min)</option>
            </select>
            <button class="pcw-btn pcw-btn-secondary" onclick="PptxCourseWizard._generateScripts()">&#x1F916; Scripts generieren</button>
        </div>
        <p id="pcw-word-info" class="pcw-hint" style="margin:4px 0 12px;font-size:12px"></p>
        <div class="pcw-slides-list" id="pcw-slides">`;
        this.slides.forEach((s, i) => {
            const notes = s.tts_script || s.speaker_notes || '';
            const title = s.lesson_title || s.title || `Folie ${i + 1}`;
            const modTitle = s.module_title || 'Modul 1';
            const wc = notes ? notes.split(/\s+/).length : 0;
            html += `
            <div class="pcw-slide-card" data-idx="${i}">
                <div class="pcw-slide-header">
                    <span class="pcw-slide-num">${i + 1}</span>
                    <input type="text" class="pcw-slide-title" value="${this._esc(title)}" data-field="lesson_title" data-id="${s.id}">
                    ${wc > 0 ? `<span class="pcw-badge" style="font-size:11px;margin-left:auto">${wc} W.</span>` : ''}
                </div>
                ${s.slide_image_url ? `<img src="${s.slide_image_url}" class="pcw-slide-img" alt="Folie ${i + 1}">` : ''}
                <div class="pcw-slide-fields">
                    <label>Modul</label>
                    <input type="text" class="pcw-input-sm" value="${this._esc(modTitle)}" data-field="module_title" data-id="${s.id}">
                    <label>Voiceover-Script</label>
                    <textarea class="pcw-script-area" rows="${wc > 100 ? 6 : 3}" data-field="tts_script" data-id="${s.id}" placeholder="Text f&uuml;r das Voiceover...">${this._esc(notes)}</textarea>
                </div>
            </div>`;
        });
        html += `</div>
        <div class="pcw-bottom-bar">
            <button class="pcw-btn" onclick="PptxCourseWizard._saveSlides()">&#128190; Speichern</button>
            <button class="pcw-btn pcw-btn-primary" onclick="PptxCourseWizard._createCourse()">&#127891; Kurs erstellen</button>
        </div>`;
        body.innerHTML = html;
        this._updateWordInfo();
    },

    _updateWordInfo() {
        const info = document.getElementById('pcw-word-info');
        if (!info) return;
        let total = 0;
        document.querySelectorAll('[data-field="tts_script"]').forEach(ta => {
            total += (ta.value || '').split(/\s+/).filter(w => w).length;
        });
        const mins = Math.round(total / 150);
        info.textContent = total > 0 ? `Aktuell: ${total.toLocaleString('de')} W\u00f6rter (~${mins} Min Sprechzeit)` : '';
    },

    async _generateScripts() {
        const btn = document.querySelector('.pcw-btn-secondary');
        if (btn) { btn.disabled = true; btn.textContent = '\u23f3 Generiere Scripts...'; }
        const totalWords = parseInt(document.getElementById('pcw-word-target')?.value || '3000');
        try {
            const token = localStorage.getItem('gl_token');
            const r = await fetch(`/api/v1/admin/pptx-course/generate-scripts/${this.jobId}`, {
                method: 'POST', headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
                body: JSON.stringify({ tone: 'professionell', language: 'de', total_words: totalWords })
            });
            const j = await r.json();
            if (!j.success) throw new Error(j.message);
            this.slides = j.data.slides || this.slides;
            const genWords = j.data.total_words || 0;
            this._showSlidesStep();
            window.showToast?.(`Scripts generiert! ~${genWords.toLocaleString('de')} W\u00f6rter`, 'success');
        } catch (e) {
            window.showToast?.(e.message, 'error');
            if (btn) { btn.disabled = false; btn.textContent = '\uD83E\uDD16 Scripts generieren'; }
        }
    },

    async _saveSlides() {
        const cards = document.querySelectorAll('.pcw-slide-card');
        const updates = [];
        cards.forEach((card, i) => {
            const id = card.querySelector('[data-id]')?.dataset.id;
            updates.push({
                id: parseInt(id),
                slide_number: i + 1,
                lesson_title: card.querySelector('[data-field="lesson_title"]')?.value || '',
                module_title: card.querySelector('[data-field="module_title"]')?.value || '',
                tts_script: card.querySelector('[data-field="tts_script"]')?.value || ''
            });
        });
        try {
            const token = localStorage.getItem('gl_token');
            const r = await fetch(`/api/v1/admin/pptx-course/slides/${this.jobId}`, {
                method: 'PUT', headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
                body: JSON.stringify({ slides: updates })
            });
            const j = await r.json();
            if (!j.success) throw new Error(j.message);
            window.showToast?.('Gespeichert!', 'success');
        } catch (e) { window.showToast?.(e.message, 'error'); }
    },

    // ─── Step 3: Create Course ───
    async _createCourse() {
        await this._saveSlides();
        const title = document.getElementById('pcw-title')?.value || this.courseTitle;
        try {
            const token = localStorage.getItem('gl_token');
            const r = await fetch(`/api/v1/admin/pptx-course/create-course/${this.jobId}`, {
                method: 'POST', headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
                body: JSON.stringify({ title })
            });
            const j = await r.json();
            if (!j.success) throw new Error(j.message);
            this._showDoneStep(j.data);
        } catch (e) { window.showToast?.(e.message, 'error'); }
    },

    _showDoneStep(data) {
        const body = document.getElementById('pcw-body');
        body.innerHTML = `
        <div class="pcw-done">
            <div style="font-size:48px;margin-bottom:12px">&#127881;</div>
            <h3>Kurs erstellt!</h3>
            <p><strong>${this._esc(data.title || this.courseTitle)}</strong></p>
            <p class="pcw-hint">${data.modules} Module &middot; ${data.lessons} Lektionen</p>
            <div class="pcw-done-actions">
                <button class="pcw-btn pcw-btn-primary" onclick="PptxCourseWizard.close(); Router.navigate('/admin/courses')">&#128218; Zu meinen Kursen</button>
            </div>
        </div>`;
    },

    _esc(s) { return (s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }
};
