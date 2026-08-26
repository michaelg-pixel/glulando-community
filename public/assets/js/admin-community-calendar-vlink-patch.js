/**
 * admin-community-calendar-vlink-patch.js v1.4
 * Video-Link im /admin/community-calendar Post-Modal.
 *
 * v1.4 (26.08.2026) — BUGFIX nach Vorfall scheduled_post #1477:
 *  - AUTO-UEBERNAHME: getippte URL wird beim Klick auf "Planen"/"Posten"
 *    automatisch uebernommen (Capture-Phase), auch ohne "Uebernehmen"-Klick.
 *    Ursache des Vorfalls: Link stand nur im Input -> media_url blieb NULL.
 *  - SICHTBARER STATUS: Button zeigt "Video ✓" wenn ein Link haengt.
 *  - Vorschau in eigenem Container #modal-vlink-preview (zerstoert
 *    #modal-video-el des Datei-Uploads nicht mehr).
 *  - EDIT-FIX: Beim Oeffnen eines Posts mit media_type='bunny_video' wird
 *    der Link re-hydriert -> geht beim Speichern nicht mehr verloren.
 */
(function(){
'use strict';

console.log('[vlink-patch] v1.4 loaded');

var _embedUrl = null;
var _cache = {};           /* scheduled_post_id -> {media_url, media_type} */

/* ─── 1) CSS ─── */
(function injectCss(){
    if (document.getElementById('cal-vlink-css')) return;
    var st = document.createElement('style');
    st.id = 'cal-vlink-css';
    st.textContent =
        '#modal-link-content,#content-picker,#linked-badge{display:none!important}' +
        'label:has(>#modal-video-input){display:none!important}' +
        '#modal-video-link-btn.gl-vl-on{background:rgba(34,197,94,.13)!important;' +
            'color:#15803d!important;font-weight:600}' +
        '.cal-post[style*="var(--primary)"]{' +
            'background:rgba(59,130,246,.13)!important;' +
            'border-left-color:#3b82f6!important;' +
        '}';
    (document.head || document.documentElement).appendChild(st);
})();

/* ─── URL → Embed ─── */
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

/* ─── Button-Status ─── */
function updateBtnState(){
    var btn = document.getElementById('modal-video-link-btn');
    if (!btn) return;
    if (_embedUrl){
        btn.innerHTML = '🎥 Video ✓';
        btn.classList.add('gl-vl-on');
    } else {
        btn.innerHTML = '🎥 Video-Link';
        btn.classList.remove('gl-vl-on');
    }
}

function clearVideo(){
    _embedUrl = null;
    var w = document.getElementById('modal-vlink-preview');
    if (w){ w.style.display = 'none'; w.innerHTML = ''; }
    var p = document.querySelector('.cal-vlink-panel');
    if (p) p.remove();
    updateBtnState();
}

/* ─── Button einfuegen ─── */
function ensureBtn(){
    if (document.getElementById('modal-video-link-btn')){ updateBtnState(); return; }
    var input = document.getElementById('modal-video-input');
    if (!input) return;
    var label = input.closest('label');
    if (!label || !label.parentNode) return;

    var btn = document.createElement('button');
    btn.type = 'button';
    btn.id = 'modal-video-link-btn';
    btn.className = 'btn btn-ghost btn-sm';
    btn.style.cssText = 'border-radius:10px;cursor:pointer';
    btn.innerHTML = '🎥 Video-Link';
    label.parentNode.insertBefore(btn, label);
    btn.addEventListener('click', function(e){
        e.preventDefault(); e.stopPropagation();
        openPanel();
    });
    updateBtnState();
}

/* ─── Vorschau-Container (eigenstaendig) ─── */
function previewWrap(){
    var w = document.getElementById('modal-vlink-preview');
    if (w) return w;
    var anchor = document.getElementById('modal-video-preview');
    if (!anchor || !anchor.parentNode) return null;
    w = document.createElement('div');
    w.id = 'modal-vlink-preview';
    w.style.cssText = 'display:none;margin-top:8px;position:relative';
    anchor.parentNode.insertBefore(w, anchor);
    return w;
}

function renderEmbedPreview(embedUrl){
    var wrap = previewWrap();
    if (!wrap) return;
    wrap.style.display = 'block';
    wrap.innerHTML =
        '<div style="position:relative;border-radius:10px;overflow:hidden;background:#000">' +
            '<iframe src="' + embedUrl + '" style="width:100%;aspect-ratio:16/9;border:0;display:block" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen></iframe>' +
            '<button type="button" id="modal-video-emb-rm" title="Entfernen" style="position:absolute;top:6px;right:6px;background:rgba(0,0,0,.7);color:#fff;border:0;border-radius:50%;width:28px;height:28px;font-size:14px;cursor:pointer;display:flex;align-items:center;justify-content:center">✕</button>' +
        '</div>';
    var rm = document.getElementById('modal-video-emb-rm');
    if (rm) rm.onclick = function(e){ e.preventDefault(); e.stopPropagation(); clearVideo(); };
    updateBtnState();
}

/* ─── Inline-Panel ─── */
function openPanel(){
    var modal = document.querySelector('.cal-modal-inner');
    if (!modal) return;
    var existing = modal.querySelector('.cal-vlink-panel');
    if (existing){ existing.remove(); return; }
    var anchor = previewWrap();
    if (!anchor) return;

    var p = document.createElement('div');
    p.className = 'cal-vlink-panel';
    p.style.cssText = 'background:#f0f9ff;border:1px solid #7dd3fc;border-radius:10px;padding:10px 12px;margin-top:8px;font-size:13px';
    p.innerHTML =
        '<div style="font-weight:700;color:#0369a1;margin-bottom:6px;font-size:12px">🎥 Video-Link einfügen</div>' +
        '<input type="url" class="vlink-url" placeholder="YouTube, Vimeo, Wistia, Bunny oder https-Link" style="width:100%;padding:8px 10px;border:1px solid #cbd5e1;border-radius:8px;font-size:13px;background:#fff;color:#0f172a;font-family:inherit;box-sizing:border-box;margin-bottom:6px;outline:none">' +
        '<div class="vlink-err" style="font-size:11px;color:#ef4444;margin-bottom:6px;display:none">Ungültige URL — bitte prüfen.</div>' +
        '<div style="font-size:11px;color:#64748b;margin-bottom:8px">Wird beim Speichern automatisch übernommen.</div>' +
        '<div style="display:flex;gap:6px">' +
            '<button type="button" class="vlink-cancel btn btn-ghost btn-sm" style="flex:1;border-radius:8px">Abbrechen</button>' +
            '<button type="button" class="vlink-save btn btn-primary btn-sm" style="flex:2;border-radius:8px">✓ Übernehmen</button>' +
        '</div>';

    anchor.parentNode.insertBefore(p, anchor);
    var inp = p.querySelector('.vlink-url');
    if (_embedUrl) inp.value = _embedUrl;
    setTimeout(function(){ try{ inp.focus(); }catch(_){ } }, 50);

    p.querySelector('.vlink-cancel').onclick = function(){ p.remove(); };
    p.querySelector('.vlink-save').onclick = function(){ applyTyped(true); };
    inp.addEventListener('keydown', function(e){
        if (e.key === 'Enter'){ e.preventDefault(); applyTyped(true); }
        if (e.key === 'Escape') p.remove();
    });
    inp.addEventListener('input', function(){
        var err = p.querySelector('.vlink-err');
        if (err) err.style.display = 'none';
        inp.style.borderColor = '#cbd5e1';
    });
}

/**
 * Uebernimmt eine im Panel getippte URL.
 * @param {boolean} loud  true = Fehler anzeigen/Toast; false = still (Auto-Save)
 * @return {boolean} false wenn eine ungueltige URL im Feld steht
 */
function applyTyped(loud){
    var p = document.querySelector('.cal-vlink-panel');
    if (!p) return true;
    var inp = p.querySelector('.vlink-url');
    var err = p.querySelector('.vlink-err');
    var raw = inp ? inp.value.trim() : '';
    if (!raw){ if (loud) p.remove(); return true; }
    var embed = toEmbedUrl(raw);
    if (!embed){
        if (err) err.style.display = 'block';
        if (inp){ inp.style.borderColor = '#ef4444'; try{ inp.focus(); }catch(_){ } }
        if (typeof Toast !== 'undefined') Toast.error('Ungültiger Video-Link');
        return false;
    }
    _embedUrl = embed;
    renderEmbedPreview(embed);
    p.remove();
    if (loud && typeof Toast !== 'undefined') Toast.success('Video-Link übernommen');
    return true;
}

/* ─── Delegierte Listener (Capture) ─── */
function onDocClickCapture(e){
    var t = e.target;
    if (!t || !t.closest) return;

    /* Speichern / Sofort posten -> getippte URL zuerst uebernehmen */
    if (t.closest('#modal-save') || t.closest('#modal-post-now')){
        if (!applyTyped(false)){ e.preventDefault(); e.stopPropagation(); }
        return;
    }
    /* Modal schliessen -> State leeren */
    if (t.closest('#modal-cancel') || t.closest('#modal-close-x')){ clearVideo(); return; }
    /* Neuer Post -> State leeren */
    if (t.closest('#cal-new-post')){ clearVideo(); return; }
    /* Bestehenden Post oeffnen -> Link re-hydrieren */
    var pEl = t.closest('.cal-post');
    if (pEl){
        var rec = _cache[String(pEl.dataset.id)];
        clearVideo();
        if (rec && rec.media_type === 'bunny_video' && rec.media_url){
            var u = rec.media_url;
            setTimeout(function(){ _embedUrl = u; renderEmbedPreview(u); }, 60);
        }
        return;
    }
    /* Leerer Kalendertag -> neuer Post */
    if (t.closest('.cal-day')) clearVideo();
}
document.addEventListener('click', onDocClickCapture, true);

/* ─── Overlay-Klick (Hintergrund) = schliessen ─── */
function bindCloseReset(){
    var overlay = document.getElementById('cal-modal-overlay');
    if (!overlay || overlay.dataset.vlBound) return;
    overlay.dataset.vlBound = '1';
    overlay.addEventListener('click', function(e){
        if (e.target === overlay) clearVideo();
    });
}

/* ─── API-Hooks ─── */
(function hookAPI(){
    if (typeof API === 'undefined' || !API.post || !API.patch || !API.get){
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
    /* Guard: nur wenn das Post-Modal offen ist. Sonst wuerde ein per
       Drag&Drop verschobener Post (PATCH scheduled_at) die media_url eines
       zuvor geoeffneten Posts erben. */
    function modalOpen(){
        var o = document.getElementById('cal-modal-overlay');
        return !!o && o.style.display !== 'none' && o.style.display !== '';
    }
    function wrap(fn){
        return function(path, body, opts){
            var act = isPostsRoute(path) && _embedUrl && modalOpen();
            if (act) body = inject(body);
            var p = fn(path, body, opts);
            if (act) Promise.resolve(p).then(function(){ clearVideo(); }, function(){});
            return p;
        };
    }
    API.post  = wrap(API.post.bind(API));
    API.patch = wrap(API.patch.bind(API));

    /* Kalenderdaten cachen -> Edit-Hydration */
    var origGet = API.get.bind(API);
    API.get = function(path, opts){
        var p = origGet(path, opts);
        if (/^\/?admin\/scheduled-posts(\?|$)/.test(String(path || ''))){
            Promise.resolve(p).then(function(res){
                var cal = res && res.calendar;
                if (!cal || typeof cal !== 'object') return;
                Object.keys(cal).forEach(function(d){
                    var arr = cal[d];
                    if (!Array.isArray(arr)) return;
                    arr.forEach(function(it){
                        if (it && it.id != null){
                            _cache[String(it.id)] = {
                                media_url:  it.media_url || null,
                                media_type: it.media_type || null
                            };
                        }
                    });
                });
            }, function(){});
        }
        return p;
    };
})();

/* ─── Polling ─── */
function tick(){
    ensureBtn();
    bindCloseReset();
}
setInterval(tick, 500);
tick();
setTimeout(tick, 100);
setTimeout(tick, 1500);

})();
