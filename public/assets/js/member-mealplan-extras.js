/**
 * member-mealplan-extras.js v1.0 (25.07.2026)
 *
 * Idee 5 + 6, rein additiv zum Wochenplan-Sheet (member-mealplan.js v1.3):
 *
 *  5) MAHLZEITEN-LOG: jede Mahlzeit im Plan bekommt einen "gegessen"-Haken.
 *     Getippt -> POST /recipes/log -> Tagessumme (kcal/E/KH/F) oben im Sheet.
 *     Eigene Tabelle meal_log — das Tagebuch (Streak-Logik) bleibt unberuehrt.
 *  6) PRAEFERENZEN: Ernaehrungsform + "vertrage/mag ich nicht"-Liste.
 *     GET/POST /recipes/prefs. Der Plan filtert passende Rezepte danach
 *     deterministisch, bevor die KI plant.
 *
 * Kein MutationObserver (Projekt-Regel): Interval-Scan mit WeakSet-Guard.
 * Mobile-first, 44px Touch-Targets, gl-Praefix-Klassen.
 */
(function(){
'use strict';

if (document.getElementById('gl-mpx-css')) return;
var css = document.createElement('style'); css.id = 'gl-mpx-css';
css.textContent =
 '.gl-mpx-pref{border:1px solid #e0e7ff;background:#eef2ff;border-radius:12px;padding:10px;margin-bottom:12px}'+
 '.gl-mpx-pref h4{margin:0 0 8px;font-size:13px;font-weight:800;color:#3730a3}'+
 '.gl-mpx-pref label{display:block;font-size:12px;font-weight:600;color:#374151;margin-bottom:8px}'+
 '.gl-mpx-pref select,.gl-mpx-pref input{width:100%;min-height:44px;margin-top:4px;border:1px solid #c7d2fe;border-radius:10px;padding:0 10px;font-size:14px;background:#fff;color:#111;font-family:inherit}'+
 '.gl-mpx-save{width:100%;min-height:44px;border:none;border-radius:10px;background:#4338ca;color:#fff;font-weight:700;font-size:13px;cursor:pointer;-webkit-tap-highlight-color:transparent}'+
 '.gl-mpx-today{border:1px solid #bbf7d0;background:#f0fdf4;border-radius:12px;padding:9px 11px;margin-bottom:12px;font-size:12px;color:#065f46;line-height:1.5;display:none}'+
 '.gl-mpx-today.gl-on{display:block}'+
 '.gl-mpx-today b{color:#047857}'+
 '.gl-mpx-eat{flex-shrink:0;min-width:44px;min-height:34px;border-radius:8px;border:1px solid #86efac;background:#fff;color:#059669;font-size:13px;font-weight:700;cursor:pointer;-webkit-tap-highlight-color:transparent}'+
 '.gl-mpx-eat.gl-done{background:#059669;color:#fff;border-color:#059669}';
document.head.appendChild(css);

var _sheets = new WeakSet();
var _meals  = new WeakSet();
var _today  = null;   // zuletzt geladene Tagesdaten

function api(method, path, body){
    if (typeof API !== 'undefined' && API && API[method]) {
        return method === 'get' ? API.get(path) : API.post(path, body || {});
    }
    return Promise.reject(new Error('API nicht verfügbar'));
}
function esc(s){ return String(s == null ? '' : s).replace(/[<>&"]/g, function(c){ return {'<':'&lt;','>':'&gt;','&':'&amp;','"':'&quot;'}[c]; }); }
function toast(m, err){
    if (typeof Toast === 'undefined') return;
    if (err && Toast.error) Toast.error(m); else if (Toast.success) Toast.success(m);
}

/* ── Tagessumme ───────────────────────────────────────────────── */
function paintToday(sheet, data){
    if (!data) return;
    _today = data;
    var box = sheet.querySelector('.gl-mpx-today');
    if (!box) return;
    var t = data.totals || {};
    var n = (data.items || []).length;
    if (!n) { box.classList.remove('gl-on'); box.innerHTML = ''; return; }
    box.innerHTML = '<b>Heute gegessen (' + n + '):</b> ' + (t.kcal || 0) + ' kcal · '
        + (t.protein || 0) + ' g Eiweiß · ' + (t.carbs || 0) + ' g KH · ' + (t.fat || 0) + ' g Fett';
    box.classList.add('gl-on');
    refreshEatButtons(sheet);
}

function isLogged(rid, slot){
    if (!_today || !_today.items) return false;
    for (var i = 0; i < _today.items.length; i++) {
        var it = _today.items[i];
        if (parseInt(it.recipe_id, 10) === rid && String(it.slot) === String(slot)) return true;
    }
    return false;
}

function refreshEatButtons(sheet){
    sheet.querySelectorAll('.gl-mp-meal').forEach(function(row){
        var btn = row.querySelector('.gl-mpx-eat');
        if (!btn) return;
        var on = isLogged(parseInt(row.getAttribute('data-rid'), 10) || 0, row.getAttribute('data-slot') || '');
        btn.classList.toggle('gl-done', on);
        btn.textContent = on ? '✓' : '+';
        btn.setAttribute('aria-label', on ? 'Als nicht gegessen markieren' : 'Als gegessen markieren');
    });
}

/* ── Praeferenzen ─────────────────────────────────────────────── */
function mountPrefs(sheet){
    var anchor = sheet.querySelector('.gl-mp-row');
    if (!anchor) return;

    var wrap = document.createElement('div');
    wrap.className = 'gl-mpx-pref';
    wrap.innerHTML =
        '<h4>🍽️ Deine Ernährung</h4>'+
        '<label>Ernährungsform<select class="gl-mpx-diet"><option value="standard">Keine Einschränkung</option></select></label>'+
        '<label>Das mag ich nicht / vertrage ich nicht<input type="text" class="gl-mpx-avoid" placeholder="z.B. Pilze, Nüsse, Fisch"></label>'+
        '<button type="button" class="gl-mpx-save">Speichern</button>';
    anchor.parentNode.insertBefore(wrap, anchor);

    var todayBox = document.createElement('div');
    todayBox.className = 'gl-mpx-today';
    anchor.parentNode.insertBefore(todayBox, anchor);

    var sel = wrap.querySelector('.gl-mpx-diet');
    var inp = wrap.querySelector('.gl-mpx-avoid');

    api('get', '/recipes/prefs').then(function(p){
        if (!p) return;
        if (p.diets) {
            sel.innerHTML = Object.keys(p.diets).map(function(k){
                return '<option value="' + esc(k) + '">' + esc(p.diets[k]) + '</option>';
            }).join('');
        }
        sel.value = p.diet || 'standard';
        inp.value = p.avoid || '';
    }).catch(function(){});

    wrap.querySelector('.gl-mpx-save').addEventListener('click', function(){
        var btn = wrap.querySelector('.gl-mpx-save');
        btn.disabled = true; btn.textContent = 'Speichert …';
        api('post', '/recipes/prefs', { diet: sel.value, avoid: inp.value })
            .then(function(){ toast('✓ Gespeichert — der nächste Plan berücksichtigt das.'); })
            .catch(function(){ toast('Speichern fehlgeschlagen.', true); })
            .then(function(){ btn.disabled = false; btn.textContent = 'Speichern'; });
    });

    api('get', '/recipes/log').then(function(d){ paintToday(sheet, d); }).catch(function(){});
}

/* ── "gegessen"-Haken an jede Mahlzeit ────────────────────────── */
function mountEat(sheet, row){
    var rid = parseInt(row.getAttribute('data-rid'), 10) || 0;
    if (rid < 1) return;
    var slot = row.getAttribute('data-slot') || 'Mahlzeit';

    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'gl-mpx-eat';
    btn.textContent = isLogged(rid, slot) ? '✓' : '+';
    if (isLogged(rid, slot)) btn.classList.add('gl-done');

    btn.addEventListener('click', function(){
        var on = !btn.classList.contains('gl-done');
        btn.disabled = true;
        api('post', '/recipes/log', { recipe_id: rid, slot: slot, on: on })
            .then(function(d){
                btn.disabled = false;
                paintToday(sheet, d);
                if (on) toast('✓ Als gegessen gespeichert');
            })
            .catch(function(){
                btn.disabled = false;
                toast('Konnte nicht gespeichert werden.', true);
            });
    });
    row.appendChild(btn);
}

function scan(){
    document.querySelectorAll('.gl-mp-sheet').forEach(function(sheet){
        if (!_sheets.has(sheet)) {
            _sheets.add(sheet);
            try { mountPrefs(sheet); } catch (e) { console.warn('[gl-mpx] prefs', e); }
        }
        sheet.querySelectorAll('.gl-mp-meal').forEach(function(row){
            if (_meals.has(row)) return;
            _meals.add(row);
            try { mountEat(sheet, row); } catch (e) { console.warn('[gl-mpx] eat', e); }
        });
    });
}

setInterval(scan, 1200);

console.log('[gl-mealplan-extras] v1.0 ready');
})();
