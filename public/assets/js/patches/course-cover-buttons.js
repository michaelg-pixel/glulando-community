/**
 * glulando — Course Cover Buttons Patch v1.1
 * v1.1 FIX: Download-href setzen wenn Cover schon existiert, getCourseId robuster
 */
(function(){
    'use strict';

    function injectCoverButtons() {
        let thumbInput = null;
        document.querySelectorAll('label').forEach(l => {
            if (l.textContent.includes('Thumbnail')) {
                const container = l.closest('.form-group, div');
                if (container) thumbInput = container.querySelector('input[type="text"], input[type="url"]');
            }
        });
        if (!thumbInput) return;

        const container = thumbInput.closest('.form-group, div');
        if (!container || container.querySelector('.gl-cover-btns')) return;

        const getCourseId = () => {
            // 1. data-attribute auf Modal
            const modal = thumbInput.closest('[data-course-id]');
            if (modal?.dataset?.courseId) return modal.dataset.courseId;
            // 2. Globale Variable vom Editor
            if (window.__glEditCourseId) return window.__glEditCourseId;
            // 3. Hidden input im Modal
            const hiddenId = document.querySelector('.modal input[name="id"], .modal [data-field="id"]');
            if (hiddenId?.value) return hiddenId.value;
            // 4. URL-basiert (admin/courses/edit/15)
            const m = location.hash.match(/courses?\D+(\d+)/);
            if (m) return m[1];
            return null;
        };

        const btnWrap = document.createElement('div');
        btnWrap.className = 'gl-cover-btns';
        btnWrap.style.cssText = 'display:flex;gap:8px;margin-top:8px;flex-wrap:wrap;';

        const genBtn = document.createElement('button');
        genBtn.type = 'button';
        genBtn.innerHTML = '📦 3D Cover generieren';
        genBtn.style.cssText = 'padding:8px 14px;border-radius:8px;border:none;background:linear-gradient(135deg,#4F46E5,#7C3AED);color:#fff;font-size:13px;font-weight:600;cursor:pointer;transition:all 0.2s;';
        genBtn.onmouseenter = () => genBtn.style.transform = 'scale(1.03)';
        genBtn.onmouseleave = () => genBtn.style.transform = 'scale(1)';

        const dlBtn = document.createElement('a');
        dlBtn.innerHTML = '⬇️ Cover Download';
        dlBtn.style.cssText = 'padding:8px 14px;border-radius:8px;border:1px solid #4F46E5;background:transparent;color:#818CF8;font-size:13px;font-weight:600;cursor:pointer;text-decoration:none;display:none;align-items:center;transition:all 0.2s;';

        // v1.1 FIX: Download-Button mit korrektem href wenn Cover schon existiert
        const courseId = getCourseId();
        if (thumbInput.value && thumbInput.value.includes('/uploads/covers/') && courseId) {
            dlBtn.href = `/api/v1/admin/courses/${courseId}/cover-download`;
            dlBtn.style.display = 'inline-flex';
        }

        genBtn.addEventListener('click', async () => {
            const id = getCourseId();
            if (!id) { alert('Bitte speichere den Kurs zuerst.'); return; }
            genBtn.innerHTML = '⏳ Generiere...';
            genBtn.disabled = true;
            try {
                const token = localStorage.getItem('gl_token');
                const res = await fetch(`/api/v1/admin/courses/${id}/generate-cover`, {
                    method: 'POST',
                    headers: { 'Authorization': 'Bearer ' + token, 'Content-Type': 'application/json' }
                });
                const data = await res.json();
                if (data.success && data.data?.thumbnail_url) {
                    thumbInput.value = data.data.thumbnail_url;
                    thumbInput.dispatchEvent(new Event('input', { bubbles: true }));
                    thumbInput.dispatchEvent(new Event('change', { bubbles: true }));
                    const preview = container.querySelector('img');
                    if (preview) preview.src = data.data.thumbnail_url + '?t=' + Date.now();
                    dlBtn.href = `/api/v1/admin/courses/${id}/cover-download`;
                    dlBtn.style.display = 'inline-flex';
                    genBtn.innerHTML = '✅ Cover erstellt!';
                    setTimeout(() => { genBtn.innerHTML = '📦 Neu generieren'; genBtn.disabled = false; }, 2000);
                } else {
                    genBtn.innerHTML = '❌ ' + (data.message || 'Fehler');
                    setTimeout(() => { genBtn.innerHTML = '📦 3D Cover generieren'; genBtn.disabled = false; }, 3000);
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

    // Kurs-ID tracken
    document.addEventListener('click', (e) => {
        const btn = e.target.closest('[data-course-id], [onclick*="editCourse"], .btn-edit-course');
        if (btn) {
            const id = btn.dataset?.courseId || btn.getAttribute('data-id');
            if (id) window.__glEditCourseId = id;
        }
    });

    const obs = new MutationObserver(() => {
        if (document.querySelector('.modal-body, .modal-content')) {
            setTimeout(injectCoverButtons, 400);
        }
    });
    obs.observe(document.body, { childList: true, subtree: true });
    setTimeout(injectCoverButtons, 1000);
})();
