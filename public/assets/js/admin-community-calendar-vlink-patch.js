/**
 * admin-community-calendar-vlink-patch.js v1.1
 * Passt das "Neuer Post"-Modal im /admin/community-calendar an:
 *  1) Versteckt den "Verknüpfen"-Button + Content-Picker + Linked-Badge
 *     (Course/Webinar/VSL/Coaching sind in Lite raus → toter Button)
 *  2) Ersetzt den Video-File-Upload durch eine Video-Link-Eingabe
 *     (YouTube, Vimeo, Wistia, Bunny-Embed, beliebige https-Direkt-URLs)
 *  3) Hookt API.post + API.patch um media_url + media_type='bunny_video'
 *     in /posts und /admin/scheduled-posts zu injizieren
 *  4) v1.1: Status-Farbe für "Geplant" auf Blau gefixt — vorher var(--primary)
 *     was bei rotem Brand identisch zu "Fehler" aussah und der Hex-Alpha-Trick
 *     `${c}20` mit var() ungültig ist (kein Background gerendert).
 *
 * Strategie: kein Backend-Patch, kein Eingriff in admin-community-calendar.js.
 * Bestehender bunny_video-Iframe-Renderer im Feed übernimmt die Anzeige.
 */
(function(){
'use strict';

var _embedUrl = null;

/* ─── CSS-Override für Status "Geplant" (einmalig) ─── */
function injectCalCss(){
    if (document.getElementById('cal-vlink-css')) return;
    var st = document.createElement('style');
    st.id = 'cal-vlink-css';
    /* matcht .cal-post mit inline-style der var(--primary) enthält → nur "scheduled" */
    st.textContent =
        '.cal-post[style*="var(--primary)"]{' +
            'background:rgba(59,130,246,.13)!important;' +
            'border-left-color:#3b82f6!important;' +
        '}';
    document.head.appendChild(st);
}

/* ─── URL → Embed-URL ─── */
function toEmbedUrl(url){
    url = (url || '').trim();
    if (!url) return null;
    var m = url.match(/(?:youtube\.com\/(?:watch\?v=|embed\/|shorts\/)|youtu\.be\/)([\w-]{11})/);
    if (m) return 'https://www.youtube.com/embed/' + m[1];
    m = url.match(/vimeo\.com\/(?:video\/|channels\/[\w-]+\/|groups\/[\w-]+\/videos\/)?(\d+)/);
    if (m) return 'https://player.vimeo.com/video/' + m[1];
    m = url.match(/wistia\.(?:com|net)\/(?:medias|embed\/iframe)\/([\w-]+)/);
    if (m) return 'https://fast.wistia.net/embed/iframe/' + m[1];
    if (/iframe\.mediadelivery\.net\/embed\//i.test(url)) return url;
    if (/^https:\/\//i.test(url)) return url;
    return null;
}

/* ─── Verknüpfen-Block komplett verbergen ─── */
function hideLinkUI(){
    var ids = ['modal-link-content', 'content-picker', 'linked-badge'];
    ids.forEach(function(id){
        var el = document.getElementById(id);
        if (el) el.style.display = 'none';
    });
}

/* ─── Video-File-Label → Video-Link-Button ─── */
function replaceVideoBtn(){
    var input = document.getElementById('modal-video-input');
    if (!input) return;
    var label = input.closest('label');
    if (!label || label.dataset.vlReplaced) return;
    label.dataset.vlReplaced = '1';

    var btn = document.createElement('button');
    btn.type = 'button';
    btn.id = 'modal-video-link-btn';
    btn.className = 'btn btn-ghost btn-sm';
    btn.style.cssText = 'border-radius:10px;cursor:pointer';
    btn.innerHTML = '🎥 Video-Link';
    label.parentNode.replaceChild(btn, label);

    btn.addEventListener('click', function(e){
        e.preventDefault();
        e.stopPropagation();
        openPanel(btn);
    });
}

/* ─── Inline-Panel zur URL-Eingabe ─── */
function openPanel(btn){
    var modal = document.querySelector('.cal-modal-inner');
    if (!modal) return;
    var existing = modal.querySelector('.cal-vlink-panel');
    if (existing){ existing.remove(); return; }

    var anchor = document.getElementById('modal-video-preview');
    if (!anchor) return;

    var p = document.createElement('div');
    p.className = 'cal-vlink-panel';
    p.style.cssText = 'background:#f0f9ff;border:1px solid #7dd3fc;border-radius:10px;padding:10px 12px;margin-top:8px;font-size:13px';
    p.innerHTML =
        '<div style="font-weight:700;color:#0369a1;margin-bottom:6px;font-size:12px">🎥 Video-Link einfügen</div>' +
        '<input type="url" class="vlink-url" placeholder="YouTube, Vimeo, Wistia, Bunny oder https-Link" style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:8px;font-size:13px;background:#fff;color:#0f172a;font-family:inherit;box-sizing:border-box;margin-bottom:6px;outline:none">' +
        '<div class="vlink-err" style="font-size:11px;color:#ef4444;margin-bottom:6px;display:none">Ungültige URL — bitte prüfen.</div>' +
        '<div style="font-size:11px;color:#64748b;margin-bottom:8px">Beispiele: youtube.com/watch?v=… · vimeo.com/123 · iframe.mediadelivery.net/embed/…</div>' +
        '<div style="display:flex;gap:6px">' +
            '<button type="button" class="vlink-cancel btn btn-ghost btn-sm" style="flex:1;border-radius:8px">Abbrechen</button>' +
            '<button type="button" class="vlink-save btn btn-primary btn-sm" style="flex:2;border-radius:8px">✓ Übernehmen</button>' +
        '</div>';

    anchor.parentNode.insertBefore(p, anchor);

    var inp = p.querySelector('.vlink-url');
    var err = p.querySelector('.vlink-err');
    setTimeout(function(){ inp.focus(); }, 50);

    function close(){ p.remove(); }

    p.querySelector('.vlink-cancel').onclick = close;
    p.querySelector('.vlink-save').onclick = function(){
        var url = inp.value.trim();
        var embed = toEmbedUrl(url);
        if (!embed){
            err.style.display = 'block';
            inp.style.borderColor = '#ef4444';
            inp.focus();
            return;
        }
        _embedUrl = embed;
        renderEmbedPreview(embed);
        close();
        if (typeof Toast !== 'undefined') Toast.success('Video-Link übernommen');
    };
    inp.addEventListener('keydown', function(e){
        if (e.key === 'Enter'){ e.preventDefault(); p.querySelector('.vlink-save').click(); }
        if (e.key === 'Escape') close();
        err.style.display = 'none';
        inp.style.borderColor = '#cbd5e1';
    });
}

/* ─── Vorschau im #modal-video-preview als Iframe ─── */
function renderEmbedPreview(embedUrl){
    var wrap = document.getElementById('modal-video-preview');
    if (!wrap) return;
    wrap.style.display = 'block';
    wrap.innerHTML =
        '<div style="position:relative;border-radius:10px;overflow:hidden;background:#000">' +
            '<iframe src="' + embedUrl + '" style="width:100%;aspect-ratio:16/9;border:0;display:block" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen></iframe>' +
            '<button type="button" id="modal-video-emb-rm" title="Entfernen" style="position:absolute;top:6px;right:6px;background:rgba(0,0,0,.7);color:#fff;border:0;border-radius:50%;width:28px;height:28px;font-size:14px;cursor:pointer;display:flex;align-items:center;justify-content:center">✕</button>' +
        '</div>';
    document.getElementById('modal-video-emb-rm').onclick = function(e){
        e.preventDefault(); e.stopPropagation();
        _embedUrl = null;
        wrap.style.display = 'none';
        wrap.innerHTML = '';
    };
}

/* ─── Reset bei Modal-Close ─── */
function bindCloseReset(){
    var overlay = document.getElementById('cal-modal-overlay');
    if (!overlay || overlay.dataset.vlBound) return;
    overlay.dataset.vlBound = '1';
    ['modal-cancel', 'modal-close-x'].forEach(function(id){
        var b = document.getElementById(id);
        if (b) b.addEventListener('click', function(){ _embedUrl = null; });
    });
    overlay.addEventListener('click', function(e){
        if (e.target === overlay) _embedUrl = null;
    });
}

/* ─── API-Hook: Embed-URL als bunny_video senden ─── */
(function hookAPI(){
    if (typeof API === 'undefined' || !API.post || !API.patch){
        setTimeout(hookAPI, 200); return;
    }
    if (API._calVlinkHooked) return;
    API._calVlinkHooked = true;

    function isPostsRoute(path){
        return path === '/posts' || path === 'posts'
            || /^\/?admin\/scheduled-posts(\/\d+)?$/.test(path);
    }

    function inject(body){
        body = body || {};
        body.media_url = _embedUrl;
        body.media_type = 'bunny_video';
        return body;
    }

    var origPost = API.post.bind(API);
    API.post = function(path, body, opts){
        if (isPostsRoute(path) && _embedUrl) body = inject(body);
        var p = origPost(path, body, opts);
        if (isPostsRoute(path) && _embedUrl){
            Promise.resolve(p).finally(function(){ _embedUrl = null; });
        }
        return p;
    };

    var origPatch = API.patch.bind(API);
    API.patch = function(path, body, opts){
        if (isPostsRoute(path) && _embedUrl) body = inject(body);
        var p = origPatch(path, body, opts);
        if (isPostsRoute(path) && _embedUrl){
            Promise.resolve(p).finally(function(){ _embedUrl = null; });
        }
        return p;
    };
})();

/* ─── DOM-Observer: Modal kann mehrfach gerendert werden ─── */
var _t = null;
function sched(){
    clearTimeout(_t);
    _t = setTimeout(function(){
        injectCalCss();
        hideLinkUI();
        replaceVideoBtn();
        bindCloseReset();
    }, 120);
}
new MutationObserver(sched).observe(document.body, { childList: true, subtree: true });
setTimeout(sched, 600);

})();
