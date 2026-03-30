/**
 * admin-member-modal-white.js v1.1
 * v1.1: + White-Mode für #add-member-modal (Hinzufügen)
 * v1.0: White-Mode für #member-detail-modal (Auge-Button)
 */
(function () {

    var CSS = [

        /* ════════════════════════════════════════
           #member-detail-modal (Auge-Button)
        ════════════════════════════════════════ */

        'body:not(.dark) #member-detail-modal > div {',
        '  background:#fff !important;',
        '  box-shadow:0 8px 40px rgba(0,0,0,.13) !important;',
        '}',
        'body:not(.dark) #member-detail-modal [style*="sticky"] {',
        '  background:#fff !important;',
        '  border-bottom:1px solid #f1f5f9 !important;',
        '}',
        'body:not(.dark) #member-detail-modal h2 {',
        '  color:#0f172a !important; font-weight:700 !important;',
        '}',
        'body:not(.dark) #member-detail-modal [style*="color:var(--text-muted"] {',
        '  color:#64748b !important;',
        '}',
        'body:not(.dark) #member-detail-modal [style*="grid-template-columns:1fr 1fr"] > div {',
        '  background:#fff !important; border:1px solid #e8edf4 !important;',
        '  border-radius:10px !important; box-shadow:0 1px 3px rgba(0,0,0,.05) !important;',
        '}',
        'body:not(.dark) #member-detail-modal p[style*="text-transform:uppercase"] {',
        '  color:#9ba8bb !important; font-size:10px !important;',
        '  font-weight:600 !important; letter-spacing:.7px !important;',
        '}',
        'body:not(.dark) #member-detail-modal [style*="sectionStyle"],',
        'body:not(.dark) #member-detail-modal [style*="border-radius:10px"] {',
        '  background:#fff !important; border:1px solid #e8edf4 !important;',
        '  box-shadow:0 1px 3px rgba(0,0,0,.04) !important;',
        '}',
        'body:not(.dark) #member-detail-modal h4 { color:#1e293b !important; font-weight:600 !important; }',
        'body:not(.dark) #member-detail-modal strong { color:#1e293b !important; }',
        'body:not(.dark) #member-detail-modal strong[style*="color:var(--primary"] { color:#2563eb !important; font-size:22px !important; }',
        'body:not(.dark) #member-detail-modal strong[style*="font-size:18px"] { color:#1e293b !important; font-size:20px !important; }',
        'body:not(.dark) #member-detail-modal .badge-success { background:#dcfce7 !important; color:#166534 !important; border:none !important; }',
        'body:not(.dark) #member-detail-modal .badge-danger  { background:#fee2e2 !important; color:#991b1b !important; border:none !important; }',
        'body:not(.dark) #member-detail-modal .badge-warning { background:#fef3c7 !important; color:#92400e !important; border:none !important; }',
        'body:not(.dark) #member-detail-modal .badge:not(.badge-success):not(.badge-danger):not(.badge-warning) { background:#f1f5f9 !important; color:#374151 !important; }',
        'body:not(.dark) #member-detail-modal th { color:#9ba8bb !important; font-size:11px !important; font-weight:600 !important; letter-spacing:.5px !important; text-transform:uppercase !important; border-bottom:1px solid #f1f5f9 !important; }',
        'body:not(.dark) #member-detail-modal td { color:#374151 !important; border-bottom:1px solid #f8fafc !important; }',
        'body:not(.dark) #member-detail-modal .btn-secondary { background:#f8fafc !important; border:1px solid #e2e8f0 !important; color:#475569 !important; border-radius:8px !important; }',
        'body:not(.dark) #member-detail-modal .btn-secondary:hover { background:#f1f5f9 !important; border-color:#cbd5e1 !important; }',
        'body:not(.dark) #member-detail-modal .close-detail { color:#94a3b8 !important; border-radius:8px !important; transition:background .15s !important; }',
        'body:not(.dark) #member-detail-modal .close-detail:hover { background:#f1f5f9 !important; color:#334155 !important; }',
        '#member-detail-modal > div::-webkit-scrollbar { width:5px; }',
        '#member-detail-modal > div::-webkit-scrollbar-track { background:transparent; }',
        '#member-detail-modal > div::-webkit-scrollbar-thumb { background:#e2e8f0; border-radius:4px; }',

        /* ════════════════════════════════════════
           #add-member-modal (Hinzufügen-Button)
        ════════════════════════════════════════ */

        /* Modal Box */
        'body:not(.dark) #add-member-modal > div {',
        '  background:#fff !important;',
        '  box-shadow:0 8px 40px rgba(0,0,0,.13) !important;',
        '}',

        /* Titel */
        'body:not(.dark) #add-member-modal h2 {',
        '  color:#0f172a !important; font-weight:700 !important;',
        '}',

        /* Close Button */
        'body:not(.dark) #add-member-modal #close-add-modal {',
        '  color:#94a3b8 !important; border-radius:8px !important;',
        '  transition:background .15s !important;',
        '}',
        'body:not(.dark) #add-member-modal #close-add-modal:hover {',
        '  background:#f1f5f9 !important; color:#334155 !important;',
        '}',

        /* Community-Banner */
        'body:not(.dark) #add-member-modal [style*="bg-secondary"],',
        'body:not(.dark) #add-member-modal [style*="var(--bg-secondary"] {',
        '  background:#f0f4ff !important;',
        '  border:1px solid #dbeafe !important;',
        '  border-radius:8px !important;',
        '}',
        'body:not(.dark) #add-member-modal [style*="bg-secondary"] p,',
        'body:not(.dark) #add-member-modal [style*="var(--bg-secondary"] p {',
        '  color:#4b5563 !important;',
        '}',
        'body:not(.dark) #add-member-modal [style*="bg-secondary"] strong,',
        'body:not(.dark) #add-member-modal [style*="var(--bg-secondary"] strong {',
        '  color:#1d4ed8 !important;',
        '}',

        /* Form Labels */
        'body:not(.dark) #add-member-modal .form-label {',
        '  color:#374151 !important; font-size:13px !important; font-weight:500 !important;',
        '}',

        /* Inputs & Selects */
        'body:not(.dark) #add-member-modal .form-input {',
        '  background:#fff !important;',
        '  border:1px solid #d1d5db !important;',
        '  color:#111827 !important;',
        '  border-radius:8px !important;',
        '  transition:border-color .15s, box-shadow .15s !important;',
        '}',
        'body:not(.dark) #add-member-modal .form-input::placeholder {',
        '  color:#9ca3af !important;',
        '}',
        'body:not(.dark) #add-member-modal .form-input:focus {',
        '  border-color:#3b82f6 !important;',
        '  box-shadow:0 0 0 3px rgba(59,130,246,.12) !important;',
        '  outline:none !important;',
        '}',

        /* Hinweis-Text */
        'body:not(.dark) #add-member-modal p[style*="color:var(--text-muted"] {',
        '  color:#6b7280 !important;',
        '}',

        /* Submit Button — behält Primary-Farbe, nur Radius verbessern */
        'body:not(.dark) #add-member-modal #submit-add-member {',
        '  border-radius:10px !important;',
        '  font-size:15px !important;',
        '  font-weight:600 !important;',
        '  letter-spacing:.2px !important;',
        '}',

        /* Erfolgs-Box */
        'body:not(.dark) #add-member-modal #add-member-success {',
        '  color:#111827 !important;',
        '}',
        'body:not(.dark) #add-member-modal #add-member-success h3 {',
        '  color:#0f172a !important;',
        '}',
        'body:not(.dark) #add-member-modal [style*="var(--bg-secondary"] code,',
        'body:not(.dark) #add-member-modal #temp-pw-display {',
        '  color:#2563eb !important;',
        '  background:#eff6ff !important;',
        '  padding:4px 12px !important;',
        '  border-radius:6px !important;',
        '  font-size:20px !important;',
        '}',

        /* Scrollbar */
        '#add-member-modal > div::-webkit-scrollbar { width:5px; }',
        '#add-member-modal > div::-webkit-scrollbar-track { background:transparent; }',
        '#add-member-modal > div::-webkit-scrollbar-thumb { background:#e2e8f0; border-radius:4px; }',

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
