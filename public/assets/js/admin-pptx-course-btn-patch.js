/**
 * glulando.de — PPTX Button + Style Patch v3.1
 * Fix: origPage lazy-resolved to prevent race condition on hard refresh
 */
(function() {
    var patched = async function(p, el) {
        // Lazy resolve — sicher auch bei spätem Script-Load
        var origPage = window.PageAdminCoursesMobile || window.PageAdminCourses;
        if (!origPage) return;

        await origPage(p, el);

        // Warte bis DOM gerendert
        await new Promise(function(r) { setTimeout(r, 50); });

        // Button-Container finden
        var header = el.querySelector('[style*="justify-content:space-between"]')
                  || el.querySelector('.flex.justify-between');
        if (!header) return;

        var oldBtns = header.querySelector('[style*="gap:12px"]')
                   || header.querySelector('[style*="gap:8px"]');
        if (!oldBtns) return;

        // Prüfen ob Buttons bereits eingefügt
        if (oldBtns.querySelector('#cw-btn-pptx')) return;

        oldBtns.style.cssText = 'display:flex;gap:8px';
        oldBtns.innerHTML = '';

        // 1. PowerPoint (orange)
        var pptxBtn = document.createElement('button');
        pptxBtn.id = 'cw-btn-pptx';
        pptxBtn.style.cssText = 'display:flex;align-items:center;gap:6px;padding:10px 16px;background:linear-gradient(135deg,#F59E0B,#D97706);color:#fff;border:none;border-radius:10px;font-size:14px;font-weight:600;cursor:pointer';
        pptxBtn.innerHTML = '\uD83D\uDCCA PowerPoint';
        pptxBtn.addEventListener('click', function() {
            if (window.PptxCourseWizard) PptxCourseWizard.open();
            else Toast.error('PPTX-Wizard wird geladen...');
        });

        // 2. Mit KI (lila)
        var kiBtn = document.createElement('button');
        kiBtn.id = 'cw-btn-ki';
        kiBtn.style.cssText = 'display:flex;align-items:center;gap:6px;padding:10px 16px;background:linear-gradient(135deg,#8B5CF6,#6D28D9);color:#fff;border:none;border-radius:10px;font-size:14px;font-weight:600;cursor:pointer';
        kiBtn.innerHTML = '\uD83E\uDD16 Mit KI';
        kiBtn.addEventListener('click', function() {
            if (window.CourseWizard) CourseWizard.open();
            else Toast.error('KI-Wizard wird geladen...');
        });

        // 3. Manuell (outlined)
        var manBtn = document.createElement('button');
        manBtn.id = 'cw-btn-manual';
        manBtn.style.cssText = 'display:flex;align-items:center;gap:6px;padding:10px 16px;background:#EFF6FF;color:#3B82F6;border:1px solid #BFDBFE;border-radius:10px;font-size:14px;font-weight:600;cursor:pointer';
        manBtn.innerHTML = '\u270F\uFE0F Manuell';
        manBtn.addEventListener('click', function() {
            if (typeof openCourseEditor === 'function') openCourseEditor(null, null, function() { Router.navigate('/admin/courses'); });
            else Toast.error('Editor wird geladen...');
        });

        oldBtns.appendChild(pptxBtn);
        oldBtns.appendChild(kiBtn);
        oldBtns.appendChild(manBtn);

        // Titel anpassen
        var title = header.querySelector('.page-title, h1');
        if (title) title.style.cssText = 'margin:0;font-size:20px';
    };

    Router.add('/admin/courses', patched, { auth: true, admin: true });
})();
