/**
 * member-wa-feed-comment-ai-badge.js v3.0
 * v3.0: FIX — KI-Badge bei Coach-Auto-Replies wurde manchmal nicht angezeigt.
 *       Ursache: Race-Condition zwischen loadComments() Re-Render und Polling.
 *       Loesung: MutationObserver auf Comment-Container + schneller initial.
 *       Initial-Delay 1200ms -> 300ms, Interval 1500ms -> 700ms.
 * v2.0: Globaler Scan aller [data-cid]-Container (Hauptfeed, Spaces, Detail).
 * v1.0: Initial.
 *
 * Zweck: Kommentare mit is_ai_reply=1 (Coach-Auto-Reply unter Admin-Account)
 * bekommen das KI-Badge. Lookup via /community/ai-labels (aiCommentIds).
 */
(function(){
'use strict';

let aiCommentIds = new Set();
let lastFetch = 0;
const REFRESH_MS = 60000;

async function loadAiIds(force) {
    const now = Date.now();
    if (!force && now - lastFetch < REFRESH_MS && lastFetch > 0) return;
    if (typeof State === 'undefined' || !State || !State.token) return;
    if (!window.API || typeof window.API.get !== 'function') return;
    try {
        const d = await window.API.get('/community/ai-labels');
        const data = (d && (d.data || d)) || {};
        if (Array.isArray(data.aiCommentIds)) {
            aiCommentIds = new Set(data.aiCommentIds.map(Number));
            lastFetch = now;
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
 * Findet das Name-Element in einem Comment-Container.
 * - community-helpers.js (renderCommentNode):  <strong>Name</strong>
 * - member-wa-feed-detail.js (renderSingleComment):  <div style="font-weight:700">Name</div>
 */
function findNameEl(el) {
    return el.querySelector('strong')
        || el.querySelector('div[style*="font-weight:700"]')
        || el.querySelector('div[style*="font-weight: 700"]');
}

function injectBadges() {
    if (aiCommentIds.size === 0) return;
    document.querySelectorAll('[data-cid]').forEach(el => {
        if (el.dataset.aiKiDone === '1') return;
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

// MutationObserver auf body — feuert sofort wenn neuer Comment-Container erscheint
let observerActive = false;
function setupObserver() {
    if (observerActive || !document.body) return;
    observerActive = true;
    const obs = new MutationObserver(muts => {
        let hasNewCid = false;
        for (const m of muts) {
            for (const n of m.addedNodes) {
                if (n.nodeType !== 1) continue;
                if (n.hasAttribute && n.hasAttribute('data-cid')) { hasNewCid = true; break; }
                if (n.querySelector && n.querySelector('[data-cid]')) { hasNewCid = true; break; }
            }
            if (hasNewCid) break;
        }
        if (hasNewCid) injectBadges();
    });
    obs.observe(document.body, { childList: true, subtree: true });
}

// Initial schneller laden (300ms statt 1200ms)
setTimeout(() => { loadAiIds(); setupObserver(); }, 300);

// Polling als Fallback (700ms statt 1500ms)
setInterval(() => {
    if (typeof State === 'undefined' || !State || !State.token) return;
    loadAiIds();
    injectBadges();
}, 700);

// Refresh AI-IDs alle 60s
setInterval(() => loadAiIds(true), REFRESH_MS);

})();
