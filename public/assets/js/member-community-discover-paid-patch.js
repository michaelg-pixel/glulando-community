/**
 * glulando — Member Community Discover Paid-Patch v1.1 (18.05.2026)
 *
 * v1.1: Race-condition-Schutz — nutzt addEventListener mit Capture-Phase
 *       und stopImmediatePropagation, statt btn.onclick zu wrappen. Damit
 *       fangen wir Clicks IMMER zuerst ab, egal ob discover.js seinen
 *       onclick-Handler vor oder nach unserem Patch setzt.
 * v1.0: Initial — wrappt btn.onclick (war race-condition-anfaellig).
 *
 * Sicherheits-Patch fuer member-community-discover.js: Bei kostenpflichtigen
 * Communities (Backend antwortet 402) wird der "Beitreten"-Klick abgefangen
 * und auf die /join-Sales-Seite geleitet, statt einen Auto-Join-Versuch
 * mit Fehler-Anzeige zu machen.
 *
 * Hintergrund: Cross-Community-Funnel erlaubt 1-Klick-Beitritt zu allen
 * Communities. Paid-Communities muessen aber den DS24-Checkout durchlaufen.
 */
(function () {
    'use strict';

    var BTN_SELECTOR = '.gd-card-btn';
    var observed = false;

    function fmtPrice(p) {
        if (!p) return '';
        try { return parseFloat(p).toFixed(2).replace('.', ',') + ' \u20AC'; }
        catch (e) { return ''; }
    }

    function getToken() {
        return (window.State && window.State.token) || localStorage.getItem('gl_token') || '';
    }

    /* v1.1: Wir intercepten den Click in der Capture-Phase. Das laeuft
       VOR jedem bubble-phase-Handler (discover.js setzt seinen Handler in
       bubble phase via btn.onclick = ...). stopImmediatePropagation() blockt
       sowohl andere Capture- als auch alle Bubble-Listener. */
    async function handleClickCapture(e) {
        var btn = e.target.closest(BTN_SELECTOR);
        if (!btn) return;
        var card = btn.closest('.gd-card');
        if (!card) return;

        var wid = btn.dataset.wid || card.dataset.wid;
        if (!wid) return; // ohne wid lassen wir den originalen Handler laufen

        // Bereits "joined" oder disabled? Nichts tun.
        if (btn.classList.contains('gd-joined') || btn.disabled) {
            e.stopImmediatePropagation();
            e.preventDefault();
            return;
        }

        e.stopImmediatePropagation();
        e.preventDefault();

        var orig = btn.textContent;
        btn.textContent = '...';
        btn.disabled = true;

        try {
            var res = await fetch('/api/v1/cross-community/join/' + wid, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'Authorization': 'Bearer ' + getToken()
                }
            });
            var data = await res.json().catch(function () { return {}; });

            // Paid-Community erkannt (HTTP 402 vom Backend)
            if (res.status === 402 || (data && (data.paid_community || (data.data && data.data.paid_community)))) {
                var buy = (data && data.buy_url) || (data && data.data && data.data.buy_url) || '';
                var price = (data && data.price_eur) || (data && data.data && data.data.price_eur) || '';
                btn.textContent = price ? ('Kaufen \u00B7 ' + fmtPrice(price)) : 'Zur Sales-Seite';
                btn.disabled = false;
                btn.style.background = '#f59e0b';

                if (buy) {
                    window.open(buy, '_blank', 'noopener');
                } else if (typeof Toast !== 'undefined') {
                    Toast.info('Diese Community ist kostenpflichtig.');
                }
                return;
            }

            if (res.ok) {
                btn.textContent = '\u2713';
                btn.classList.add('gd-joined');
                card.classList.add('gd-card-joined');
            } else {
                btn.textContent = (data && data.message) || 'Fehler';
                setTimeout(function () { btn.textContent = orig; btn.disabled = false; }, 2500);
            }
        } catch (err) {
            btn.textContent = 'Fehler';
            setTimeout(function () { btn.textContent = orig; btn.disabled = false; }, 2000);
        }
    }

    function init() {
        if (observed) return;
        observed = true;

        // Ein einziger Capture-Listener am document — faengt alle Clicks ab,
        // egal wann die Cards ins DOM kommen. Kein MutationObserver mehr noetig.
        document.addEventListener('click', handleClickCapture, true);

        console.log('[DiscoverPaidPatch] v1.1 loaded (capture-phase listener)');
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
