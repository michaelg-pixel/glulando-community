/**
 * admin-member-modal-white.js v1.0
 * White-Mode Optimierung für #member-detail-modal (Auge-Button)
 * Überschreibt dunkle CSS-Variablen mit klaren Light-Mode Styles
 */
(function () {

    var CSS = [
        /* ── Modal Box ── */
        'body:not(.dark) #member-detail-modal > div {',
        '  background:#fff !important;',
        '  box-shadow:0 8px 40px rgba(0,0,0,.13) !important;',
        '}',

        /* ── Header sticky ── */
        'body:not(.dark) #member-detail-modal [style*="sticky"] {',
        '  background:#fff !important;',
        '  border-bottom:1px solid #f1f5f9 !important;',
        '}',

        /* ── Name ── */
        'body:not(.dark) #member-detail-modal h2 {',
        '  color:#0f172a !important;',
        '  font-weight:700 !important;',
        '}',

        /* ── E-Mail Subzeile ── */
        'body:not(.dark) #member-detail-modal [style*="color:var(--text-muted"] {',
        '  color:#64748b !important;',
        '}',

        /* ── 4er Info-Grid (Status, Level, Registriert, Login) ── */
        'body:not(.dark) #member-detail-modal [style*="grid-template-columns:1fr 1fr"] > div {',
        '  background:#fff !important;',
        '  border:1px solid #e8edf4 !important;',
        '  border-radius:10px !important;',
        '  box-shadow:0 1px 3px rgba(0,0,0,.05) !important;',
        '}',

        /* ── Label (uppercase tiny) ── */
        'body:not(.dark) #member-detail-modal p[style*="text-transform:uppercase"] {',
        '  color:#9ba8bb !important;',
        '  font-size:10px !important;',
        '  font-weight:600 !important;',
        '  letter-spacing:.7px !important;',
        '}',

        /* ── Section-Karten (Herkunft, Credits, Aktivität) ── */
        'body:not(.dark) #member-detail-modal [style*="sectionStyle"],',
        'body:not(.dark) #member-detail-modal [style*="border-radius:10px"] {',
        '  background:#fff !important;',
        '  border:1px solid #e8edf4 !important;',
        '  box-shadow:0 1px 3px rgba(0,0,0,.04) !important;',
        '}',

        /* ── Section Überschriften ── */
        'body:not(.dark) #member-detail-modal h4 {',
        '  color:#1e293b !important;',
        '  font-weight:600 !important;',
        '}',

        /* ── Strong-Werte allgemein ── */
        'body:not(.dark) #member-detail-modal strong {',
        '  color:#1e293b !important;',
        '}',

        /* ── Credit Balance (blau) ── */
        'body:not(.dark) #member-detail-modal strong[style*="color:var(--primary"] {',
        '  color:#2563eb !important;',
        '  font-size:22px !important;',
        '}',

        /* ── Aktivitäts-Zahlen ── */
        'body:not(.dark) #member-detail-modal strong[style*="font-size:18px"] {',
        '  color:#1e293b !important;',
        '  font-size:20px !important;',
        '}',

        /* ── Badges ── */
        'body:not(.dark) #member-detail-modal .badge-success {',
        '  background:#dcfce7 !important; color:#166534 !important; border:none !important;',
        '}',
        'body:not(.dark) #member-detail-modal .badge-danger {',
        '  background:#fee2e2 !important; color:#991b1b !important; border:none !important;',
        '}',
        'body:not(.dark) #member-detail-modal .badge-warning {',
        '  background:#fef3c7 !important; color:#92400e !important; border:none !important;',
        '}',
        'body:not(.dark) #member-detail-modal .badge:not(.badge-success):not(.badge-danger):not(.badge-warning) {',
        '  background:#f1f5f9 !important; color:#374151 !important;',
        '}',

        /* ── Consent-Tabelle ── */
        'body:not(.dark) #member-detail-modal th {',
        '  color:#9ba8bb !important;',
        '  font-size:11px !important; font-weight:600 !important;',
        '  letter-spacing:.5px !important; text-transform:uppercase !important;',
        '  border-bottom:1px solid #f1f5f9 !important;',
        '}',
        'body:not(.dark) #member-detail-modal td {',
        '  color:#374151 !important;',
        '  border-bottom:1px solid #f8fafc !important;',
        '}',

        /* ── AVV Button ── */
        'body:not(.dark) #member-detail-modal .btn-secondary {',
        '  background:#f8fafc !important; border:1px solid #e2e8f0 !important;',
        '  color:#475569 !important; border-radius:8px !important;',
        '}',
        'body:not(.dark) #member-detail-modal .btn-secondary:hover {',
        '  background:#f1f5f9 !important; border-color:#cbd5e1 !important;',
        '}',

        /* ── Close Button ── */
        'body:not(.dark) #member-detail-modal .close-detail {',
        '  color:#94a3b8 !important;',
        '  border-radius:8px !important; transition:background .15s !important;',
        '}',
        'body:not(.dark) #member-detail-modal .close-detail:hover {',
        '  background:#f1f5f9 !important; color:#334155 !important;',
        '}',

        /* ── Scrollbar (Chrome) ── */
        '#member-detail-modal > div::-webkit-scrollbar { width:5px; }',
        '#member-detail-modal > div::-webkit-scrollbar-track { background:transparent; }',
        '#member-detail-modal > div::-webkit-scrollbar-thumb { background:#e2e8f0; border-radius:4px; }',
    ].join('\n');

    function inject() {
        if (document.getElementById('mdm-white-css')) return;
        var s = document.createElement('style');
        s.id = 'mdm-white-css';
        s.textContent = CSS;
        document.head.appendChild(s);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', inject);
    } else {
        inject();
    }

})();
