/**
 * glulando — Course Cover Buttons Patch v1.0
 * Fuegt "3D Cover generieren" + "Download" Buttons im Kurs-Editor hinzu
 */
(function(){
    'use strict';

    function injectCoverButtons() {
        // Thumbnail-Input finden
        const thumbInputs = document.querySelectorAll('input[placeholder*="Thumbnail"], input[value*="/uploads/covers/"], input[value*="fal.media"]');
        let thumbInput = null;
        document.querySelectorAll('label').forEach(l => {
            if (l.textContent.includes('Thumbnail')) {
                const container = l.closest('.form-group, div');
                if (container) thumbInput = container.querySelector('input[type="text"], input[type="url"]');
            }
        });
        if (!thumbInput && thumbInputs.length) thumbInput = thumbInputs[0];
        if (!thumbInput) return;

        const container = thumbInput.closest('.form-group, div');
        if (!container || container.querySelector('.gl-cover-btns')) return;

        // Kurs-ID aus Modal/URL extrahieren
        const getCourseId = () => {
            const modal = thumbInput.closest('[data-course-id], .modal, .modal-content');
            if (modal?.dataset?.courseId) return modal.dataset.courseId;
            const idInput = document.querySelector('input[name="course_id"], [data-field="id"]');
            if (idInput?.value) return idInput.value;
            // Aus PATCH-URL extrahieren
            const editBtn = document.querySelector('.btn-save-course, [onclick*="saveCourse"]');
            const m = window.__glEditCourseId || null;
            return m;
        };

        const btnWrap = document.createElement('div');
        btnWrap.className = 'gl-cover-btns';
        btnWrap.style.cssText = 'display:flex;gap:8px;margin-top:8px;';

        // Generate Button
        const genBtn = document.createElement('button');
        genBtn.type = 'button';
        genBtn.innerHTML = '📦 3D Cover generieren';
        genBtn.style.cssText = 'padding:8px 14px;border-radius:8px;border:none;background:linear-gradient(135deg,#4F46E5,#7C3AED);color:#fff;font-size:13px;font-weight:600;cursor:pointer;transition:all 0.2s;';
        genBtn.onmouseenter = () => genBtn.style.transform = 'scale(1.03)';
        genBtn.onmouseleave = () => genBtn.style.transform = 'scale(1)';

        // Download Button (initial hidden)
        const dlBtn = document.createElement('a');
        dlBtn.innerHTML = '⬇️ Cover Download';
        dlBtn.style.cssText = 'padding:8px 14px;border-radius:8px;border:1px solid #4F46E5;background:transparent;color:#818CF8;font-size:13px;font-weight:600;cursor:pointer;text-decoration:none;display:none;transition:all 0.2s;';
        dlBtn.target = '_blank';

        // Wenn Thumbnail schon ein Cover ist, Download-Button zeigen
        if (thumbInput.value && thumbInput.value.includes('/uploads/covers/')) {
            dlBtn.style.display = 'inline-flex';
        }

        genBtn.addEventListener('click', async () => {
            const courseId = getCourseId();
            if (!courseId) {
                // Kurs muss erst gespeichert werden
                alert('Bitte speichere den Kurs zuerst, dann Cover generieren.');
                return;
            }
            genBtn.innerHTML = '⏳ Generiere...';
            genBtn.disabled = true;
            try {
                const token = localStorage.getItem('gl_token');
                const res = await fetch(`/api/v1/admin/courses/${courseId}/generate-cover`, {
                    method: 'POST',
                    headers: { 'Authorization': 'Bearer ' + token, 'Content-Type': 'application/json' }
                });
                const data = await res.json();
                if (data.success && data.data?.thumbnail_url) {
                    thumbInput.value = data.data.thumbnail_url;
                    thumbInput.dispatchEvent(new Event('input', { bubbles: true }));
                    // Thumbnail-Preview aktualisieren
                    const preview = container.querySelector('img');
                    if (preview) preview.src = data.data.thumbnail_url;
                    // Download-Button aktivieren
                    dlBtn.href = `/api/v1/admin/courses/${courseId}/cover-download`;
                    dlBtn.style.display = 'inline-flex';
                    genBtn.innerHTML = '✅ Cover erstellt!';
                    setTimeout(() => { genBtn.innerHTML = '📦 3D Cover neu generieren'; genBtn.disabled = false; }, 2000);
                } else {
                    genBtn.innerHTML = '❌ Fehler';
                    setTimeout(() => { genBtn.innerHTML = '📦 3D Cover generieren'; genBtn.disabled = false; }, 2000);
                }
            } catch (e) {
                genBtn.innerHTML = '❌ Netzwerkfehler';
                setTimeout(() => { genBtn.innerHTML = '📦 3D Cover generieren'; genBtn.disabled = false; }, 2000);
            }
        });

        btnWrap.appendChild(genBtn);
        btnWrap.appendChild(dlBtn);
        container.appendChild(btnWrap);
    }

    // Kurs-ID tracken wenn Editor geoeffnet wird
    document.addEventListener('click', (e) => {
        const editBtn = e.target.closest('[onclick*="editCourse"], .btn-edit-course, [data-action="edit-course"]');
        if (editBtn) {
            const id = editBtn.dataset?.courseId || editBtn.closest('[data-course-id]')?.dataset?.courseId;
            if (id) window.__glEditCourseId = id;
        }
    });

    // MutationObserver fuer Modal-Injection
    const obs = new MutationObserver(() => {
        if (document.querySelector('.modal-body, .modal-content')) {
            setTimeout(injectCoverButtons, 300);
        }
    });
    obs.observe(document.body, { childList: true, subtree: true });

    // Initial check
    setTimeout(injectCoverButtons, 1000);
})();
