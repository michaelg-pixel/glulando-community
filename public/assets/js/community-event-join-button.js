/**
 * community-event-join-button.js v1.0
 * Ergaenzt Event-Cards um prominenten "Jetzt beitreten"-Button (Online/Hybrid)
 * bzw. "In Maps oeffnen" (Vor Ort). Zeitgesteuert: 15 Min vor Start aktiv,
 * waehrend Event "Live", danach: Hinweis falls Aufzeichnung im Post vorhanden.
 *
 * Hookt nicht-invasiv in window.GLEventUI._renderEventBanner (Feed-Cards) und
 * polled separat auf /posts/{id} fuer die Detail-Seite.
 *
 * Mobile-first, kein Eingriff in bestehende Composer/RSVP-Logik.
 */
(function(){
'use strict';

var PRE_MIN = 15;            // Aktivierungs-Fenster vor Event-Start
var POST_BUFFER_MIN = 30;    // Buffer nach Event-Ende fuer "Live"-Status
var REFRESH_MS = 60000;      // alle 60 Sek Status neu rendern
var DETAIL_POLL_MS = 800;    // Detail-Seite: Polling fuer SPA-Navigation

function injectCSS(){
    if(document.getElementById('ev-join-css')) return;
    var s = document.createElement('style'); s.id = 'ev-join-css';
    s.textContent = [
        '.gl-evt-join{margin:8px 14px 0;display:flex;flex-direction:column;gap:4px}',
        '.gl-evt-join-btn{display:flex;align-items:center;justify-content:center;gap:8px;padding:12px 14px;border-radius:10px;font-size:14px;font-weight:600;font-family:inherit;text-decoration:none;border:none;cursor:pointer;transition:transform .12s,background .15s;-webkit-tap-highlight-color:transparent;min-height:44px;line-height:1.2;width:100%;box-sizing:border-box}',
        '.gl-evt-join-btn.is-live{background:#dc2626;color:#fff;animation:gl-evt-pulse 2s infinite}',
        '.gl-evt-join-btn.is-live:hover{background:#b91c1c}',
        '.gl-evt-join-btn.is-soon{background:#10b981;color:#fff}',
        '.gl-evt-join-btn.is-soon:hover{background:#059669}',
        '.gl-evt-join-btn.is-maps{background:#0ea5e9;color:#fff}',
        '.gl-evt-join-btn.is-maps:hover{background:#0284c7}',
        '.gl-evt-join-btn.is-future{background:#f1f5f9;color:#64748b;cursor:not-allowed;font-weight:500}',
        '.gl-evt-join-btn:not(.is-future):active{transform:scale(.98)}',
        '@keyframes gl-evt-pulse{0%,100%{box-shadow:0 0 0 0 rgba(220,38,38,.5)}50%{box-shadow:0 0 0 8px rgba(220,38,38,0)}}',
        '.gl-evt-join-hint{font-size:11px;color:#94a3b8;text-align:center;font-weight:500;padding:0 4px}',
        '.gl-evt-rec-badge{display:inline-flex;align-items:center;gap:6px;padding:6px 10px;background:#ede9fe;color:#6d28d9;border-radius:8px;font-size:12px;font-weight:600;align-self:center}'
    ].join('\n');
    document.head.appendChild(s);
}

function isUrl(s){ return /^https?:\/\//i.test(String(s||'').trim()); }

function escAttr(s){
    return String(s||'').replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
}

function fmtCountdown(ms){
    if(ms <= 0) return '';
    var totalMin = Math.floor(ms / 60000);
    var d = Math.floor(totalMin / 1440);
    var h = Math.floor((totalMin % 1440) / 60);
    var m = totalMin % 60;
    if(d > 0) return d + 'd ' + h + 'h';
    if(h > 0) return h + 'h ' + m + 'min';
    return m + 'min';
}

function hasRecording(post){
    if(!post) return false;
    var t = post.media_type;
    return (t === 'video' || t === 'bunny_video') && !!post.media_url;
}

function buildJoinHtml(ev, post){
    if(!ev || !ev.starts_at) return '';
    var now = Date.now();
    var start = new Date(ev.starts_at).getTime();
    if(isNaN(start)) return '';

    var dur = parseInt(ev.duration_min || 60, 10);
    var end = start + dur * 60000;
    var endWithBuffer = end + POST_BUFFER_MIN * 60000;
    var preWindow = start - PRE_MIN * 60000;

    var locType = ev.location_type || 'online';
    var loc = (ev.location || '').trim();

    // Nach Event-Ende (+ Buffer): Hinweis auf Aufzeichnung wenn Video im Post
    if(now > endWithBuffer){
        if(hasRecording(post)){
            return '<div class="gl-evt-join">'
                + '<div class="gl-evt-rec-badge">\u{1F3AC} Aufzeichnung verf\u00fcgbar (siehe oben)</div>'
                + '</div>';
        }
        return '';
    }

    // Vor Ort: Maps-Link sofort verfuegbar (jederzeit)
    if(locType === 'offline' && loc){
        var target = isUrl(loc) ? loc : 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(loc);
        return '<div class="gl-evt-join">'
            + '<a href="' + escAttr(target) + '" target="_blank" rel="noopener" class="gl-evt-join-btn is-maps">'
            + '\u{1F4CD} ' + (isUrl(loc) ? 'Adresse \u00f6ffnen' : 'In Maps \u00f6ffnen')
            + '</a></div>';
    }

    // Online/Hybrid: Beitreten-Button
    if((locType === 'online' || locType === 'hybrid') && loc && isUrl(loc)){
        // Live (zwischen Start und Ende+Buffer)
        if(now >= start && now <= endWithBuffer){
            return '<div class="gl-evt-join">'
                + '<a href="' + escAttr(loc) + '" target="_blank" rel="noopener" class="gl-evt-join-btn is-live">'
                + '\u{1F534} Jetzt live \u2014 beitreten</a></div>';
        }
        // 15 Min vor Start: Button aktiv
        if(now >= preWindow && now < start){
            return '<div class="gl-evt-join">'
                + '<a href="' + escAttr(loc) + '" target="_blank" rel="noopener" class="gl-evt-join-btn is-soon">'
                + '\u{1F3A5} Jetzt beitreten</a></div>';
        }
        // Davor: deaktiviert mit Countdown
        return '<div class="gl-evt-join">'
            + '<button type="button" class="gl-evt-join-btn is-future" disabled>'
            + '\u23F0 Beginnt in ' + fmtCountdown(start - now) + '</button>'
            + '<div class="gl-evt-join-hint">Beitreten-Link wird ' + PRE_MIN + ' Min vor Start aktiv</div>'
            + '</div>';
    }

    // Hybrid ohne URL aber mit Adresse
    if(locType === 'hybrid' && loc && !isUrl(loc)){
        var hybridMaps = 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(loc);
        return '<div class="gl-evt-join">'
            + '<a href="' + escAttr(hybridMaps) + '" target="_blank" rel="noopener" class="gl-evt-join-btn is-maps">'
            + '\u{1F4CD} In Maps \u00f6ffnen</a></div>';
    }

    return '';
}

// === Feed-Cards: Hook in GLEventUI._renderEventBanner ===
function attachToCard(card, post){
    if(!card || !post || !post.event) return;
    if(card.querySelector('.gl-evt-join')) return;
    var html = buildJoinHtml(post.event, post);
    if(!html) return;
    var banner = card.querySelector('.gl-evt-banner');
    if(banner){
        banner.insertAdjacentHTML('afterend', html);
    }
}

function hookEventUI(){
    if(typeof window.GLEventUI === 'undefined' || !window.GLEventUI._renderEventBanner){
        return setTimeout(hookEventUI, 300);
    }
    if(window.GLEventUI.__joinBtnHooked) return;
    window.GLEventUI.__joinBtnHooked = true;

    var orig = window.GLEventUI._renderEventBanner.bind(window.GLEventUI);
    window.GLEventUI._renderEventBanner = function(card, post){
        orig(card, post);
        try{ attachToCard(card, post); }catch(e){ console.warn('[ev-join]', e); }
        // Fuer Refresh-Logik: post-Daten am Card cachen
        if(post && post.event){
            try{ card.__glEventData = post; }catch(_){}
        }
    };
}

// === Live-Refresh: Buttons periodisch neu rendern ===
function refreshAllCards(){
    document.querySelectorAll('.feed-post[data-post-id]').forEach(function(card){
        var post = card.__glEventData;
        if(!post || !post.event) return;
        var existing = card.querySelector('.gl-evt-join');
        if(existing) existing.remove();
        attachToCard(card, post);
    });
}

// === Detail-Seite /posts/{id}: separates Polling + Inject ===
var _detailInjectedFor = null;
var _detailLoading = false;

function findDetailAnchor(){
    var firstCard = document.querySelector('.card .card-body');
    if(!firstCard) return null;
    if(firstCard.querySelector('[data-ev-join-detail="1"]')) return null;
    return firstCard;
}

async function injectDetailButton(postId){
    if(_detailLoading) return;
    var anchor = findDetailAnchor();
    if(!anchor) return;
    _detailLoading = true;
    try{
        var data = await API.get('/posts/' + postId);
        var post = data && data.post;
        if(!post || !post.event){ _detailInjectedFor = postId; return; }
        anchor = findDetailAnchor();
        if(!anchor) return;
        var html = buildJoinHtml(post.event, post);
        if(!html){ _detailInjectedFor = postId; return; }
        var holder = document.createElement('div');
        holder.innerHTML = html;
        var block = holder.firstChild;
        block.setAttribute('data-ev-join-detail', '1');
        // Anker fuer Refresh: post-Daten cachen
        block.__glEventData = post;
        anchor.appendChild(block);
        _detailInjectedFor = postId;
    }catch(e){
        // bei Fehler nicht permanent markieren -> Retry
    }finally{
        _detailLoading = false;
    }
}

function refreshDetailButton(){
    var block = document.querySelector('[data-ev-join-detail="1"]');
    if(!block || !block.__glEventData) return;
    var post = block.__glEventData;
    var html = buildJoinHtml(post.event, post);
    if(!html){ block.remove(); return; }
    var holder = document.createElement('div');
    holder.innerHTML = html;
    var fresh = holder.firstChild;
    fresh.setAttribute('data-ev-join-detail', '1');
    fresh.__glEventData = post;
    block.parentNode.replaceChild(fresh, block);
}

function detailTick(){
    var m = location.pathname.match(/^\/posts\/(\d+)\/?$/);
    if(!m){
        if(_detailInjectedFor !== null) _detailInjectedFor = null;
        return;
    }
    var postId = m[1];
    if(_detailInjectedFor === postId && document.querySelector('[data-ev-join-detail="1"]')) return;
    if(_detailInjectedFor === postId && !document.querySelector('[data-ev-join-detail="1"]')){
        _detailInjectedFor = null;
    }
    injectDetailButton(postId);
}

function init(){
    injectCSS();
    hookEventUI();

    // Detail-Seite Polling (nur wenn API verfuegbar)
    var startDetailPolling = function(){
        if(typeof API === 'undefined') return setTimeout(startDetailPolling, 300);
        setInterval(detailTick, DETAIL_POLL_MS);
    };
    startDetailPolling();

    // Live-Status alle 60 Sek refreshen (Feed + Detail)
    setInterval(function(){
        try{ refreshAllCards(); }catch(_){}
        try{ refreshDetailButton(); }catch(_){}
    }, REFRESH_MS);
}

if(document.readyState === 'loading'){
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}
})();
