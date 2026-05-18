/**
 * glulando — Member Community Discover Paid-Patch v1.0 (18.05.2026)
 *
 * Sicherheits-Patch fuer member-community-discover.js: Bei kostenpflichtigen
 * Communities (is_paid=true in der Recommendation) wird der "Beitreten"-Button
 * zu einem "Kaufen ab X €"-Button, der auf die /join-Sales-Seite leitet
 * statt /api/v1/cross-community/join/{wid} aufzurufen.
 *
 * Auch Fallback fuer den Fall dass die Recommendation noch keinen is_paid-Flag
 * hat (alte Daten): wenn der Backend-Call 402 Payment Required zurueckgibt,
 * wird das buy_url aus dem Error-Response geoeffnet.
 *
 * Hintergrund: Discover-Overlay erlaubt bisher 1-Klick-Beitritt zu allen
 * Communities. Paid Communities muessen aber den DS24-Checkout durchlaufen.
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

    /* Auf Discover-Cards reagieren — wird im DOM von member-community-discover.js
       gerendert. MutationObserver erkennt neue Cards. */
    function patchCard(card) {
        if (!card || card._paidPatched) return;
        card._paidPatched = true;

        var btn = card.querySelector(BTN_SELECTOR);
        if (!btn) return;

        /* Marker: is_paid wird leider nicht ins DOM gerendert.
           Workaround: Wir wrappen den Click und reagieren auf 402-Response. */
        var origOnclick = btn.onclick;
        btn.onclick = async function (e) {
            e.stopPropagation();
            var wid = btn.dataset.wid || card.dataset.wid;
            if (!wid) {
                if (typeof origOnclick === 'function') return origOnclick.call(btn, e);
                return;
            }

            var orig = btn.textContent;
            btn.textContent = '...';
            btn.disabled = true;

            try {
                var res = await fetch('/api/v1/cross-community/join/' + wid, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'Authorization': 'Bearer ' + (window.State?.token || localStorage.getItem('gl_token') || '')
                    }
                });
                var data = await res.json().catch(function () { return {}; });

                if (res.status === 402 || data?.data?.paid_community || data?.paid_community) {
                    /* Paid-Community erkannt — auf Sales-Seite leiten */
                    var buy = data?.data?.buy_url || data?.buy_url || '';
                    var price = data?.data?.price_eur || data?.price_eur || '';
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
                    btn.textContent = data?.message || 'Fehler';
                    setTimeout(function () { btn.textContent = orig; btn.disabled = false; }, 2500);
                }
            } catch (err) {
                btn.textContent = 'Fehler';
                setTimeout(function () { btn.textContent = orig; btn.disabled = false; }, 2000);
            }
        };
    }

    function scanCards() {
        var cards = document.querySelectorAll('.gd-card');
        cards.forEach(patchCard);
    }

    function init() {
        if (observed) return;
        observed = true;

        scanCards();
        var mo = new MutationObserver(function () { scanCards(); });
        mo.observe(document.body, { childList: true, subtree: true });

        console.log('[DiscoverPaidPatch] v1.0 loaded');
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
