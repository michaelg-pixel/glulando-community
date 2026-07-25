/**
 * member-mealplan-pdf.js v1.0 (25.07.2026)
 *
 * Idee 7/7: Wochenplan + Einkaufsliste als PDF. Nutzt das im Projekt
 * etablierte Muster (superadmin-testimonials-pdf-export-patch.js):
 * druckfertiges Fenster oeffnen -> window.print() -> "Als PDF speichern".
 * Keine PDF-Bibliothek, keine Serverlast, funktioniert auch mobil.
 *
 * Der Button laedt immer den zuletzt erstellten Plan (GET /mealplan/my ->
 * GET /mealplan/{id}) — dadurch funktioniert der Export auch, wenn das Sheet
 * frisch geoeffnet wurde, ohne dass member-mealplan.js angefasst werden muss.
 *
 * Kein MutationObserver (Projekt-Regel): Interval-Scan mit WeakSet-Guard.
 */
(function () {
'use strict';

if (document.getElementById('gl-mpp-css')) return;
var css = document.createElement('style'); css.id = 'gl-mpp-css';
css.textContent =
  '.gl-mpp-btn{width:100%;min-height:44px;margin-top:8px;border-radius:10px;border:1px solid #cbd5e1;background:#fff;color:#334155;font-weight:700;font-size:13px;cursor:pointer;-webkit-tap-highlight-color:transparent}'+
  '.gl-mpp-btn:disabled{opacity:.5}';
document.head.appendChild(css);

var _sheets = new WeakSet();

function api(method, path){
    if (typeof API !== 'undefined' && API && API[method]) return API[method](path);
    return Promise.reject(new Error('API nicht verfügbar'));
}
function toast(m, err){
    if (typeof Toast === 'undefined') return;
    if (err && Toast.error) Toast.error(m); else if (Toast.success) Toast.success(m);
}
function esc(s){
    return String(s == null ? '' : s).replace(/[&<>"']/g, function(c){
        return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
    });
}
function num(v){ var r = Math.round(v * 10) / 10; return String(r).replace('.', ','); }

function groupShop(list){
    var order = [], map = {};
    (list || []).forEach(function(i){
        var c = i.cat || 'Sonstiges';
        if (!map[c]) { map[c] = []; order.push(c); }
        map[c].push(i);
    });
    return order.map(function(c){ return { cat: c, items: map[c] }; });
}

function openPrint(plan){
    var w = window.open('', '_blank');
    if (!w) { toast('Popup blockiert. Bitte Popups erlauben.', true); return; }

    var days = (plan.days || []).map(function(d){
        var meals = (d.meals || []).map(function(m){
            return '<tr><td class="slot">' + esc(m.slot) + '</td><td>' + esc(m.title) + '</td>'+
                   '<td class="kcal">' + (m.kcal ? m.kcal + ' kcal' : '') + '</td></tr>';
        }).join('');
        var tot = (d.totals && d.totals.kcal)
            ? '<div class="tot">ca. ' + d.totals.kcal + ' kcal · ' + d.totals.protein + ' g Eiweiß · '
              + d.totals.carbs + ' g KH · ' + d.totals.fat + ' g Fett (pro Portion)</div>' : '';
        return '<div class="day"><h3>' + esc(d.day) + '</h3><table>' + meals + '</table>' + tot + '</div>';
    }).join('');

    var prep = (plan.prep && plan.prep.length)
        ? '<div class="box"><h2>Meal-Prep — einmal kochen, mehrfach essen</h2>' +
          plan.prep.map(function(p){
              return '<div class="line"><span>' + esc(p.title) + '</span><span class="muted">' + esc((p.days || []).join(', ')) + '</span></div>';
          }).join('') + '</div>'
        : '';

    var shop = (plan.shopping && plan.shopping.length)
        ? '<div class="box page"><h2>Einkaufsliste (' + (plan.portions || 2) + ' Portionen)</h2>' +
          groupShop(plan.shopping).map(function(g){
              return '<div class="cat">' + esc(g.cat) + '</div>' + g.items.map(function(i){
                  return '<div class="line"><span class="chk">☐</span><span class="amt">' + num(i.amount) + ' ' + esc(i.unit) +
                         '</span><span>' + esc(i.name) + '</span></div>';
              }).join('');
          }).join('') + '</div>'
        : '';

    var tipp = plan.tipp ? '<div class="tipp">Tipp: ' + esc(plan.tipp) + '</div>' : '';
    var dt = new Date().toLocaleDateString('de-DE');

    w.document.write('<!DOCTYPE html><html lang="de"><head><meta charset="utf-8">'+
      '<meta name="viewport" content="width=device-width,initial-scale=1">'+
      '<title>' + esc(plan.title || 'Wochenplan') + '</title><style>'+
      '*{box-sizing:border-box}'+
      'body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Arial,sans-serif;color:#0f172a;margin:0;padding:24px;background:#fff;font-size:12px;line-height:1.45}'+
      'h1{margin:0 0 2px;font-size:21px}'+
      '.meta{color:#64748b;font-size:11px;margin-bottom:18px;padding-bottom:12px;border-bottom:2px solid #059669}'+
      '.day{border:1px solid #d1fae5;border-radius:8px;padding:9px 11px;margin-bottom:9px;break-inside:avoid}'+
      '.day h3{margin:0 0 5px;font-size:13px;color:#065f46}'+
      'table{width:100%;border-collapse:collapse}'+
      'td{padding:3px 0;border-bottom:1px solid #f1f5f9;font-size:12px;vertical-align:top}'+
      'td.slot{width:100px;color:#059669;font-weight:700}'+
      'td.kcal{width:80px;text-align:right;color:#64748b}'+
      '.tot{margin-top:5px;font-size:10.5px;color:#047857;font-weight:700}'+
      '.box{margin-top:16px;border:1px solid #e2e8f0;border-radius:8px;padding:11px}'+
      '.box h2{margin:0 0 8px;font-size:14px}'+
      '.cat{margin-top:9px;font-size:10px;font-weight:800;color:#059669;text-transform:uppercase;letter-spacing:.4px}'+
      '.line{display:flex;gap:8px;padding:3px 0;border-bottom:1px solid #f8fafc;font-size:12px}'+
      '.chk{color:#94a3b8}'+
      '.amt{font-weight:700;color:#059669;min-width:78px}'+
      '.muted{color:#94a3b8;margin-left:auto}'+
      '.tipp{margin-top:14px;padding:9px 11px;background:#f0fdf4;border-radius:8px;font-size:12px;color:#065f46}'+
      '.foot{margin-top:18px;padding-top:10px;border-top:1px solid #e2e8f0;color:#94a3b8;font-size:10px}'+
      '.btn{position:fixed;top:14px;right:14px;padding:10px 16px;background:#059669;color:#fff;border:none;border-radius:8px;font-size:13px;font-weight:700;cursor:pointer}'+
      '@media print{.btn{display:none}body{padding:10px;font-size:11px}.page{break-before:page}@page{size:A4;margin:12mm}}'+
      '</style></head><body>'+
      '<button class="btn" onclick="window.print()">Drucken / Als PDF speichern</button>'+
      '<h1>' + esc(plan.title || 'Wochenplan') + '</h1>'+
      '<div class="meta">7-Tage-Ernährungsplan · ' + (plan.portions || 2) + ' Portionen · erstellt am ' + esc(dt) + '</div>'+
      days + prep + shop + tipp +
      '<div class="foot">Erstellt mit dem KI-Wochenplan deiner Community. Nährwerte sind Näherungswerte und ersetzen keine ärztliche oder ernährungstherapeutische Beratung.</div>'+
      '<scr' + 'ipt>setTimeout(function(){window.print();},500);</scr' + 'ipt>'+
      '</body></html>');
    w.document.close();
}

function exportLatest(btn){
    btn.disabled = true;
    var old = btn.textContent;
    btn.textContent = 'Lade Plan …';
    api('get', '/mealplan/my').then(function(d){
        var list = (d && d.plans) || [];
        if (!list.length) { toast('Du hast noch keinen Plan erstellt.', true); return null; }
        return api('get', '/mealplan/' + list[0].id);
    }).then(function(r){
        if (r && r.plan) openPrint(r.plan);
    }).catch(function(){
        toast('Plan konnte nicht geladen werden.', true);
    }).then(function(){
        btn.disabled = false; btn.textContent = old;
    });
}

function scan(){
    document.querySelectorAll('.gl-mp-sheet').forEach(function(sheet){
        if (_sheets.has(sheet)) return;
        _sheets.add(sheet);
        var go = sheet.querySelector('.gl-mp-go');
        if (!go || !go.parentNode) return;
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'gl-mpp-btn';
        b.textContent = '📄 Letzten Plan als PDF speichern';
        b.addEventListener('click', function(){ exportLatest(b); });
        go.parentNode.insertBefore(b, go.nextSibling);
    });
}

setInterval(scan, 1200);

console.log('[gl-mealplan-pdf] v1.0 ready');
})();
