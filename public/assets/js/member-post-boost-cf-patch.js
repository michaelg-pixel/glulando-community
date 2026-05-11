/**
 * member-post-boost-cf-patch.js v1.0
 *
 * Ergänzung zu member-post-boost.js:
 * Das aktive Feed-Layout (community-feed-cards.js) rendert Posts mit
 * .cf-card / data-author-id / .cf-menu-actions — nicht mit data-user-id
 * und .wa-msg-actions. Der Original-Boost-Button-Injector matched
 * deshalb keine cf-Cards. Diese Datei rendert den Button dort nach.
 *
 * Nutzt die vom Original injizierten CSS-Klassen (.m-pb-active, .m-pb-crown)
 * für Highlight und Krone — also gleiches Aussehen.
 */
(function () {
    'use strict';
    if (typeof API === 'undefined') return;

    var hasVoucher = false;
    var boostedCache = {};
    var lastFetch = 0;

    function getMyId() {
        return (typeof State !== 'undefined' && State.user) ? parseInt(State.user.id || 0, 10) : 0;
    }
    function isMember() {
        return typeof State !== 'undefined' && State.user && State.user.role === 'member';
    }

    async function refresh() {
        var now = Date.now();
        if (now - lastFetch < 30000) return;
        lastFetch = now;
        try {
            var data = await API.get('/me/boost-status');
            hasVoucher = ((data && data.available_vouchers) || 0) > 0;
            var boosts = (data && data.active_boosts) || [];
            boosts.forEach(function (b) { boostedCache[b.id] = b.boost_until; });
        } catch (e) { /* silent */ }
    }

    async function applyBoost(postId, postEl, btn) {
        if (!confirm('Diesen Post 24h boosten? Verbraucht 1 Voucher.')) return;
        btn.disabled = true;
        var orig = btn.innerHTML;
        btn.innerHTML = '\u2026';
        try {
            var res = await API.post('/posts/' + postId + '/boost');
            if (res) {
                if (typeof Toast !== 'undefined') Toast.success(res.message || 'Boost aktiv!');
                boostedCache[postId] = res.boost_until || new Date(Date.now() + 24 * 3600 * 1000).toISOString();
                postEl.querySelectorAll('.m-pb-btn-cf').forEach(function (b) { b.remove(); });
                postEl.classList.add('m-pb-active');
                if (!postEl.querySelector('.m-pb-crown')) {
                    var crown = document.createElement('div');
                    crown.className = 'm-pb-crown';
                    crown.innerHTML = '<span class="m-pb-ico">\u{1F451}</span>Geboostet';
                    postEl.appendChild(crown);
                }
                setTimeout(function () { lastFetch = 0; refresh(); }, 600);
            } else {
                btn.disabled = false;
                btn.innerHTML = orig;
            }
        } catch (e) {
            if (typeof Toast !== 'undefined') Toast.error('Boost fehlgeschlagen');
            btn.disabled = false;
            btn.innerHTML = orig;
        }
    }

    function injectButtons() {
        if (!hasVoucher) return;
        var myId = getMyId();
        if (!myId) return;
        var cards = document.querySelectorAll('.cf-card[data-post-id]:not([data-pb-cf])');
        cards.forEach(function (p) {
            p.setAttribute('data-pb-cf', '1');
            var ownerId = parseInt(p.getAttribute('data-author-id') || '0', 10);
            if (!ownerId || ownerId !== myId) return;
            var postId = parseInt(p.getAttribute('data-post-id'), 10);
            if (!postId) return;
            if (boostedCache[postId]) {
                // schon geboostet → Crown + Highlight setzen
                p.classList.add('m-pb-active');
                if (!p.querySelector('.m-pb-crown')) {
                    var crown = document.createElement('div');
                    crown.className = 'm-pb-crown';
                    crown.innerHTML = '<span class="m-pb-ico">\u{1F451}</span>Geboostet';
                    p.appendChild(crown);
                }
                return;
            }
            var slot = p.querySelector('.cf-menu-actions');
            if (!slot || slot.querySelector('.m-pb-btn-cf')) return;
            var btn = document.createElement('button');
            btn.className = 'btn btn-ghost btn-sm m-pb-btn-cf';
            btn.type = 'button';
            btn.title = 'Post 24h boosten (verbraucht Voucher)';
            btn.style.cssText = 'font-size:14px;color:#F59E0B';
            btn.innerHTML = '\u{1F451}';
            btn.addEventListener('click', function (e) {
                e.stopPropagation();
                applyBoost(postId, p, btn);
            });
            slot.insertBefore(btn, slot.firstChild);
        });
    }

    function init() {
        if (!isMember()) return;
        refresh();
        setInterval(injectButtons, 1500);
        setInterval(refresh, 60000);

        // Nach Voucher-Einlösung Marker zurücksetzen, damit Buttons neu erscheinen
        if (typeof window.API !== 'undefined' && window.API.post) {
            var origPost = window.API.post;
            window.API.post = function () {
                var args = arguments;
                var p = origPost.apply(this, args);
                try {
                    var url = String(args[0] || '');
                    if (url.indexOf('/gamification/redeem') !== -1) {
                        Promise.resolve(p).then(function () {
                            setTimeout(function () {
                                document.querySelectorAll('.cf-card[data-pb-cf]').forEach(function (c) {
                                    c.removeAttribute('data-pb-cf');
                                });
                                lastFetch = 0;
                                refresh();
                            }, 800);
                        });
                    }
                } catch (e) { }
                return p;
            };
        }
    }

    var bootInt = setInterval(function () {
        if (typeof State !== 'undefined' && State.user) {
            clearInterval(bootInt);
            init();
        }
    }, 500);
})();
