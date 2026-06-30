/**
 * community-affiliate-button.js v1.7 (Auth-Click-Tracking)
 * v1.7: + Auth-Klick-Tracking. Eingeloggte Member tracken den Klick jetzt per
 *       authentifiziertem POST /community/affiliate/track (liefert user_id +
 *       finale URL). Dadurch ist erkennbar WER klickt und ein spaeterer Kauf
 *       ist zuordenbar. Ablauf: Klick oeffnet synchron ein leeres Tab (kein
 *       Popup-Block), trackt per fetch, setzt dann tab.location. Bei Fehler/
 *       Gast: Fallback auf den normalen href-Redirect (public track()).
 *       Kein Layout-/UX-Change am Button selbst.
 * v1.6: + Amazon-Pflichthinweis (source==='amazon').
 * v1.5: FIX horizontale Quetschung -> CTA volle Breite darunter.
 * v1.4: HOTFIX data-aff-pid statt data-post-id (Observer-Loop).
 * v1.3: Dedup-Schutz.
 * v1.2: UWG §5a Werbe-Kennzeichnung.
 * v1.1: Bulk-Meta-Endpoint.
 * v1.0: Erste Version.
 */
(function(){
'use strict';

var meta = { posts: {}, comments: {} };
var loaded = false;

async function loadMeta() {
    if (loaded) return;
    loaded = true;
    try {
        var res = await API.get('/community/affiliate-feed-meta');
        meta.posts    = res?.posts    || res?.data?.posts    || {};
        meta.comments = res?.comments || res?.data?.comments || {};
    } catch(e) { meta = { posts: {}, comments: {} }; }
}

/* v1.7: Ist ein Member eingeloggt? Nutzt den vorhandenen globalen Helper
   getValidToken() (State.token | localStorage 'gl_token'). */
function hasAuthToken() {
    try {
        if (typeof window.getValidToken === 'function') return !!window.getValidToken();
        if (typeof State !== 'undefined' && State.token) return true;
        return !!localStorage.getItem('gl_token');
    } catch(e) { return false; }
}

/* v1.7: Auth-Track -> finale URL. Wirft bei Fehler. */
async function trackAuthClick(ctx) {
    var res = await API.post('/community/affiliate/track', {
        product_id: ctx.productId,
        source: ctx.source,
        post_id: ctx.postId || null,
        comment_id: ctx.commentId || null
    });
    var url = res?.url || res?.data?.url;
    if (!url) throw new Error('no url');
    return url;
}

function buildButton(productData, ctx) {
    var btnLabel = ctx.buttonLabel
        || (productData.name && productData.name.length > 28
            ? productData.name.substring(0, 26) + '...'
            : productData.name)
        || 'Mehr erfahren';
    var qs = '?source=' + encodeURIComponent(ctx.source);
    if (ctx.postId)    qs += '&post_id=' + ctx.postId;
    if (ctx.commentId) qs += '&comment_id=' + ctx.commentId;
    var href = '/api/v1/affiliate/click/' + productData.product_id + qs;

    var priceTxt = productData.price_eur > 0
        ? productData.price_eur.toFixed(0).replace('.', ',') + ' \u20AC'
        : '';

    var img = productData.image_url
        ? '<img src="' + escAttr(productData.image_url) + '" alt="" style="width:48px;height:48px;border-radius:8px;object-fit:cover;flex-shrink:0;background:rgba(255,255,255,.15)">'
        : '<div style="width:48px;height:48px;border-radius:8px;background:rgba(255,255,255,.15);display:flex;align-items:center;justify-content:center;font-size:22px;flex-shrink:0">\uD83D\uDED2</div>';

    var adLabel = '\uD83D\uDCE2 Anzeige \u00B7 Affiliate';
    // v1.6: Disclosure je nach Quelle. Amazon verlangt einen festen Pflichtsatz.
    var isAmazon = (productData.source === 'amazon');
    var disclosure = isAmazon
        ? 'Als Amazon-Partner verdiene ich an qualifizierten Verk\u00E4ufen. Kein Aufpreis f\u00FCr dich.'
        : 'Provisionslink \u2014 bei Kauf erhalten Coach und Plattform eine Verg\u00FCtung. Kein Aufpreis f\u00FCr dich.';

    var box = document.createElement('div');
    box.className = 'community-aff-btn';
    box.setAttribute('data-ad', '1');
    /* v1.4: eigenes Attribut — NICHT data-post-id (sonst Observer-Loop) */
    if (ctx.postId)    box.setAttribute('data-aff-pid', String(ctx.postId));
    if (ctx.commentId) box.setAttribute('data-aff-cid', String(ctx.commentId));
    box.style.cssText = 'margin:10px 12px 6px;padding:14px 16px 12px;background:linear-gradient(135deg,#10b981,#059669);border-radius:14px;color:#fff;box-shadow:0 4px 14px rgba(16,185,129,.25)';
    box.innerHTML =
        /* Zeile 1: Bild + Badge/Titel/Preis */
        '<div style="display:flex;align-items:center;gap:10px">' +
            img +
            '<div style="flex:1;min-width:0">' +
                '<div style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.6px;opacity:.95;margin-bottom:4px;background:rgba(0,0,0,.18);display:inline-block;padding:2px 7px;border-radius:4px">' + adLabel + '</div>' +
                '<div style="font-weight:700;font-size:14px;line-height:1.3;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">' + escHtml(productData.name) + '</div>' +
                (priceTxt ? '<div style="font-size:12px;opacity:.85;margin-top:2px">' + priceTxt + '</div>' : '') +
            '</div>' +
        '</div>' +
        /* Zeile 2: CTA-Button volle Breite, darf umbrechen */
        '<a href="' + escAttr(href) + '" target="_blank" rel="sponsored noopener nofollow" ' +
           'class="gl-aff-cta" ' +
           'style="display:block;text-align:center;background:#fff;color:#059669;padding:12px 16px;border-radius:10px;text-decoration:none;font-weight:700;font-size:13.5px;line-height:1.25;margin-top:12px;box-shadow:0 2px 6px rgba(0,0,0,.12)">' +
           escHtml(btnLabel) + ' \u2192' +
        '</a>' +
        /* Zeile 3: Pflicht-Disclosure */
        '<div style="font-size:10.5px;line-height:1.4;opacity:.85;margin-top:10px;padding-top:8px;border-top:1px solid rgba(255,255,255,.18)">\u2139\uFE0F ' + escHtml(disclosure) + '</div>';

    /* v1.7: Auth-Klick-Tracking auf den CTA. Nur fuer eingeloggte Member.
       Gast -> default href (public track + Redirect). */
    var cta = box.querySelector('.gl-aff-cta');
    if (cta && hasAuthToken()) {
        cta.addEventListener('click', function(ev) {
            ev.preventDefault();
            /* Synchron leeres Tab oeffnen -> kein Popup-Block nach await */
            var win = window.open('', '_blank');
            trackAuthClick({
                productId: productData.product_id,
                source: ctx.source,
                postId: ctx.postId,
                commentId: ctx.commentId
            }).then(function(url) {
                if (win) { win.opener = null; win.location = url; }
                else { window.location.href = url; }
            }).catch(function() {
                /* Fallback: public href verwenden */
                if (win) { win.location = href; }
                else { window.location.href = href; }
            });
        });
    }

    return box;
}

function injectIntoPosts() {
    if (!meta || (!Object.keys(meta.posts).length && !Object.keys(meta.comments).length)) return;

    /* v1.4: explizit .community-aff-btn ausschliessen */
    document.querySelectorAll('[data-post-id]:not([data-aff-injected]):not(.community-aff-btn)').forEach(function(el) {
        el.dataset.affInjected = '1';
        var pid = parseInt(el.dataset.postId, 10);
        if (!pid) return;
        var d = meta.posts[String(pid)];
        if (!d) return;
        /* Dedup: existiert bereits ein Banner für diesen Post in der Card → skip */
        if (el.querySelector('.community-aff-btn[data-aff-pid="' + pid + '"]')) return;
        var btn = buildButton(d, {
            source: 'autopost',
            postId: pid,
            buttonLabel: d.button_label
        });
        var content = el.querySelector('.post-content, .wfc-body');
        if (content) content.parentElement.insertBefore(btn, content.nextSibling);
        else el.appendChild(btn);
    });

    document.querySelectorAll('[data-comment-id]:not([data-aff-injected]):not(.community-aff-btn)').forEach(function(el) {
        el.dataset.affInjected = '1';
        var cid = parseInt(el.dataset.commentId, 10);
        if (!cid) return;
        var d = meta.comments[String(cid)];
        if (!d) return;
        if (el.querySelector('.community-aff-btn[data-aff-cid="' + cid + '"]')) return;
        var btn = buildButton(d, {
            source: 'context_reply',
            commentId: cid
        });
        btn.style.margin = '8px 0 4px';
        btn.style.padding = '12px 12px 10px';
        el.appendChild(btn);
    });
}

function escHtml(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : s; return d.innerHTML; }
function escAttr(s) { return String(s == null ? '' : s).replace(/"/g, '&quot;').replace(/</g, '&lt;'); }

async function init() {
    await loadMeta();
    if (!Object.keys(meta.posts).length && !Object.keys(meta.comments).length) return;
    injectIntoPosts();
    if (!window._affObs) {
        window._affObs = new MutationObserver(function() { injectIntoPosts(); });
        window._affObs.observe(document.body, { childList: true, subtree: true });
    }
}

window.reinitAffiliateButtons = function() {
    document.querySelectorAll('[data-aff-injected]').forEach(function(el) {
        delete el.dataset.affInjected;
        el.querySelectorAll('.community-aff-btn').forEach(function(b) { b.remove(); });
    });
    loaded = false;
    setTimeout(init, 300);
};

var lastPath = '';
setInterval(function() {
    var p = location.pathname;
    if (p === lastPath) return;
    lastPath = p;
    if (p === '/feed' || p === '/dashboard' || p.indexOf('/community') === 0) {
        setTimeout(init, 600);
    }
}, 400);

if (location.pathname === '/feed' || location.pathname === '/dashboard' || location.pathname.indexOf('/community') === 0) {
    setTimeout(init, 800);
}

})();
