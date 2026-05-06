/**
 * member-wa-feed-comment-ai-badge.js v2.0
 * v2.0: Globaler Scan aller [data-cid]-Container (nicht mehr nur #wfd-comments).
 *       Funktioniert in Hauptfeed, Spaces-Feed, Detail-View, allen Render-Pfaden.
 *       Selbststaendig — unabhaengig von member-ai-label.js (das nur bei
 *       .comment-node[data-author-id] mit <strong>-Element greift).
 * v1.0: Initial — nur #wfd-comments
 *
 * Zweck: Kommentare mit is_ai_reply=1 (Coach-Auto-Reply unter Admin-Account)
 * bekommen das KI-Badge. Lookup via /community/ai-labels (aiCommentIds).
 */
(function(){
'use strict';

let aiCommentIds = new Set();
let lastFetch = 0;
const REFRESH_MS = 60000; // 1 min cache

async function loadAiIds(force) {
    const now = Date.now();
    if (!force && now - lastFetch < REFRESH_MS && lastFetch > 0) return;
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

/**
 * Sucht die "Name"-Stelle in einem Comment-Container.
 * Funktioniert mit verschiedenen Render-Pfaden:
 *  - community-helpers.js (renderCommentNode):  <strong>Name</strong>
 *  - member-wa-feed-detail.js (renderSingleComment):  <div style="font-weight:700">Name</div>
 */
function findNameEl(el) {
    return el.querySelector('strong')
        || el.querySelector('div[style*="font-weight:700"]');
}

function injectBadges() {
    if (aiCommentIds.size === 0) return;
    document.querySelectorAll('[data-cid]').forEach(el => {
        if (el.dataset.aiKiDone) return;
        const cid = parseInt(el.dataset.cid, 10);
        if (!cid || !aiCommentIds.has(cid)) return;
        // Skip wenn schon ein Badge da ist (Inline via _aiBadgeHtml fuer fake_member)
        if (el.querySelector('.ai-badge') || el.querySelector('.wfd-ai-ki-badge')) {
            el.dataset.aiKiDone = '1';
            return;
        }
        const nameEl = findNameEl(el);
        if (!nameEl) return;
        nameEl.appendChild(makeBadge());
        el.dataset.aiKiDone = '1';
    });
}

// Initial laden + alle 1.5s rendern (deckt Detail-Open + neue Kommentare ab)
setTimeout(() => loadAiIds(), 1200);
setInterval(() => {
    if (typeof State === 'undefined' || !State || !State.token) return;
    loadAiIds();
    injectBadges();
}, 1500);

// Refresh AI-IDs alle 60s
setInterval(() => loadAiIds(true), REFRESH_MS);

})();
