/**
 * admin-member-insight-theme.js v1.1
 * v1.1: FIX — #mi-box Basisfarbe explizit gesetzt, alle dunklen Texte überschrieben
 * v1.0: Branding-Farbe + Dark Mode Kontrast
 */
(function () {

    function getPrimary() {
        var cv = getComputedStyle(document.documentElement).getPropertyValue('--primary').trim();
        if (cv && cv.startsWith('#')) return cv;
        var wc = State?.webapp?.primary_color || State?.tenant?.primary_color;
        if (wc && wc.startsWith('#')) return wc;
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
            /* ── Basis: alle Texte im Box auf lesbar setzen ── */
            '.dark #mi-box{background:#0f1117 !important;border:1px solid rgba(255,255,255,.1) !important;color:#e2e8f0 !important;}',
            '.dark #mi-box *{color:inherit;}',  /* Vererbung erzwingen */

            /* ── Header ── */
            '.dark #mi-head{background:#0f1117 !important;border-bottom:1px solid rgba(255,255,255,.1) !important;}',
            '.dark #mi-head h3{color:#f8fafc !important;font-size:18px !important;}',
            '.dark #mi-head p{color:#94a3b8 !important;}',

            /* ── Section-Titles ── */
            '.dark .mi-section-title{color:#94a3b8 !important;letter-spacing:.8px;}',

            /* ── Stat-Boxen ── */
            '.dark .mi-stat{background:rgba(255,255,255,.07) !important;border:1px solid rgba(255,255,255,.12) !important;}',
            '.dark .mi-stat-val{color:#f8fafc !important;font-size:20px !important;font-weight:700 !important;}',
            '.dark .mi-stat-lbl{color:#94a3b8 !important;font-size:10px !important;}',

            /* ── Aktivitäts-Chart Labels ── */
            '.dark .mi-act-lbl{color:#94a3b8 !important;}',

            /* ── Kurs-Fortschritt ── */
            '.dark .mi-course-top{color:#e2e8f0 !important;}',
            '.dark .mi-course-top span{color:#e2e8f0 !important;}',
            '.dark .mi-bar-bg{background:rgba(255,255,255,.1) !important;}',

            /* ── Fliesstext allgemein ── */
            '.dark #mi-body{color:#e2e8f0 !important;}',
            '.dark #mi-body p{color:#e2e8f0 !important;}',
            '.dark #mi-body span{color:#e2e8f0 !important;}',
            '.dark #mi-body div{color:#e2e8f0 !important;}',

            /* ── KI-Analyse-Karte ── */
            '.dark .mi-ai-card{background:rgba('+rgb+',.13) !important;border:1px solid rgba('+rgb+',.3) !important;}',
            'body:not(.dark) .mi-ai-card{background:rgba('+rgb+',.05) !important;border:1px solid rgba('+rgb+',.18) !important;}',
            '.dark .mi-ai-card h4{color:#f8fafc !important;}',
            '.dark .mi-ai-card p{color:#e2e8f0 !important;}',

            /* ── KI-Liste (Stärken/Risiken) ── */
            '.dark .mi-ai-list li{color:#e2e8f0 !important;line-height:1.6 !important;}',
            '.mi-ai-list li::before{color:'+p+' !important;}',

            /* ── Stärken/Risiken Überschriften ── */
            '.dark #mi-body [style*="color:#22c55e"]{color:#4ade80 !important;}',
            '.dark #mi-body [style*="color:#ef4444"]{color:#fca5a5 !important;}',

            /* ── Tags ── */
            '.dark .mi-tag-green{background:rgba(34,197,94,.2) !important;color:#4ade80 !important;}',
            '.dark .mi-tag-red{background:rgba(239,68,68,.18) !important;color:#fca5a5 !important;}',
            '.dark .mi-tag-blue{background:rgba('+rgb+',.18) !important;color:'+p+' !important;}',

            /* ── Aktions-Buttons ── */
            '.mi-action-btn-primary{background:'+p+' !important;border-color:'+p+' !important;color:#fff !important;}',
            '.dark .mi-action-btn{background:rgba(255,255,255,.09) !important;color:#e2e8f0 !important;border:1px solid rgba(255,255,255,.15) !important;}',
            '.dark .mi-action-btn:hover{background:rgba(255,255,255,.15) !important;}',

            /* ── Aktivitäts-Balken ── */
            '.mi-act-bar[style*="#6366f1"]{background:'+p+' !important;}',

            /* ── Close-Button ── */
            '.dark #mi-close{color:#94a3b8 !important;}',
            '.dark #mi-close:hover{color:#e2e8f0 !important;}',

            /* ── Mobil ── */
            '@media(max-width:520px){.dark #mi-box{color:#e2e8f0 !important;}.dark .mi-stat-val{font-size:17px !important;}}',
        ].join('\n');

        document.head.appendChild(s);
    }

    var _patchInterval = setInterval(function () {
        if (!window.openMemberInsight || window.openMemberInsight._themed) return;
        clearInterval(_patchInterval);
        var _orig = window.openMemberInsight;
        window.openMemberInsight = function (id) {
            injectTheme();
            return _orig(id);
        };
        window.openMemberInsight._themed = true;
    }, 200);

})();
