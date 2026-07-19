/**
 * community-recipe-widget-patch.js v1.0 (19.07.2026)
 * Portionsrechner fuer Tagesrezept-Posts (DailyRecipePostService).
 * Rein client-seitig: parst das feste Rezept-Format aus dem Post-Text
 * ("Zutaten (für X Portionen):" + "- <Zahl> ..."-Zeilen + "Ca. XXX kcal
 * pro Portion") — KEIN Backend-Endpoint, funktioniert auch rueckwirkend.
 * Widget: Portions-Stepper (− / +), live skalierte Zutatenliste, skalierte
 * kcal-Angabe, "Einkaufsliste kopieren". Mobile-first, 44px Touch-Targets,
 * gl-Praefix-Klassen. Rein additiv — Original-Text bleibt unveraendert.
 */
(function(){
'use strict';

if (document.getElementById('gl-recipe-css')) return;
var css = document.createElement('style'); css.id = 'gl-recipe-css';
css.textContent =
 '.gl-recipe-box{margin:10px 16px;padding:12px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:12px;font-size:13px;color:#111}'+
 '.gl-recipe-head{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap}'+
 '.gl-recipe-title{font-weight:700;font-size:14px;display:flex;align-items:center;gap:6px}'+
 '.gl-recipe-stepper{display:flex;align-items:center;gap:6px}'+
 '.gl-recipe-btn{width:44px;height:44px;border-radius:10px;border:1px solid #86efac;background:#fff;font-size:20px;font-weight:700;color:#059669;cursor:pointer;display:flex;align-items:center;justify-content:center;-webkit-tap-highlight-color:transparent;transition:transform .1s}'+
 '.gl-recipe-btn:active{transform:scale(.94)}'+
 '.gl-recipe-btn:disabled{opacity:.35;cursor:default}'+
 '.gl-recipe-count{min-width:70px;text-align:center;font-weight:800;font-size:14px;color:#065f46}'+
 '.gl-recipe-list{margin-top:10px;display:none}'+
 '.gl-recipe-list.gl-open{display:block}'+
 '.gl-recipe-ing{padding:6px 8px;margin:3px 0;background:#fff;border:1px solid #d1fae5;border-radius:8px;display:flex;gap:8px}'+
 '.gl-recipe-amt{font-weight:700;color:#059669;white-space:nowrap;flex-shrink:0;min-width:64px}'+
 '.gl-recipe-kcal{margin-top:8px;font-size:12px;color:#065f46;font-weight:600}'+
 '.gl-recipe-hint{margin-top:6px;font-size:11px;color:#6b7280}'+
 '.gl-recipe-copy{margin-top:10px;width:100%;min-height:44px;border-radius:10px;border:none;background:#059669;color:#fff;font-weight:700;font-size:13px;cursor:pointer;-webkit-tap-highlight-color:transparent}'+
 '.gl-recipe-copy:active{background:#047857}'+
 '@media(max-width:480px){.gl-recipe-box{margin:8px 8px;padding:10px}}';
document.head.appendChild(css);

console.log('[gl-recipe] v1.0 loaded');

var _done = new WeakSet();

/* "0,5" / "1.5" / "200" -> float */
function toNum(s){ return parseFloat(String(s).replace(',', '.')); }

/* Skalierte Menge huebsch formatieren (deutsch, max. 1 Nachkommastelle) */
function fmtAmt(v){
    if (!isFinite(v)) return '';
    var r = Math.round(v * 10) / 10;
    if (Math.abs(r - Math.round(r)) < 0.05) r = Math.round(r);
    return String(r).replace('.', ',');
}

/* Post-Text -> {base, ingredients:[{num,rest}], kcal} | null */
function parseRecipe(text){
    if (text.indexOf('Tagesrezept:') === -1) return null;
    var m = text.match(/Zutaten\s*\((?:für|fuer)\s*(\d+)\s*Portion(?:en)?\)\s*:/i);
    if (!m) return null;
    var base = parseInt(m[1], 10) || 2;

    var after = text.slice(m.index + m[0].length);
    var stop = after.search(/So geht/i);
    if (stop > -1) after = after.slice(0, stop);

    var ings = [];
    after.split('\n').forEach(function(line){
        var im = line.match(/^\s*[-–•]\s*(\d+(?:[.,]\d+)?)\s+(.+)$/);
        if (im) ings.push({ num: toNum(im[1]), rest: im[2].trim() });
    });
    if (ings.length < 2) return null;

    var kcal = null;
    var km = text.match(/Ca\.\s*(\d{2,4})\s*kcal\s*pro\s*Portion/i);
    if (km) kcal = parseInt(km[1], 10);

    return { base: base, ingredients: ings, kcal: kcal };
}

function render(card, recipe){
    var box = document.createElement('div');
    box.className = 'gl-recipe-box';
    var portions = recipe.base;

    box.innerHTML =
        '<div class="gl-recipe-head">'+
            '<div class="gl-recipe-title">🍽️ Portionen anpassen</div>'+
            '<div class="gl-recipe-stepper">'+
                '<button type="button" class="gl-recipe-btn" data-d="-1" aria-label="Weniger Portionen">−</button>'+
                '<span class="gl-recipe-count"></span>'+
                '<button type="button" class="gl-recipe-btn" data-d="1" aria-label="Mehr Portionen">+</button>'+
            '</div>'+
        '</div>'+
        '<div class="gl-recipe-list"></div>'+
        '<div class="gl-recipe-hint">Zutatenmengen passen sich automatisch an.</div>'+
        '<button type="button" class="gl-recipe-copy">📋 Einkaufsliste kopieren</button>';

    var countEl = box.querySelector('.gl-recipe-count');
    var listEl  = box.querySelector('.gl-recipe-list');
    var hintEl  = box.querySelector('.gl-recipe-hint');
    var minus   = box.querySelector('[data-d="-1"]');

    function draw(){
        countEl.textContent = portions + (portions === 1 ? ' Portion' : ' Portionen');
        minus.disabled = portions <= 1;
        var f = portions / recipe.base;
        var changed = portions !== recipe.base;
        listEl.classList.toggle('gl-open', changed);
        hintEl.style.display = changed ? 'none' : '';
        if (!changed) return;
        var html = recipe.ingredients.map(function(i){
            return '<div class="gl-recipe-ing"><span class="gl-recipe-amt">'+fmtAmt(i.num * f)+'</span><span>'+escHtml(i.rest)+'</span></div>';
        }).join('');
        if (recipe.kcal) html += '<div class="gl-recipe-kcal">Gesamt ca. '+Math.round(recipe.kcal * portions)+' kcal ('+recipe.kcal+' kcal pro Portion)</div>';
        listEl.innerHTML = html;
    }

    function escHtml(s){ return String(s).replace(/[<>&"]/g, function(c){ return {'<':'&lt;','>':'&gt;','&':'&amp;','"':'&quot;'}[c]; }); }

    box.querySelectorAll('.gl-recipe-btn').forEach(function(b){
        b.addEventListener('click', function(){
            var next = portions + parseInt(b.dataset.d, 10);
            portions = Math.min(12, Math.max(1, next));
            draw();
        });
    });

    box.querySelector('.gl-recipe-copy').addEventListener('click', function(){
        var f = portions / recipe.base;
        var lines = ['Einkaufsliste ('+portions+' Portionen):'].concat(
            recipe.ingredients.map(function(i){ return '- ' + fmtAmt(i.num * f) + ' ' + i.rest; })
        );
        var txt = lines.join('\n');
        function ok(){ if (typeof Toast !== 'undefined') Toast.success('✓ Einkaufsliste kopiert'); }
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(txt).then(ok).catch(function(){ fallbackCopy(txt); ok(); });
        } else { fallbackCopy(txt); ok(); }
    });

    function fallbackCopy(txt){
        var ta = document.createElement('textarea');
        ta.value = txt; ta.style.position = 'fixed'; ta.style.opacity = '0';
        document.body.appendChild(ta); ta.select();
        try { document.execCommand('copy'); } catch(e){}
        ta.remove();
    }

    draw();

    // Anker-Reihenfolge wie community-poll-render v2.5
    var anchor = card.querySelector('.wfc-stats')
              || card.querySelector('.wa-meta')
              || card.querySelector('.cf-card-stats')
              || card.querySelector('.cf-card-actions')
              || card.querySelector('.post-actions');
    if (anchor && anchor.parentNode) anchor.parentNode.insertBefore(box, anchor);
    else card.appendChild(box);
}

function scan(){
    document.querySelectorAll('[data-post-id]').forEach(function(card){
        if (_done.has(card)) return;
        if (card.querySelector('.gl-recipe-box')) { _done.add(card); return; }
        var text = card.textContent || '';
        if (text.indexOf('Tagesrezept:') === -1) { _done.add(card); return; }
        var recipe = parseRecipe(text);
        _done.add(card);
        if (recipe) render(card, recipe);
    });
}

setTimeout(scan, 800);
setTimeout(scan, 2000);
setInterval(scan, 3000);

(function mountMO(){
    if (typeof MutationObserver === 'undefined') return;
    if (!document.body) { setTimeout(mountMO, 150); return; }
    var scheduled = false;
    var mo = new MutationObserver(function(muts){
        if (scheduled) return;
        for (var i = 0; i < muts.length; i++) {
            var nodes = muts[i].addedNodes;
            for (var j = 0; j < nodes.length; j++) {
                var n = nodes[j];
                if (n.nodeType !== 1) continue;
                if ((n.matches && n.matches('[data-post-id]')) ||
                    (n.querySelector && n.querySelector('[data-post-id]'))) {
                    scheduled = true;
                    setTimeout(function(){ scheduled = false; scan(); }, 150);
                    return;
                }
            }
        }
    });
    mo.observe(document.body, { childList: true, subtree: true });
})();

console.log('[gl-recipe] v1.0 ready');
})();
