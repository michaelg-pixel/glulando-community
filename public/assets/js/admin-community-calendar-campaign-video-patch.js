/**
 * admin-community-calendar-campaign-video-patch.js v1.0 (23.08.2026)
 *
 * Erweitert das Kampagnen-Modal auf /admin/community-calendar um zwei
 * OPTIONALE Video-Slots — einen fuer den ANGEBOTS-Post, einen fuer den
 * LAST-CALL-Post. Unabhaengig von der Kampagnenlaenge (5/6/7 Posts) haengt
 * damit auf Wunsch an jedem Pitch ein Video.
 *
 * Zwei Wege pro Slot:
 *   - Video-Link (Bunny / YouTube / Vimeo / Wistia)  -> media_type='bunny_video'
 *   - Datei-Upload ueber /admin/upload/media (max 50 MB) -> media_type='video'
 *
 * Ablauf: Nach "Kampagne planen" liefert der Controller die angelegten Posts
 * inkl. id + beat zurueck. Dieser Patch haengt die Videos per
 * PATCH /admin/scheduled-posts/{id} nach. Beim Publish uebernimmt
 * ScheduledPostController media_url + media_type in posts.
 *
 * KEINE Backend-Aenderung, KEINE Migration. Greift fuer Kurs- UND
 * Produkt-Kampagne. Vorschau (dry_run) bleibt unberuehrt.
 * ES5, mobil optimiert, Prefix gl-cvid-.
 */
(function () {
'use strict';

var VIDS = { offer: null, lastcall: null };  // {url, type}
var BUSY = false;
var ARC_HAS_LASTCALL = { launch: true, value: false, fast: true };

function getApi()   { try { return typeof API   !== 'undefined' ? API   : null; } catch (_) { return null; } }
function getToast() { try { return typeof Toast !== 'undefined' ? Toast : null; } catch (_) { return null; } }
function getState() { try { return typeof State !== 'undefined' ? State : null; } catch (_) { return null; } }

/* ── URL -> Embed (gleiche Logik wie admin-community-calendar-vlink-patch) ── */
function toEmbed(url) {
    url = String(url || '').trim();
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

/* ── Styles ── */
function injectStyle() {
    if (document.getElementById('gl-cvid-style')) return;
    var s = document.createElement('style');
    s.id = 'gl-cvid-style';
    s.textContent =
      '#gl-cvid-box{margin-top:14px;border:1px solid var(--border);border-radius:12px;padding:12px 14px;background:var(--bg-hover,#fafafa)}' +
      '#gl-cvid-box>.h{font-size:12px;font-weight:700;color:var(--text-muted);margin-bottom:2px}' +
      '#gl-cvid-box>.s{font-size:11px;color:var(--text-muted);line-height:1.45;margin-bottom:10px}' +
      '.gl-cvid-slot{margin-top:10px}' +
      '.gl-cvid-slot>label{font-size:12px;color:var(--text-muted);display:block;margin-bottom:4px}' +
      '.gl-cvid-row{display:flex;gap:6px;align-items:stretch}' +
      '.gl-cvid-row input{flex:1;min-width:0}' +
      '.gl-cvid-file{flex:0 0 auto;white-space:nowrap;border-radius:10px}' +
      '.gl-cvid-state{margin-top:6px;font-size:11px;border-radius:6px;padding:4px 8px;display:none}' +
      '.gl-cvid-ok{display:flex;align-items:center;justify-content:space-between;gap:8px;color:#166534;background:rgba(34,197,94,.14)}' +
      '.gl-cvid-err{color:#b91c1c;background:rgba(239,68,68,.12)}' +
      '.gl-cvid-x{border:0;background:transparent;cursor:pointer;font-size:13px;line-height:1;color:inherit;padding:0 2px}' +
      '@media(max-width:768px){.gl-cvid-row{flex-wrap:wrap}.gl-cvid-row input{flex:1 1 100%}.gl-cvid-file{flex:1 1 100%;justify-content:center}}';
    document.head.appendChild(s);
}

function slotHtml(key, label) {
    return '<div class="gl-cvid-slot" id="gl-cvid-slot-' + key + '">' +
      '<label>' + label + '</label>' +
      '<div class="gl-cvid-row">' +
        '<input type="url" class="form-input" id="gl-cvid-url-' + key + '" ' +
          'placeholder="Video-Link (Bunny, YouTube, Vimeo)" autocomplete="off" spellcheck="false">' +
        '<button type="button" class="btn btn-ghost btn-sm gl-cvid-file" id="gl-cvid-btn-' + key + '">\uD83D\uDCC1 Datei</button>' +
        '<input type="file" id="gl-cvid-file-' + key + '" accept="video/mp4,video/webm,video/quicktime" style="display:none">' +
      '</div>' +
      '<div class="gl-cvid-state" id="gl-cvid-state-' + key + '"></div>' +
    '</div>';
}

/* ── Zustand pro Slot anzeigen ── */
function setState(key, kind, text) {
    var box = document.getElementById('gl-cvid-state-' + key);
    if (!box) return;
    if (!kind) { box.style.display = 'none'; box.innerHTML = ''; box.className = 'gl-cvid-state'; return; }
    box.className = 'gl-cvid-state ' + (kind === 'ok' ? 'gl-cvid-ok' : 'gl-cvid-err');
    box.style.display = 'block';
    if (kind === 'ok') {
        box.innerHTML = '<span></span><button type="button" class="gl-cvid-x" title="Entfernen">\u2715</button>';
        box.firstChild.textContent = text;
        box.querySelector('.gl-cvid-x').onclick = function () { clearSlot(key); };
    } else {
        box.textContent = text;
    }
}

function clearSlot(key) {
    VIDS[key] = null;
    var i = document.getElementById('gl-cvid-url-' + key);
    if (i) i.value = '';
    setState(key, null, '');
}

function applyUrl(key) {
    var i = document.getElementById('gl-cvid-url-' + key);
    if (!i) return;
    var raw = i.value.trim();
    if (!raw) {
        if (VIDS[key] && VIDS[key].type === 'bunny_video') clearSlot(key);
        else if (!VIDS[key]) setState(key, null, '');   // stehengebliebene Fehlermeldung raeumen
        return;
    }
    var emb = toEmbed(raw);
    if (!emb) { VIDS[key] = null; setState(key, 'err', 'Ungueltiger Video-Link \u2014 bitte pruefen.'); return; }
    VIDS[key] = { url: emb, type: 'bunny_video' };
    setState(key, 'ok', '\uD83C\uDFA5 Video-Link uebernommen');
}

/* ── Datei-Upload ueber vorhandenen Endpoint ── */
function uploadFile(key, file) {
    var T = getToast(), A = getApi(), S = getState();
    if (!file) return;
    if (file.size > 50 * 1024 * 1024) { setState(key, 'err', 'Datei zu gross (max. 50 MB).'); return; }
    setState(key, 'ok', '\u23F3 Video wird hochgeladen\u2026');
    var fd = new FormData();
    fd.append('file', file);
    fd.append('purpose', 'post_video');
    var base = (A && A.base) ? A.base : '/api/v1';
    var headers = {};
    if (S && S.token) headers['Authorization'] = 'Bearer ' + S.token;
    fetch(base + '/admin/upload/media', { method: 'POST', headers: headers, credentials: 'include', body: fd })
        .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, d: d }; }); })
        .then(function (res) {
            var url = res.d && res.d.data ? res.d.data.url : null;
            if (res.ok && url) {
                VIDS[key] = { url: url, type: 'video' };
                var u = document.getElementById('gl-cvid-url-' + key);
                if (u) u.value = '';
                setState(key, 'ok', '\uD83C\uDFA5 ' + file.name);
                if (T) T.success('Video bereit');
            } else {
                VIDS[key] = null;
                setState(key, 'err', (res.d && res.d.message) || 'Upload fehlgeschlagen.');
            }
        })
        .catch(function () { VIDS[key] = null; setState(key, 'err', 'Upload-Fehler.'); });
}

function bindSlot(key) {
    var url = document.getElementById('gl-cvid-url-' + key);
    var btn = document.getElementById('gl-cvid-btn-' + key);
    var fil = document.getElementById('gl-cvid-file-' + key);
    if (url) { url.onchange = function () { applyUrl(key); }; url.onblur = function () { applyUrl(key); }; }
    if (btn && fil) {
        btn.onclick = function (e) { e.preventDefault(); fil.click(); };
        fil.onchange = function (e) {
            var f = e.target.files && e.target.files[0];
            uploadFile(key, f);
            e.target.value = '';
        };
    }
}

/* ── Last-Call-Slot je nach Bogen ein-/ausblenden ── */
function syncArc() {
    var arcSel = document.getElementById('gl-cmp-arc');
    var slot = document.getElementById('gl-cvid-slot-lastcall');
    if (!arcSel || !slot) return;
    var has = ARC_HAS_LASTCALL[arcSel.value] !== false;
    slot.style.display = has ? '' : 'none';
    if (!has && VIDS.lastcall) clearSlot('lastcall');
}

/* ── Block ins Kampagnen-Modal einsetzen ── */
function inject() {
    var prev = document.getElementById('gl-cmp-preview');
    if (!prev || document.getElementById('gl-cvid-box')) return;
    injectStyle();
    var box = document.createElement('div');
    box.id = 'gl-cvid-box';
    box.innerHTML =
      '<div class="h">\uD83C\uDFA5 Video auf den Verkaufs-Posts (optional)</div>' +
      '<div class="s">Wird nur an den Angebots- und Last-Call-Post gehaengt \u2014 unabhaengig von der Kampagnenlaenge. Link oder Datei, je Post eines.</div>' +
      slotHtml('offer', 'Video f\u00fcr den Angebots-Post') +
      slotHtml('lastcall', 'Video f\u00fcr den Last-Call-Post');
    prev.parentNode.insertBefore(box, prev);
    bindSlot('offer');
    bindSlot('lastcall');
    var arcSel = document.getElementById('gl-cmp-arc');
    if (arcSel && !arcSel.dataset.cvidBound) {
        arcSel.dataset.cvidBound = '1';
        arcSel.addEventListener('change', syncArc);
    }
    syncArc();
}

/* ── Videos nach dem Planen an die richtigen Posts haengen ── */
function attach(res) {
    var A = getApi(), T = getToast();
    if (!A || !A.patch || !res || !res.posts || !res.posts.length) return Promise.resolve();
    if (!VIDS.offer && !VIDS.lastcall) return Promise.resolve();

    var jobs = [];
    for (var i = 0; i < res.posts.length; i++) {
        var p = res.posts[i];
        if (!p || !p.id) continue;                 // dry_run liefert keine id
        var v = VIDS[p.beat];                      // nur 'offer' / 'lastcall'
        if (!v) continue;
        jobs.push({ id: p.id, v: v });
    }
    if (!jobs.length) return Promise.resolve();

    BUSY = true;
    return Promise.all(jobs.map(function (j) {
        return Promise.resolve(A.patch('/admin/scheduled-posts/' + j.id, {
            media_url: j.v.url, media_type: j.v.type
        })).then(function () { return true; }).catch(function () { return false; });
    })).then(function (r) {
        BUSY = false;
        var ok = 0;
        for (var k = 0; k < r.length; k++) { if (r[k]) ok++; }
        if (T) {
            if (ok === jobs.length) T.success('\uD83C\uDFA5 ' + ok + ' Video' + (ok > 1 ? 's' : '') + ' an die Verkaufs-Posts geh\u00e4ngt');
            else T.error('Video konnte nicht an alle Verkaufs-Posts geh\u00e4ngt werden');
        }
        VIDS.offer = null; VIDS.lastcall = null;
    }).catch(function () { BUSY = false; });
}

/* ── API.post einmalig umhuellen (nur Kampagnen-Endpoints) ── */
(function hook() {
    var A = getApi();
    if (!A || !A.post) { setTimeout(hook, 250); return; }
    if (A._cvidHooked) return;
    A._cvidHooked = true;

    function isCampaign(path) {
        return /community-autopost\/campaign(-product)?$/.test(String(path || ''));
    }
    var orig = A.post.bind(A);
    A.post = function (path, body, opts) {
        // Letzten Stand der Link-Felder sichern (Blur feuert auf Mobil nicht immer).
        if (isCampaign(path)) { applyUrl('offer'); applyUrl('lastcall'); }
        var p = orig(path, body, opts);
        if (!isCampaign(path) || (body && body.dry_run)) return p;
        return Promise.resolve(p).then(function (res) {
            return attach(res).then(function () { return res; }, function () { return res; });
        });
    };
})();

/* ── Polling: Modal wird bei jedem Oeffnen neu gebaut ── */
setInterval(function () {
    if (location.pathname !== '/admin/community-calendar') return;
    if (document.querySelector('.gl-cmp-overlay')) inject();
    else if (!BUSY) { VIDS.offer = null; VIDS.lastcall = null; }
}, 600);

})();
