/**
 * admin-knowledge-community-patch.js v1.0
 *
 * Hat ein Admin mehrere Communitys, war die KI-Wissensbasis bisher an die
 * Subdomain gebunden - Wissen liess sich nicht gezielt zuordnen.
 *
 * Dieser Patch ergaenzt (rein additiv, admin-knowledge.js bleibt unveraendert):
 *   1. Community-Auswahl oben auf /admin/knowledge (nur bei >1 Community)
 *   2. ?webapp_id= an alle /admin/knowledge-Calls (inkl. PDF-Upload via fetch)
 *   3. "\uD83C\uDF10"-Button je Quelle -> weiteren Communitys zuordnen
 *      (Backend kopiert die fertigen Embeddings mit -> keine KI-Kosten,
 *       die KI der Ziel-Community nutzt das Wissen sofort)
 *
 * Backend: GET /admin/knowledge/communities, POST /admin/knowledge/{id}/assign
 * Laedt nach admin-knowledge.js.
 */
(function () {
    'use strict';

    var KEY = 'gl_kb_wid';
    var coms = [], selWid = 0, loaded = false, installed = false;
    var _get, _post, _patch, _del, _fetch;

    function esc(s) { return (window.H && H.esc) ? H.esc(String(s == null ? '' : s)) : String(s == null ? '' : s); }
    function toastOk(m) { if (window.Toast && Toast.success) Toast.success(m); }
    function toastErr(m) { if (window.Toast && Toast.error) Toast.error(m); }

    function getWid() {
        if (selWid) return selWid;
        try { var v = parseInt(sessionStorage.getItem(KEY) || '0', 10); if (v > 0) selWid = v; } catch (e) {}
        return selWid;
    }
    function setWid(w) {
        selWid = parseInt(w, 10) || 0;
        try { sessionStorage.setItem(KEY, String(selWid)); } catch (e) {}
    }

    /* ---------- API-Wrapper: webapp_id anhaengen ---------- */

    function isKb(u) { return typeof u === 'string' && u.indexOf('/admin/knowledge') !== -1; }

    function withWid(u) {
        var w = getWid();
        if (!w || !isKb(u) || u.indexOf('webapp_id=') !== -1) return u;
        return u + (u.indexOf('?') === -1 ? '?' : '&') + 'webapp_id=' + w;
    }

    function install() {
        if (installed || typeof API === 'undefined' || !API.get) return;
        installed = true;
        _get = API.get; _post = API.post; _patch = API.patch; _del = API.del;
        API.get   = function (u) { return _get.call(this, withWid(u)); };
        API.post  = function (u, d) { return _post.call(this, withWid(u), d); };
        API.patch = function (u, d) { return _patch.call(this, withWid(u), d); };
        API.del   = function (u) { return _del.call(this, withWid(u)); };

        // PDF-Upload baut die URL selbst (API.base + Pfad) -> fetch mitpatchen.
        _fetch = window.fetch;
        window.fetch = function (u, o) {
            if (typeof u === 'string' && u.indexOf('/admin/knowledge/file') !== -1) u = withWid(u);
            return _fetch.call(window, u, o);
        };
    }
    (function tryInstall() {
        if (typeof API !== 'undefined' && API.get) { install(); return; }
        setTimeout(tryInstall, 100);
    })();

    /* ---------- Communitys laden ---------- */

    function rawGet(url) {
        return _get ? _get.call(API, url) : API.get(url);
    }

    async function loadComs() {
        if (loaded) return coms;
        loaded = true;
        try {
            var r = await rawGet('/admin/knowledge/communities');
            coms = (r && r.communities) ? r.communities : [];
            var srvWid = (r && r.active_webapp_id) ? parseInt(r.active_webapp_id, 10) : 0;
            var known = false, i;
            for (i = 0; i < coms.length; i++) { if (coms[i].id == getWid()) { known = true; break; } }
            if (!known) setWid(srvWid || (coms[0] ? coms[0].id : 0));
        } catch (e) { coms = []; }
        return coms;
    }

    function comById(id) {
        for (var i = 0; i < coms.length; i++) { if (coms[i].id == id) return coms[i]; }
        return null;
    }

    function reloadPage() {
        try {
            if (typeof Router !== 'undefined' && Router.resolve) { Router.resolve(); return; }
        } catch (e) {}
        location.reload();
    }

    /* ---------- Community-Auswahl oben ---------- */

    function injectSelector(page) {
        if (coms.length < 2 || document.getElementById('gl-kbc-bar')) return;
        var anchor = page.querySelector('.card');
        if (!anchor || !anchor.parentNode) return;

        var opts = coms.map(function (c) {
            var label = (c.emoji || '\uD83C\uDF0D') + ' ' + c.name + ' (' + (c.kb_count || 0) + ')';
            return '<option value="' + c.id + '"' + (c.id == getWid() ? ' selected' : '') + '>' + esc(label) + '</option>';
        }).join('');

        var bar = document.createElement('div');
        bar.id = 'gl-kbc-bar';
        bar.className = 'card';
        bar.style.cssText = 'margin-bottom:14px;';
        bar.innerHTML =
            '<div class="card-body" style="padding:12px 14px;">' +
              '<label for="gl-kbc-sel" style="display:block;font-size:12px;font-weight:600;margin-bottom:6px;">\uD83C\uDF10 Community</label>' +
              '<select id="gl-kbc-sel" class="form-input" style="width:100%;min-height:44px;font-size:14px;">' + opts + '</select>' +
              '<div style="font-size:11px;color:var(--text-muted);margin-top:6px;">Das Wissen gilt nur f\u00fcr die gew\u00e4hlte Community \u2013 KI-Coach und KI-Experten dort nutzen es automatisch.</div>' +
            '</div>';
        anchor.parentNode.insertBefore(bar, anchor);

        document.getElementById('gl-kbc-sel').addEventListener('change', function () {
            var w = parseInt(this.value, 10) || 0;
            if (!w || w === getWid()) return;
            setWid(w);
            var c = comById(w);
            toastOk('\u2705 ' + (c ? c.name : 'Community gewechselt'));
            reloadPage();
        });
    }

    /* ---------- Zuordnen-Button je Quelle ---------- */

    function injectAssignBtns() {
        if (coms.length < 2) return;
        var list = document.getElementById('kb-list');
        if (!list) return;
        var refs = list.querySelectorAll('[data-kb-reindex]');
        Array.prototype.forEach.call(refs, function (ref) {
            var box = ref.parentNode;
            if (!box || box.querySelector('.gl-kbc-assign')) return;
            var id = ref.getAttribute('data-kb-reindex');
            box.style.flexWrap = 'wrap';
            var b = document.createElement('button');
            b.className = (ref.className || 'btn btn-ghost btn-sm') + ' gl-kbc-assign';
            b.title = 'Weiteren Communitys zuordnen';
            b.style.cssText = 'padding:6px 8px;';
            b.textContent = '\uD83C\uDF10';
            b.addEventListener('click', function () { openModal(id); });
            box.insertBefore(b, ref);
        });
    }

    /* ---------- Modal ---------- */

    function closeModal() {
        var m = document.getElementById('gl-kbc-modal');
        if (m) m.remove();
    }

    function openModal(id) {
        closeModal();
        var cur = getWid();
        var rows = coms.filter(function (c) { return c.id != cur; }).map(function (c) {
            return '<label style="display:flex;align-items:center;gap:10px;padding:10px;border:1px solid var(--border,#e5e7eb);border-radius:10px;min-height:48px;cursor:pointer;">' +
                '<input type="checkbox" class="gl-kbc-cb" value="' + c.id + '" style="width:18px;height:18px;flex-shrink:0;">' +
                '<span style="flex:1;min-width:0;">' +
                  '<span style="display:block;font-weight:600;font-size:13px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">' + esc((c.emoji || '\uD83C\uDF0D') + ' ' + c.name) + '</span>' +
                  '<span style="display:block;font-size:11px;color:var(--text-muted);">' + (c.kb_count || 0) + ' Quellen</span>' +
                '</span></label>';
        }).join('');

        if (!rows) { toastErr('Keine weitere Community vorhanden'); return; }

        var ov = document.createElement('div');
        ov.id = 'gl-kbc-modal';
        ov.style.cssText = 'position:fixed;inset:0;z-index:99999;background:rgba(0,0,0,.5);display:flex;align-items:flex-end;justify-content:center;';
        ov.innerHTML =
            '<div style="background:var(--bg-card,#fff);width:100%;max-width:480px;border-radius:16px 16px 0 0;padding:18px 16px;padding-bottom:calc(18px + env(safe-area-inset-bottom,0px));max-height:85vh;overflow-y:auto;-webkit-overflow-scrolling:touch;">' +
              '<h3 style="margin:0 0 4px;font-size:16px;">\uD83C\uDF10 Weiteren Communitys zuordnen</h3>' +
              '<p style="margin:0 0 12px;font-size:12px;color:var(--text-muted);">Die Quelle wird inklusive fertigem Index kopiert \u2013 die KI der Ziel-Community nutzt sie sofort, ohne neue KI-Kosten.</p>' +
              '<div style="display:flex;flex-direction:column;gap:6px;">' + rows + '</div>' +
              '<div style="display:flex;gap:8px;margin-top:14px;">' +
                '<button id="gl-kbc-cancel" class="btn btn-secondary" style="flex:1;min-height:46px;">Abbrechen</button>' +
                '<button id="gl-kbc-ok" class="btn btn-primary" style="flex:1;min-height:46px;">Zuordnen</button>' +
              '</div>' +
            '</div>';
        document.body.appendChild(ov);

        ov.addEventListener('click', function (e) { if (e.target === ov) closeModal(); });
        document.getElementById('gl-kbc-cancel').addEventListener('click', closeModal);
        document.getElementById('gl-kbc-ok').addEventListener('click', function () { submit(id, this); });
    }

    async function submit(id, btn) {
        var ids = [];
        Array.prototype.forEach.call(document.querySelectorAll('.gl-kbc-cb'), function (cb) {
            if (cb.checked) ids.push(parseInt(cb.value, 10));
        });
        if (!ids.length) { toastErr('Bitte mindestens eine Community w\u00e4hlen'); return; }

        btn.disabled = true;
        btn.textContent = 'Ordne zu\u2026';
        try {
            var r = await API.post('/admin/knowledge/' + id + '/assign', { webapp_ids: ids });
            if (r) {
                closeModal();
                toastOk('\u2705 Zugeordnet');
                loaded = false;
                await loadComs();
            } else {
                btn.disabled = false; btn.textContent = 'Zuordnen';
            }
        } catch (e) {
            toastErr('Zuordnung fehlgeschlagen');
            btn.disabled = false; btn.textContent = 'Zuordnen';
        }
    }

    /* ---------- Seiten-Erkennung (leichtes Polling, idempotent) ---------- */

    setInterval(function () {
        var page = document.querySelector('.gl-kb-page');
        if (!page) { closeModal(); return; }
        install();
        loadComs().then(function () {
            injectSelector(page);
            injectAssignBtns();
        });
    }, 700);

    console.log('[Admin-Knowledge-Community] v1.0 geladen');
})();
