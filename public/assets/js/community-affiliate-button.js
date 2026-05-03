/**
 * community-affiliate-button.js v1.0 (LITE Phase 3.4)
 * Rendert farbigen CTA-Button unter Posts/Kommentaren mit
 * metadata.affiliate_product_id. Klick → /api/v1/affiliate/click/{id}
 * (Backend trackt + redirected zu DS24 mit campaignkey).
 *
 * Pattern angelehnt an community-countdown-post.js:
 * - MutationObserver fuer dynamisch geladene Posts
 * - Idempotent (data-aff-injected) — kein doppeltes Rendering
 * - Mobile-first, Dark-Mode-kompatibel
 */
(function(){
'use strict';

var products = null;        // Cache: product_id -> {name, button_label, image_url}
var loaded = false;

async function loadProducts() {
    if (loaded) return;
    loaded = true;
    try {
        var res = await API.get('/admin/affiliate-products');
        var items = res?.items || res?.data?.items || [];
        products = {};
        items.forEach(function(p) {
            if (!p.active) return;
            products[String(p.id)] = {
                name: p.name || 'Mehr erfahren',
                image_url: p.image_url || '',
                price_eur: parseFloat(p.price_eur || 0),
                valid_until: p.valid_until || null
            };
        });
    } catch(e) { products = {}; }
}

function getMeta(el) {
    // Posts haben oft data-metadata oder JSON in einem hidden-Element. Fallback: kein Render.
    var raw = el.dataset.metadata || el.dataset.affMeta;
    if (!raw) return null;
    try { return JSON.parse(raw); } catch(e) { return null; }
}

function findAffiliateId(el) {
    // 1) data-affiliate-product-id direkt am Element
    var direct = el.dataset.affiliateProductId;
    if (direct) return parseInt(direct, 10) || null;
    // 2) aus data-metadata JSON
    var meta = getMeta(el);
    if (meta && meta.affiliate_product_id) return parseInt(meta.affiliate_product_id, 10) || null;
    return null;
}

function buildButton(productId, product, ctx) {
    var btnLabel = ctx.buttonLabel || (product.name.length > 30 ? product.name.substring(0, 28) + '...' : product.name);
    var qs = '?source=' + encodeURIComponent(ctx.source || 'autopost');
    if (ctx.postId)    qs += '&post_id=' + ctx.postId;
    if (ctx.commentId) qs += '&comment_id=' + ctx.commentId;
    var href = '/api/v1/affiliate/click/' + productId + qs;

    var priceTxt = product.price_eur > 0 ? product.price_eur.toFixed(0).replace('.', ',') + ' \u20AC' : '';
    var img = product.image_url
        ? '<img src="' + escAttr(product.image_url) + '" alt="" style="width:48px;height:48px;border-radius:8px;object-fit:cover;flex-shrink:0;background:rgba(255,255,255,.15)">'
        : '<div style="width:48px;height:48px;border-radius:8px;background:rgba(255,255,255,.15);display:flex;align-items:center;justify-content:center;font-size:22px;flex-shrink:0">\uD83D\uDED2</div>';

    var box = document.createElement('div');
    box.className = 'community-aff-btn';
    box.style.cssText = 'margin:10px 12px 6px;padding:14px 16px;background:linear-gradient(135deg,#10b981,#059669);border-radius:14px;display:flex;align-items:center;gap:12px;box-shadow:0 4px 14px rgba(16,185,129,.25);color:#fff';
    box.innerHTML =
        img +
        '<div style="flex:1;min-width:0">' +
            '<div style="font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.5px;opacity:.85;margin-bottom:2px">\uD83D\uDC8E Empfehlung</div>' +
            '<div style="font-weight:700;font-size:14px;line-height:1.25;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">' + escHtml(product.name) + '</div>' +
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
    if (!products) return;
    document.querySelectorAll('[data-post-id]:not([data-aff-injected])').forEach(function(postEl) {
        var pid = findAffiliateId(postEl);
        if (!pid) { postEl.dataset.affInjected = '1'; return; }
        var product = products[String(pid)];
        if (!product) { postEl.dataset.affInjected = '1'; return; }

        var meta = getMeta(postEl) || {};
        var btn = buildButton(pid, product, {
            source: 'autopost',
            postId: parseInt(postEl.dataset.postId, 10) || null,
            buttonLabel: meta.affiliate_button_label
        });

        // Einfuegen NACH .post-content / .wfc-body (gleicher Mount-Punkt wie Countdown)
        var content = postEl.querySelector('.post-content, .wfc-body');
        if (content) content.parentElement.insertBefore(btn, content.nextSibling);
        else postEl.appendChild(btn);

        postEl.dataset.affInjected = '1';
    });

    // Auch in Kommentaren (kontextuelle Empfehlungen — Step 5.5)
    document.querySelectorAll('[data-comment-id]:not([data-aff-injected])').forEach(function(cEl) {
        var pid = findAffiliateId(cEl);
        if (!pid) { cEl.dataset.affInjected = '1'; return; }
        var product = products[String(pid)];
        if (!product) { cEl.dataset.affInjected = '1'; return; }

        var meta = getMeta(cEl) || {};
        var btn = buildButton(pid, product, {
            source: 'context_reply',
            commentId: parseInt(cEl.dataset.commentId, 10) || null,
            buttonLabel: meta.affiliate_button_label
        });
        // Bei Kommentaren etwas kompakter — kleinere Margin
        btn.style.margin = '8px 0 4px';
        cEl.appendChild(btn);
        cEl.dataset.affInjected = '1';
    });
}

function escHtml(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : s; return d.innerHTML; }
function escAttr(s) { return String(s == null ? '' : s).replace(/"/g, '&quot;').replace(/</g, '&lt;'); }

async function init() {
    await loadProducts();
    if (!products || !Object.keys(products).length) return;
    injectIntoPosts();
    if (!window._affObs) {
        window._affObs = new MutationObserver(function() { injectIntoPosts(); });
        window._affObs.observe(document.body, { childList: true, subtree: true });
    }
}

window.reinitAffiliateButtons = function() {
    document.querySelectorAll('[data-aff-injected]').forEach(function(el) {
        delete el.dataset.affInjected;
        var existing = el.querySelector('.community-aff-btn');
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
