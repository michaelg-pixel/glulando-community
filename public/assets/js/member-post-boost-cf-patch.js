/**
 * member-post-boost-cf-patch.js v1.2.1
 *
 * v1.2 (2026-07-30) — Fix "erst nach 2x Refresh sichtbar":
 *   1) BOOT-RACE: bootInt clearte sobald State.user existierte, init() brach
 *      aber bei noch fehlender role ab -> Patch war die ganze Session tot,
 *      Boost-Button (Krone) tauchte nach Refresh nicht mehr auf.
 *      Neu: warten bis State.user.role da ist + clear erst nach Boot.
 *   2) KRONE ENTKOPPELT: Crown-Render lief innerhalb injectButtons() hinter
 *      "if(!hasVoucher) return". Nach dem Boost (Voucher verbraucht) wurde
 *      die Krone bei jedem Feed-Re-Render nicht mehr gesetzt.
 *      Neu: eigener applyCrowns()-Loop, unabhaengig vom Voucher-Status.
 *   3) FEED-RELOAD: nach erfolgreichem Boost WaContent.reloadCurrent()
 *      -> Post steht sofort oben (is_pinned), kein manueller Refresh.
 *   4) SOFORT-TIMER: Restlaufzeit wird direkt in die Krone geschrieben,
 *      statt bis zu 8s auf member-post-boost-countdown-patch.js zu warten.
 *   5) Fremde Boosts: /posts/boosted-Sync alle 60s -> Kronen bleiben aktuell.
 *
 * v1.2.1: applyCrowns() fasst nur IDs an, deren Status bekannt ist
 *   (kein Wettlauf/Flackern mit member-post-boost.js), doppelter
 *   refreshStatus-Call im Redeem-Hook entfernt.
 *
 * Zustaendigkeit: Card-Layouts (.wfc-card Dashboard-Feed, .cf-card /feed).
 * Chat-/Bubble-Layouts bleiben bei member-post-boost.js.
 */
(function () {
    'use strict';
    if (typeof API === 'undefined') return;
    if (window.__mPbCfBooted) return;
    window.__mPbCfBooted = true;

    var CARD_SEL = '.wfc-card[data-post-id],.cf-card[data-post-id]';
    var hasVoucher = false;
    var boostedCache = {};      // postId -> boost_until | null (= nicht geboostet)
    var lastStatus = 0;
    var lastList = 0;

    function getMyId() {
        return (typeof State !== 'undefined' && State.user) ? parseInt(State.user.id || 0, 10) : 0;
    }
    function isMember() {
        return typeof State !== 'undefined' && State.user && State.user.role === 'member';
    }

    // ─── CSS: Krone im Card-Layout nicht abschneiden ───────
    function injectCSS() {
        if (document.getElementById('m-pb-cf-css')) return;
        var s = document.createElement('style');
        s.id = 'm-pb-cf-css';
        s.textContent = [
            '.wfc-card.m-pb-active .m-pb-crown,.cf-card.m-pb-active .m-pb-crown{',
            'top:6px !important;right:8px !important}',
            '@media (max-width:600px){',
            '.wfc-card.m-pb-active .m-pb-crown,.cf-card.m-pb-active .m-pb-crown{',
            'top:5px !important;right:6px !important}}',
        ].join('');
        document.head.appendChild(s);
    }

    // ─── Restlaufzeit formatieren (null = abgelaufen) ──────
    function fmtRemaining(until) {
        if (!until) return null;
        var t = new Date(until).getTime();
        if (isNaN(t)) t = new Date(String(until).replace(' ', 'T')).getTime();
        if (isNaN(t)) return null;
        var diff = t - Date.now();
        if (diff <= 0) return null;
        var mins = Math.floor(diff / 60000);
        var hrs = Math.floor(mins / 60);
        if (hrs >= 1) return hrs + 'h ' + (mins % 60) + 'min';
        if (mins >= 1) return mins + 'min';
        return '<1min';
    }

    // ─── Krone setzen / entfernen ──────────────────────────
    function ensureCrown(card, until) {
        var rem = fmtRemaining(until);
        if (!rem) { removeCrown(card); return; }
        card.classList.add('m-pb-active');
        var crown = card.querySelector('.m-pb-crown');
        if (!crown) {
            crown = document.createElement('div');
            crown.className = 'm-pb-crown';
            crown.innerHTML = '<span class="m-pb-ico">\u{1F451}</span>Geboostet';
            card.appendChild(crown);
        }
        crown.style.display = '';
        var t = crown.querySelector('.m-pb-crown-time');
        if (!t) {
            t = document.createElement('span');
            t.className = 'm-pb-crown-time';
            crown.appendChild(t);
        }
        if (t.textContent !== rem) t.textContent = rem;
    }

    function removeCrown(card) {
        card.classList.remove('m-pb-active');
        var c = card.querySelector('.m-pb-crown');
        if (c) c.remove();
    }

    function applyCrowns() {
        document.querySelectorAll(CARD_SEL).forEach(function (card) {
            var id = parseInt(card.getAttribute('data-post-id'), 10);
            if (!id) return;
            if (!(id in boostedCache)) return;           // Status unbekannt -> nicht anfassen
            if (boostedCache[id]) ensureCrown(card, boostedCache[id]);
            else if (card.classList.contains('m-pb-active')) removeCrown(card);
        });
    }

    // ─── Eigener Status (Voucher + eigene aktive Boosts) ───
    async function refreshStatus(force) {
        if (!force && Date.now() - lastStatus < 30000) return;
        lastStatus = Date.now();
        try {
            var d = await API.get('/me/boost-status');
            hasVoucher = ((d && d.available_vouchers) || 0) > 0;
            ((d && d.active_boosts) || []).forEach(function (b) {
                boostedCache[b.id] = b.boost_until;
            });
            applyCrowns();
        } catch (e) { /* silent */ }
    }

    // ─── Sichtbare Posts abgleichen (auch fremde Boosts) ───
    async function refreshVisible(force) {
        if (!force && Date.now() - lastList < 60000) return;
        var ids = [];
        document.querySelectorAll(CARD_SEL).forEach(function (c) {
            var id = parseInt(c.getAttribute('data-post-id'), 10);
            if (id && ids.indexOf(id) === -1) ids.push(id);
        });
        if (!ids.length) return;
        lastList = Date.now();
        var sent = ids.slice(0, 50);
        try {
            var d = await API.get('/posts/boosted?ids=' + sent.join(','));
            var found = {};
            ((d && d.boosted) || []).forEach(function (b) {
                boostedCache[b.id] = b.boost_until;
                found[b.id] = true;
            });
            sent.forEach(function (id) { if (!found[id]) boostedCache[id] = null; });
            applyCrowns();
        } catch (e) { /* silent */ }
    }

    // ─── Feed neu laden (Post springt nach oben) ───────────
    function reloadFeed() {
        try {
            if (typeof WaContent !== 'undefined' && typeof WaContent.reloadCurrent === 'function') {
                WaContent.reloadCurrent();
                setTimeout(function () { lastList = 0; refreshVisible(true); }, 900);
            }
        } catch (e) { /* silent */ }
    }

    // ─── Boost ausloesen ───────────────────────────────────
    async function applyBoost(postId, card, btn) {
        if (!confirm('Diesen Post 24h boosten? Verbraucht 1 Voucher.')) return;
        btn.disabled = true;
        var orig = btn.innerHTML;
        btn.innerHTML = '\u2026';
        try {
            var res = await API.post('/posts/' + postId + '/boost');
            if (!res) { btn.disabled = false; btn.innerHTML = orig; return; }
            if (typeof Toast !== 'undefined') Toast.success(res.message || 'Boost aktiv!');
            hasVoucher = false;
            boostedCache[postId] = res.boost_until ||
                new Date(Date.now() + 24 * 3600 * 1000).toISOString();
            card.querySelectorAll('.m-pb-btn-cf').forEach(function (b) { b.remove(); });
            ensureCrown(card, boostedCache[postId]);
            try { window.dispatchEvent(new CustomEvent('gulu:points-changed')); } catch (e) {}
            setTimeout(function () { refreshStatus(true); reloadFeed(); }, 600);
        } catch (e) {
            if (typeof Toast !== 'undefined') Toast.error('Boost fehlgeschlagen');
            btn.disabled = false;
            btn.innerHTML = orig;
        }
    }

    // ─── Boost-Button in eigene Karten ─────────────────────
    function injectButtons() {
        if (!hasVoucher) return;
        var myId = getMyId();
        if (!myId) return;
        document.querySelectorAll(
            '.wfc-card[data-post-id]:not([data-pb-cf]),' +
            ' .cf-card[data-post-id]:not([data-pb-cf])'
        ).forEach(function (p) {
            var ownerId = parseInt(p.getAttribute('data-author-id') || '0', 10);
            if (!ownerId || ownerId !== myId) return;
            var postId = parseInt(p.getAttribute('data-post-id'), 10);
            if (!postId) return;
            p.setAttribute('data-pb-cf', '1');
            if (boostedCache[postId]) { ensureCrown(p, boostedCache[postId]); return; }
            var slot = p.querySelector('.wfc-menu') || p.querySelector('.cf-menu-actions');
            if (!slot || slot.querySelector('.m-pb-btn-cf')) return;
            var btn = document.createElement('button');
            btn.className = 'm-pb-btn-cf';
            btn.type = 'button';
            btn.title = 'Post 24h boosten (verbraucht Voucher)';
            btn.setAttribute('aria-label', 'Post boosten');
            btn.style.cssText = 'background:none;border:none;cursor:pointer;padding:4px;'
                + 'font-size:15px;color:#F59E0B;line-height:1;min-width:28px;min-height:28px';
            btn.innerHTML = '\u{1F451}';
            btn.addEventListener('click', function (e) {
                e.stopPropagation();
                applyBoost(postId, p, btn);
            });
            slot.insertBefore(btn, slot.firstChild);
        });
    }

    // ─── Init ──────────────────────────────────────────────
    var booted = false;
    function init() {
        if (booted) return;
        if (!isMember()) return;
        booted = true;

        injectCSS();
        refreshStatus(true);
        setTimeout(function () { refreshVisible(true); }, 1200);

        setInterval(function () { injectButtons(); applyCrowns(); }, 1500);
        setInterval(function () { refreshStatus(false); }, 60000);
        setInterval(function () { refreshVisible(false); }, 60000);

        // Nach Reward-Einloesung: Marker zuruecksetzen -> Buttons erscheinen sofort
        if (typeof window.API !== 'undefined' && window.API.post && !window.API.__pbCfRedeemHook) {
            window.API.__pbCfRedeemHook = true;
            var origPost = window.API.post;
            window.API.post = function () {
                var args = arguments;
                var p = origPost.apply(this, args);
                try {
                    var url = String(args[0] || '');
                    if (url.indexOf('/gamification/redeem') !== -1) {
                        Promise.resolve(p).then(function () {
                            setTimeout(function () {
                                document.querySelectorAll('[data-pb-cf]').forEach(function (c) {
                                    c.removeAttribute('data-pb-cf');
                                });
                                refreshStatus(true);
                                setTimeout(injectButtons, 400);
                            }, 800);
                        }).catch(function () {});
                    }
                } catch (e) { /* silent */ }
                return p;
            };
        }
    }

    // v1.2: erst clearen wenn init() wirklich gebootet hat + auf role warten
    var tries = 0;
    var bootInt = setInterval(function () {
        tries++;
        if (typeof State !== 'undefined' && State.user && State.user.role) init();
        if (booted || tries > 120) clearInterval(bootInt);
    }, 500);
})();
