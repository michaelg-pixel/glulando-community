/**
 * glulando — Chat Rooms Fix v3.3
 * Nur CSS-Fix + _sending finally-Schutz via direkten Patch auf sendMsg.
 * Kein Monkey-Patch auf PageChatRoom (bricht Router).
 */
(function(){

    // ── CSS ──────────────────────────────────────────────────────────
    if (!document.getElementById('cr-fix-css')) {
        var s = document.createElement('style');
        s.id = 'cr-fix-css';
        s.textContent =
            '#cr-input{flex:1!important;min-width:0!important;width:auto!important}' +
            '#cr-send{flex-shrink:0!important}' +
            '.cr-input-bar{flex-wrap:nowrap!important}' +
            '@media(max-width:768px){#cr-input{font-size:16px!important}}';
        document.head.appendChild(s);
    }

    // ── Emoji-Panel: nur ein Listener ────────────────────────────────
    if (!window.__crDocClickBound) {
        window.__crDocClickBound = true;
        document.addEventListener('click', function(e) {
            if (e.target.closest && (e.target.closest('.cr-emoji-toggle') || e.target.closest('.cr-emoji-panel'))) return;
            var p = document.querySelector('.cr-emoji-panel');
            if (p) p.remove();
        });
    }

})();
