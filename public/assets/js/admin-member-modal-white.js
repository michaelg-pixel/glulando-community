/**
 * admin-member-modal-white.js v2.0
 * v2.0: CSS-Variablen direkt an Modal-Root überschreiben — zuverlässiger als Selector-Matching
 * v1.x: Inline-Style-Selektoren (hat nicht funktioniert)
 */
(function () {

    var CSS = [

        /* ════════════════════════════════════════════════════
           CSS-VARIABLEN an Modal-Root überschreiben
           → kaskadiert automatisch in alle var() Referenzen
        ════════════════════════════════════════════════════ */

        '#add-member-modal > div,',
        '#member-detail-modal > div {',
        '  --bg-secondary:    #f8fafc !important;',
        '  --bg-tertiary:     #f1f5f9 !important;',
        '  --card-bg:         #ffffff !important;',
        '  --border-color:    #e2e8f0 !important;',
        '  --text-color:      #1e293b !important;',
        '  --text-muted:      #94a3b8 !important;',
        '  --input-bg:        #ffffff !important;',
        '  --input-border:    #d1d5db !important;',
        '  --input-color:     #111827 !important;',
        '  background:        #ffffff !important;',
        '  color:             #1e293b !important;',
        '  box-shadow: 0 8px 40px rgba(0,0,0,.14) !important;',
        '}',

        /* ── Form Inputs & Selects ── */
        '#add-member-modal .form-input,',
        '#add-member-modal .form-select,',
        '#member-detail-modal .form-input,',
        '#member-detail-modal .form-select {',
        '  background:   #ffffff !important;',
        '  border:       1px solid #d1d5db !important;',
        '  color:        #111827 !important;',
        '  border-radius:8px !important;',
        '}',
        '#add-member-modal .form-input::placeholder,',
        '#member-detail-modal .form-input::placeholder {',
        '  color: #9ca3af !important;',
        '}',
        '#add-member-modal .form-input:focus,',
        '#add-member-modal .form-select:focus {',
        '  border-color: #3b82f6 !important;',
        '  box-shadow:   0 0 0 3px rgba(59,130,246,.12) !important;',
        '  outline:      none !important;',
        '}',

        /* ── Form Labels ── */
        '#add-member-modal .form-label,',
        '#member-detail-modal .form-label {',
        '  color: #374151 !important;',
        '  font-size: 13px !important;',
        '  font-weight: 500 !important;',
        '}',

        /* ── Community Banner (2. Kind-Element im Add-Modal) ── */
        '#add-member-modal > div > div:nth-child(2) {',
        '  background:   #eff6ff !important;',
        '  border:       1px solid #dbeafe !important;',
        '  border-radius:8px !important;',
        '}',
        '#add-member-modal > div > div:nth-child(2) p {',
        '  color: #4b5563 !important;',
        '}',
        '#add-member-modal > div > div:nth-child(2) strong {',
        '  color: #1d4ed8 !important;',
        '}',

        /* ── Sticky Header (Detail Modal) ── */
        '#member-detail-modal > div > div:first-child {',
        '  background:     #ffffff !important;',
        '  border-bottom:  1px solid #f1f5f9 !important;',
        '}',

        /* ── Detail: 2er Info-Grid Karten ── */
        '#member-detail-modal div[style*="border-radius:8px"] {',
        '  background:   #ffffff !important;',
        '  border:       1px solid #e8edf4 !important;',
        '  box-shadow:   0 1px 3px rgba(0,0,0,.05) !important;',
        '}',

        /* ── Detail: Section-Karten ── */
        '#member-detail-modal div[style*="border-radius:10px"] {',
        '  background:   #ffffff !important;',
        '  border:       1px solid #e8edf4 !important;',
        '  box-shadow:   0 1px 3px rgba(0,0,0,.04) !important;',
        '}',

        /* ── Badges ── */
        '#add-member-modal .badge-success, #member-detail-modal .badge-success { background:#dcfce7 !important; color:#166534 !important; }',
        '#add-member-modal .badge-danger,  #member-detail-modal .badge-danger  { background:#fee2e2 !important; color:#991b1b !important; }',
        '#add-member-modal .badge-warning, #member-detail-modal .badge-warning { background:#fef3c7 !important; color:#92400e !important; }',
        '#member-detail-modal .badge:not(.badge-success):not(.badge-danger):not(.badge-warning) { background:#f1f5f9 !important; color:#374151 !important; }',

        /* ── Tabelle ── */
        '#member-detail-modal table th { color:#9ba8bb !important; font-size:11px !important; font-weight:600 !important; text-transform:uppercase !important; letter-spacing:.5px !important; border-bottom:1px solid #f1f5f9 !important; }',
        '#member-detail-modal table td { color:#374151 !important; border-bottom:1px solid #f8fafc !important; }',

        /* ── Buttons ── */
        '#add-member-modal .btn-ghost, #member-detail-modal .btn-ghost { color:#94a3b8 !important; }',
        '#add-member-modal .btn-ghost:hover, #member-detail-modal .btn-ghost:hover { background:#f1f5f9 !important; color:#334155 !important; }',
        '#member-detail-modal .btn-secondary { background:#f8fafc !important; border:1px solid #e2e8f0 !important; color:#475569 !important; border-radius:8px !important; }',
        '#member-detail-modal .btn-secondary:hover { background:#f1f5f9 !important; border-color:#cbd5e1 !important; }',

        /* ── Submit-Button ── */
        '#add-member-modal #submit-add-member { border-radius:10px !important; font-size:15px !important; font-weight:600 !important; }',

        /* ── Temp-Passwort Code ── */
        '#add-member-modal #temp-pw-display { color:#2563eb !important; background:#eff6ff !important; padding:4px 12px !important; border-radius:6px !important; }',

        /* ── Scrollbar ── */
        '#add-member-modal > div::-webkit-scrollbar, #member-detail-modal > div::-webkit-scrollbar { width:5px; }',
        '#add-member-modal > div::-webkit-scrollbar-track, #member-detail-modal > div::-webkit-scrollbar-track { background:transparent; }',
        '#add-member-modal > div::-webkit-scrollbar-thumb, #member-detail-modal > div::-webkit-scrollbar-thumb { background:#e2e8f0; border-radius:4px; }',

    ].join('\n');

    function inject() {
        var old = document.getElementById('mdm-white-css');
        if (old) old.remove(); // immer neu injecten (damit kein Cache-Problem)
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
