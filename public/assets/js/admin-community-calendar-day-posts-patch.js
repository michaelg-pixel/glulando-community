/**
 * admin-community-calendar-day-posts-patch.js v1.4
 * Behebt: Posts im Kalender koennen nicht direkt geloescht werden.
 *
 * v1.4 KRITISCHER FIX: API ist als bare identifier zugaenglich (const im Top-Level
 *                      von app.js), NICHT als window.API. Patch nutzte window.API
 *                      und fiel auf fetch('/api/...') zurueck → Server hat Route
 *                      auf /api/v1/... erwartet → 404 silent.
 * v1.3: Listen-Button auf jedem Tag mit Posts (Desktop + Mobile)
 * v1.2: Pure ES5 (Android Chrome SyntaxError-Fix)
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
+ '.cal-more-indicator:active{opacity:.5}'
+ '.cds-day-list-btn{position:absolute;top:3px;right:3px;width:22px;height:22px;border-radius:50%;border:none;background:var(--primary,#3b82f6);color:#fff;font-size:11px;line-height:1;cursor:pointer;display:flex;align-items:center;justify-content:center;padding:0;font-weight:700;box-shadow:0 1px 3px rgba(0,0,0,.15);-webkit-tap-highlight-color:transparent;transition:transform .1s;z-index:5}'
+ '.cds-day-list-btn:hover{transform:scale(1.1)}'
+ '.cds-day-list-btn:active{transform:scale(.9)}'
+ '.cal-day{position:relative}'
+ '@media(max-width:768px){.cds-day-list-btn{width:24px;height:24px;font-size:12px;top:2px;right:2px}}';

var styleEl = document.createElement('style');
styleEl.id = 'cal-day-posts-css-v1';
styleEl.textContent = SHEET_CSS;
document.head.appendChild(styleEl);

var STATUS_COLORS = { scheduled:'#3b82f6', published:'#22c55e', draft:'#9ca3af', failed:'#ef4444' };
var STATUS_LABELS = { scheduled:'Geplant', published:'Veroeffentlicht', draft:'Entwurf', failed:'Fehler' };
var MONTHS = ['Januar','Februar','Maerz','April','Mai','Juni','Juli','August','September','Oktober','November','Dezember'];

// v1.4: API/State/Toast aus dem globalen Execution-Scope holen (nicht window.X)
function getApi(){
    try { return typeof API !== 'undefined' ? API : null; } catch(_) { return null; }
}
function getState(){
    try { return typeof State !== 'undefined' ? State : null; } catch(_) { return null; }
}
function getToast(){
    try { return typeof Toast !== 'undefined' ? Toast : null; } catch(_) { return null; }
}

function escHtml(s){
    var str = String(s == null ? '' : s);
    return str.replace(/[&<>"']/g, function(c){
        if (c === '&') return '&amp;';
        if (c === '<') return '&lt;';
        if (c === '>') return '&gt;';
        if (c === '"') return '&quot;';
        return '&#39;';
    });
}

function formatDateLabel(yyyymmdd){
    var p = (yyyymmdd || '').split('-');
    if (p.length !== 3) return yyyymmdd || '';
    return parseInt(p[2],10) + '. ' + (MONTHS[parseInt(p[1],10)-1] || '') + ' ' + p[0];
}

function detectStatus(postEl){
    var bl = '';
    try { bl = getComputedStyle(postEl).borderLeftColor.toLowerCase(); }
    catch(_) { bl = (postEl.style.borderLeftColor || '').toLowerCase(); }
    if (bl.indexOf('34, 197') !== -1)  return 'published';
    if (bl.indexOf('156, 163') !== -1) return 'draft';
    if (bl.indexOf('239, 68') !== -1)  return 'failed';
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
        +     '<button id="cal-day-sheet-close" aria-label="Schliessen" type="button">X</button>'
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

function buildItemHtml(p){
    var id = p.getAttribute('data-id');
    var fullText = p.getAttribute('title') || p.textContent || '';
    var status = detectStatus(p);
    var canDelete = status !== 'published';
    var delBtn = '';
    if (canDelete) {
        delBtn = '<button type="button" class="cds-btn cds-btn-del" data-action="delete" aria-label="Loeschen">\u{1F5D1}\uFE0F</button>';
    }
    return ''
        + '<div class="cds-item" data-post-id="' + escHtml(id) + '">'
        +   '<div class="cds-status" style="background:' + STATUS_COLORS[status] + '"></div>'
        +   '<div class="cds-content" data-action="edit">'
        +     '<div class="cds-meta">' + (STATUS_LABELS[status] || '') + '</div>'
        +     '<div class="cds-text">' + escHtml(fullText) + '</div>'
        +   '</div>'
        +   '<div class="cds-actions">'
        +     '<button type="button" class="cds-btn cds-btn-edit" data-action="edit" aria-label="Bearbeiten">\u270F\uFE0F</button>'
        +     delBtn
        +   '</div>'
        + '</div>';
}

function openSheet(dayEl){
    ensureSheet();
    var date = dayEl.getAttribute('data-date');
    var posts = Array.prototype.slice.call(dayEl.querySelectorAll('.cal-post'));
    var list = document.getElementById('cal-day-sheet-list');
    var title = document.getElementById('cal-day-sheet-title');

    var titleText = formatDateLabel(date);
    if (posts.length) titleText += ' \u00B7 ' + posts.length + ' Posts';
    title.textContent = titleText;

    if (!posts.length) {
        list.innerHTML = '<div class="cds-empty">Keine Posts an diesem Tag.</div>';
    } else {
        var html = '';
        posts.forEach(function(p){ html += buildItemHtml(p); });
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
    var T = getToast();
    if (!post) {
        if (T) T.error('Post nicht gefunden');
        return;
    }
    var ev;
    try { ev = new MouseEvent('click', { bubbles:true, cancelable:true, view:window }); }
    catch(_) { ev = document.createEvent('MouseEvent'); ev.initEvent('click', true, true); }
    post.dispatchEvent(ev);
}

function reloadMonth(){
    var prev = document.getElementById('cal-prev');
    var next = document.getElementById('cal-next');
    if (prev && next) {
        prev.click();
        setTimeout(function(){ next.click(); }, 300);
    }
}

function onDeleteSuccess(postId){
    var T = getToast();
    if (T) T.success('Geloescht');
    var postEl = findPostEl(postId);
    if (postEl && postEl.parentNode) postEl.parentNode.removeChild(postEl);
    var safeId = String(postId).replace(/"/g, '\\"');
    var sheetItem = document.querySelector('.cds-item[data-post-id="' + safeId + '"]');
    if (sheetItem && sheetItem.parentNode) sheetItem.parentNode.removeChild(sheetItem);
    closeSheet();
    reloadMonth();
}

function onDeleteFail(msg){
    var t = 'Loeschen fehlgeschlagen';
    if (msg) t += ': ' + msg;
    var T = getToast();
    if (T) T.error(t);
}

function triggerDelete(postId){
    if (!window.confirm('Diesen Post wirklich loeschen?')) return;
    var url = '/admin/scheduled-posts/' + postId;
    var apiObj = getApi();

    // v1.4: API ist im globalen Scope (bare identifier) — primaerer Pfad
    if (apiObj && typeof apiObj.del === 'function') {
        var p = apiObj.del(url);
        if (p && typeof p.then === 'function') {
            p.then(function(res){
                // API.request liefert null bei Fehler (zeigt Toast bereits selbst)
                // Bei Erfolg liefert es {data}|null
                // Wir koennen nicht 100% sicher unterscheiden, machen optimistic UI
                onDeleteSuccess(postId);
            }).catch(function(e){
                onDeleteFail(e && e.message ? e.message : '');
            });
        } else {
            onDeleteSuccess(postId);
        }
        return;
    }

    // Fallback (sollte nie greifen, aber sicherheitshalber): direkter fetch mit korrektem Base
    var base = '/api/v1';
    if (apiObj && apiObj.base) base = apiObj.base;
    var st = getState();
    var token = (st && st.token) ? st.token : '';
    var headers = { 'Content-Type': 'application/json', 'Accept': 'application/json' };
    if (token) headers['Authorization'] = 'Bearer ' + token;

    fetch(base + url, { method:'DELETE', headers:headers, credentials:'include' })
        .then(function(res){
            if (res.ok) onDeleteSuccess(postId);
            else onDeleteFail('HTTP ' + res.status);
        })
        .catch(function(e){ onDeleteFail(e && e.message ? e.message : ''); });
}

function bindIndicators(){
    var inds = document.querySelectorAll('.cal-more-indicator');
    inds.forEach(function(ind){
        if (ind.dataset.boundDayPosts === '1') return;
        ind.dataset.boundDayPosts = '1';
        ind.addEventListener('click', function(e){
            e.stopPropagation();
            var day = ind.closest('.cal-day');
            if (day) openSheet(day);
        });
    });

    var days = document.querySelectorAll('.cal-day');
    days.forEach(function(day){
        var posts = day.querySelectorAll('.cal-post');
        var existingBtn = day.querySelector('.cds-day-list-btn');
        if (posts.length === 0) {
            if (existingBtn) existingBtn.parentNode.removeChild(existingBtn);
            return;
        }
        if (existingBtn) {
            existingBtn.textContent = String(posts.length);
            return;
        }
        var btn = document.createElement('button');
        btn.className = 'cds-day-list-btn';
        btn.type = 'button';
        btn.setAttribute('aria-label', 'Posts dieses Tages verwalten');
        btn.title = 'Posts verwalten (Bearbeiten / Loeschen)';
        btn.textContent = String(posts.length);
        btn.addEventListener('click', function(e){
            e.stopPropagation();
            e.preventDefault();
            openSheet(day);
        });
        day.appendChild(btn);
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

console.log('[CalDayPosts] v1.4 geladen — API-Scope-Fix');
})();
