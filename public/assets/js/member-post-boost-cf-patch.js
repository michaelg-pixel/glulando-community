/**
 * member-post-boost-cf-patch.js v1.1
 *
 * v1.1: Unterstützt nun beide aktive Feed-Layouts:
 *       - .wfc-card (member-wa-feed-cards-patch.js, aktiv im Member-Dashboard)
 *       - .cf-card  (community-feed-cards.js, /feed-Route)
 *       Slot je nach Layout: .wfc-menu oder .cf-menu-actions
 *
 * Ergänzt member-post-boost.js: Boost-👑-Button auf eigenen Posts rendern,
 * weil das Original nur wa-msg-* (Chat-Bubble) sucht — nicht die Card-Feeds.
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
        // Beide Card-Layouts gleichzeitig erfassen
        var cards = document.querySelectorAll(
            '.wfc-card[data-post-id]:not([data-pb-cf]),' +
            ' .cf-card[data-post-id]:not([data-pb-cf])'
        );
        cards.forEach(function (p) {
            p.setAttribute('data-pb-cf', '1');
            var ownerId = parseInt(p.getAttribute('data-author-id') || '0', 10);
            if (!ownerId || ownerId !== myId) return;
            var postId = parseInt(p.getAttribute('data-post-id'), 10);
            if (!postId) return;
            if (boostedCache[postId]) {
                p.classList.add('m-pb-active');
                if (!p.querySelector('.m-pb-crown')) {
                    var crown = document.createElement('div');
                    crown.className = 'm-pb-crown';
                    crown.innerHTML = '<span class="m-pb-ico">\u{1F451}</span>Geboostet';
                    p.appendChild(crown);
                }
                return;
            }
            // Slot je nach Layout
            var slot = p.querySelector('.wfc-menu') || p.querySelector('.cf-menu-actions');
            if (!slot || slot.querySelector('.m-pb-btn-cf')) return;
            var btn = document.createElement('button');
            btn.className = 'm-pb-btn-cf';
            btn.type = 'button';
            btn.title = 'Post 24h boosten (verbraucht Voucher)';
            btn.style.cssText = 'background:none;border:none;cursor:pointer;padding:2px;'
                + 'font-size:14px;color:#F59E0B;line-height:1';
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
                                document.querySelectorAll('[data-pb-cf]').forEach(function (c) {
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
