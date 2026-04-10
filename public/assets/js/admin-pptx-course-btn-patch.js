/**
 * glulando.de — PPTX Button Patch v1.0
 * F&uuml;gt den "PowerPoint hochladen" Button auf der Kursseite hinzu
 */
(function() {
    const origPage = window.PageAdminCoursesMobile;
    if (!origPage) return;

    window.PageAdminCoursesMobile = async function(p, el) {
        await origPage(p, el);
        // Insert PPTX button after existing buttons
        const btnRow = el.querySelector('div[style*="display:flex;gap:8px"]');
        if (!btnRow) return;
        const pptxBtn = document.createElement('button');
        pptxBtn.id = 'cw-btn-pptx';
        pptxBtn.style.cssText = 'display:flex;align-items:center;gap:6px;padding:10px 16px;background:linear-gradient(135deg,#F59E0B,#D97706);color:#fff;border:none;border-radius:10px;font-size:14px;font-weight:600;cursor:pointer';
        pptxBtn.innerHTML = '\uD83D\uDCCA PowerPoint';
        pptxBtn.addEventListener('click', function() {
            if (window.PptxCourseWizard) PptxCourseWizard.open();
            else if (window.showToast) showToast('PPTX-Wizard nicht geladen', 'error');
        });
        // Insert as first button
        btnRow.insertBefore(pptxBtn, btnRow.firstChild);

        // Also add to empty state if present
        const emptyKi = document.getElementById('cw-empty-ki');
        if (emptyKi && !document.getElementById('cw-empty-pptx')) {
            const pptxEmpty = document.createElement('button');
            pptxEmpty.id = 'cw-empty-pptx';
            pptxEmpty.className = 'btn btn-lg';
            pptxEmpty.style.cssText = 'font-size:16px;padding:14px 32px;border-radius:14px;background:linear-gradient(135deg,#F59E0B,#D97706);color:#fff;border:none';
            pptxEmpty.textContent = '\uD83D\uDCCA PowerPoint hochladen';
            pptxEmpty.addEventListener('click', function() {
                if (window.PptxCourseWizard) PptxCourseWizard.open();
            });
            emptyKi.parentElement.insertBefore(pptxEmpty, emptyKi);
        }
    };
    // Re-register route
    Router.add('/admin/courses', window.PageAdminCoursesMobile, { auth: true, admin: true });
})();
