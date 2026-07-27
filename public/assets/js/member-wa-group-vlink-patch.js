/**
 * member-wa-group-vlink-patch.js v1.0
 * Gruppen-Feed: KEIN Video-Upload mehr, nur noch Video-Link (wie im Haupt-Feed).
 *
 * - entfernt den Video-Upload-Button (#wgf-vid) aus dem Gruppen-Composer
 * - fuegt "Video-Link" Button ein (YouTube / Vimeo / Wistia / https-Link)
 * - hookt API.post auf /chat-rooms/{id}/feed -> media_type = bunny_video
 * - rendert bunny_video-Posts als Iframe (renderPost kennt nur image/video)
 *
 * Regeln: additiver Patch, gl-Prefix, kein MutationObserver auf body/subtree.
 */
(function () {
'use strict';

var RX = /\/chat-rooms\/\d+\/feed/;
var _embed = null;
var _map = {};

var COMPOSERS = [
    { img: 'wgf-img',  vid: 'wgf-vid'  },
    { img: 'gf-m-img', vid: 'gf-m-vid' }
];

function esc(s) {
    return (s || '').replace(/[<>&"']/g, function (c) {
        return { '<': '&lt;', '>': '&gt;', '&': '&amp;', '"': '&quot;', "'": '&#39;' }[c];
    });
}

function toEmbed(u) {
    u = (u || '').trim();
    var yt = u.match(/(?:youtube\.com\/watch\?v=|youtu\.be\/|youtube\.com\/shorts\/)([a-zA-Z0-9_-]{11})/);
    if (yt) return 'https://www.youtube.com/embed/' + yt[1];
    var vi = u.match(/vimeo\.com\/(\d+)/);
    if (vi) return 'https://player.vimeo.com/video/' + vi[1];
    if (/^https:\/\//i.test(u)) return u;
    return null;
}

function css() {
    if (document.getElementById('gl-gvl-css')) return;
    var s = document.createElement('style');
    s.id = 'gl-gvl-css';
    s.textContent =
        '.gl-gvl-btn.gl-gvl-on{background:var(--primary,#00a884)!important;color:#fff!important}' +
        '.gl-gvl-emb{margin:12px 0;position:relative;padding-bottom:56.25%;height:0;overflow:hidden;' +
        'border-radius:10px;background:#000}' +
        '.gl-gvl-emb iframe{position:absolute;top:0;left:0;width:100%;height:100%;border:0}' +
        '.gl-gvl-ov{position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:99999;display:flex;' +
        'align-items:flex-end;justify-content:center}' +
        '.gl-gvl-box{background:var(--bg-card,#fff);color:var(--text,#111b21);border-radius:16px 16px 0 0;' +
        'padding:18px 16px 26px;width:100%;max-width:520px}' +
        '.gl-gvl-in{width:100%;padding:11px 13px;border:1.5px solid var(--border,#d1d7db);border-radius:10px;' +
        'font-size:14px;box-sizing:border-box;background:var(--bg-input,transparent);' +
        'color:var(--text,#111b21);font-family:inherit}' +
        '.gl-gvl-ok{margin-top:14px;width:100%;padding:12px;background:var(--primary,#00a884);color:#fff;' +
        'border:none;border-radius:10px;font-size:15px;font-weight:600;cursor:pointer}';
    document.head.appendChild(s);
}

function mark(active) {
    var b = document.querySelectorAll('.gl-gvl-btn');
    for (var i = 0; i < b.length; i++) {
        if (active) b[i].classList.add('gl-gvl-on');
        else b[i].classList.remove('gl-gvl-on');
    }
}

/* Dialog */
function dialog() {
    var old = document.getElementById('gl-gvl-ov');
    if (old) old.remove();
    var ov = document.createElement('div');
    ov.id = 'gl-gvl-ov';
    ov.className = 'gl-gvl-ov';
    ov.innerHTML =
        '<div class="gl-gvl-box">' +
        '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px">' +
        '<b style="font-size:15px">&#128249; Video-Link einf\u00fcgen</b>' +
        '<button id="gl-gvl-x" style="background:none;border:none;font-size:22px;cursor:pointer;' +
        'color:var(--text-muted,#54656f)">&#10005;</button></div>' +
        '<div style="font-size:12px;color:var(--text-muted,#54656f);margin-bottom:10px">' +
        'YouTube &middot; Vimeo &middot; Wistia &middot; oder https-Link</div>' +
        '<input id="gl-gvl-u" type="url" class="gl-gvl-in" placeholder="https://www.youtube.com/watch?v=...">' +
        '<div id="gl-gvl-p" class="gl-gvl-emb" style="display:none"></div>' +
        '<button id="gl-gvl-ok" class="gl-gvl-ok">\u00dcbernehmen</button>' +
        '</div>';
    document.body.appendChild(ov);

    var inp = ov.querySelector('#gl-gvl-u');
    var prev = ov.querySelector('#gl-gvl-p');
    var t;
    inp.addEventListener('input', function () {
        clearTimeout(t);
        t = setTimeout(function () {
            var e = toEmbed(inp.value);
            if (e) { prev.innerHTML = '<iframe src="' + esc(e) + '" allowfullscreen></iframe>'; prev.style.display = 'block'; }
            else { prev.innerHTML = ''; prev.style.display = 'none'; }
        }, 600);
    });
    ov.querySelector('#gl-gvl-x').onclick = function () { ov.remove(); };
    ov.addEventListener('click', function (e) { if (e.target === ov) ov.remove(); });
    ov.querySelector('#gl-gvl-ok').onclick = function () {
        var e = toEmbed(inp.value);
        if (!e) { if (window.Toast) Toast.error('Ung\u00fcltige URL'); return; }
        _embed = e;
        ov.remove();
        mark(true);
        if (window.Toast) Toast.success('Video bereit \u2013 Text schreiben und "Posten" dr\u00fccken');
    };
    setTimeout(function () { try { inp.focus(); } catch (x) {} }, 50);
}

/* Composer: Upload raus, Video-Link rein */
function injectBtn(cfg) {
    var vid = document.getElementById(cfg.vid);
    if (vid) {
        var vl = vid.closest ? vid.closest('label') : null;
        if (vl) vl.remove(); else vid.remove();
    }
    var img = document.getElementById(cfg.img);
    if (!img) return;
    var lbl = img.closest ? img.closest('label') : null;
    if (!lbl || !lbl.parentNode) return;

    var row = lbl.parentNode;
    var host = row;
    if (row.classList && row.classList.contains('justify-between')) {
        var g = row.querySelector('.gl-gvl-grp');
        if (!g) {
            g = document.createElement('div');
            g.className = 'flex gap-2 items-center gl-gvl-grp';
            row.insertBefore(g, lbl);
            g.appendChild(lbl);
        }
        host = g;
    }
    if (host.querySelector('.gl-gvl-btn')) return;

    var b = document.createElement('button');
    b.type = 'button';
    b.className = 'btn btn-ghost btn-sm gl-gvl-btn';
    b.title = 'Video als Link einf\u00fcgen (YouTube, Vimeo)';
    b.style.cssText = 'cursor:pointer;white-space:nowrap';
    b.innerHTML = '&#128249; Video-Link';
    if (_embed) b.classList.add('gl-gvl-on');
    b.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        dialog();
    });
    host.appendChild(b);
}

/* bunny_video-Posts nachtraeglich als Iframe rendern */
function renderEmbeds() {
    var lists = document.querySelectorAll('#wgf-list, #gf-m-list');
    for (var i = 0; i < lists.length; i++) {
        var cards = lists[i].querySelectorAll('[data-post-id]');
        for (var j = 0; j < cards.length; j++) {
            var card = cards[j];
            var url = _map[card.getAttribute('data-post-id')];
            if (!url) continue;
            if (card.querySelector('.gl-gvl-emb')) continue;
            var w = document.createElement('div');
            w.className = 'gl-gvl-emb';
            w.innerHTML = '<iframe src="' + esc(url) + '" allowfullscreen loading="lazy"></iframe>';
            var txt = card.querySelector('.wgf-post-text') || card.querySelector('div[style*="pre-wrap"]');
            if (txt && txt.parentNode) txt.parentNode.insertBefore(w, txt.nextSibling);
            else card.appendChild(w);
        }
    }
}

/* API-Hooks */
function hookApi() {
    if (typeof API === 'undefined' || !API.post || !API.get) { setTimeout(hookApi, 250); return; }
    if (API._glGvl) return;
    API._glGvl = 1;

    var oPost = API.post.bind(API);
    API.post = function (path, body, opts) {
        var hit = RX.test(path || '');
        if (hit && _embed && body && !body.media_url) {
            body.media_url = _embed;
            body.media_type = 'bunny_video';
        }
        var p = oPost(path, body, opts);
        if (hit && _embed) {
            Promise.resolve(p).then(function () {}, function () {}).then(function () {
                _embed = null;
                mark(false);
            });
        }
        return p;
    };

    var oGet = API.get.bind(API);
    API.get = function (path, opts) {
        var p = oGet(path, opts);
        if (RX.test(path || '')) {
            Promise.resolve(p).then(function (d) {
                var posts = (d && d.posts) || [];
                for (var i = 0; i < posts.length; i++) {
                    if (posts[i].media_type === 'bunny_video' && posts[i].media_url) {
                        _map[posts[i].id] = posts[i].media_url;
                    }
                }
                setTimeout(renderEmbeds, 60);
            }, function () {});
        }
        return p;
    };
    console.log('[gl-gvl] API hooks installed');
}

function tick() {
    for (var i = 0; i < COMPOSERS.length; i++) injectBtn(COMPOSERS[i]);
    renderEmbeds();
}

css();
hookApi();
setTimeout(tick, 400);
setTimeout(tick, 1200);
setInterval(tick, 1000);

console.log('[gl-gvl] v1.0 ready');
})();
