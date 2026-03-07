/**
 * glulando — Public Legal Page v1.0
 * Route: /legal/:type (kein Login erforderlich)
 * Rendert Impressum, Datenschutz, AGB, Widerrufsbelehrung
 */

async function PagePublicLegal({ type }, el) {
    // Sidebar verstecken
    const nav = document.querySelector('.sidebar') || document.getElementById('sidebar');
    if (nav) nav.style.display = 'none';
    const main = document.querySelector('.main-content') || document.getElementById('main-content');
    if (main) { main.style.marginLeft = '0'; main.style.padding = '0'; }
    el.style.cssText = 'min-height:100vh;padding:0;margin:0;max-width:100%;';

    // Typ-Mapping
    const typeMap = { impressum:'impressum', datenschutz:'datenschutz', privacy:'datenschutz', agb:'agb', tos:'agb', widerrufsbelehrung:'widerrufsbelehrung', widerruf:'widerrufsbelehrung', avv:'avv' };
    const mapped = typeMap[type] || type;

    el.innerHTML = '<div style="display:flex;align-items:center;justify-content:center;min-height:60vh;"><div class="spinner"></div></div>';

    try {
        const res = await fetch(`/api/v1/legal/${mapped}`);
        if (!res.ok) { el.innerHTML = _legalNotFound(); return; }
        const json = await res.json();
        const page = json?.data;
        if (!page?.content) { el.innerHTML = _legalNotFound(); return; }

        document.title = (page.title || mapped) + ' — glulando';

        el.innerHTML = `
        <div style="max-width:800px;margin:0 auto;padding:40px 20px 60px;">
            <div style="margin-bottom:32px;">
                <a href="/" data-link style="color:var(--primary,#1E40AF);text-decoration:none;font-size:14px;">← Zurück zur Startseite</a>
            </div>
            <h1 style="font-size:clamp(24px,4vw,36px);font-weight:800;margin:0 0 8px;">${H.esc(page.title)}</h1>
            <div style="font-size:13px;color:#6B7280;margin-bottom:32px;">
                Version ${H.esc(page.version || '1.0')} • Zuletzt aktualisiert: ${page.updated_at ? new Date(page.updated_at).toLocaleDateString('de-DE') : '–'}
            </div>
            <div class="legal-content" style="line-height:1.8;font-size:15px;">${page.content}</div>
            <div style="margin-top:48px;padding-top:24px;border-top:1px solid #E5E7EB;text-align:center;font-size:12px;color:#9CA3AF;">
                ${_legalFooterLinks(mapped)}
            </div>
        </div>
        <style>
            .legal-content h2 { font-size:20px;font-weight:700;margin:28px 0 12px;padding-top:16px;border-top:1px solid #F3F4F6; }
            .legal-content h3 { font-size:17px;font-weight:600;margin:20px 0 8px; }
            .legal-content p { margin:0 0 12px; }
            .legal-content ul, .legal-content ol { margin:0 0 12px;padding-left:24px; }
            .legal-content li { margin-bottom:4px; }
            .legal-content a { color:var(--primary,#1E40AF); }
            @media(max-width:480px) { .legal-content { font-size:14px; } }
        </style>`;
    } catch {
        el.innerHTML = _legalNotFound();
    }
}

function _legalFooterLinks(current) {
    const links = [
        { type: 'impressum', label: 'Impressum' },
        { type: 'datenschutz', label: 'Datenschutz' },
        { type: 'agb', label: 'AGB' },
    ];
    return links.map(l => l.type === current
        ? `<span style="font-weight:600;">${l.label}</span>`
        : `<a href="/legal/${l.type}" data-link style="color:#6B7280;text-decoration:none;">${l.label}</a>`
    ).join(' &nbsp;•&nbsp; ');
}

function _legalNotFound() {
    return `<div style="display:flex;flex-direction:column;align-items:center;justify-content:center;min-height:80vh;text-align:center;padding:32px;">
        <div style="font-size:64px;margin-bottom:16px;">📄</div>
        <h2 style="font-size:22px;font-weight:700;margin:0 0 8px;">Seite nicht gefunden</h2>
        <p style="color:#6B7280;margin:0 0 24px;">Diese Rechtsseite ist noch nicht veröffentlicht.</p>
        <a href="/" data-link style="background:#1E40AF;color:#fff;padding:12px 28px;border-radius:8px;text-decoration:none;font-weight:600;">Zur Startseite</a>
    </div>`;
}

Router.add('/legal/:type', PagePublicLegal, { auth: false });
