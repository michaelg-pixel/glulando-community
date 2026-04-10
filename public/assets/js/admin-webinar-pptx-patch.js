/**
 * glulando.de — Webinar PPTX Patch v1.0
 * F&uuml;gt den PowerPoint-Upload Button auf der Webinar-Seite hinzu.
 * Nutzt den bestehenden PptxCourseWizard im Webinar-Modus:
 * Upload PPTX → Parse → Scripts → Video → Webinar erstellen → Admin konfiguriert Rest
 */
(function() {
    const origPage = window.PageAdminWebinars;
    if (!origPage) return;

    window.PageAdminWebinars = async function(p, el) {
        await origPage(p, el);
        // Find button row
        const btnRow = el.querySelector('[style*="display:flex"][style*="gap:8px"]');
        if (!btnRow) return;

        const pptxBtn = document.createElement('button');
        pptxBtn.style.cssText = 'display:flex;align-items:center;gap:6px;padding:10px 16px;background:linear-gradient(135deg,#F59E0B,#D97706);color:#fff;border:none;border-radius:10px;font-size:14px;font-weight:600;cursor:pointer';
        pptxBtn.innerHTML = '\uD83D\uDCCA PowerPoint';
        pptxBtn.addEventListener('click', function() {
            openWebinarPptxWizard();
        });
        btnRow.insertBefore(pptxBtn, btnRow.firstChild);
    };
    Router.add('/admin/webinars', window.PageAdminWebinars, { auth: true, admin: true });

    // ─── Webinar PPTX Wizard (lightweight, reuses PPTX course infra) ───
    function openWebinarPptxWizard() {
        document.getElementById('wpw-overlay')?.remove();
        var o = document.createElement('div'); o.id = 'wpw-overlay';
        o.style.cssText = 'position:fixed;inset:0;z-index:9999;background:rgba(0,0,0,.6);display:flex;align-items:center;justify-content:center;opacity:0;transition:opacity .3s';
        o.innerHTML = '<div class="pcw-panel" style="width:min(95vw,560px);max-height:90vh;display:flex;flex-direction:column;background:var(--bg-primary,#fff);border-radius:16px;box-shadow:0 24px 64px rgba(0,0,0,.3);overflow:hidden">'
            + '<div style="display:flex;align-items:center;justify-content:space-between;padding:14px 18px;border-bottom:1px solid var(--border-color,#e5e7eb)">'
            + '<div style="display:flex;align-items:center;gap:8px;font-weight:600;font-size:15px"><span style="font-size:20px">\uD83C\uDF99</span>Webinar aus PowerPoint</div>'
            + '<button onclick="document.getElementById(\'wpw-overlay\').remove()" style="background:none;border:none;font-size:22px;cursor:pointer;color:var(--text-secondary,#666)">&times;</button>'
            + '</div>'
            + '<div id="wpw-body" style="flex:1;overflow-y:auto;padding:18px;-webkit-overflow-scrolling:touch"></div>'
            + '</div>';
        document.body.appendChild(o);
        requestAnimationFrame(function() { o.style.opacity = '1'; });
        showUploadStep();
    }

    var wpwJobId = null, wpwSlides = [], wpwTitle = '';

    function showUploadStep() {
        var body = document.getElementById('wpw-body');
        body.innerHTML = '<div style="border:2px dashed var(--border-color,#d1d5db);border-radius:12px;padding:40px 24px;text-align:center">'
            + '<div style="font-size:40px;margin-bottom:8px">\uD83D\uDCC1</div>'
            + '<p><strong>PowerPoint f&uuml;r dein Webinar hochladen</strong></p>'
            + '<p style="color:var(--text-tertiary,#9ca3af);font-size:13px;margin-top:4px">Die Pr&auml;sentation wird in ein Webinar-Video umgewandelt.</p>'
            + '<input type="file" id="wpw-file" accept=".pptx,.ppt" style="display:none">'
            + '<button onclick="document.getElementById(\'wpw-file\').click()" style="margin-top:12px;padding:8px 20px;background:var(--primary,#6366f1);color:#fff;border:none;border-radius:8px;font-size:14px;font-weight:600;cursor:pointer">Datei w&auml;hlen</button>'
            + '</div>'
            + '<div id="wpw-progress" style="display:none;text-align:center;padding:20px 0">'
            + '<div style="height:6px;background:var(--bg-tertiary,#e5e7eb);border-radius:3px;overflow:hidden;margin:12px 0"><div id="wpw-fill" style="height:100%;background:var(--primary,#6366f1);border-radius:3px;width:0;transition:width .4s"></div></div>'
            + '<p id="wpw-text" style="color:var(--text-tertiary,#9ca3af);font-size:13px">Wird hochgeladen...</p>'
            + '</div>';
        document.getElementById('wpw-file').addEventListener('change', function() {
            if (this.files[0]) uploadPptx(this.files[0]);
        });
    }

    async function uploadPptx(file) {
        if (!file.name.toLowerCase().match(/\.pptx?$/)) { Toast.error('Nur PPTX-Dateien'); return; }
        document.querySelector('#wpw-body > div:first-child').style.display = 'none';
        document.getElementById('wpw-progress').style.display = 'block';
        var fill = document.getElementById('wpw-fill'), text = document.getElementById('wpw-text');
        var fd = new FormData(); fd.append('file', file);
        try {
            var xhr = new XMLHttpRequest();
            xhr.upload.onprogress = function(e) { if (e.lengthComputable) { var p = Math.round(e.loaded / e.total * 100); fill.style.width = p + '%'; text.textContent = 'Upload: ' + p + '%'; } };
            var resp = await new Promise(function(resolve, reject) {
                xhr.onload = function() { resolve(JSON.parse(xhr.responseText)); };
                xhr.onerror = function() { reject(new Error('Upload fehlgeschlagen')); };
                xhr.open('POST', '/api/v1/admin/pptx-course/upload');
                xhr.setRequestHeader('Authorization', 'Bearer ' + localStorage.getItem('gl_token'));
                xhr.send(fd);
            });
            if (!resp.success) throw new Error(resp.message || 'Fehler');
            wpwJobId = resp.data.job_id;
            wpwSlides = resp.data.slides || [];
            wpwTitle = resp.data.course_title || 'Webinar';
            fill.style.width = '100%';
            text.textContent = wpwSlides.length + ' Folien erkannt!';
            setTimeout(showSlidesStep, 600);
        } catch (e) {
            text.textContent = '\u274c ' + e.message;
            document.querySelector('#wpw-body > div:first-child').style.display = '';
        }
    }

    function showSlidesStep() {
        var body = document.getElementById('wpw-body');
        var html = '<div style="display:flex;align-items:center;gap:10px;margin-bottom:12px">'
            + '<input type="text" id="wpw-title" value="' + esc(wpwTitle) + '" placeholder="Webinar-Titel" style="flex:1;font-size:16px;font-weight:600;border:1px solid var(--border-color,#d1d5db);border-radius:8px;padding:8px 12px;background:var(--bg-primary,#fff);color:var(--text-primary,#111)">'
            + '<span style="background:var(--primary-bg,#eef2ff);color:var(--primary,#6366f1);padding:4px 10px;border-radius:20px;font-size:12px;font-weight:600;white-space:nowrap">' + wpwSlides.length + ' Folien</span>'
            + '</div>'
            + '<button id="wpw-gen-scripts" style="margin-bottom:14px;padding:8px 16px;background:var(--bg-secondary,#f9fafb);border:1px solid var(--border-color,#d1d5db);border-radius:8px;font-size:13px;font-weight:500;cursor:pointer">\uD83E\uDD16 Scripts generieren</button>'
            + '<div id="wpw-slides" style="display:flex;flex-direction:column;gap:10px">';
        wpwSlides.forEach(function(s, i) {
            var notes = s.speaker_notes || s.tts_script || '';
            var title = s.lesson_title || s.title || 'Folie ' + (i + 1);
            html += '<div style="border:1px solid var(--border-color,#e5e7eb);border-radius:10px;padding:12px;background:var(--bg-secondary,#f9fafb)">'
                + '<div style="display:flex;align-items:center;gap:8px;margin-bottom:8px">'
                + '<span style="width:24px;height:24px;border-radius:50%;background:var(--primary,#6366f1);color:#fff;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;flex-shrink:0">' + (i + 1) + '</span>'
                + '<input type="text" class="wpw-stitle" value="' + esc(title) + '" data-id="' + s.id + '" style="flex:1;font-weight:500;border:1px solid transparent;border-radius:6px;padding:4px 8px;font-size:14px;background:transparent">'
                + '</div>'
                + (s.slide_image_url ? '<img src="' + s.slide_image_url + '" style="width:100%;border-radius:8px;margin-bottom:8px;border:1px solid var(--border-color,#e5e7eb)">' : '')
                + '<textarea class="wpw-script" rows="2" data-id="' + s.id + '" placeholder="Voiceover-Script..." style="width:100%;border:1px solid var(--border-color,#d1d5db);border-radius:6px;padding:8px 10px;font-size:13px;resize:vertical;min-height:50px;font-family:inherit;background:var(--bg-primary,#fff);color:var(--text-primary,#111)">' + esc(notes) + '</textarea>'
                + '</div>';
        });
        html += '</div>'
            + '<div style="display:flex;gap:8px;justify-content:flex-end;padding-top:14px;border-top:1px solid var(--border-color,#e5e7eb);margin-top:14px">'
            + '<button id="wpw-save" style="padding:8px 16px;border:1px solid var(--border-color,#d1d5db);border-radius:8px;background:var(--bg-primary,#fff);font-size:13px;font-weight:500;cursor:pointer">\uD83D\uDCBE Speichern</button>'
            + '<button id="wpw-create" style="padding:8px 20px;background:var(--primary,#6366f1);color:#fff;border:none;border-radius:8px;font-size:14px;font-weight:600;cursor:pointer">\uD83C\uDF99 Webinar erstellen</button>'
            + '</div>';
        body.innerHTML = html;

        document.getElementById('wpw-gen-scripts').addEventListener('click', generateScripts);
        document.getElementById('wpw-save').addEventListener('click', saveSlides);
        document.getElementById('wpw-create').addEventListener('click', createWebinar);
    }

    async function generateScripts() {
        var btn = document.getElementById('wpw-gen-scripts');
        btn.disabled = true; btn.textContent = '\u23f3 Generiere...';
        try {
            var r = await fetch('/api/v1/admin/pptx-course/generate-scripts/' + wpwJobId, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + localStorage.getItem('gl_token') },
                body: JSON.stringify({ tone: 'webinar-praesentierend', language: 'de' })
            });
            var j = await r.json();
            if (!j.success) throw new Error(j.message);
            wpwSlides = j.data.slides || wpwSlides;
            showSlidesStep();
            Toast.success('Scripts generiert!');
        } catch (e) {
            Toast.error(e.message);
            btn.disabled = false; btn.textContent = '\uD83E\uDD16 Scripts generieren';
        }
    }

    async function saveSlides() {
        var updates = [];
        document.querySelectorAll('.wpw-stitle').forEach(function(el, i) {
            updates.push({
                id: parseInt(el.dataset.id),
                slide_number: i + 1,
                lesson_title: el.value,
                tts_script: document.querySelectorAll('.wpw-script')[i]?.value || '',
                module_title: 'Webinar'
            });
        });
        try {
            var r = await fetch('/api/v1/admin/pptx-course/slides/' + wpwJobId, {
                method: 'PUT',
                headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + localStorage.getItem('gl_token') },
                body: JSON.stringify({ slides: updates })
            });
            var j = await r.json();
            if (j.success) Toast.success('Gespeichert!');
            else throw new Error(j.message);
        } catch (e) { Toast.error(e.message); }
    }

    async function createWebinar() {
        await saveSlides();
        var title = document.getElementById('wpw-title')?.value || wpwTitle;
        var btn = document.getElementById('wpw-create');
        btn.disabled = true; btn.textContent = '\u23f3 Erstelle Webinar...';

        try {
            // Concatenate all scripts as webinar transcript
            var scripts = [];
            document.querySelectorAll('.wpw-script').forEach(function(el) {
                if (el.value.trim()) scripts.push(el.value.trim());
            });
            var fullScript = scripts.join('\n\n');

            var r = await fetch('/api/v1/admin/webinars', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + localStorage.getItem('gl_token') },
                body: JSON.stringify({
                    title: title,
                    description: 'Erstellt aus PowerPoint (' + wpwSlides.length + ' Folien)',
                    type: 'evergreen',
                    chat_enabled: 1,
                    status: 'upcoming',
                    pptx_job_id: wpwJobId
                })
            });
            var j = await r.json();
            if (!j.success) throw new Error(j.message);

            // Save script as webinar_scripts entry
            var webinarId = j.data?.id || j.id;
            if (webinarId && fullScript) {
                try {
                    await fetch('/api/v1/admin/webinars/' + webinarId, {
                        method: 'PATCH',
                        headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + localStorage.getItem('gl_token') },
                        body: JSON.stringify({ description: fullScript.substring(0, 2000) })
                    });
                } catch(e) {}
            }

            // Link slides to webinar
            wpwSlides.forEach(function(s) {
                if (s.id) {
                    fetch('/api/v1/admin/pptx-course/slides/' + wpwJobId, {
                        method: 'PUT',
                        headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + localStorage.getItem('gl_token') },
                        body: JSON.stringify({ slides: [{ id: s.id, module_title: 'Webinar #' + webinarId }] })
                    }).catch(function(){});
                }
            });

            // Done
            document.getElementById('wpw-body').innerHTML = '<div style="text-align:center;padding:40px 20px">'
                + '<div style="font-size:48px;margin-bottom:12px">\uD83C\uDF89</div>'
                + '<h3 style="margin:0 0 4px;font-size:18px">Webinar erstellt!</h3>'
                + '<p style="color:var(--text-tertiary,#9ca3af);font-size:13px">' + esc(title) + ' &middot; ' + wpwSlides.length + ' Folien</p>'
                + '<p style="color:var(--text-tertiary,#9ca3af);font-size:12px;margin-top:8px">Konfiguriere jetzt Zeitplan, Chat, CTA und weitere Einstellungen.</p>'
                + '<div style="display:flex;gap:8px;justify-content:center;margin-top:20px;flex-wrap:wrap">'
                + '<button id="wpw-edit" style="padding:10px 20px;background:var(--primary,#6366f1);color:#fff;border:none;border-radius:8px;font-size:14px;font-weight:600;cursor:pointer">\u270F\uFE0F Webinar bearbeiten</button>'
                + '<button id="wpw-list" style="padding:10px 20px;border:1px solid var(--border-color,#d1d5db);border-radius:8px;font-size:14px;font-weight:500;cursor:pointer;background:var(--bg-primary,#fff)">\uD83D\uDCCB Zu meinen Webinaren</button>'
                + '</div></div>';
            document.getElementById('wpw-edit')?.addEventListener('click', function() {
                document.getElementById('wpw-overlay')?.remove();
                if (typeof openWebinarEditor === 'function') {
                    openWebinarEditor(webinarId, j.data || j, function() { Router.navigate('/admin/webinars'); });
                } else Router.navigate('/admin/webinars');
            });
            document.getElementById('wpw-list')?.addEventListener('click', function() {
                document.getElementById('wpw-overlay')?.remove();
                Router.navigate('/admin/webinars');
            });
        } catch (e) {
            Toast.error(e.message);
            btn.disabled = false; btn.textContent = '\uD83C\uDF99 Webinar erstellen';
        }
    }

    function esc(s) { return (s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }
})();
