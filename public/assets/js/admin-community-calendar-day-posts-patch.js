/**
 * admin-community-calendar-day-posts-patch.js v1.1
 * Behebt: Auf Mobile sind Posts ab Index 2 versteckt ("+N mehr") und unzugänglich.
 * Lösung: Tap auf "+N mehr" öffnet Bottom-Sheet mit allen Posts inkl. ✏️ + 🗑️.
 * Erweitert admin-community-calendar.js v3.2 + mobile-patch v4.0 (non-invasive).
 *
 * v1.1 Fixes:
 *  - Renamed local `CSS` var to `SHEET_CSS` (vermied Shadowing von window.CSS → CSS.escape funktioniert jetzt)
 *  - detectStatus nutzt getComputedStyle (deterministische rgb-Werte)
 *  - Reload-Timeout 50ms → 300ms (verhindert Race-Condition mit API-Call)
 *  - Instant DOM-Removal nach Delete für sofortiges Feedback
 */
(function () {
'use strict';
if (document.getElementById('cal-day-posts-css-v1')) return;

var SHEET_CSS = ''
+ '#cal-day-sheet{position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:1000;display:none;align-items:flex-end;justify-content:center;backdrop-filter:blur(4px);-webkit-tap-highlight-color:transparent}'
+ '#cal-day-sheet.open{display:flex;animation:cdsFadeIn .15s}'
+ '#cal-day-sheet-inner{background:var(--bg-card,#fff);width:100%;max-width:520px;max-height:82dvh;border-radius:16px 16px 0 0;display:flex;flex-direction:column;box-shadow:0 -10px 40px rgba(0,0,0,.2);padding-bottom:env(safe-area-inset-bottom,0);animation:cdsSlideUp .2s ease-out;overflow:hidden}'
+ '#cal-day-sheet-header{padding:14px 16px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center;background:var(--bg-card,#fff);flex-shrink:0}'
+ '#cal-day-sheet-title{margin:0;font-size:15px;font-weight:700;line-height:1.3}'
+ '#cal-day-sheet-close{width:34px;height:34px;border-radius:50%;border:none;background:var(--bg-hover,#f3f4f6);font-size:16px;cursor:pointer;color:var(--text-muted);flex-shrink:0;display:flex;align-items:center;justify-content:center}'
+ '#cal-day-sheet-list{flex:1;overflow-y:auto;padding:10px 12px 16px;-webkit-overflow-scrolling:touch}'
+ '.cds-item{display:flex;align-items:stretch;gap:10px;padding:11px;border-radius:12px;margin-bottom:8px;background:var(--bg-hover,#f8f9fb);border:1px solid var(--border);transition:background .15s}'
+ '.cds-item:active{background:rgba(59,130,246,.08)}'
+ '.cds-status{width:5px;flex-shrink:0;border-radius:3px}'
+ '.cds-content{flex:1;min-width:0;cursor:pointer}'
+ '.cds-meta{font-size:10.5px;font-weight:600;color:var(--text-muted);margin-bottom:4px;text-transform:uppercase;letter-spacing:.3px}'
+ '.cds-text{font-size:13.5px;line-height:1.4;color:var(--text);display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden;word-break:break-word}'
+ '.cds-actions{display:flex;flex-direction:column;gap:6px;flex-shrink:0;justify-content:center}'
+ '.cds-btn{width:38px;height:38px;border-radius:9px;border:1px solid var(--border);background:var(--bg-card,#fff);font-size:16px;cursor:pointer;display:flex;align-items:center;justify-content:center;-webkit-tap-highlight-color:transparent;transition:transform .1s,background .15s;padding:0}'
+ '.cds-btn:active{transform:scale(.9)}'
+ '.cds-btn-edit:active{background:rgba(59,130,246,.15)}'
+ '.cds-btn-del{color:#ef4444}'
+ '.cds-btn-del:active{background:rgba(239,68,68,.15)}'
+ '.cds-empty{padding:40px 20px;text-align:center;color:var(--text-muted);font-size:13px}'
+ '@keyframes cdsFadeIn{from{opacity:0}to{opacity:1}}'
+ '@keyframes cdsSlideUp{from{transform:translateY(100%)}to{transform:translateY(0)}}'
+ '@media(min-width:769px){#cal-day-sheet{align-items:center}#cal-day-sheet-inner{border-radius:16px;max-height:80vh;animation:cdsFadeIn .15s}}'
+ '.cal-more-indicator{cursor:pointer;-webkit-tap-highlight-color:transparent;transition:opacity .15s}'
+ '.cal-more-indicator:active{opacity:.5}';

var styleEl = document.createElement('style');
styleEl.id = 'cal-day-posts-css-v1';
styleEl.textContent = SHEET_CSS;
document.head.appendChild(styleEl);

var STATUS_COLORS = { scheduled:'#3b82f6', published:'#22c55e', draft:'#9ca3af', failed:'#ef4444' };
var STATUS_LABELS = { scheduled:'Geplant', published:'Veröffentlicht', draft:'Entwurf', failed:'Fehler' };
var MONTHS = ['Januar','Februar','März','April','Mai','Juni','Juli','August','September','Oktober','November','Dezember'];

function escHtml(s){
    return String(s == null ? '' : s).replace(/[&<>"']/g, function(c){
        return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c];
    });
}

function formatDateLabel(yyyymmdd){
    var p = (yyyymmdd || '').split('-');
    if (p.length !== 3) return yyyymmdd || '';
    return parseInt(p[2],10) + '. ' + (MONTHS[parseInt(p[1],10)-1] || '') + ' ' + p[0];
}

function detectStatus(postEl){
    // v1.1: getComputedStyle liefert deterministische rgb()-Werte (auch bei var(--primary))
    var bl = '';
    try { bl = getComputedStyle(postEl).borderLeftColor.toLowerCase(); }
    catch(_) { bl = (postEl.style.borderLeftColor || '').toLowerCase(); }
    if (bl.indexOf('34, 197') !== -1)  return 'published';   // #22c55e
    if (bl.indexOf('156, 163') !== -1) return 'draft';       // #9ca3af
    if (bl.indexOf('239, 68') !== -1)  return 'failed';      // #ef4444
    return 'scheduled';
}

function ensureSheet(){
    if (document.getElementById('cal-day-sheet')) return;
    var ov = document.createElement('div');
    ov.id = 'cal-day-sheet';
    ov.setAttribute('role', 'dialog');
    ov.setAttribute('aria-modal', 'true');
    ov.innerHTML = ''
        + '<div id="cal-day-sheet-inner">'
        +   '<div id="cal-day-sheet-header">'
        +     '<h3 id="cal-day-sheet-title">Posts</h3>'
        +     '<button id="cal-day-sheet-close" aria-label="Schließen" type="button">✕</button>'
        +   '</div>'
        +   '<div id="cal-day-sheet-list"></div>'
        + '</div>';
    document.body.appendChild(ov);
    ov.addEventListener('click', function(e){ if (e.target === ov) closeSheet(); });
    document.getElementById('cal-day-sheet-close').addEventListener('click', closeSheet);
}

function closeSheet(){
    var ov = document.getElementById('cal-day-sheet');
    if (ov) ov.classList.remove('open');
}

function openSheet(dayEl){
    ensureSheet();
    var date = dayEl.getAttribute('data-date');
    var posts = Array.prototype.slice.call(dayEl.querySelectorAll('.cal-post'));
    var list = document.getElementById('cal-day-sheet-list');
    var title = document.getElementById('cal-day-sheet-title');

    title.textContent = formatDateLabel(date) + (posts.length ? ' · ' + posts.length + ' Posts' : '');

    if (!posts.length) {
        list.innerHTML = '<div class="cds-empty">Keine Posts an diesem Tag.</div>';
    } else {
        var html = '';
        posts.forEach(function(p){
            var id = p.getAttribute('data-id');
            var fullText = p.getAttribute('title') || p.textContent || '';
            var status = detectStatus(p);
            var canDelete = status !== 'published';
            html += ''
                + '<div class="cds-item" data-post-id="' + escHtml(id) + '">'
                +   '<div class="cds-status" style="background:' + STATUS_COLORS[status] + '"></div>'
                +   '<div class="cds-content" data-action="edit">'
                +     '<div class="cds-meta">' + (STATUS_LABELS[status] || '') + '</div>'
                +     '<div class="cds-text">' + escHtml(fullText) + '</div>'
                +   '</div>'
                +   '<div class="cds-actions">'
                +     '<button type="button" class="cds-btn cds-btn-edit" data-action="edit" aria-label="Bearbeiten">✏️</button>'
                +     (canDelete
                +       ? '<button type="button" class="cds-btn cds-btn-del" data-action="delete" aria-label="Löschen">🗑️</button>'
                +       : '')
                +   '</div>'
                + '</div>';
        });
        list.innerHTML = html;

        list.querySelectorAll('.cds-item').forEach(function(item){
            var postId = item.getAttribute('data-post-id');
            item.querySelectorAll('[data-action=edit]').forEach(function(b){
                b.addEventListener('click', function(e){ e.stopPropagation(); triggerEdit(postId); });
            });
            var del = item.querySelector('[data-action=delete]');
            if (del) del.addEventListener('click', function(e){ e.stopPropagation(); triggerDelete(postId); });
        });
    }
    document.getElementById('cal-day-sheet').classList.add('open');
}

function findPostEl(postId){
    // v1.1: window.CSS.escape (lokale CSS-Variable wurde umbenannt → kein Shadowing mehr)
    var sel;
    if (window.CSS && typeof window.CSS.escape === 'function') {
        sel = '.cal-post[data-id="' + window.CSS.escape(postId) + '"]';
    } else {
        sel = '.cal-post[data-id="' + String(postId).replace(/"/g, '\\"') + '"]';
    }
    return document.querySelector(sel);
}

function triggerEdit(postId){
    closeSheet();
    var post = findPostEl(postId);
    if (!post) {
        if (window.Toast) window.Toast.error('Post nicht gefunden');
        return;
    }
    // Original-Click-Handler aus admin-community-calendar.js triggern (öffnet Modal)
    var ev;
    try { ev = new MouseEvent('click', { bubbles:true, cancelable:true, view:window }); }
    catch(_) { ev = document.createEvent('MouseEvent'); ev.initEvent('click', true, true); }
    post.dispatchEvent(ev);
}

function reloadMonth(){
    // Prev → Next-Trick: lädt aktuellen Monat frisch vom Server (300ms für API-Call)
    var prev = document.getElementById('cal-prev'), next = document.getElementById('cal-next');
    if (prev && next) {
        prev.click();
        setTimeout(function(){ next.click(); }, 300);
    }
}

async function triggerDelete(postId){
    if (!window.confirm('Diesen Post wirklich löschen?')) return;
    var ok = false, errMsg = '';
    try {
        if (window.API && typeof window.API.del === 'function') {
            await window.API.del('/admin/scheduled-posts/' + postId);
            ok = true;
        } else {
            var base = (window.API && window.API.base) || '/api';
            var token = (window.State && window.State.token) || '';
            var res = await fetch(base + '/admin/scheduled-posts/' + postId, {
                method: 'DELETE',
                headers: token ? { 'Authorization': 'Bearer ' + token } : {},
                credentials: 'include'
            });
            ok = res.ok;
            if (!ok) errMsg = 'HTTP ' + res.status;
        }
    } catch (e) {
        errMsg = (e && e.message) || 'Fehler';
    }
    if (ok) {
        if (window.Toast) window.Toast.success('Gelöscht');
        // v1.1: Instant DOM-Removal für sofortiges Feedback (Reload synct calData)
        var postEl = findPostEl(postId);
        if (postEl && postEl.parentNode) postEl.parentNode.removeChild(postEl);
        var sheetItem = document.querySelector('.cds-item[data-post-id="' + String(postId).replace(/"/g,'\\"') + '"]');
        if (sheetItem && sheetItem.parentNode) sheetItem.parentNode.removeChild(sheetItem);
        closeSheet();
        reloadMonth();
    } else {
        if (window.Toast) window.Toast.error('Löschen fehlgeschlagen' + (errMsg ? ': ' + errMsg : ''));
    }
}

function bindIndicators(){
    document.querySelectorAll('.cal-more-indicator').forEach(function(ind){
        if (ind.dataset.boundDayPosts === '1') return;
        ind.dataset.boundDayPosts = '1';
        ind.addEventListener('click', function(e){
            e.stopPropagation();
            var day = ind.closest('.cal-day');
            if (day) openSheet(day);
        });
    });
}

var debTimer = null;
var obs = new MutationObserver(function(){
    clearTimeout(debTimer);
    debTimer = setTimeout(bindIndicators, 80);
});
obs.observe(document.body, { childList:true, subtree:true });
setTimeout(bindIndicators, 400);

document.addEventListener('keydown', function(e){
    if (e.key === 'Escape') closeSheet();
});

console.log('[CalDayPosts] v1.1 geladen');
})();
