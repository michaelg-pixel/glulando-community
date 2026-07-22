/**
 * member-wa-space-course-type.js v1.5
 *
 * Hooks in WaContent.open NACH member-wa-space-feed.js.
 * Wenn ein Space vom Typ "course" geöffnet wird → rendert
 * Kursübersicht (Cards) statt Feed mit Composer.
 *
 * Klick auf Kurs:
 *   - has_access → Router.go('/courses/{slug}/learn')  (Player existiert)
 *   - sonst      → Router.go('/courses/{slug}')        (Detail/Kauf existiert)
 * Klick auf Bundle:
 *   - Router.go('/bundles/{slug}')                     (Bundle-Detail existiert)
 *
 * v1.5 Fix: BUNDLES werden jetzt angezeigt. Bisher rendert der Kurs-Space nur
 *   r.courses -> im Space angelegte Bundles (active=1) waren unsichtbar,
 *   obwohl /courses (member-courses.js) sie im Bundle-Tab zeigt. Neu: dritter
 *   Tab "📦 Bundles" + Bundle-Cards. Nutzt vorhandenes API-Feld r.bundles.
 * v1.4 Fix: Punkte-Kurse (points_unlock_cost > 0) zeigen "⭐ N Punkte" + lila
 *   PUNKTE-Badge statt irrefuehrendem "KOSTENLOS". isFree schliesst Punkte-Kurse
 *   aus. Behebt, dass Punkte-Kurse im Kurs-Space als gratis erschienen.
 * v1.3 Fixes:
 *   - Kostenlos-Badge auch bei zugänglichen freien Kursen (neben MEIN KURS)
 *   - Zurück-Pfeil führt zur Spaces-Übersicht (WaDash.switchSection 'channels')
 * v1.2: Kostenlos-Badge bei freien Kursen; Thumb-Hintergrund transparent
 * v1.1: Header Icons[]-Lookup; 16:9 contain (kein Crop)
 *
 * Nutzt vorhandene API /courses und vorhandene Routes aus member-courses.js
 * Mobile-optimiert
 */
(function () {
'use strict';

function waitAndPatch() {
    if (typeof WaContent === 'undefined' || !WaContent.open) {
        return setTimeout(waitAndPatch, 250);
    }
    var _prev = WaContent.open;
    WaContent.open = function (item) {
        if (item && item.type === 'space' && item.raw && item.raw.space_type === 'course') {
            openCourseSpace(item);
            return;
        }
        _prev.call(WaContent, item);
    };
}
waitAndPatch();

function goBackToSpaces() {
    // Mobile: Content-Panel ausblenden (zurück zur Liste)
    document.getElementById('wa-shell')?.classList.remove('wa-show-ct');
    // Zur Spaces-Übersicht wechseln, falls verfügbar
    try {
        if (typeof WaDash !== 'undefined' && WaDash.switchSection) {
            WaDash.switchSection('channels');
        }
    } catch (e) {}
}

function headIcon(s) {
    if (s.image_url) {
        return '<img src="' + H.esc(s.image_url) + '" style="width:40px;height:40px;border-radius:12px;object-fit:cover">';
    }
    var col = s.color || '#6366F1';
    if (s.icon && typeof Icons !== 'undefined' && Icons[s.icon]) {
        return '<span class="icon" style="width:22px;height:22px;display:inline-flex;color:' + col + '">' + Icons[s.icon] + '</span>';
    }
    // Emoji oder Fallback
    return s.icon || '\uD83C\uDF93';
}

function openCourseSpace(item) {
    try { window.GLEventUI && window.GLEventUI.onSpaceOpen && window.GLEventUI.onSpaceOpen(item); } catch (e) {}
    var ct = document.getElementById('wa-ct');
    if (!ct) return;
    var w = document.getElementById('wa-welcome');
    if (w) w.style.display = 'none';

    var s = item.raw || {};
    var col = s.color || '#6366F1';
    var avH = headIcon(s);

    ct.innerHTML =
        '<div class="wa-ct-head">' +
            '<button class="wa-back" id="cs-back-btn">&#8592;</button>' +
            '<div class="wa-ct-head-av" style="border-radius:12px;background:' + col + '18;font-size:22px;display:flex;align-items:center;justify-content:center">' + avH + '</div>' +
            '<div class="wa-ct-head-info">' +
                '<div class="wa-ct-head-name">' + H.esc(s.name || 'Kurse') + '</div>' +
                '<div class="wa-ct-head-sub">' + H.esc(s.description ? H.truncate(s.description, 50) : 'Wähle einen Kurs') + '</div>' +
            '</div>' +
        '</div>' +
        '<div class="wa-ct-body wfc-scroll" id="cs-body" style="padding:12px">' +
            '<div id="cs-tabs" style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:12px"></div>' +
            '<div id="cs-grid"><div style="text-align:center;padding:24px;opacity:.5">Lade Kurse...</div></div>' +
        '</div>';

    document.getElementById('cs-back-btn')?.addEventListener('click', goBackToSpaces);

    loadCourses();
}

var _filter = 'all';
var _courses = [];
var _bundles = [];

async function loadCourses() {
    try {
        var r = await API.get('/courses');
        _courses = r?.courses || [];
        _bundles = r?.bundles || [];
        draw();
    } catch (e) {
        var g = document.getElementById('cs-grid');
        if (g) g.innerHTML = '<div style="text-align:center;padding:40px;opacity:.5">Fehler beim Laden</div>';
    }
}

function draw() {
    var tabs = document.getElementById('cs-tabs');
    var grid = document.getElementById('cs-grid');
    if (!tabs || !grid) return;

    var mine = _courses.filter(function (c) { return c.has_access; });

    // v1.5: Liste je nach Tab. Bundles-Tab -> Bundle-Cards.
    var list;
    if (_filter === 'mine') list = mine;
    else if (_filter === 'bundles') list = _bundles;
    else list = _courses;

    var btn = function (key, label, n) {
        var on = _filter === key;
        return '<button class="cs-tab" data-tab="' + key + '" style="padding:7px 14px;border-radius:8px;border:1px solid ' +
            (on ? '#00a884' : '#e5e7eb') + ';background:' + (on ? '#00a884' : '#fff') + ';color:' +
            (on ? '#fff' : '#374151') + ';cursor:pointer;font-size:13px;font-weight:500;font-family:inherit">' +
            label + ' <span style="opacity:.75">(' + n + ')</span></button>';
    };

    // v1.5: Bundles-Tab nur zeigen, wenn Bundles existieren.
    tabs.innerHTML = btn('all', 'Alle', _courses.length) + btn('mine', 'Meine', mine.length) +
        (_bundles.length ? btn('bundles', '\uD83D\uDCE6 Bundles', _bundles.length) : '');

    if (!list.length) {
        var emptyIsBundle = _filter === 'bundles';
        grid.innerHTML =
            '<div style="text-align:center;padding:40px 16px;opacity:.55">' +
                '<div style="font-size:42px;margin-bottom:8px">' + (emptyIsBundle ? '\uD83D\uDCE6' : '\uD83C\uDF93') + '</div>' +
                '<div style="font-weight:600;margin-bottom:4px">' +
                    (_filter === 'mine' ? 'Noch keine Kurse gekauft'
                     : emptyIsBundle ? 'Noch keine Bundles verfügbar'
                     : 'Noch keine Kurse verfügbar') +
                '</div>' +
                '<div style="font-size:13px;opacity:.8">' +
                    (_filter === 'mine' ? 'Schau bei "Alle" vorbei.' : 'Bald verfügbar.') +
                '</div>' +
            '</div>';
    } else {
        grid.innerHTML =
            '<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:12px">' +
                list.map(_filter === 'bundles' ? bundleCard : card).join('') +
            '</div>';
    }

    grid.querySelectorAll('.cs-card').forEach(function (el) {
        el.addEventListener('click', function () {
            var slug = el.dataset.slug;
            var hasAccess = el.dataset.access === '1';
            if (!slug) return;
            try {
                Router.go('/courses/' + encodeURIComponent(slug) + (hasAccess ? '/learn' : ''));
            } catch (e) {
                location.hash = '#/courses/' + encodeURIComponent(slug) + (hasAccess ? '/learn' : '');
            }
        });
    });

    // v1.5: Bundle-Klick -> Bundle-Detailseite.
    grid.querySelectorAll('.cs-bundle').forEach(function (el) {
        el.addEventListener('click', function () {
            var slug = el.dataset.slug;
            if (!slug) return;
            try {
                Router.go('/bundles/' + encodeURIComponent(slug));
            } catch (e) {
                location.hash = '#/bundles/' + encodeURIComponent(slug);
            }
        });
    });

    tabs.querySelectorAll('.cs-tab').forEach(function (b) {
        b.addEventListener('click', function (e) {
            _filter = e.currentTarget.dataset.tab;
            draw();
        });
    });
}

function card(c) {
    var pct = parseInt(c.progress_pct || 0, 10);
    var price = parseFloat(c.price) || 0;
    var pointsCost = parseInt(c.points_unlock_cost, 10) || 0;
    // v1.4: Punkte-Kurs ist NICHT gratis.
    var isFree = price <= 0 && pointsCost <= 0;
    // 16:9 Cover, ganzes Bild sichtbar (kein Crop), transparenter Hintergrund.
    var thumb = c.thumbnail_url
        ? '<div style="width:100%;aspect-ratio:16/9;background:transparent;display:flex;align-items:center;justify-content:center;overflow:hidden">' +
            '<img src="' + H.esc(c.thumbnail_url) + '" loading="lazy" style="width:100%;height:100%;object-fit:contain;display:block">' +
          '</div>'
        : '<div style="width:100%;aspect-ratio:16/9;background:linear-gradient(135deg,#00a884,#0ea5e9);display:flex;align-items:center;justify-content:center;font-size:34px">🎓</div>';
    // Badges: MEIN KURS (oben links) + KOSTENLOS/PUNKTE (oben rechts) ggf. beide
    var badges = '';
    if (c.has_access) {
        badges += '<span style="position:absolute;top:8px;left:8px;background:#00a884;color:#fff;padding:3px 8px;border-radius:10px;font-size:10px;font-weight:600">✓ MEIN KURS</span>';
    }
    if (!c.has_access && pointsCost > 0) {
        badges += '<span style="position:absolute;top:8px;right:8px;background:#7c3aed;color:#fff;padding:3px 8px;border-radius:10px;font-size:10px;font-weight:600">⭐ PUNKTE</span>';
    } else if (isFree) {
        badges += '<span style="position:absolute;top:8px;right:8px;background:#0ea5e9;color:#fff;padding:3px 8px;border-radius:10px;font-size:10px;font-weight:600">KOSTENLOS</span>';
    }
    var priceStr;
    if (price > 0) {
        priceStr = '<strong style="font-size:14px">' + price.toLocaleString('de-DE', { style: 'currency', currency: 'EUR' }) + '</strong>';
    } else if (pointsCost > 0) {
        priceStr = '<strong style="color:#7c3aed;font-size:13px">⭐ ' + pointsCost + ' Punkte</strong>';
    } else {
        priceStr = '<strong style="color:#00a884;font-size:13px">Kostenlos</strong>';
    }

    var foot = c.has_access
        ? '<div style="margin-top:8px">' +
            '<div style="display:flex;justify-content:space-between;font-size:11px;margin-bottom:3px;color:#6b7280"><span>Fortschritt</span><span>' + pct + '%</span></div>' +
            '<div style="height:5px;background:#f0f2f5;border-radius:3px;overflow:hidden"><div style="width:' + pct + '%;height:100%;background:#00a884"></div></div>' +
          '</div>'
        : '<div style="display:flex;justify-content:space-between;align-items:center;margin-top:8px">' +
            priceStr +
            '<span style="font-size:11px;color:#6b7280">' + (c.module_count || 0) + ' Modul' + ((c.module_count == 1) ? '' : 'e') + '</span>' +
          '</div>';

    return '<div class="cs-card" data-slug="' + H.esc(c.slug || '') + '" data-access="' + (c.has_access ? '1' : '0') +
        '" style="background:#fff;border:1px solid #e5e7eb;border-radius:10px;overflow:hidden;cursor:pointer;position:relative;transition:transform .15s,box-shadow .15s" ' +
        'onmouseover="this.style.transform=\'translateY(-2px)\';this.style.boxShadow=\'0 4px 12px rgba(0,0,0,.08)\'" ' +
        'onmouseout="this.style.transform=\'\';this.style.boxShadow=\'\'">' +
            thumb + badges +
            '<div style="padding:10px 12px">' +
                '<div style="font-weight:600;font-size:14px;line-height:1.3;margin-bottom:4px">' + H.esc(c.title || '') + '</div>' +
                (c.sales_headline ? '<div style="font-size:11px;color:#6b7280;line-height:1.4">' + H.esc(H.truncate(c.sales_headline, 60)) + '</div>' : '') +
                foot +
            '</div>' +
        '</div>';
}

// v1.5: Bundle-Card. Klick -> /bundles/{slug}. Zeigt Kursanzahl + Preis.
function bundleCard(b) {
    var price = parseFloat(b.price) || 0;
    var count = 0;
    try { count = (JSON.parse(b.courses || '[]') || []).length; } catch (e) { count = 0; }

    var thumb = b.thumbnail_url
        ? '<div style="width:100%;aspect-ratio:16/9;background:transparent;display:flex;align-items:center;justify-content:center;overflow:hidden">' +
            '<img src="' + H.esc(b.thumbnail_url) + '" loading="lazy" style="width:100%;height:100%;object-fit:cover;display:block">' +
          '</div>'
        : '<div style="width:100%;aspect-ratio:16/9;background:linear-gradient(135deg,#f59e0b,#8b5cf6);display:flex;align-items:center;justify-content:center;font-size:34px">📦</div>';

    var badge = '<span style="position:absolute;top:8px;left:8px;background:#f59e0b;color:#fff;padding:3px 8px;border-radius:10px;font-size:10px;font-weight:600">📦 BUNDLE</span>';

    var priceStr = price > 0
        ? '<strong style="font-size:14px">' + price.toLocaleString('de-DE', { style: 'currency', currency: 'EUR' }) + '</strong>'
        : '<strong style="color:#00a884;font-size:13px">Kostenlos</strong>';

    var foot = '<div style="display:flex;justify-content:space-between;align-items:center;margin-top:8px">' +
        priceStr +
        '<span style="font-size:11px;color:#6b7280">' + count + ' Kurs' + (count == 1 ? '' : 'e') + '</span>' +
      '</div>';

    return '<div class="cs-bundle" data-slug="' + H.esc(b.slug || '') +
        '" style="background:#fff;border:1px solid #e5e7eb;border-radius:10px;overflow:hidden;cursor:pointer;position:relative;transition:transform .15s,box-shadow .15s" ' +
        'onmouseover="this.style.transform=\'translateY(-2px)\';this.style.boxShadow=\'0 4px 12px rgba(0,0,0,.08)\'" ' +
        'onmouseout="this.style.transform=\'\';this.style.boxShadow=\'\'">' +
            thumb + badge +
            '<div style="padding:10px 12px">' +
                '<div style="font-weight:600;font-size:14px;line-height:1.3;margin-bottom:4px">' + H.esc(b.title || '') + '</div>' +
                (b.description ? '<div style="font-size:11px;color:#6b7280;line-height:1.4">' + H.esc(H.truncate(b.description, 60)) + '</div>' : '') +
                foot +
            '</div>' +
        '</div>';
}

})();
