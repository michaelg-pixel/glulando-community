/**
 * member-wa-feed-comment-ai-badge.js v1.0
 * Zeigt 🤖 KI Badge bei Coach-Auto-Reply Kommentaren (is_ai_reply=1) und
 * fake_member-Kommentaren im WA-Feed-Detail an.
 *
 * Problem: member-ai-label.js sucht .comment-node[data-author-id] mit <strong>
 * Element. Das Markup in member-wa-feed-detail.js renderSingleComment() hat
 * weder die Klasse noch <strong>, daher kein Badge bei is_ai_reply=1.
 *
 * Loesung: Eigener Patch der direkt im #wfd-comments-Container die KI-Badges
 * basierend auf /community/ai-labels (aiCommentIds) setzt.
 */
(function(){
'use strict';

let aiCommentIds = new Set();
let lastFetch = 0;
const REFRESH_MS = 60000; // 1 min cache

async function loadAiIds() {
    const now = Date.now();
    if (now - lastFetch < REFRESH_MS && lastFetch > 0) return;
    if (typeof State === 'undefined' || !State || !State.token) return;
    if (!window.API || typeof window.API.get !== 'function') return;
    lastFetch = now;
    try {
        const d = await window.API.get('/community/ai-labels');
        const data = (d && (d.data || d)) || {};
        if (Array.isArray(data.aiCommentIds)) {
            aiCommentIds = new Set(data.aiCommentIds.map(Number));
        }
    } catch(e) { /* silent */ }
}

function makeBadge() {
    const b = document.createElement('span');
    b.className = 'wfd-ai-ki-badge';
    b.title = 'Diese Antwort wurde durch KI erstellt';
    b.style.cssText = 'display:inline-flex;align-items:center;font-size:9px;'
        + 'font-weight:700;color:#8b5cf6;background:rgba(139,92,246,.12);'
        + 'padding:1px 6px;border-radius:4px;margin-left:6px;letter-spacing:.3px;'
        + 'vertical-align:middle';
    b.textContent = '\uD83E\uDD16 KI';
    return b;
}

function injectBadges() {
    const box = document.getElementById('wfd-comments');
    if (!box) return;
    box.querySelectorAll('[data-cid]').forEach(el => {
        if (el.dataset.aiKiDone) return;
        const cid = parseInt(el.dataset.cid, 10);
        if (!cid) return;
        if (!aiCommentIds.has(cid)) return;
        // Name-Container ist das erste div mit font-weight:700
        const nameEl = el.querySelector('div[style*="font-weight:700"]');
        if (!nameEl) return;
        if (nameEl.querySelector('.wfd-ai-ki-badge')) {
            el.dataset.aiKiDone = '1';
            return;
        }
        nameEl.appendChild(makeBadge());
        el.dataset.aiKiDone = '1';
    });
}

// Initial laden + alle 1.5s rendern (deckt Detail-Open + neue Kommentare ab)
setTimeout(loadAiIds, 1500);
setInterval(() => {
    if (typeof State === 'undefined' || !State || !State.token) return;
    loadAiIds();
    injectBadges();
}, 1500);

})();
