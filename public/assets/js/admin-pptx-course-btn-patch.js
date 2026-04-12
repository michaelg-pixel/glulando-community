/**
 * glulando.de — PPTX Button Patch v2.0
 * Fuegt den "PDF/PPTX hochladen" Button auf der Kursseite hinzu.
 * v2.0: Nutzt PageAdminCourses (Fallback wenn PageAdminCoursesMobile fehlt)
 */
(function() {
    var origPage = window.PageAdminCoursesMobile || window.PageAdminCourses;
    if (!origPage) return;

    var patched = async function(p, el) {
        await origPage(p, el);
        // Button-Row finden (flex container mit gap:8px oder gap:12px)
        var btnRow = el.querySelector('[style*="display:flex"][style*="gap:8px"]')
                  || el.querySelector('[style*="gap:12px"]');
        if (!btnRow) return;

        // Pruefen ob Button schon existiert
        if (document.getElementById('cw-btn-pptx')) return;

        var pptxBtn = document.createElement('button');
        pptxBtn.id = 'cw-btn-pptx';
        pptxBtn.style.cssText = 'display:flex;align-items:center;gap:6px;padding:10px 16px;background:linear-gradient(135deg,#F59E0B,#D97706);color:#fff;border:none;border-radius:10px;font-size:14px;font-weight:600;cursor:pointer';
        pptxBtn.innerHTML = '\uD83D\uDCCA PowerPoint';
        pptxBtn.addEventListener('click', function() {
            if (window.PptxCourseWizard) {
                PptxCourseWizard.open();
            } else {
                Toast.error('PPTX-Wizard wird geladen... Bitte Seite neu laden.');
            }
        });
        btnRow.insertBefore(pptxBtn, btnRow.firstChild);

        // Empty-State Button hinzufuegen
        var emptyState = el.querySelector('.empty-state');
        if (emptyState && !document.getElementById('cw-empty-pptx')) {
            var pptxEmpty = document.createElement('button');
            pptxEmpty.id = 'cw-empty-pptx';
            pptxEmpty.className = 'btn btn-lg';
            pptxEmpty.style.cssText = 'font-size:16px;padding:14px 32px;border-radius:14px;background:linear-gradient(135deg,#F59E0B,#D97706);color:#fff;border:none;margin-top:12px;cursor:pointer';
            pptxEmpty.textContent = '\uD83D\uDCCA PDF / PowerPoint hochladen';
            pptxEmpty.addEventListener('click', function() {
                if (window.PptxCourseWizard) PptxCourseWizard.open();
            });
            emptyState.appendChild(pptxEmpty);
        }
    };

    // Route registrieren (ueberschreibt vorherige)
    Router.add('/admin/courses', patched, { auth: true, admin: true });
})();
