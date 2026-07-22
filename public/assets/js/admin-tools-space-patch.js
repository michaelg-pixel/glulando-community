/**
 * admin-tools-space-patch.js v2.1
 * v2.1: FIX — submitCreateV2 sendete tool_type HART 'static' und ueberschrieb
 *       damit den KI-Toggle aus dem kipreview-patch (laedt frueher). Folge:
 *       als KI-Tool erstellte Tools wurden als 'static' gespeichert → kein
 *       KI-Badge, keine Live-KI. Jetzt liest submitCreateV2 den gewaehlten
 *       tool_type aus dem Radio und oeffnet bei KI-Tools direkt das Preis-Modal
 *       (Premium-Pflicht), analog zum kipreview-patch.
 * v2.0: Echte 1:1 Tool↔Space-Zuordnung (generated_tools.space_id):
 *       - Space-Dropdown im "Neues Tool"-Modal (nur Ressourcen-Spaces)
 *       - "🏠 Space"-Button in der Tool-Vorschau → nachtraegliche Zuweisung
 *         (PUT /admin/tools/generated/{id}/link-space)
 *       - Option "✨ Neuen Tools-Space anlegen" erstellt on-the-fly einen
 *         Ressourcen-Space passend zur gewaehlten Kategorie.
 * v1.0: Checkbox + Auto-Space per Kategorie-Slug.
 *
 * Additiv: wrappt AdminToolGenerator, keine Basis-Datei geaendert.
 */
(function () {
'use strict';

var SEL_ID = 'gl-tgs-space-sel';
var NEW_VAL = '__new__';
var spacesCache = null;

function cap(s) { return s ? s.charAt(0).toUpperCase() + s.slice(1) : s; }
function esc(s) { if (!s) return ''; var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
function toast(msg, type) {
    if (window.AdminToolGenerator && AdminToolGenerator.toast) AdminToolGenerator.toast(msg, type || 'success');
}

async function loadSpaces(force) {
    if (spacesCache && !force) return spacesCache;
    try {
        var r = await API.get('/admin/spaces');
        spacesCache = ((r && r.spaces) ? r.spaces : []).filter(function (s) {
            return (s.space_type || '') === 'resources';
        });
    } catch (e) { spacesCache = []; }
    return spacesCache;
}

function spaceOptions(spaces, selectedId) {
    var html = '<option value="">\u2013 Kein Space \u2013</option>';
    spaces.forEach(function (s) {
        html += '<option value="' + s.id + '"' + (String(selectedId) === String(s.id) ? ' selected' : '') + '>' + esc((s.icon || '') + ' ' + s.name) + '</option>';
    });
    html += '<option value="' + NEW_VAL + '">\u2728 Neuen Tools-Space anlegen</option>';
    return html;
}

async function injectDropdown() {
    var btn = document.getElementById('tg-submit-btn');
    if (!btn || document.getElementById(SEL_ID)) return;
    var wrap = document.createElement('div');
    wrap.innerHTML =
        '<label style="font-weight:600;font-size:.85rem;display:block;margin-bottom:.25rem;">\uD83C\uDFE0 In Space anzeigen</label>' +
        '<select id="' + SEL_ID + '" style="width:100%;border:1px solid var(--border,#d1d5db);border-radius:10px;padding:.55rem;box-sizing:border-box;min-height:44px;"><option value="">Lade Spaces...</option></select>' +
        '<p style="font-size:.72rem;color:var(--text-muted,#6b7280);margin:.3rem 0 0;">Member sehen das Tool im gew\u00e4hlten Ressourcen-Space.</p>';
    btn.parentNode.insertBefore(wrap, btn);
    var spaces = await loadSpaces();
    var sel = document.getElementById(SEL_ID);
    if (sel) sel.innerHTML = spaceOptions(spaces, '');
}

/** Neuen Ressourcen-Space fuer die Kategorie anlegen, gibt id oder null */
async function createToolSpace(cat) {
    try {
        var all = await API.get('/admin/spaces');
        var spaces = (all && all.spaces) ? all.spaces : [];
        var maxSort = 0;
        spaces.forEach(function (s) { var v = parseInt(s.sort_order) || 0; if (v > maxSort) maxSort = v; });
        var res = await API.post('/admin/spaces', {
            name: 'Tools ' + cap(cat),
            description: 'Interaktive Tools zum Ausprobieren \u2014 Kategorie ' + cap(cat) + '.',
            icon: '\uD83D\uDEE0\uFE0F',
            color: '#6366F1',
            access_type: 'free',
            space_type: 'resources',
            price_eur: 0,
            sort_order: maxSort + 1
        });
        if (res && res.id) {
            spacesCache = null;
            if (typeof window.refreshSpacesSidebarIcons === 'function') window.refreshSpacesSidebarIcons();
            return res.id;
        }
    } catch (e) {}
    toast('Space konnte nicht angelegt werden.', 'warn');
    return null;
}

/** submitCreate komplett ueberschrieben: sendet space_id + gewaehlten tool_type */
async function submitCreateV2() {
    var self = AdminToolGenerator;
    var prompt = document.getElementById('tg-prompt')?.value?.trim();
    var category = document.getElementById('tg-category')?.value;
    var courseId = document.getElementById('tg-course')?.value;
    var spaceSel = document.getElementById(SEL_ID)?.value || '';
    // v2.1: gewaehlten Tool-Typ aus dem KI-Toggle lesen (Fallback: static)
    var typeEl = document.querySelector('input[name="tg-type"]:checked');
    var toolType = typeEl ? typeEl.value : 'static';
    if (!prompt || prompt.length < 10) return self.toast('Bitte beschreibe dein Tool genauer.', 'error');
    var btn = document.getElementById('tg-submit-btn');
    btn.disabled = true; btn.textContent = '\u23f3 KI generiert...';

    var spaceId = null;
    if (spaceSel === NEW_VAL) {
        spaceId = await createToolSpace(category || 'allgemein');
    } else if (spaceSel) {
        spaceId = parseInt(spaceSel) || null;
    }

    try {
        var data = await API.post('/admin/tools/generate', {
            prompt: prompt, category: category,
            linked_course_id: courseId || null,
            space_id: spaceId,
            tool_type: toolType
        });
        if (!data || data.error) {
            self.toast(data?.message || 'Fehler bei der Generierung.', 'error');
            btn.disabled = false; btn.textContent = '\u2728 Tool generieren'; return;
        }
        self.closeModal();
        self.showPreview({ id: data.id, html: data.html, title: data.title, tool_type: toolType });
        self.loadTools().then(function () { self.render(); });
        if (spaceId) toast('Tool ist dem Space zugeordnet \u2014 Member sehen es dort.');
        // v2.1: KI-Tool ist Premium → direkt Preis- & DS24-ID-Modal oeffnen
        if (toolType === 'ki_powered' && self.openPricing) {
            toast('KI-Tool erstellt \u2013 jetzt Preis & Digistore24-ID festlegen.');
            setTimeout(function () { self.openPricing(data.id); }, 400);
        }
    } catch (e) {
        self.toast('Netzwerkfehler.', 'error');
        btn.disabled = false; btn.textContent = '\u2728 Tool generieren';
    }
}

/** Nachtraegliche Zuweisung */
async function openLinkSpace(id) {
    var self = AdminToolGenerator;
    var current = '';
    try {
        var d = await API.get('/admin/tools/generated/' + id);
        current = d?.tool?.space_id || '';
    } catch (e) {}
    var spaces = await loadSpaces(true);
    self.showModal('\uD83C\uDFE0 Space zuweisen', 
        '<div style="display:flex;flex-direction:column;gap:.85rem;">' +
        '<select id="gl-tgs-link-sel" style="width:100%;border:1px solid var(--border,#d1d5db);border-radius:10px;padding:.55rem;box-sizing:border-box;min-height:44px;">' + spaceOptions(spaces, current) + '</select>' +
        '<p style="font-size:.72rem;color:var(--text-muted,#6b7280);margin:0;">Nur Spaces vom Typ "Ressourcen" zeigen Tools als Grid an.</p>' +
        '<button id="gl-tgs-link-save" style="padding:.6rem;border-radius:10px;border:none;background:var(--primary,#6366f1);color:#fff;font-weight:600;cursor:pointer;min-height:44px;">\u2705 Speichern</button>' +
        '</div>');
    document.getElementById('gl-tgs-link-save')?.addEventListener('click', async function () {
        var val = document.getElementById('gl-tgs-link-sel')?.value || '';
        var spaceId = null;
        if (val === NEW_VAL) {
            spaceId = await createToolSpace('allgemein');
            if (!spaceId) return;
        } else if (val) { spaceId = parseInt(val) || null; }
        try {
            await API.request('PUT', '/admin/tools/generated/' + id + '/link-space', { space_id: spaceId });
            self.closeModal();
            toast(spaceId ? 'Mit Space verkn\u00fcpft!' : 'Verkn\u00fcpfung entfernt.');
            self.loadTools().then(function () { self.render(); });
        } catch (e) { toast('Fehler beim Speichern.', 'error'); }
    });
}

function patch() {
    if (typeof window.AdminToolGenerator === 'undefined' || !AdminToolGenerator.openCreate) {
        return setTimeout(patch, 200);
    }
    if (AdminToolGenerator.__glSpacePatched2) return;
    AdminToolGenerator.__glSpacePatched2 = true;

    var origOpen = AdminToolGenerator.openCreate.bind(AdminToolGenerator);
    AdminToolGenerator.openCreate = function (prefill, prefillCat) {
        origOpen(prefill, prefillCat);
        injectDropdown();
    };

    AdminToolGenerator.submitCreate = submitCreateV2;
    AdminToolGenerator.openLinkSpace = openLinkSpace;

    var origPreview = AdminToolGenerator.showPreview.bind(AdminToolGenerator);
    AdminToolGenerator.showPreview = function (data) {
        origPreview(data);
        // "🏠 Space"-Button neben "🎓 Kurs" einhaengen
        setTimeout(function () {
            var modal = document.getElementById('tg-modal');
            if (!modal || modal.querySelector('.gl-tgs-space-btn')) return;
            var courseBtn = Array.prototype.find.call(
                modal.querySelectorAll('button'),
                function (b) { return (b.getAttribute('onclick') || '').indexOf('openLinkCourse') !== -1; }
            );
            if (!courseBtn) return;
            var b = document.createElement('button');
            b.className = 'gl-tgs-space-btn';
            b.style.cssText = 'padding:.45rem;border-radius:8px;border:1px solid var(--border,#d1d5db);background:var(--bg-card,#fff);cursor:pointer;font-size:.85rem;grid-column:1/-1;min-height:38px;';
            b.textContent = '\uD83C\uDFE0 Space zuweisen';
            b.addEventListener('click', function () { AdminToolGenerator.openLinkSpace(data.id); });
            courseBtn.parentNode.appendChild(b);
        }, 120);
    };
}
patch();

})();
