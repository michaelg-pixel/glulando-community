/**
 * glulando.de — PPTX Wizard Error Patch v1.0
 * Macht Server-Diagnose (Quota/Auth/Curl) sichtbar, statt nur "X fehlgeschlagen".
 * Wraps PptxCourseWizard._generateScriptsSlideBySlide um Fehler-Capture + Toast.
 */
(function () {
    const tryWrap = () => {
        if (!window.PptxCourseWizard || PptxCourseWizard.__errPatched) return false;
        const orig = PptxCourseWizard._generateScriptsSlideBySlide;
        if (typeof orig !== 'function') return false;

        PptxCourseWizard._generateScriptsSlideBySlide = async function () {
            const origFetch = window.fetch;
            let firstErr = null;
            const wrappedFetch = async function (url, opts) {
                const r = await origFetch.apply(this, arguments);
                try {
                    if (typeof url === 'string' && url.includes('/pptx-course/generate-script-single/') && !r.ok && !firstErr) {
                        const clone = r.clone();
                        const j = await clone.json().catch(() => null);
                        if (j && j.message) firstErr = j.message;
                        else firstErr = `HTTP ${r.status}`;
                    }
                } catch (e) { /* silent */ }
                return r;
            };
            window.fetch = wrappedFetch;
            try {
                await orig.call(this);
            } finally {
                window.fetch = origFetch;
            }
            if (firstErr) {
                const status = document.getElementById('pcw-gen-status');
                if (status) {
                    status.textContent += ` — Fehler: ${firstErr}`;
                    status.style.color = '#ef4444';
                }
                window.showToast?.(`KI-Fehler: ${firstErr}`, 'error');
                console.error('[PPTX Wizard] Server-Diag:', firstErr);
            }
        };
        PptxCourseWizard.__errPatched = true;
        console.log('[PptxWizErrorPatch] v1.0 aktiv');
        return true;
    };
    if (!tryWrap()) {
        const iv = setInterval(() => { if (tryWrap()) clearInterval(iv); }, 200);
        setTimeout(() => clearInterval(iv), 10000);
    }
})();
