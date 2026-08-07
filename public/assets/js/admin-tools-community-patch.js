/**
 * admin-tools-community-patch.js v1.0
 * Hat ein Admin mehrere Communitys (webapps desselben Tenants), kann er ein
 * Tool jetzt der passenden Community zuordnen:
 *   - Verschieben  -> Tool wechselt die Community
 *   - Kopieren     -> Tool bleibt hier UND landet als Kopie in der Zielcommunity
 * UI: "\uD83C\uDF10"-Button pro Tool-Card + Button im Vorschau-Modal,
 * dazu ein Hinweis-Chip, aus welcher Community die Liste stammt.
 * Bei nur einer Community bleibt alles unveraendert (kein UI-Rauschen).
 *
 * Backend: GET /admin/tools/webapps, PUT /admin/tools/generated/{id}/link-webapp
 * Additiv: wrappt AdminToolGenerator, keine Basis-Datei geaendert.
 * Laedt nach admin-tools-redesign-patch.js.
 */
(function () {
'use strict';

var coms = [];
var activeWid = 0;
var loaded = false;

function TG() { return window.AdminToolGenerator; }
function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : s; return d.innerHTML; }
function toast(m, t) { if (TG() && TG().toast) TG().toast(m, t || 'success'); }

function active() {
    for (var i = 0; i < coms.length; i++) { if (coms[i].id == activeWid) return coms[i]; }
    return coms[0] || null;
}

async function loadComs() {
    if (loaded) return coms;
    loaded = true;
    try {
        var r = await API.get('/admin/tools/webapps');
        coms = (r && r.communities) ? r.communities : [];
        activeWid = (r && r.active_webapp_id) ? r.active_webapp_id : 0;
        if (!activeWid && window.__activeWebappId) activeWid = parseInt(window.__activeWebappId) || 0;
        if (!activeWid && coms.length) activeWid = coms[0].id;
    } catch (e) { coms = []; }
    return coms;
}

/* ---------- Hinweis-Chip ueber der Liste ---------- */
function injectChip() {
    if (coms.length < 2) return;
    var list = document.getElementById('tg-list');
    if (!list || document.getElementById('gl-tcw-chip')) return;
    var a = active();
    var chip = document.createElement('div');
    chip.id = 'gl-tcw-chip';
    chip.style.cssText = 'display:flex;align-items:center;gap:.4rem;flex-wrap:wrap;font-size:.75rem;color:var(--text-muted,#6b7280);background:var(--bg-card,#f9fafb);border:1px solid var(--border,#e5e7eb);border-radius:12px;padding:.5rem .7rem;margin-bottom:.6rem;';
    chip.innerHTML = '<span style="font-size:.95rem;">' + esc(a && a.emoji ? a.emoji : '\uD83C\uDF0D') + '</span>' +
        '<b style="color:var(--text,#111827);font-size:.78rem;">' + esc(a ? a.name : 'Community') + '</b>' +
        '<span>\u00B7 Tools dieser Community. Mit \uD83C\uDF10 einer anderen zuordnen.</span>';
    list.parentNode.insertBefore(chip, list);
}

/* ---------- Community-Button in jede Tool-Card ---------- */
function injectCardButtons() {
    if (coms.length < 2) return;
    var btns = document.querySelectorAll('#tg-list button[onclick*="AdminToolGenerator.preview("]');
    Array.prototype.forEach.call(btns, function (pv) {
        var box = pv.parentNode;
        if (!box || box.querySelector('.gl-tcw-btn')) return;
        var m = (pv.getAttribute('onclick') || '').match(/preview\((\d+)\)/);
        if (!m) return;
        var id = m[1];
        // Mobil: 5 Buttons passen nicht immer in eine Zeile -> umbrechen lassen
        box.style.flexWrap = 'wrap';
        box.style.justifyContent = 'flex-end';
        var b = document.createElement('button');
        b.className = (pv.className || '') + ' gl-tcw-btn';
        b.title = 'Community zuordnen';
        b.textContent = '\uD83C\uDF10';
        if (!pv.className) {
            b.style.cssText = 'width:34px;height:34px;border-radius:8px;border:1px solid var(--border,#d1d5db);background:var(--bg-card,#fff);cursor:pointer;font-size:.9rem;';
        }
        b.addEventListener('click', function () { openAssign(id); });
        box.insertBefore(b, pv.nextSibling);
    });
}

/* ---------- Zuordnungs-Modal ---------- */
function openAssign(id) {
    var self = TG();
    if (!self || coms.length < 2) return;
    var opts = coms.map(function (c) {
        var isCur = c.id == activeWid;
        return '<label class="gl-tcw-opt" style="display:flex;align-items:center;gap:.6rem;padding:.6rem .7rem;border:1px solid var(--border,#e5e7eb);border-radius:12px;cursor:' + (isCur ? 'not-allowed' : 'pointer') + ';opacity:' + (isCur ? '.5' : '1') + ';min-height:48px;">' +
            '<input type="radio" name="gl-tcw-wid" value="' + c.id + '"' + (isCur ? ' disabled' : '') + ' style="width:18px;height:18px;flex-shrink:0;">' +
            '<span style="font-size:1.1rem;">' + esc(c.emoji || '\uD83C\uDF0D') + '</span>' +
            '<span style="flex:1;min-width:0;">' +
              '<span style="display:block;font-weight:600;font-size:.85rem;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">' + esc(c.name) + (isCur ? ' (aktuell)' : '') + '</span>' +
              '<span style="display:block;font-size:.72rem;color:var(--text-muted,#6b7280);">' + esc(c.subdomain) + '.glulando.de \u00B7 ' + (c.tool_count || 0) + ' Tools</span>' +
            '</span></label>';
    }).join('');

    self.showModal('\uD83C\uDF10 Community zuordnen',
        '<div style="display:flex;flex-direction:column;gap:.85rem;">' +
            '<p style="margin:0;font-size:.8rem;color:var(--text-muted,#6b7280);">In welcher Community soll dieses Tool verf\u00fcgbar sein?</p>' +
            '<div style="display:flex;flex-direction:column;gap:.4rem;max-height:34vh;overflow-y:auto;-webkit-overflow-scrolling:touch;">' + opts + '</div>' +
            '<div style="display:flex;flex-direction:column;gap:.4rem;padding:.7rem;background:var(--bg-card,#f9fafb);border:1px solid var(--border,#e5e7eb);border-radius:12px;">' +
                '<label style="display:flex;align-items:center;gap:.5rem;font-size:.83rem;cursor:pointer;min-height:36px;">' +
                    '<input type="radio" name="gl-tcw-mode" value="move" checked style="width:16px;height:16px;"> \u27A1\uFE0F Verschieben (hier entfernen)</label>' +
                '<label style="display:flex;align-items:center;gap:.5rem;font-size:.83rem;cursor:pointer;min-height:36px;">' +
                    '<input type="radio" name="gl-tcw-mode" value="copy" style="width:16px;height:16px;"> \uD83D\uDCCB Kopieren (hier behalten)</label>' +
                '<p style="margin:0;font-size:.7rem;color:var(--text-muted,#6b7280);">Space- und Kurs-Verkn\u00fcpfung werden dabei zur\u00fcckgesetzt \u2014 sie geh\u00f6ren zur jeweiligen Community.</p>' +
            '</div>' +
            '<button id="gl-tcw-save" style="padding:.7rem;border-radius:10px;border:none;background:var(--primary,#6366f1);color:#fff;font-weight:700;cursor:pointer;min-height:48px;font-size:.95rem;">\u2705 Zuordnen</button>' +
        '</div>');

    var btn = document.getElementById('gl-tcw-save');
    if (btn) btn.addEventListener('click', function () { submitAssign(id, btn); });
}

async function submitAssign(id, btn) {
    var self = TG();
    var widEl = document.querySelector('input[name="gl-tcw-wid"]:checked');
    if (!widEl) return toast('Bitte eine Community w\u00e4hlen.', 'error');
    var modeEl = document.querySelector('input[name="gl-tcw-mode"]:checked');
    var mode = modeEl ? modeEl.value : 'move';

    btn.disabled = true;
    btn.textContent = '\u23F3 Speichert...';
    try {
        var r = await API.request('PUT', '/admin/tools/generated/' + id + '/link-webapp', {
            webapp_id: parseInt(widEl.value) || 0,
            mode: mode
        });
        if (r && r.error) {
            toast(r.message || 'Fehler.', 'error');
            btn.disabled = false; btn.textContent = '\u2705 Zuordnen';
            return;
        }
        self.closeModal();
        toast(r && r.message ? r.message : 'Zugeordnet.');
        loaded = false;
        await loadComs();
        self.loadTools().then(function () { self.render(); });
    } catch (e) {
        toast('Netzwerkfehler.', 'error');
        btn.disabled = false; btn.textContent = '\u2705 Zuordnen';
    }
}

/* ---------- Patch ---------- */
function patch() {
    if (!window.AdminToolGenerator || !AdminToolGenerator.render) return setTimeout(patch, 200);
    var self = AdminToolGenerator;
    if (self.__glTcwPatched) return;
    self.__glTcwPatched = true;

    self.openAssignCommunity = openAssign;

    var origRender = self.render.bind(self);
    self.render = function (app) {
        origRender(app);
        loadComs().then(function () {
            injectChip();
            injectCardButtons();
        });
    };

    var origPreview = self.showPreview.bind(self);
    self.showPreview = function (data) {
        origPreview(data);
        if (!data || !data.id) return;
        setTimeout(function () {
            var modal = document.getElementById('tg-modal');
            if (!modal || modal.querySelector('.gl-tcw-prev') || coms.length < 2) return;
            var ref = Array.prototype.filter.call(modal.querySelectorAll('button'), function (b) {
                return (b.getAttribute('onclick') || '').indexOf('openLinkCourse') !== -1;
            })[0];
            if (!ref || !ref.parentNode) return;
            var b = document.createElement('button');
            b.className = 'gl-tcw-prev';
            b.style.cssText = 'padding:.45rem;border-radius:8px;border:1px solid var(--border,#d1d5db);background:var(--bg-card,#fff);cursor:pointer;font-size:.85rem;grid-column:1/-1;min-height:38px;';
            b.textContent = '\uD83C\uDF10 Community zuordnen';
            b.addEventListener('click', function () { openAssign(data.id); });
            ref.parentNode.appendChild(b);
        }, 160);
    };
}
patch();

})();
