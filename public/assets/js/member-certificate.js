/**
 * glulando — Member Certificate Widget v2.2
 * FIX: Claim mit try-catch, Error-Toast, Debug-Logging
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
                sec.innerHTML = certIssuedHtml(data);
                sec.querySelector('.gl-cert-view')?.addEventListener('click', () => {
                    loadAndShowCert(data.issued.certificate_number, tk);
                });
            } else if (data.eligible) {
                sec.innerHTML = certEligibleHtml(data);
                sec.querySelector('.gl-cert-claim')?.addEventListener('click', () => {
                    claimCertificate(cid, tk, sec);
                });
            } else {
                sec.innerHTML = certProgressHtml(data);
            }
            sidebar.insertBefore(sec, footer);
        } catch (e) { console.warn('Cert load error:', e); }
    }

    async function claimCertificate(cid, tk, sec) {
        const btn = sec.querySelector('.gl-cert-claim');
        if (!btn) return;
        btn.disabled = true;
        btn.textContent = '⏳ Wird erstellt...';

        try {
            const cr = await fetch('/api/v1/courses/' + cid + '/certificate/claim', {
                method: 'POST',
                headers: {
                    Authorization: 'Bearer ' + tk,
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({})
            });

            const cd = await cr.json();
            console.log('Cert claim response:', cd);

            if (!cr.ok) {
                const errMsg = cd?.error || cd?.message || 'Fehler beim Erstellen';
                alert('Zertifikat-Fehler: ' + errMsg);
                btn.disabled = false;
                btn.textContent = '🎓 Zertifikat abholen';
                return;
            }

            const issued = cd?.data?.certificate || cd?.certificate;
            const tpl = cd?.data?.template || cd?.template;

            if (issued) {
                showCertificate(issued, tpl);
                // Sidebar aktualisieren
                certLoaded = false;
                certCourseId = null;
            } else {
                alert('Zertifikat konnte nicht geladen werden. Bitte Seite neu laden.');
                btn.disabled = false;
                btn.textContent = '🎓 Zertifikat abholen';
            }
        } catch (e) {
            console.error('Cert claim error:', e);
            alert('Netzwerkfehler: ' + e.message);
            btn.disabled = false;
            btn.textContent = '🎓 Zertifikat abholen';
        }
    }

    function certIssuedHtml(data) {
        return `<div style="text-align:center;padding:16px;background:rgba(34,197,94,.08);border:1px solid rgba(34,197,94,.15);border-radius:12px;">
            <div style="font-size:32px;margin-bottom:8px;">🎓</div>
            <div style="font-size:13px;font-weight:600;color:#22c55e;margin-bottom:4px;">Zertifikat erhalten!</div>
            <div style="font-size:11px;color:rgba(255,255,255,.4);margin-bottom:8px;">${esc(data.issued.certificate_number)}</div>
            <button class="gl-cert-view" style="padding:6px 16px;border-radius:8px;border:none;background:linear-gradient(135deg,#22c55e,#16a34a);color:#fff;font-size:12px;font-weight:600;cursor:pointer;">📄 Anzeigen & Download</button>
        </div>`;
    }

    function certEligibleHtml(data) {
        return `<div style="text-align:center;padding:16px;background:rgba(99,102,241,.08);border:1px solid rgba(99,102,241,.15);border-radius:12px;">
            <div style="font-size:32px;margin-bottom:8px;">🎓</div>
            <div style="font-size:13px;font-weight:600;color:#818cf8;margin-bottom:4px;">${esc(data.certificate_title)}</div>
            <div style="font-size:11px;color:rgba(255,255,255,.4);margin-bottom:8px;">Alle Anforderungen erfüllt!</div>
            <button class="gl-cert-claim" style="padding:8px 20px;border-radius:8px;border:none;background:linear-gradient(135deg,#6366f1,#a855f7);color:#fff;font-size:13px;font-weight:600;cursor:pointer;">🎓 Zertifikat abholen</button>
        </div>`;
    }

    function certProgressHtml(data) {
        const qp = data.quiz_progress || {};
        const qPct = qp.total_count > 0 ? Math.round((qp.passed_count / qp.total_count) * 100) : 0;
        const vp = data.video_progress;
        const needVideos = data.require_all_videos && vp;
        const vPct = needVideos && vp.total > 0 ? Math.round((vp.completed / vp.total) * 100) : 0;

        let bars = `<div style="margin-bottom:${needVideos ? '8px' : '0'};">
            <div style="display:flex;justify-content:space-between;font-size:10px;color:rgba(255,255,255,.35);margin-bottom:3px;">
                <span>Quizze</span><span>${qp.passed_count || 0}/${qp.total_count || 0}</span>
            </div>
            <div style="background:#334155;height:5px;border-radius:3px;overflow:hidden;">
                <div style="background:linear-gradient(90deg,#6366f1,#a855f7);height:100%;width:${qPct}%;border-radius:3px;"></div>
            </div>
        </div>`;

        if (needVideos) {
            bars += `<div>
                <div style="display:flex;justify-content:space-between;font-size:10px;color:rgba(255,255,255,.35);margin-bottom:3px;">
                    <span>Videos</span><span>${vp.completed || 0}/${vp.total || 0}</span>
                </div>
                <div style="background:#334155;height:5px;border-radius:3px;overflow:hidden;">
                    <div style="background:linear-gradient(90deg,#22c55e,#16a34a);height:100%;width:${vPct}%;border-radius:3px;"></div>
                </div>
            </div>`;
        }

        return `<div style="padding:12px;background:rgba(255,255,255,.03);border:1px solid rgba(255,255,255,.06);border-radius:12px;">
            <div style="display:flex;align-items:center;gap:8px;margin-bottom:10px;">
                <span style="font-size:20px;">🎓</span>
                <span style="font-size:12px;color:rgba(255,255,255,.5);">${esc(data.certificate_title)}</span>
            </div>
            ${bars}
        </div>`;
    }

    async function loadAndShowCert(certNumber, tk) {
        try {
            const r = await fetch('/api/v1/certificates/' + certNumber, {
                headers: { Authorization: 'Bearer ' + tk }
            });
            const d = await r.json();
            console.log('Cert render response:', d);
            const cert = d?.data?.certificate || d?.certificate;
            if (cert) showCertificate(cert, cert);
            else alert('Zertifikat konnte nicht geladen werden.');
        } catch (e) {
            console.error('Cert load error:', e);
            alert('Fehler: ' + e.message);
        }
    }

    function showCertificate(issued, tpl) {
        try {
            tpl = tpl || issued;
            const bg = tpl.bg_color || '#ffffff';
            const ac = tpl.accent_color || '#6366f1';
            const tc = tpl.text_color || '#1e293b';
            const bgImg = tpl.bg_image_url || '';
            const logo = tpl.logo_url || '';
            const sig = tpl.signature_url || '';
            const title = tpl.cert_title || tpl.title || 'Teilnahmezertifikat';
            const subtitle = tpl.subtitle || '';
            const desc = tpl.description || 'hat den Kurs erfolgreich abgeschlossen.';
            const issuer = tpl.issuer_name || '';
            const issuerTitle = tpl.issuer_title || '';
            const dateStr = issued.issued_at ? new Date(issued.issued_at).toLocaleDateString('de-DE') : new Date().toLocaleDateString('de-DE');

            const overlay = document.createElement('div');
            overlay.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.7);z-index:2000;display:flex;align-items:center;justify-content:center;padding:16px;';
            overlay.innerHTML = `
            <div style="max-width:750px;width:100%;max-height:90vh;overflow-y:auto;border-radius:16px;box-shadow:0 25px 60px rgba(0,0,0,.4);">
                <div id="cert-print-area" style="padding:48px 40px;text-align:center;background:${bg};${bgImg ? 'background-image:url(' + esc(bgImg) + ');background-size:cover;background-position:center;' : ''}">
                    <div style="border:3px solid ${ac};border-radius:16px;padding:40px 32px;${bgImg ? 'background:rgba(255,255,255,.88);backdrop-filter:blur(4px);' : ''}">
                        ${logo ? '<img src="' + esc(logo) + '" style="max-height:56px;margin-bottom:20px;" onerror="this.style.display=\'none\'">' : ''}
                        <div style="font-size:28px;font-weight:800;color:${ac};letter-spacing:1px;">${esc(title)}</div>
                        ${subtitle ? '<div style="font-size:14px;color:' + tc + ';opacity:.5;margin:4px 0 24px;">' + esc(subtitle) + '</div>' : '<div style="margin-bottom:24px;"></div>'}
                        <div style="font-size:26px;font-weight:700;color:${tc};margin-bottom:8px;">${esc(issued.member_name)}</div>
                        <div style="font-size:14px;color:${tc};opacity:.65;max-width:480px;margin:0 auto 28px;line-height:1.6;">${esc(desc)}</div>
                        <div style="display:flex;justify-content:center;gap:48px;margin-bottom:24px;flex-wrap:wrap;">
                            <div><div style="font-size:10px;color:${tc};opacity:.35;text-transform:uppercase;letter-spacing:1px;">Datum</div><div style="font-size:14px;color:${tc};margin-top:4px;">${dateStr}</div></div>
                            <div><div style="font-size:10px;color:${tc};opacity:.35;text-transform:uppercase;letter-spacing:1px;">Zertifikat-Nr.</div><div style="font-size:14px;color:${tc};margin-top:4px;">${esc(issued.certificate_number)}</div></div>
                            <div><div style="font-size:10px;color:${tc};opacity:.35;text-transform:uppercase;letter-spacing:1px;">Ergebnis</div><div style="font-size:14px;color:${tc};margin-top:4px;">${issued.quiz_avg_score || 0}%</div></div>
                        </div>
                        ${sig || issuer ? '<div style="margin-top:20px;border-top:1px solid ' + ac + '30;padding-top:16px;">' +
                            (sig ? '<img src="' + esc(sig) + '" style="max-height:48px;margin-bottom:6px;" onerror="this.style.display=\'none\'">' : '') +
                            (issuer ? '<div style="font-size:14px;font-weight:600;color:' + tc + ';">' + esc(issuer) + '</div>' : '') +
                            (issuerTitle ? '<div style="font-size:12px;color:' + tc + ';opacity:.45;">' + esc(issuerTitle) + '</div>' : '') +
                        '</div>' : ''}
                    </div>
                </div>
                <div style="display:flex;justify-content:center;gap:12px;padding:16px;background:#1e293b;border-radius:0 0 16px 16px;">
                    <button id="cert-close" style="padding:8px 20px;border-radius:8px;border:1px solid #475569;background:transparent;color:#e2e8f0;cursor:pointer;font-size:13px;">✕ Schließen</button>
                    <button id="cert-print" style="padding:8px 20px;border-radius:8px;border:none;background:#6366f1;color:#fff;cursor:pointer;font-size:13px;font-weight:600;">🖨️ Drucken / PDF</button>
                </div>
            </div>`;

            document.body.appendChild(overlay);

            overlay.querySelector('#cert-close')?.addEventListener('click', () => overlay.remove());
            overlay.addEventListener('click', e => { if (e.target === overlay) overlay.remove(); });

            overlay.querySelector('#cert-print')?.addEventListener('click', () => {
                const area = overlay.querySelector('#cert-print-area');
                const printWin = window.open('', '_blank', 'width=800,height=600');
                if (!printWin) { alert('Popup-Blocker aktiv! Bitte erlaube Popups für diese Seite.'); return; }
                printWin.document.write('<html><head><title>Zertifikat - ' + esc(issued.certificate_number) + '</title>');
                printWin.document.write('<style>*{margin:0;padding:0;box-sizing:border-box;}body{font-family:Inter,system-ui,sans-serif;}@media print{body{-webkit-print-color-adjust:exact;print-color-adjust:exact;}}</style>');
                printWin.document.write('</head><body>' + area.outerHTML + '</body></html>');
                printWin.document.close();
                setTimeout(() => printWin.print(), 500);
            });

            console.log('Certificate overlay displayed');
        } catch (e) {
            console.error('showCertificate error:', e);
            alert('Anzeigefehler: ' + e.message);
        }
    }

    function esc(s) { const d = document.createElement('div'); d.textContent = s || ''; return d.innerHTML; }

    setInterval(checkCert, 800);
    window.addEventListener('hashchange', () => { certLoaded = false; certCourseId = null; });
    window.addEventListener('popstate', () => { certLoaded = false; certCourseId = null; });
})();
