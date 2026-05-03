/**
 * community-affiliate-button.js v1.1 (LITE Phase 3.4)
 * v1.1: Umbau auf Bulk-Meta-Endpoint /api/v1/community/affiliate-feed-meta.
 *       Liefert Map post_id/comment_id → Affiliate-Daten.
 *       Renderer matched per data-post-id / data-comment-id.
 *       KEIN Eingriff in PostController/CommentController noetig.
 * v1.0: Erste Version, las metadata aus DOM (lief ins Leere).
 *
 * Pattern wie community-countdown-post.js:
 * - MutationObserver fuer dynamisch geladene Posts
 * - Idempotent (data-aff-injected) — kein doppeltes Rendering
 * - Mobile-first, Dark-Mode-kompatibel via CSS-Vars im Inline-Style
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

    var box = document.createElement('div');
    box.className = 'community-aff-btn';
    box.style.cssText = 'margin:10px 12px 6px;padding:14px 16px;background:linear-gradient(135deg,#10b981,#059669);border-radius:14px;display:flex;align-items:center;gap:12px;box-shadow:0 4px 14px rgba(16,185,129,.25);color:#fff';
    box.innerHTML =
        img +
        '<div style="flex:1;min-width:0">' +
            '<div style="font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.5px;opacity:.85;margin-bottom:2px">\uD83D\uDC8E Empfehlung</div>' +
            '<div style="font-weight:700;font-size:14px;line-height:1.25;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">' + escHtml(productData.name) + '</div>' +
            (priceTxt ? '<div style="font-size:12px;opacity:.85;margin-top:2px">' + priceTxt + '</div>' : '') +
        '</div>' +
        '<a href="' + escAttr(href) + '" target="_blank" rel="noopener sponsored" ' +
           'style="background:#fff;color:#059669;padding:10px 16px;border-radius:10px;text-decoration:none;font-weight:700;font-size:13px;white-space:nowrap;flex-shrink:0;box-shadow:0 2px 6px rgba(0,0,0,.1);transition:transform .15s" ' +
           'onmouseover="this.style.transform=\'scale(1.05)\'" onmouseout="this.style.transform=\'scale(1)\'">' +
           escHtml(btnLabel) + ' \u2192' +
        '</a>';
    return box;
}

function injectIntoPosts() {
    if (!meta || (!Object.keys(meta.posts).length && !Object.keys(meta.comments).length)) return;

    document.querySelectorAll('[data-post-id]:not([data-aff-injected])').forEach(function(el) {
        el.dataset.affInjected = '1';
        var pid = parseInt(el.dataset.postId, 10);
        if (!pid) return;
        var d = meta.posts[String(pid)];
        if (!d) return;
        var btn = buildButton(d, {
            source: 'autopost',
            postId: pid,
            buttonLabel: d.button_label
        });
        var content = el.querySelector('.post-content, .wfc-body');
        if (content) content.parentElement.insertBefore(btn, content.nextSibling);
        else el.appendChild(btn);
    });

    document.querySelectorAll('[data-comment-id]:not([data-aff-injected])').forEach(function(el) {
        el.dataset.affInjected = '1';
        var cid = parseInt(el.dataset.commentId, 10);
        if (!cid) return;
        var d = meta.comments[String(cid)];
        if (!d) return;
        var btn = buildButton(d, {
            source: 'context_reply',
            commentId: cid
        });
        // Bei Comments etwas kompakter
        btn.style.margin = '8px 0 4px';
        btn.style.padding = '10px 12px';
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
        var existing = el.querySelector(':scope > .community-aff-btn');
        if (existing) existing.remove();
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
