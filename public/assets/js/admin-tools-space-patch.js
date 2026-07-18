/**
 * admin-tools-space-patch.js v1.0
 * Erweitert das "Neues Tool"-Modal (/admin/tools) um eine Checkbox
 * "Als Space in der Community anzeigen". Nach erfolgreicher Tool-Generierung
 * wird (falls noch nicht vorhanden) ein Space mit space_type='resources' und
 * Slug 'tools-{kategorie}' angelegt — member-space-tools.js rendert dort
 * automatisch das Tool-Grid der Kategorie fuer Member.
 *
 * Kein Basis-Code geaendert: wrappt AdminToolGenerator.openCreate + submitCreate.
 */
(function () {
'use strict';

var CHK_ID = 'gl-tgs-space-chk';

function cap(s) { return s ? s.charAt(0).toUpperCase() + s.slice(1) : s; }

function toast(msg, type) {
    if (window.AdminToolGenerator && AdminToolGenerator.toast) AdminToolGenerator.toast(msg, type || 'success');
}

function injectCheckbox() {
    var btn = document.getElementById('tg-submit-btn');
    if (!btn || document.getElementById(CHK_ID)) return;
    var wrap = document.createElement('label');
    wrap.style.cssText = 'display:flex;align-items:center;gap:.6rem;padding:.65rem .75rem;background:var(--bg-card,#f9fafb);border:1px solid var(--border,#e5e7eb);border-radius:10px;cursor:pointer;min-height:44px;box-sizing:border-box;';
    wrap.innerHTML =
        '<input type="checkbox" id="' + CHK_ID + '" checked style="width:18px;height:18px;flex-shrink:0;accent-color:var(--primary,#6366f1);cursor:pointer;">' +
        '<span style="font-size:.83rem;line-height:1.35;">\uD83C\uDFE0 Als Space in der Community anzeigen' +
        '<span style="display:block;font-size:.72rem;color:var(--text-muted,#6b7280);">Member finden das Tool im Space "Tools {Kategorie}"</span></span>';
    btn.parentNode.insertBefore(wrap, btn);
}

async function ensureToolSpace(cat) {
    var slug = 'tools-' + cat;
    try {
        var r = await API.get('/admin/spaces');
        var spaces = (r && r.spaces) ? r.spaces : [];
        var existing = spaces.find(function (s) { return (s.slug || '').toLowerCase() === slug; });
        if (existing) {
            if ((existing.space_type || '') === 'resources') {
                toast('Tool erscheint im vorhandenen Space "' + (existing.name || slug) + '".');
            } else {
                toast('Space "' + slug + '" existiert, hat aber nicht den Typ "Ressourcen". Bitte unter Spaces anpassen.', 'warn');
            }
            return;
        }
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
        if (res && res.slug === slug) {
            toast('Space "Tools ' + cap(cat) + '" erstellt \u2014 Member sehen das Tool jetzt in der Community.');
            if (typeof window.refreshSpacesSidebarIcons === 'function') window.refreshSpacesSidebarIcons();
        } else if (res) {
            toast('Space erstellt, aber Slug "' + (res.slug || '?') + '" weicht ab \u2014 bitte pruefen.', 'warn');
        }
    } catch (e) {
        toast('Tool erstellt, aber Space konnte nicht angelegt werden.', 'warn');
    }
}

function patch() {
    if (typeof window.AdminToolGenerator === 'undefined' || !AdminToolGenerator.openCreate) {
        return setTimeout(patch, 200);
    }
    if (AdminToolGenerator.__glSpacePatched) return;
    AdminToolGenerator.__glSpacePatched = true;

    var origOpen = AdminToolGenerator.openCreate.bind(AdminToolGenerator);
    AdminToolGenerator.openCreate = function (prefill, prefillCat) {
        origOpen(prefill, prefillCat);
        injectCheckbox();
    };

    var origSubmit = AdminToolGenerator.submitCreate.bind(AdminToolGenerator);
    AdminToolGenerator.submitCreate = async function () {
        var wantSpace = !!document.getElementById(CHK_ID)?.checked;
        var cat = document.getElementById('tg-category')?.value || 'allgemein';
        await origSubmit();
        // Erfolg: Create-Modal wurde durch Preview-Modal ersetzt -> Submit-Button weg
        if (wantSpace && !document.getElementById('tg-submit-btn')) {
            ensureToolSpace(cat);
        }
    };
}
patch();

})();
