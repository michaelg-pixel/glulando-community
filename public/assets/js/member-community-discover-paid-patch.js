/**
 * glulando — Member Community Discover Paid-Patch v1.2 (18.05.2026)
 *
 * v1.2: joinAll-Button wird ebenfalls intercepted. Wenn das Backend
 *       skipped_paid[] zurueckgibt, oeffnet der Patch fuer jede paid
 *       Community einen Tab mit der Sales-URL (oder zeigt einen Toast
 *       wenn Popup-Blocker greift). Cards der skipped_paid werden im
 *       UI mit "Kaufen"-Button markiert statt "Joined".
 * v1.1: Race-condition-Schutz — addEventListener mit Capture-Phase.
 * v1.0: Initial.
 */
(function () {
    'use strict';

    var BTN_SELECTOR = '.gd-card-btn';
    var JOIN_ALL_ID = 'gd-join-all';
    var observed = false;

    function fmtPrice(p) {
        if (!p) return '';
        try { return parseFloat(p).toFixed(2).replace('.', ',') + ' \u20AC'; }
        catch (e) { return ''; }
    }

    function getToken() {
        return (window.State && window.State.token) || localStorage.getItem('gl_token') || '';
    }

    function findCardByWid(wid) {
        var cards = document.querySelectorAll('.gd-card');
        for (var i = 0; i < cards.length; i++) {
            if (String(cards[i].dataset.wid) === String(wid)) return cards[i];
        }
        return null;
    }

    function markCardAsPaid(card, name, price, buyUrl) {
        if (!card) return;
        var btn = card.querySelector(BTN_SELECTOR);
        if (btn) {
            btn.textContent = price ? ('Kaufen \u00B7 ' + fmtPrice(price)) : 'Zur Sales-Seite';
            btn.disabled = false;
            btn.style.background = '#f59e0b';
            btn.classList.remove('gd-joined');
            card.classList.remove('gd-card-joined');
            btn.dataset.buyUrl = buyUrl || '';
        }
    }

    /* --- Click-Handler einzelne Cards --- */
    async function handleCardClick(btn, card) {
        var wid = btn.dataset.wid || card.dataset.wid;
        if (!wid) return;

        if (btn.classList.contains('gd-joined') || btn.disabled) return;

        // v1.2: Wenn buyUrl gesetzt (von joinAll-Pass markiert), direkt oeffnen
        if (btn.dataset.buyUrl) {
            window.open(btn.dataset.buyUrl, '_blank', 'noopener');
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
                    'Authorization': 'Bearer ' + getToken()
                }
            });
            var data = await res.json().catch(function () { return {}; });
            var d = (data && data.data) ? data.data : data;

            if (res.status === 402 || (d && d.paid_community)) {
                var buy = (d && d.buy_url) || '';
                var price = (d && d.price_eur) || '';
                markCardAsPaid(card, '', price, buy);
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

    /* --- Click-Handler joinAll-Button --- */
    async function handleJoinAllClick(btn) {
        if (btn.disabled) return;

        var orig = btn.textContent;
        btn.textContent = 'Wird beigetreten...';
        btn.disabled = true;

        try {
            var res = await fetch('/api/v1/cross-community/join-all', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'Authorization': 'Bearer ' + getToken()
                }
            });
            var data = await res.json().catch(function () { return {}; });
            var d = (data && data.data) ? data.data : data;

            var joined = (d && d.joined) || [];
            var skipped = (d && d.skipped_paid) || [];

            // gejointe Cards markieren
            joined.forEach(function (j) {
                var card = findCardByWid(j.webapp_id);
                if (card) {
                    var b = card.querySelector(BTN_SELECTOR);
                    if (b) { b.textContent = '\u2713'; b.classList.add('gd-joined'); b.disabled = true; }
                    card.classList.add('gd-card-joined');
                }
            });

            // v1.2: Paid Cards mit "Kaufen"-Button markieren
            skipped.forEach(function (s) {
                var card = findCardByWid(s.webapp_id);
                markCardAsPaid(card, s.name, '', s.buy_url);
            });

            // Toast / Button-Text
            if (skipped.length > 0 && joined.length > 0) {
                btn.textContent = joined.length + ' beigetreten \u00B7 ' + skipped.length + ' kostenpflichtig';
                if (typeof Toast !== 'undefined') {
                    Toast.info(joined.length + ' Communities beigetreten. ' + skipped.length + ' kostenpflichtige Community(s) m\u{00fc}ssen separat gekauft werden.');
                }
            } else if (skipped.length > 0) {
                btn.textContent = skipped.length + ' kostenpflichtig — klick auf Card';
                if (typeof Toast !== 'undefined') {
                    Toast.info('Alle Empfehlungen sind kostenpflichtig. Klicke auf eine Card zum Kaufen.');
                }
                btn.disabled = false;
            } else if (joined.length > 0) {
                btn.textContent = joined.length + ' beigetreten!';
                if (typeof Toast !== 'undefined') {
                    Toast.success(joined.length + ' Communities beigetreten');
                }
            } else {
                btn.textContent = orig;
                btn.disabled = false;
            }
        } catch (err) {
            btn.textContent = 'Fehler';
            setTimeout(function () { btn.textContent = orig; btn.disabled = false; }, 2000);
        }
    }

    /* --- Capture-Phase Listener: faengt ALLE Clicks im Discover-Overlay ab --- */
    function handleClickCapture(e) {
        // 1. Join-All Button?
        var joinAll = e.target.closest('#' + JOIN_ALL_ID);
        if (joinAll) {
            e.stopImmediatePropagation();
            e.preventDefault();
            handleJoinAllClick(joinAll);
            return;
        }

        // 2. Einzel-Card-Button?
        var btn = e.target.closest(BTN_SELECTOR);
        if (!btn) return;
        var card = btn.closest('.gd-card');
        if (!card) return;
        var wid = btn.dataset.wid || card.dataset.wid;
        if (!wid) return;

        e.stopImmediatePropagation();
        e.preventDefault();
        handleCardClick(btn, card);
    }

    function init() {
        if (observed) return;
        observed = true;
        document.addEventListener('click', handleClickCapture, true);
        console.log('[DiscoverPaidPatch] v1.2 loaded (capture + joinAll)');
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
