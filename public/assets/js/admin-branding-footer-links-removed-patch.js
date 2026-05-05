/**
 * glulando — Admin Branding Footer-Links Removal Patch v1.0
 * 05.05.2026 — Variante A: legal_pages ist Single Source of Truth.
 *
 * Ersetzt die "Footer-Links"-Card im Branding-Tab durch eine Hinweis-Card mit
 * Link zu /admin/legal. Vorher konnten Admins manuelle Footer-Links pflegen,
 * die /admin/legal-Pages ueberschrieben haben → Inkonsistenz. Jetzt Single
 * Source of Truth: was unter /admin/legal published ist, erscheint im Footer.
 *
 * Polling-Pattern (500ms) statt MutationObserver — zuverlaessiger bei der
 * SPA. Idempotent: erkennt eigenen Marker und macht nichts doppelt.
 */
(function () {
    var MARKER = 'gl-footer-links-redirect-card';

    function tick() {
        if (location.pathname !== '/admin/branding') return;
        if (document.getElementById(MARKER)) return;

        // Card mit "Footer-Links" Header finden
        var headers = document.querySelectorAll('.card .card-header h3');
        var targetCard = null;
        for (var i = 0; i < headers.length; i++) {
            if ((headers[i].textContent || '').trim() === 'Footer-Links') {
                targetCard = headers[i].closest('.card');
                break;
            }
        }
        if (!targetCard) return;

        // Card durch Hinweis ersetzen
        var notice = document.createElement('div');
        notice.className = 'card mb-4';
        notice.id = MARKER;
        notice.innerHTML = ''
            + '<div class="card-header"><h3>Footer-Links</h3></div>'
            + '<div class="card-body">'
            +   '<div style="display:flex;align-items:flex-start;gap:12px;padding:14px 16px;background:rgba(59,130,246,0.08);border:1px solid rgba(59,130,246,0.25);border-radius:10px;">'
            +     '<div style="font-size:22px;line-height:1;flex-shrink:0;">\u2696\uFE0F</div>'
            +     '<div style="flex:1;min-width:0;">'
            +       '<div style="font-weight:600;font-size:14px;margin-bottom:4px;">Footer-Links werden zentral verwaltet</div>'
            +       '<div style="font-size:13px;color:var(--text-muted,#6B7280);line-height:1.5;margin-bottom:10px;">'
            +         'Impressum, Datenschutz, AGB und Widerrufsbelehrung pflegst du im Bereich '
            +         '<strong>Rechtliches</strong>. Was dort ver\u00f6ffentlicht ist, erscheint automatisch im Footer.'
            +       '</div>'
            +       '<a href="/admin/legal" data-link class="btn btn-primary btn-sm" style="display:inline-flex;align-items:center;gap:6px;">'
            +         'Zu Rechtliches \u2192'
            +       '</a>'
            +     '</div>'
            +   '</div>'
            + '</div>';
        targetCard.parentNode.replaceChild(notice, targetCard);
    }

    setInterval(tick, 500);
    document.addEventListener('DOMContentLoaded', tick);
})();
