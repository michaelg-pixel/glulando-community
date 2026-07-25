/**
 * member-mealplan.js v1.3 (25.07.2026)
 * v1.3: Mahlzeiten-Zeilen tragen jetzt data-rid + data-slot. Damit kann
 *       member-mealplan-extras.js den "gegessen"-Haken additiv anhaengen,
 *       ohne dass diese Datei weiter waechst.
 * v1.2: + Einkaufsliste nach Supermarkt-Abteilung gruppiert, + Meal-Prep-Box.
 * v1.1: + SuperAdmin-Box im Sheet (Modus kostenlos/Punkte + Punktepreis).
 * v1.0: Phase 2 Tagesrezept — KI-Wochenplan aus den gesammelten Rezepten.
 * Haengt sich additiv an das Rezept-Widget (.gl-recipe-box) und oeffnet ein
 * Overlay: Portionen + kcal-Ziel waehlen -> POST /mealplan/generate ->
 * 7-Tage-Plan + kumulierte Einkaufsliste (teilen/kopieren).
 * Backend: MealPlanController. Kein MutationObserver (Projektregel).
 * Mobile-first, 44px Touch-Targets, gl-Praefix-Klassen.
 */
(function(){
'use strict';

if (document.getElementById('gl-mp-css')) return;
var css = document.createElement('style'); css.id = 'gl-mp-css';
css.textContent =
 '.gl-mp-open{width:100%;min-height:44px;margin-top:8px;border-radius:10px;border:1px dashed #059669;background:#fff;color:#047857;font-weight:700;font-size:13px;cursor:pointer;-webkit-tap-highlight-color:transparent}'+
 '.gl-mp-ov{position:fixed;inset:0;z-index:9999;background:rgba(0,0,0,.5);display:flex;align-items:flex-end;justify-content:center}'+
 '.gl-mp-sheet{background:#fff;width:100%;max-width:680px;max-height:92vh;overflow-y:auto;border-radius:16px 16px 0 0;padding:16px;color:#111;-webkit-overflow-scrolling:touch}'+
 '.gl-mp-top{display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:10px}'+
 '.gl-mp-top h3{margin:0;font-size:16px;font-weight:800}'+
 '.gl-mp-x{width:44px;height:44px;border:none;background:#f3f4f6;border-radius:10px;font-size:20px;cursor:pointer}'+
 '.gl-mp-row{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px}'+
 '.gl-mp-row label{flex:1;min-width:130px;font-size:12px;color:#374151;font-weight:600}'+
 '.gl-mp-row select,.gl-mp-row input{width:100%;min-height:44px;margin-top:4px;border:1px solid #d1d5db;border-radius:10px;padding:0 10px;font-size:14px;background:#fff;color:#111}'+
 '.gl-mp-info{font-size:12px;color:#6b7280;margin-bottom:10px;line-height:1.5}'+
 '.gl-mp-adm{border:1px solid #fde68a;background:#fffbeb;border-radius:12px;padding:10px;margin-bottom:12px}'+
 '.gl-mp-adm h4{margin:0 0 8px;font-size:13px;font-weight:800;color:#92400e}'+
 '.gl-mp-save{width:100%;min-height:44px;border:none;border-radius:10px;background:#b45309;color:#fff;font-weight:700;font-size:13px;cursor:pointer}'+
 '.gl-mp-go{width:100%;min-height:48px;border:none;border-radius:12px;background:#059669;color:#fff;font-weight:800;font-size:14px;cursor:pointer}'+
 '.gl-mp-go:disabled{opacity:.5}'+
 '.gl-mp-day{border:1px solid #d1fae5;background:#f0fdf4;border-radius:12px;padding:10px;margin-top:8px}'+
 '.gl-mp-day h4{margin:0 0 6px;font-size:14px;font-weight:800;color:#065f46}'+
 '.gl-mp-meal{display:flex;justify-content:space-between;align-items:center;gap:8px;font-size:13px;padding:4px 0;border-bottom:1px solid #dcfce7}'+
 '.gl-mp-meal:last-child{border-bottom:none}'+
 '.gl-mp-slot{color:#059669;font-weight:700;flex:0 0 90px}'+
 '.gl-mp-sum{margin-top:6px;font-size:11px;color:#047857;font-weight:700}'+
 '.gl-mp-prep{margin-top:14px;border:1px solid #fed7aa;background:#fff7ed;border-radius:12px;padding:10px}'+
 '.gl-mp-prep h4{margin:0 0 8px;font-size:14px;font-weight:800;color:#9a3412}'+
 '.gl-mp-shop{margin-top:14px;border:1px solid #d1fae5;border-radius:12px;padding:10px}'+
 '.gl-mp-shop h4{margin:0 0 8px;font-size:14px;font-weight:800}'+
 '.gl-mp-cat{margin-top:8px;font-size:11px;font-weight:800;color:#059669;text-transform:uppercase;letter-spacing:.03em}'+
 '.gl-mp-item{display:flex;gap:8px;font-size:13px;padding:4px 0;border-bottom:1px solid #f3f4f6}'+
 '.gl-mp-amt{font-weight:700;color:#059669;flex:0 0 80px}'+
 '.gl-mp-acts{display:flex;gap:8px;margin-top:12px}'+
 '.gl-mp-btn{flex:1;min-height:44px;border-radius:10px;border:1px solid #86efac;background:#fff;color:#047857;font-weight:700;font-size:13px;cursor:pointer}'+
 '@media(min-width:700px){.gl-mp-ov{align-items:center}.gl-mp-sheet{border-radius:16px}}';
document.head.appendChild(css);

var _seen = new WeakSet();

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
function num(v){ var r = Math.round(v * 10) / 10; return String(r).replace('.', ','); }

/* Backend liefert die Liste bereits nach Abteilung sortiert -> Reihenfolge halten. */
function groupShop(list){
    var order = [], map = {};
    (list || []).forEach(function(i){
        var c = i.cat || 'Sonstiges';
        if (!map[c]) { map[c] = []; order.push(c); }
        map[c].push(i);
    });
    return order.map(function(c){ return { cat: c, items: map[c] }; });
}

function planText(plan){
    var l = [plan.title, ''];
    (plan.days || []).forEach(function(d){
        l.push(d.day + ':');
        (d.meals || []).forEach(function(m){ l.push('  ' + m.slot + ': ' + m.title); });
        if (d.totals && d.totals.kcal) l.push('  = ca. ' + d.totals.kcal + ' kcal');
        l.push('');
    });
    if (plan.prep && plan.prep.length) {
        l.push('Meal-Prep (einmal kochen, mehrfach essen):');
        plan.prep.forEach(function(p){ l.push('- ' + p.title + ' → ' + (p.days || []).join(', ')); });
        l.push('');
    }
    if (plan.shopping && plan.shopping.length) {
        l.push('Einkaufsliste (' + plan.portions + ' Portionen):');
        groupShop(plan.shopping).forEach(function(g){
            l.push(g.cat + ':');
            g.items.forEach(function(i){ l.push('- ' + num(i.amount) + ' ' + (i.unit ? i.unit + ' ' : '') + i.name); });
        });
    }
    if (plan.tipp) { l.push('', 'Tipp: ' + plan.tipp); }
    return l.join('\n');
}

function renderPlan(plan){
    var h = '';
    (plan.days || []).forEach(function(d){
        h += '<div class="gl-mp-day"><h4>' + esc(d.day) + '</h4>';
        (d.meals || []).forEach(function(m){
            h += '<div class="gl-mp-meal" data-rid="' + (parseInt(m.id, 10) || 0) + '" data-slot="' + esc(m.slot) + '">'+
                 '<span class="gl-mp-slot">' + esc(m.slot) + '</span><span>' + esc(m.title) + '</span></div>';
        });
        if (d.totals && d.totals.kcal) {
            h += '<div class="gl-mp-sum">ca. ' + d.totals.kcal + ' kcal · ' + d.totals.protein + ' g Eiweiß · '
               + d.totals.carbs + ' g KH · ' + d.totals.fat + ' g Fett (pro Portion)</div>';
        }
        h += '</div>';
    });
    if (plan.prep && plan.prep.length) {
        h += '<div class="gl-mp-prep"><h4>👩‍🍳 Meal-Prep: einmal kochen, mehrfach essen</h4>';
        plan.prep.forEach(function(p){
            h += '<div class="gl-mp-item"><span>' + esc(p.title) + '</span>'+
                 '<span style="color:#9a3412;font-weight:600;">' + esc((p.days || []).join(', ')) + '</span></div>';
        });
        h += '</div>';
    }
    if (plan.shopping && plan.shopping.length) {
        h += '<div class="gl-mp-shop"><h4>🛒 Einkaufsliste (' + plan.portions + ' Portionen)</h4>';
        groupShop(plan.shopping).forEach(function(g){
            h += '<div class="gl-mp-cat">' + esc(g.cat) + '</div>';
            g.items.forEach(function(i){
                h += '<div class="gl-mp-item"><span class="gl-mp-amt">' + num(i.amount) + ' ' + esc(i.unit) + '</span><span>' + esc(i.name) + '</span></div>';
            });
        });
        h += '</div>';
    }
    if (plan.tipp) h += '<div class="gl-mp-info" style="margin-top:10px;">💡 ' + esc(plan.tipp) + '</div>';
    h += '<div class="gl-mp-acts"><button type="button" class="gl-mp-btn gl-mp-share">📤 Teilen</button>'+
         '<button type="button" class="gl-mp-btn gl-mp-copy">📋 Kopieren</button></div>';
    return h;
}

/* v1.1: Einstellungen — nur SuperAdmin. */
function renderAdmin(box, c, onSaved){
    box.innerHTML =
        '<div class="gl-mp-adm"><h4>⚙️ Einstellung (nur du)</h4>'+
            '<div class="gl-mp-row">'+
                '<label>Zugang<select class="gl-mp-acc">'+
                    '<option value="free">kostenlos</option>'+
                    '<option value="points">gegen Punkte</option>'+
                '</select></label>'+
                '<label>Punktepreis<input type="number" class="gl-mp-cost" min="1" step="10" value="'+ (c.points_cost || 100) +'"></label>'+
            '</div>'+
            '<button type="button" class="gl-mp-save">Speichern</button>'+
        '</div>';
    box.querySelector('.gl-mp-acc').value = c.access || 'free';
    box.querySelector('.gl-mp-save').addEventListener('click', function(){
        var btn = box.querySelector('.gl-mp-save');
        btn.disabled = true; btn.textContent = 'Speichert …';
        api('post', '/mealplan/settings', {
            access: box.querySelector('.gl-mp-acc').value,
            points_cost: parseInt(box.querySelector('.gl-mp-cost').value, 10) || 100
        }).then(function(d){
            btn.disabled = false; btn.textContent = 'Speichern';
            toast('✓ Gespeichert');
            if (d && onSaved) onSaved(d);
        }).catch(function(){
            btn.disabled = false; btn.textContent = 'Speichern';
            toast('Speichern fehlgeschlagen.', true);
        });
    });
}

function openSheet(){
    var ov = document.createElement('div');
    ov.className = 'gl-mp-ov';
    ov.innerHTML =
        '<div class="gl-mp-sheet">'+
            '<div class="gl-mp-top"><h3>🥗 Wochenplan aus unseren Rezepten</h3>'+
            '<button type="button" class="gl-mp-x" aria-label="Schließen">×</button></div>'+
            '<div class="gl-mp-admin"></div>'+
            '<div class="gl-mp-row">'+
                '<label>Portionen<select class="gl-mp-p">'+
                    '<option value="1">1</option><option value="2" selected>2</option>'+
                    '<option value="3">3</option><option value="4">4</option><option value="6">6</option>'+
                '</select></label>'+
                '<label>kcal-Ziel pro Tag<select class="gl-mp-k">'+
                    '<option value="0">egal</option><option value="1200">ca. 1200</option>'+
                    '<option value="1500">ca. 1500</option><option value="1800">ca. 1800</option>'+
                    '<option value="2000">ca. 2000</option>'+
                '</select></label>'+
            '</div>'+
            '<div class="gl-mp-info gl-mp-status">Lade …</div>'+
            '<button type="button" class="gl-mp-go" disabled>Plan erstellen</button>'+
            '<div class="gl-mp-result"></div>'+
        '</div>';
    document.body.appendChild(ov);

    var sheet  = ov.querySelector('.gl-mp-sheet');
    var admBox = ov.querySelector('.gl-mp-admin');
    var status = ov.querySelector('.gl-mp-status');
    var go     = ov.querySelector('.gl-mp-go');
    var result = ov.querySelector('.gl-mp-result');

    function close(){ ov.remove(); }
    ov.querySelector('.gl-mp-x').addEventListener('click', close);
    ov.addEventListener('click', function(e){ if (e.target === ov) close(); });

    function showStatus(c){
        var t = c.recipe_count + ' Rezepte gesammelt. ';
        if (c.recipe_count < c.min_recipes) {
            t += 'Ab ' + c.min_recipes + ' Rezepten kann die KI einen Wochenplan bauen.';
        } else if (c.access === 'points') {
            t += 'Kosten: ' + c.points_cost + ' Punkte (du hast ' + c.balance + ').';
        } else {
            t += 'Für dich kostenlos.';
        }
        status.textContent = t;
        go.disabled = !c.can_generate;
    }

    api('get', '/mealplan/config').then(function(c){
        if (!c) { status.textContent = 'Konfiguration nicht verfügbar.'; return; }
        showStatus(c);
        if (c.is_superadmin) {
            renderAdmin(admBox, c, function(d){
                c.access = d.access; c.points_cost = d.points_cost;
                c.can_generate = c.recipe_count >= c.min_recipes && (c.access !== 'points' || c.balance >= c.points_cost);
                showStatus(c);
            });
        }
    }).catch(function(){ status.textContent = 'Konfiguration konnte nicht geladen werden.'; });

    go.addEventListener('click', function(){
        go.disabled = true; go.textContent = 'KI plant deine Woche …';
        result.innerHTML = '';
        api('post', '/mealplan/generate', {
            portions: parseInt(sheet.querySelector('.gl-mp-p').value, 10) || 2,
            kcal_target: parseInt(sheet.querySelector('.gl-mp-k').value, 10) || 0
        }).then(function(d){
            go.textContent = 'Neuen Plan erstellen'; go.disabled = false;
            if (!d || !d.plan) { toast('Plan konnte nicht erstellt werden.', true); return; }
            result.innerHTML = renderPlan(d.plan);
            if (d.points_spent) status.textContent = d.points_spent + ' Punkte eingelöst. Neues Guthaben: ' + d.balance + '.';
            var txt = planText(d.plan);
            result.querySelector('.gl-mp-copy').addEventListener('click', function(){
                if (navigator.clipboard) navigator.clipboard.writeText(txt).then(function(){ toast('✓ Kopiert'); });
            });
            result.querySelector('.gl-mp-share').addEventListener('click', function(){
                if (navigator.share) navigator.share({ title: d.plan.title, text: txt }).catch(function(){});
                else if (navigator.clipboard) navigator.clipboard.writeText(txt).then(function(){ toast('✓ Kopiert'); });
            });
            result.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }).catch(function(e){
            go.textContent = 'Plan erstellen'; go.disabled = false;
            toast((e && e.message) || 'Plan konnte nicht erstellt werden.', true);
        });
    });
}

/* Button additiv unter jedes Rezept-Widget haengen. */
function scan(){
    document.querySelectorAll('.gl-recipe-box').forEach(function(box){
        if (_seen.has(box)) return;
        _seen.add(box);
        if (box.querySelector('.gl-mp-open')) return;
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'gl-mp-open';
        b.textContent = '🥗 Wochenplan aus allen Rezepten';
        b.addEventListener('click', openSheet);
        box.appendChild(b);
    });
}

setTimeout(scan, 1500);
setTimeout(scan, 3000);
setInterval(scan, 4000);

console.log('[gl-mealplan] v1.3 ready');
})();
