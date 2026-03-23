/**
 * admin-member-insight-theme.js v1.0
 * - Dark Mode: bessere Lesbarkeit (höherer Kontrast für Text)
 * - Branding: primäre Farbe des Admins für Akzente nutzen
 */
(function () {

    function getPrimary() {
        // 1. CSS-Variable (gesetzt durch Branding-System)
        var cv = getComputedStyle(document.documentElement).getPropertyValue('--primary').trim();
        if (cv && cv.startsWith('#')) return cv;
        // 2. State.webapp
        var wc = State?.webapp?.primary_color || State?.tenant?.primary_color;
        if (wc && wc.startsWith('#')) return wc;
        // 3. Fallback
        return '#6366f1';
    }

    function hexToRgb(hex) {
        var r = parseInt(hex.slice(1,3),16);
        var g = parseInt(hex.slice(3,5),16);
        var b = parseInt(hex.slice(5,7),16);
        return r + ',' + g + ',' + b;
    }

    function injectTheme() {
        var old = document.getElementById('mi-theme-css');
        if (old) old.remove();

        var p   = getPrimary();
        var rgb = hexToRgb(p);

        var s = document.createElement('style');
        s.id  = 'mi-theme-css';
        s.textContent = [
            /* ── Modal Hintergrund ── */
            '.dark #mi-box{background:#0f1117 !important;border:1px solid rgba(255,255,255,.1) !important;}',

            /* ── Header ── */
            '.dark #mi-head{background:#0f1117 !important;border-bottom:1px solid rgba(255,255,255,.08) !important;}',
            '.dark #mi-head h3{color:#f1f5f9 !important;}',
            '.dark #mi-head p{color:#94a3b8 !important;}',

            /* ── Section-Titles ── */
            '.dark .mi-section-title{color:#cbd5e1 !important;}',

            /* ── Stat-Boxen ── */
            '.dark .mi-stat{background:rgba(255,255,255,.06) !important;border:1px solid rgba(255,255,255,.1) !important;}',
            '.dark .mi-stat-val{color:#f1f5f9 !important;font-size:20px !important;}',
            '.dark .mi-stat-lbl{color:#94a3b8 !important;}',

            /* ── Kurs-Texte ── */
            '.dark .mi-course-top span:first-child{color:#e2e8f0 !important;}',
            '.dark .mi-course-top span:last-child{color:#f1f5f9 !important;}',
            '.dark .mi-bar-bg{background:rgba(255,255,255,.1) !important;}',

            /* ── Fliesstext ── */
            '.dark #mi-body p{color:#cbd5e1 !important;}',
            '.dark .mi-ai-list li{color:#e2e8f0 !important;}',

            /* ── KI-Analyse-Karte — Branding-Farbe ── */
            '.dark .mi-ai-card{background:rgba('+rgb+',.12) !important;border:1px solid rgba('+rgb+',.3) !important;}',
            'body:not(.dark) .mi-ai-card{background:rgba('+rgb+',.06) !important;border:1px solid rgba('+rgb+',.2) !important;}',
            '.dark .mi-ai-card h4{color:#f1f5f9 !important;}',
            '.mi-ai-list li::before{color:'+p+' !important;}',

            /* ── Stärken / Risiken Labels ── */
            '.dark [style*="color:#22c55e"]{color:#4ade80 !important;}',
            '.dark [style*="color:#ef4444"]{color:#fca5a5 !important;}',

            /* ── Tags ── */
            '.mi-tag-green{background:rgba(34,197,94,.18) !important;}',
            '.dark .mi-tag-green{color:#4ade80 !important;}',
            '.mi-tag-red{background:rgba(239,68,68,.15) !important;}',
            '.dark .mi-tag-red{color:#fca5a5 !important;}',
            '.mi-tag-blue{background:rgba('+rgb+',.15) !important;}',
            '.dark .mi-tag-blue{color:'+p+' !important;}',

            /* ── Aktions-Buttons — Branding-Farbe für Primary ── */
            '.mi-action-btn-primary{background:'+p+' !important;border-color:'+p+' !important;color:#fff !important;}',
            '.mi-action-btn-primary:hover{filter:brightness(1.1) !important;}',
            '.dark .mi-action-btn{background:rgba(255,255,255,.08) !important;color:#e2e8f0 !important;border:1px solid rgba(255,255,255,.14) !important;}',
            '.dark .mi-action-btn:hover{background:rgba(255,255,255,.13) !important;}',

            /* ── Aktivitäts-Balken — Branding-Farbe ── */
            '.mi-act-bar[style*="#6366f1"]{background:'+p+' !important;}',

            /* ── Mobil ── */
            '@media(max-width:520px){',
            '.dark #mi-body{color:#e2e8f0;}',
            '.dark .mi-stat-val{font-size:18px !important;}',
            '}',
        ].join('\n');

        document.head.appendChild(s);
    }

    // Nach dem Öffnen des Modals theme anwenden
    var _orig = window.openMemberInsight;
    var _patchInterval = setInterval(function () {
        if (!window.openMemberInsight || window.openMemberInsight._themed) return;
        clearInterval(_patchInterval);
        window.openMemberInsight = function (id) {
            injectTheme(); // Branding-Farbe zum Öffnungszeitpunkt laden
            return _orig(id);
        };
        window.openMemberInsight._themed = true;
    }, 200);

})();
