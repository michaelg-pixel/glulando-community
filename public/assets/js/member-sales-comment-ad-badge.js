/**
 * member-sales-comment-ad-badge.js v1.0
 * UWG §5a Compliance: KI-Sales-Replies mit Checkout-Link automatisch
 * als "Anzeige" kennzeichnen.
 *
 * Trigger: Comment hat is_ai_reply=1 UND enthaelt Verkaufs-/Checkout-Link
 *          (digistore24.com, /courses/.../checkout, ?campaignkey=, etc.)
 *
 * Rendert oben im Comment ein "Anzeige"-Badge + unten einen
 * Provisions-Disclosure-Hinweis. Idempotent ueber data-ad-marked.
 */
(function(){
'use strict';

var MARKED = 'data-ad-marked';
var SALES_PATTERNS = [
    /digistore24\.com/i,
    /\/courses\/\d+\/checkout/i,
    /campaignkey=/i,
    /\/api\/v1\/affiliate\/click\//i
];

function lang(){ return window.GL_LANG || 'de'; }
function isDe(){ return lang() === 'de'; }

function badgeText(){ return isDe() ? '\uD83D\uDCE2 Anzeige' : '\uD83D\uDCE2 Sponsored'; }
function disclosureText(){
    return isDe()
        ? 'Empfehlung mit Provisionslink \u2014 bei Kauf erh\u00E4lt der Coach eine Verg\u00FCtung.'
        : 'Sponsored recommendation \u2014 the coach receives a commission on purchase.';
}

function injectStyles(){
    if (document.getElementById('sales-ad-badge-css')) return;
    var s = document.createElement('style');
    s.id = 'sales-ad-badge-css';
    s.textContent = '' +
        '.sales-ad-badge{display:inline-block;font-size:10px;font-weight:700;color:#b45309;background:rgba(245,158,11,.15);border:1px solid rgba(245,158,11,.35);padding:2px 8px;border-radius:6px;margin:0 0 6px;letter-spacing:.4px;text-transform:uppercase}' +
        '.sales-ad-disclosure{font-size:10.5px;line-height:1.4;color:#78716c;background:rgba(245,158,11,.06);border-left:3px solid #f59e0b;padding:6px 10px;border-radius:6px;margin:8px 0 4px}';
    document.head.appendChild(s);
}

function isSalesContent(text){
    if (!text) return false;
    for (var i=0; i<SALES_PATTERNS.length; i++){
        if (SALES_PATTERNS[i].test(text)) return true;
    }
    return false;
}

function markComment(el){
    if (el.hasAttribute(MARKED)) return;

    // Nur AI-Replies (Backend-Flag) ODER Comments unter Fake-Member-UID
    var aid = parseInt(el.dataset.authorId || '0', 10);
    var isAi = el.hasAttribute('data-ai-reply') || (aid >= 900000);
    if (!isAi) return;

    // Content-Text holen
    var contentEl = el.querySelector('.comment-text, .comment-body, .cn-text, p');
    var text = contentEl ? (contentEl.textContent || contentEl.innerText || '') : (el.textContent || '');
    if (!isSalesContent(text)) return;

    // Auch Hyperlinks im Comment pruefen (manchmal nur als <a>)
    if (!isSalesContent(text)){
        var links = el.querySelectorAll('a[href]');
        var found = false;
        for (var j=0; j<links.length; j++){
            if (isSalesContent(links[j].href)){ found = true; break; }
        }
        if (!found) return;
    }

    el.setAttribute(MARKED, '1');

    // Badge oben einfuegen
    var anchor = el.querySelector('strong, .comment-author, .comment-header') || el.firstElementChild;
    if (anchor && anchor.parentNode){
        var badge = document.createElement('span');
        badge.className = 'sales-ad-badge';
        badge.textContent = badgeText();
        badge.title = disclosureText();
        if (anchor.nextSibling){
            anchor.parentNode.insertBefore(badge, anchor.nextSibling);
        } else {
            anchor.parentNode.appendChild(badge);
        }
    }

    // Disclosure unten einfuegen
    if (!el.querySelector('.sales-ad-disclosure')){
        var disc = document.createElement('div');
        disc.className = 'sales-ad-disclosure';
        disc.textContent = disclosureText();
        el.appendChild(disc);
    }

    // Externe Sales-Links absichern: rel und target setzen
    el.querySelectorAll('a[href]').forEach(function(a){
        if (!isSalesContent(a.href)) return;
        a.setAttribute('rel', 'sponsored noopener nofollow');
        if (!a.target) a.target = '_blank';
    });
}

function scan(){
    document.querySelectorAll('.comment-node, [data-comment-id], [data-cid]').forEach(markComment);
}

function init(){
    injectStyles();
    scan();
    if (!window._salesAdObs){
        window._salesAdObs = new MutationObserver(function(){ scan(); });
        window._salesAdObs.observe(document.body, { childList: true, subtree: true });
    }
}

if (document.readyState === 'loading'){
    document.addEventListener('DOMContentLoaded', function(){ setTimeout(init, 700); });
} else {
    setTimeout(init, 700);
}

setInterval(scan, 2000);
})();
