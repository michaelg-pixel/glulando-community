/**
 * community-affiliate-button.js v1.8 (WOW-Design)
 * v1.8: Redesign -> "Mini-Salespage": dunkle Premium-Card mit 3D-Schatten,
 *       grosses Produktbild (76px, leicht gedreht, Float-Schatten), emotionale
 *       Headline "Empfehlung fuer dich", Benefit-Zeile, Preis-Pill,
 *       pulsierender Gold-CTA mit Shine-Effekt (min. 48px Touch-Target).
 *       Tracking-/Compliance-Logik (v1.2-v1.7) unveraendert.
 * v1.7: + Auth-Klick-Tracking (POST /community/affiliate/track).
 * v1.6: + Amazon-Pflichthinweis (source==='amazon').
 * v1.5: FIX horizontale Quetschung -> CTA volle Breite darunter.
 * v1.4: HOTFIX data-aff-pid statt data-post-id (Observer-Loop).
 * v1.3: Dedup-Schutz.
 * v1.2: UWG §5a Werbe-Kennzeichnung.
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

function hasAuthToken() {
    try {
        if (typeof window.getValidToken === 'function') return !!window.getValidToken();
        if (typeof State !== 'undefined' && State.token) return true;
        return !!localStorage.getItem('gl_token');
    } catch(e) { return false; }
}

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

/* v1.8: Keyframes + Hover/Active einmalig injizieren (gl- Prefix!) */
function injectStyles() {
    if (document.getElementById('gl-aff-wow-css')) return;
    var st = document.createElement('style');
    st.id = 'gl-aff-wow-css';
    st.textContent =
        '@keyframes glAffPulse{0%,100%{box-shadow:0 6px 18px rgba(245,158,11,.45),0 0 0 0 rgba(251,191,36,.55)}50%{box-shadow:0 8px 24px rgba(245,158,11,.6),0 0 0 10px rgba(251,191,36,0)}}' +
        '@keyframes glAffShine{0%,55%{transform:translateX(-130%) skewX(-18deg)}100%{transform:translateX(260%) skewX(-18deg)}}' +
        '@keyframes glAffFloat{0%,100%{transform:rotate(-3deg) translateY(0)}50%{transform:rotate(-3deg) translateY(-4px)}}' +
        '.gl-aff-card{position:relative;overflow:hidden}' +
        '.gl-aff-cta-v2{animation:glAffPulse 2.6s ease-in-out infinite;transition:transform .12s ease;position:relative;overflow:hidden}' +
        '.gl-aff-cta-v2:active{transform:scale(.96)}' +
        '.gl-aff-shine{position:absolute;top:0;bottom:0;left:0;width:45%;background:linear-gradient(90deg,transparent,rgba(255,255,255,.45),transparent);animation:glAffShine 3.2s ease-in-out infinite;pointer-events:none}' +
        '.gl-aff-hero-img{animation:glAffFloat 4s ease-in-out infinite}' +
        '@media (prefers-reduced-motion:reduce){.gl-aff-cta-v2,.gl-aff-shine,.gl-aff-hero-img{animation:none}}';
    document.head.appendChild(st);
}

function buildButton(productData, ctx) {
    injectStyles();

    var btnLabel = ctx.buttonLabel || 'Ja, das will ich sehen';
    var qs = '?source=' + encodeURIComponent(ctx.source);
    if (ctx.postId)    qs += '&post_id=' + ctx.postId;
    if (ctx.commentId) qs += '&comment_id=' + ctx.commentId;
    var href = '/api/v1/affiliate/click/' + productData.product_id + qs;

    var priceTxt = productData.price_eur > 0
        ? 'Nur ' + productData.price_eur.toFixed(0).replace('.', ',') + ' \u20AC'
        : '';

    var imgStyle = 'width:76px;height:76px;border-radius:16px;object-fit:cover;flex-shrink:0;' +
        'border:2px solid rgba(255,255,255,.35);box-shadow:0 14px 26px rgba(0,0,0,.45),0 4px 10px rgba(0,0,0,.3);background:rgba(255,255,255,.12)';
    var img = productData.image_url
        ? '<img class="gl-aff-hero-img" src="' + escAttr(productData.image_url) + '" alt="" style="' + imgStyle + '">'
        : '<div class="gl-aff-hero-img" style="' + imgStyle + ';display:flex;align-items:center;justify-content:center;font-size:32px">\uD83C\uDF81</div>';

    var benefit = productData.description || productData.benefit ||
        'Pers\u00F6nlich f\u00FCr dich ausgew\u00E4hlt \u2014 genau der n\u00E4chste Schritt, auf den du gewartet hast.';

    var isAmazon = (productData.source === 'amazon');
    var disclosure = isAmazon
        ? 'Als Amazon-Partner verdiene ich an qualifizierten Verk\u00E4ufen. Kein Aufpreis f\u00FCr dich.'
        : 'Provisionslink \u2014 bei Kauf erhalten Coach und Plattform eine Verg\u00FCtung. Kein Aufpreis f\u00FCr dich.';

    var box = document.createElement('div');
    box.className = 'community-aff-btn gl-aff-card';
    box.setAttribute('data-ad', '1');
    /* v1.4: eigenes Attribut — NICHT data-post-id (sonst Observer-Loop) */
    if (ctx.postId)    box.setAttribute('data-aff-pid', String(ctx.postId));
    if (ctx.commentId) box.setAttribute('data-aff-cid', String(ctx.commentId));
    box.style.cssText = 'margin:12px 12px 8px;padding:18px 16px 12px;border-radius:18px;color:#fff;' +
        'background:linear-gradient(150deg,#064e3b 0%,#022c22 55%,#065f46 100%);' +
        'border:1px solid rgba(52,211,153,.35);' +
        'box-shadow:0 16px 34px rgba(2,44,34,.5),0 4px 10px rgba(0,0,0,.28)';
    box.innerHTML =
        /* Kopfzeile: Empfehlung + Pflicht-Badge */
        '<div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:12px">' +
            '<div style="font-size:12px;font-weight:800;letter-spacing:.4px;background:linear-gradient(90deg,#fde68a,#fbbf24);-webkit-background-clip:text;background-clip:text;color:transparent">\u2728 Empfehlung f\u00FCr dich</div>' +
            '<div style="font-size:9.5px;font-weight:700;text-transform:uppercase;letter-spacing:.6px;background:rgba(0,0,0,.3);padding:3px 8px;border-radius:5px;opacity:.95;flex-shrink:0">\uD83D\uDCE2 Anzeige \u00B7 Affiliate</div>' +
        '</div>' +
        /* Hero: grosses Bild + Name + Benefit */
        '<div style="display:flex;align-items:flex-start;gap:14px">' +
            img +
            '<div style="flex:1;min-width:0">' +
                '<div style="font-weight:800;font-size:16px;line-height:1.3;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden">' + escHtml(productData.name) + '</div>' +
                '<div style="font-size:12.5px;line-height:1.45;opacity:.92;margin-top:5px;display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden">' + escHtml(benefit) + '</div>' +
            '</div>' +
        '</div>' +
        /* Preis-Pill */
        (priceTxt ? '<div style="display:inline-block;margin-top:12px;background:rgba(251,191,36,.16);border:1px solid rgba(251,191,36,.45);color:#fde68a;font-weight:800;font-size:13px;padding:5px 12px;border-radius:999px">' + priceTxt + '</div>' : '') +
        /* CTA: Gold, pulsierend, Shine */
        '<a href="' + escAttr(href) + '" target="_blank" rel="sponsored noopener nofollow" ' +
           'class="gl-aff-cta gl-aff-cta-v2" ' +
           'style="display:block;text-align:center;background:linear-gradient(135deg,#fbbf24,#f59e0b);color:#78350f;padding:15px 16px;min-height:48px;border-radius:13px;text-decoration:none;font-weight:800;font-size:15px;line-height:1.25;margin-top:14px">' +
           '<span class="gl-aff-shine"></span>' +
           escHtml(btnLabel) + ' \u2192' +
        '</a>' +
        '<div style="text-align:center;font-size:11px;opacity:.8;margin-top:8px">\uD83D\uDD12 Sicherer Bestellvorgang \u00B7 Sofort-Zugang</div>' +
        /* Pflicht-Disclosure */
        '<div style="font-size:10.5px;line-height:1.4;opacity:.82;margin-top:10px;padding-top:8px;border-top:1px solid rgba(255,255,255,.18)">\u2139\uFE0F ' + escHtml(disclosure) + '</div>';

    /* v1.7: Auth-Klick-Tracking auf den CTA. Gast -> default href. */
    var cta = box.querySelector('.gl-aff-cta');
    if (cta && hasAuthToken()) {
        cta.addEventListener('click', function(ev) {
            ev.preventDefault();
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
                if (win) { win.location = href; }
                else { window.location.href = href; }
            });
        });
    }

    return box;
}

function injectIntoPosts() {
    if (!meta || (!Object.keys(meta.posts).length && !Object.keys(meta.comments).length)) return;

    document.querySelectorAll('[data-post-id]:not([data-aff-injected]):not(.community-aff-btn)').forEach(function(el) {
        el.dataset.affInjected = '1';
        var pid = parseInt(el.dataset.postId, 10);
        if (!pid) return;
        var d = meta.posts[String(pid)];
        if (!d) return;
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
        btn.style.margin = '10px 0 4px';
        btn.style.padding = '14px 12px 10px';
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
