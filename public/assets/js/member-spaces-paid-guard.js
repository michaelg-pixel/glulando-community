/**
 * member-spaces-paid-guard.js v1.0
 * Versteckt den Post-Composer fuer Members in kostenpflichtigen Spaces.
 * Zeigt stattdessen einen Info-Banner: "Exklusive Coach-Inhalte"
 * Abhaengig von: member-spaces.js
 */
(function(){
const INFO_ID = 'sp-paid-guard-info';

function checkAndGuard(){
    const composer = document.getElementById('sp-composer');
    if (!composer) return;
    if (document.getElementById(INFO_ID)) return;

    // Space-Daten aus dem Feed-Header extrahieren
    const path = location.pathname;
    const match = path.match(/^\/spaces\/(\d+)/);
    if (!match) return;

    // Prüfe ob der Space paid ist via API (gecacht)
    const sid = match[1];
    if (window.__paidGuardChecked === sid) return;
    window.__paidGuardChecked = sid;

    API.get('/spaces/' + sid + '/feed').then(data => {
        if (!data || !data.space) return;
        const isPaid = data.space.access_type === 'paid' || data.space.access_type === 'credits';
        const isAdmin = data.is_admin;

        if (isPaid && !isAdmin) {
            const comp = document.getElementById('sp-composer');
            if (comp) comp.style.display = 'none';

            const info = document.createElement('div');
            info.id = INFO_ID;
            info.className = 'card mb-4';
            info.style.cssText = 'border:1.5px solid #F59E0B40;background:linear-gradient(135deg,#FEF9C310,#FDE68A08);';
            info.innerHTML = `<div class="card-body" style="padding:14px 16px;display:flex;align-items:center;gap:12px;">
                <span style="font-size:24px;">\u{1F451}</span>
                <div>
                    <div style="font-weight:700;font-size:14px;">Exklusiver Coach-Content</div>
                    <div class="text-sm text-muted">In diesem Premium-Space postet dein Coach regelm\u00E4\u00DFig exklusive Inhalte und Videos. Du kannst Beitr\u00E4ge kommentieren und Fragen stellen!</div>
                </div>
            </div>`;

            if (comp) comp.parentNode.insertBefore(info, comp);
            else {
                const feed = document.getElementById('sp-feed');
                if (feed) feed.parentNode.insertBefore(info, feed);
            }
        }
    }).catch(() => {});
}

// Observer fuer SPA-Navigation
const obs = new MutationObserver(() => {
    if (/^\/spaces\/\d+$/.test(location.pathname)) {
        setTimeout(checkAndGuard, 300);
    } else {
        window.__paidGuardChecked = null;
    }
});
obs.observe(document.body, {childList: true, subtree: true});

// Navigation-Event
window.addEventListener('popstate', () => { window.__paidGuardChecked = null; });
})();
