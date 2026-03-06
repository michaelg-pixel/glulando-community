/**
 * glulando — Member Certificate Widget v1.0
 * Zeigt Zertifikat-Status + Claim-Button im Kurs-Player
 * Wird automatisch in die Sidebar eingefügt wenn Zertifikat verfügbar
 */
(function() {
    'use strict';

    let certLoaded = false, certCourseId = null;

    function checkCert() {
        const m = (location.hash || location.pathname).match(/\/courses\/(\d+)/);
        if (!m) { certLoaded = false; certCourseId = null; return; }
        if (m[1] === certCourseId && certLoaded) return;
        const sidebar = document.querySelector('.gl-player-sidebar');
        const footer = sidebar?.querySelector('.gl-sidebar-footer');
        if (!sidebar || !footer || sidebar.querySelector('.gl-cert-section')) return;
        certCourseId = m[1];
        certLoaded = true;
        loadCertStatus(certCourseId, sidebar, footer);
    }

    async function loadCertStatus(cid, sidebar, footer) {
        try {
            const tk = localStorage.getItem('gl_token');
            const r = await fetch('/api/v1/courses/' + cid + '/certificate/status', {
                headers: { Authorization: 'Bearer ' + tk }
            });
            const d = await r.json();
            const data = d?.data || d;
            if (!data?.available) return;

            const sec = document.createElement('div');
            sec.className = 'gl-cert-section';
            sec.style.cssText = 'border-top:1px solid rgba(255,255,255,.08);padding:12px 16px;';

            if (data.issued) {
                // Bereits ausgestellt
                sec.innerHTML = `
                    <div style="text-align:center;padding:16px;background:rgba(34,197,94,.08);border:1px solid rgba(34,197,94,.15);border-radius:12px;">
                        <div style="font-size:32px;margin-bottom:8px;">🎓</div>
                        <div style="font-size:13px;font-weight:600;color:#22c55e;margin-bottom:4px;">Zertifikat erhalten!</div>
                        <div style="font-size:11px;color:rgba(255,255,255,.4);margin-bottom:8px;">${esc(data.issued.certificate_number)}</div>
                        <button class="gl-cert-view" style="padding:6px 16px;border-radius:8px;border:none;background:linear-gradient(135deg,#22c55e,#16a34a);color:#fff;font-size:12px;font-weight:600;cursor:pointer;">📄 Anzeigen</button>
                    </div>`;
                sec.querySelector('.gl-cert-view')?.addEventListener('click', () => {
                    showCertificate(data.issued, tk);
                });
            } else if (data.eligible) {
                // Berechtigt — Claim-Button
                sec.innerHTML = `
                    <div style="text-align:center;padding:16px;background:rgba(99,102,241,.08);border:1px solid rgba(99,102,241,.15);border-radius:12px;">
                        <div style="font-size:32px;margin-bottom:8px;">🎓</div>
                        <div style="font-size:13px;font-weight:600;color:#818cf8;margin-bottom:4px;">${esc(data.certificate_title)}</div>
                        <div style="font-size:11px;color:rgba(255,255,255,.4);margin-bottom:8px;">Alle Quizze bestanden!</div>
                        <button class="gl-cert-claim" style="padding:8px 20px;border-radius:8px;border:none;background:linear-gradient(135deg,#6366f1,#a855f7);color:#fff;font-size:13px;font-weight:600;cursor:pointer;">🎓 Zertifikat abholen</button>
                    </div>`;
                sec.querySelector('.gl-cert-claim')?.addEventListener('click', async () => {
                    const btn = sec.querySelector('.gl-cert-claim');
                    btn.disabled = true; btn.textContent = '⏳ Wird erstellt...';
                    const cr = await fetch('/api/v1/courses/' + cid + '/certificate/claim', {
                        method: 'POST', headers: { Authorization: 'Bearer ' + tk }
                    });
                    const cd = await cr.json();
                    const issued = cd?.data?.certificate || cd?.certificate;
                    if (issued) {
                        showCertificate(issued, tk);
                        certLoaded = false; certCourseId = null; // Reload
                    } else {
                        btn.disabled = false; btn.textContent = '🎓 Zertifikat abholen';
                    }
                });
            } else {
                // Noch nicht berechtigt — Fortschritt zeigen
                const qp = data.quiz_progress || {};
                const pct = qp.total_count > 0 ? Math.round((qp.passed_count / qp.total_count) * 100) : 0;
                sec.innerHTML = `
                    <div style="padding:12px;background:rgba(255,255,255,.03);border:1px solid rgba(255,255,255,.06);border-radius:12px;">
                        <div style="display:flex;align-items:center;gap:8px;margin-bottom:8px;">
                            <span style="font-size:20px;">🎓</span>
                            <span style="font-size:12px;color:rgba(255,255,255,.5);">${esc(data.certificate_title)}</span>
                        </div>
                        <div style="background:#334155;height:6px;border-radius:3px;overflow:hidden;margin-bottom:6px;">
                            <div style="background:linear-gradient(90deg,#6366f1,#a855f7);height:100%;width:${pct}%;border-radius:3px;"></div>
                        </div>
                        <div style="font-size:11px;color:rgba(255,255,255,.35);">${qp.passed_count || 0} / ${qp.total_count || 0} Quizze bestanden</div>
                    </div>`;
            }

            sidebar.insertBefore(sec, footer);
        } catch (e) { console.warn('Cert status:', e); }
    }

    function showCertificate(issued, tk) {
        const overlay = document.createElement('div');
        overlay.className = 'modal-overlay';
        overlay.innerHTML = `
        <div class="modal" style="max-width:700px;max-height:90vh;overflow-y:auto;background:#fff;">
            <div style="text-align:right;padding:8px 16px;">
                <button class="cert-close" style="background:none;border:none;font-size:20px;cursor:pointer;color:#64748b;">✕</button>
            </div>
            <div style="padding:40px;text-align:center;border:3px solid #6366f1;margin:0 24px 24px;border-radius:16px;">
                <div style="font-size:32px;font-weight:800;color:#6366f1;margin-bottom:4px;">${esc(issued.course_title ? 'Teilnahmezertifikat' : 'Zertifikat')}</div>
                <div style="font-size:14px;color:#94a3b8;margin-bottom:24px;">Kursabschluss</div>
                <div style="font-size:28px;font-weight:700;color:#1e293b;margin-bottom:8px;">${esc(issued.member_name)}</div>
                <div style="font-size:14px;color:#64748b;max-width:450px;margin:0 auto 24px;">hat den Kurs <strong>${esc(issued.course_title)}</strong> erfolgreich abgeschlossen und alle Wissenstests mit einem Durchschnitt von <strong>${issued.quiz_avg_score}%</strong> bestanden.</div>
                <div style="display:flex;justify-content:center;gap:40px;margin-bottom:20px;">
                    <div style="text-align:center;"><div style="font-size:10px;color:#94a3b8;text-transform:uppercase;">Datum</div><div style="font-size:13px;color:#1e293b;">${new Date(issued.issued_at).toLocaleDateString('de-DE')}</div></div>
                    <div style="text-align:center;"><div style="font-size:10px;color:#94a3b8;text-transform:uppercase;">Zertifikat-Nr.</div><div style="font-size:13px;color:#1e293b;">${esc(issued.certificate_number)}</div></div>
                    <div style="text-align:center;"><div style="font-size:10px;color:#94a3b8;text-transform:uppercase;">Quizze</div><div style="font-size:13px;color:#1e293b;">${issued.quizzes_passed}/${issued.quizzes_total}</div></div>
                </div>
            </div>
            <div style="text-align:center;padding:0 24px 24px;">
                <button class="cert-print" style="padding:8px 20px;border-radius:8px;border:1px solid #e2e8f0;background:#fff;color:#1e293b;cursor:pointer;font-size:13px;">🖨️ Drucken</button>
            </div>
        </div>`;

        document.body.appendChild(overlay);
        overlay.querySelector('.cert-close')?.addEventListener('click', () => overlay.remove());
        overlay.addEventListener('click', e => { if (e.target === overlay) overlay.remove(); });
        overlay.querySelector('.cert-print')?.addEventListener('click', () => {
            const w = window.open('', '_blank');
            const content = overlay.querySelector('.modal').innerHTML;
            w.document.write('<html><head><title>Zertifikat</title><style>body{font-family:system-ui,sans-serif;}</style></head><body>' + content + '</body></html>');
            w.document.close();
            w.print();
        });
    }

    function esc(s) { const d = document.createElement('div'); d.textContent = s || ''; return d.innerHTML; }

    setInterval(checkCert, 800);
    window.addEventListener('hashchange', () => { certLoaded = false; certCourseId = null; });
    window.addEventListener('popstate', () => { certLoaded = false; certCourseId = null; });
})();
