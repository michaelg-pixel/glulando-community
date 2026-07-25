/**
 * community-recipe-widget-patch.js v1.4 (25.07.2026)
 * v1.4: + TEILEN MIT BILD: das Rezept-Foto wird als Datei mitgeteilt
 *       (navigator.share files-API, WhatsApp/Signal/Mail). Fallback:
 *       Text-Share, dann Zwischenablage.
 *       + PROMO-LINK: an den Share-Text wird der persoenliche Einladungs-
 *       link des Mitglieds gehaengt (GET /referral/my, einmalig gecacht,
 *       nur wenn das Empfehlungsprogramm aktiv ist).
 * v1.3: + Naehrwerte (kcal/Eiweiss/KH/Fett) gesamt + pro Portion,
 *       + Symbolbild-Hinweis unter dem Bild, + Einkaufsliste teilen.
 *       HINWEIS: Eiweiss/KH/Fett erscheinen nur, wenn der Post die Zeile
 *       "Nährwerte pro Portion: ..." enthaelt (DailyRecipePostService ab
 *       v1.4). Aeltere Rezept-Posts zeigen weiterhin nur kcal.
 * v1.2: BUGFIX Parsing — card.innerText statt textContent (Umbrueche).
 * v1.1: MutationObserver entfernt (Projekt-Regel). Interval-Scan mit WeakSet.
 * v1.0: Portionsrechner fuer Tagesrezept-Posts (DailyRecipePostService).
 * Rein client-seitig, kein Backend-Endpoint noetig. Mobile-first, 44px
 * Touch-Targets, gl-Praefix-Klassen, rein additiv.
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
 '.gl-recipe-nut{margin-top:10px;padding:8px;background:#fff;border:1px solid #d1fae5;border-radius:8px;font-size:12px;color:#065f46;line-height:1.5}'+
 '.gl-recipe-nut b{color:#047857}'+
 '.gl-recipe-nut span{display:block}'+
 '.gl-recipe-hint{margin-top:6px;font-size:11px;color:#6b7280}'+
 '.gl-recipe-acts{display:flex;gap:8px;margin-top:10px}'+
 '.gl-recipe-copy{flex:1;min-height:44px;border-radius:10px;border:none;background:#059669;color:#fff;font-weight:700;font-size:13px;cursor:pointer;-webkit-tap-highlight-color:transparent}'+
 '.gl-recipe-copy:active{background:#047857}'+
 '.gl-recipe-copy.gl-sec{background:#fff;color:#059669;border:1px solid #86efac;flex:0 0 42%}'+
 '.gl-recipe-imghint{margin:6px 16px 0;font-size:11px;line-height:1.4;color:#6b7280}'+
 '@media(max-width:480px){.gl-recipe-box{margin:8px 8px;padding:10px}.gl-recipe-imghint{margin:6px 10px 0}}';
document.head.appendChild(css);

console.log('[gl-recipe] v1.4 loaded');

var _done = new WeakSet();
var HINT_TXT = 'Hinweis: KI-generiertes Symbolbild – die Darstellung kann vom Rezept abweichen.';

/* v1.4: Einladungslink einmalig laden und cachen (nur wenn Programm aktiv). */
var _ref = { loaded: false, link: null };
function getRefLink(cb){
    if (_ref.loaded) { cb(_ref.link); return; }
    try {
        if (typeof API !== 'undefined' && API && typeof API.get === 'function') {
            API.get('/referral/my').then(function(d){
                _ref.loaded = true;
                _ref.link = (d && d.enabled && d.referral_link) ? d.referral_link : null;
                cb(_ref.link);
            }).catch(function(){ _ref.loaded = true; cb(null); });
            return;
        }
    } catch(e){}
    _ref.loaded = true; cb(null);
}

function toNum(s){ return parseFloat(String(s).replace(',', '.')); }

function fmtAmt(v){
    if (!isFinite(v)) return '';
    var r = Math.round(v * 10) / 10;
    if (Math.abs(r - Math.round(r)) < 0.05) r = Math.round(r);
    return String(r).replace('.', ',');
}

/* Post-Text -> {title, base, ingredients, kcal, protein, carbs, fat} | null */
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

    var tm = text.match(/Tagesrezept:\s*(.+)/);
    function grab(re){ var g = text.match(re); return g ? parseInt(g[1], 10) : null; }
    return {
        title:   tm ? tm[1].trim().slice(0, 80) : 'Tagesrezept',
        base:    base,
        ingredients: ings,
        kcal:    grab(/Ca\.\s*(\d{2,4})\s*kcal\s*pro\s*Portion/i) || grab(/(\d{2,4})\s*kcal/i),
        protein: grab(/(\d{1,3})\s*g\s*Eiwei/i),
        carbs:   grab(/(\d{1,3})\s*g\s*Kohlenhydrat/i),
        fat:     grab(/(\d{1,3})\s*g\s*Fett/i)
    };
}

function escHtml(s){ return String(s).replace(/[<>&"]/g, function(c){ return {'<':'&lt;','>':'&gt;','&':'&amp;','"':'&quot;'}[c]; }); }

function nutHtml(r, portions){
    if (!r.kcal && !r.protein && !r.carbs && !r.fat) return '';
    function row(f, label){
        var p = [];
        if (r.kcal)    p.push(Math.round(r.kcal * f) + ' kcal');
        if (r.protein) p.push(Math.round(r.protein * f) + ' g Eiweiß');
        if (r.carbs)   p.push(Math.round(r.carbs * f) + ' g Kohlenhydrate');
        if (r.fat)     p.push(Math.round(r.fat * f) + ' g Fett');
        return '<span><b>' + label + ':</b> ' + p.join(' · ') + '</span>';
    }
    return '<div class="gl-recipe-nut">' +
        row(portions, 'Gesamt (' + portions + ' ' + (portions === 1 ? 'Portion' : 'Portionen') + ')') +
        row(1, 'Pro Portion') + '</div>';
}

/* Das grosse Post-Bild finden (Avatare ausgeschlossen). */
function findImg(card){
    var imgs = card.querySelectorAll('img');
    for (var i = 0; i < imgs.length; i++){
        var im = imgs[i];
        if (im.closest && im.closest('[class*="avatar"],[class*="Avatar"]')) continue;
        if (im.offsetWidth < 140) continue;
        return im;
    }
    return null;
}

function addImgHint(card){
    if (card.querySelector('.gl-recipe-imghint')) return true;
    var target = findImg(card);
    if (!target || !target.parentNode) return false;
    var n = document.createElement('div');
    n.className = 'gl-recipe-imghint';
    n.textContent = HINT_TXT;
    target.parentNode.insertBefore(n, target.nextSibling);
    return true;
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
        '<div class="gl-recipe-nutwrap"></div>'+
        '<div class="gl-recipe-hint">Zutatenmengen und Nährwerte passen sich automatisch an.</div>'+
        '<div class="gl-recipe-acts">'+
            '<button type="button" class="gl-recipe-copy gl-share">📤 Rezept teilen</button>'+
            '<button type="button" class="gl-recipe-copy gl-sec gl-copy">📋 Kopieren</button>'+
        '</div>';

    var countEl = box.querySelector('.gl-recipe-count');
    var listEl  = box.querySelector('.gl-recipe-list');
    var nutEl   = box.querySelector('.gl-recipe-nutwrap');
    var minus   = box.querySelector('[data-d="-1"]');

    function draw(){
        countEl.textContent = portions + (portions === 1 ? ' Portion' : ' Portionen');
        minus.disabled = portions <= 1;
        var f = portions / recipe.base;
        var changed = portions !== recipe.base;
        listEl.classList.toggle('gl-open', changed);
        nutEl.innerHTML = nutHtml(recipe, portions);
        if (!changed) { listEl.innerHTML = ''; return; }
        listEl.innerHTML = recipe.ingredients.map(function(i){
            return '<div class="gl-recipe-ing"><span class="gl-recipe-amt">'+fmtAmt(i.num * f)+'</span><span>'+escHtml(i.rest)+'</span></div>';
        }).join('');
    }

    box.querySelectorAll('.gl-recipe-btn').forEach(function(b){
        b.addEventListener('click', function(){
            portions = Math.min(12, Math.max(1, portions + parseInt(b.dataset.d, 10)));
            draw();
        });
    });

    /* Einkaufsliste + Naehrwerte als Text */
    function listText(){
        var f = portions / recipe.base;
        var lines = [recipe.title, '', 'Einkaufsliste (' + portions + ' Portionen):'];
        recipe.ingredients.forEach(function(i){ lines.push('- ' + fmtAmt(i.num * f) + ' ' + i.rest); });
        if (recipe.kcal || recipe.protein) {
            var n = [];
            if (recipe.kcal)    n.push(Math.round(recipe.kcal * portions) + ' kcal');
            if (recipe.protein) n.push(Math.round(recipe.protein * portions) + ' g Eiweiß');
            if (recipe.carbs)   n.push(Math.round(recipe.carbs * portions) + ' g Kohlenhydrate');
            if (recipe.fat)     n.push(Math.round(recipe.fat * portions) + ' g Fett');
            lines.push('', 'Gesamt: ' + n.join(' · '));
        }
        return lines.join('\n');
    }
    function toast(msg){ if (typeof Toast !== 'undefined' && Toast.success) Toast.success(msg); }

    function fallbackCopy(txt){
        var ta = document.createElement('textarea');
        ta.value = txt; ta.style.position = 'fixed'; ta.style.opacity = '0';
        document.body.appendChild(ta); ta.select();
        try { document.execCommand('copy'); } catch(e){}
        ta.remove();
    }
    function copyTxt(txt){
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(txt).then(function(){ toast('✓ Kopiert'); })
                .catch(function(){ fallbackCopy(txt); toast('✓ Kopiert'); });
        } else { fallbackCopy(txt); toast('✓ Kopiert'); }
    }

    /* v1.4: Bild als Datei mitteilen, sonst Text-Share, sonst Kopieren. */
    function shareAll(txt){
        var img = findImg(card);
        var src = img ? img.getAttribute('src') : null;
        function shareText(){
            if (navigator.share) navigator.share({ title: recipe.title, text: txt }).catch(function(){});
            else copyTxt(txt);
        }
        if (!src || !navigator.share || !navigator.canShare || typeof File === 'undefined') return shareText();
        fetch(src).then(function(r){ return r.blob(); }).then(function(b){
            var file = new File([b], 'rezept.jpg', { type: b.type || 'image/jpeg' });
            if (navigator.canShare({ files: [file] })) {
                navigator.share({ title: recipe.title, text: txt, files: [file] }).catch(function(){});
            } else { shareText(); }
        }).catch(shareText);
    }

    box.querySelector('.gl-copy').addEventListener('click', function(){
        getRefLink(function(link){
            copyTxt(listText() + (link ? '\n\nMehr Rezepte in unserer Community:\n' + link : ''));
        });
    });
    box.querySelector('.gl-share').addEventListener('click', function(){
        getRefLink(function(link){
            shareAll(listText() + (link ? '\n\nMehr Rezepte in unserer Community:\n' + link : ''));
        });
    });

    draw();

    var anchor = card.querySelector('.wfc-stats')
              || card.querySelector('.wa-meta')
              || card.querySelector('.cf-card-stats')
              || card.querySelector('.cf-card-actions')
              || card.querySelector('.post-actions');
    if (anchor && anchor.parentNode) anchor.parentNode.insertBefore(box, anchor);
    else card.appendChild(box);

    if (!addImgHint(card)) setTimeout(function(){ addImgHint(card); }, 1500);
}

function scan(){
    document.querySelectorAll('[data-post-id]').forEach(function(card){
        if (_done.has(card)) return;
        if (card.querySelector('.gl-recipe-box')) { _done.add(card); return; }
        var text = card.innerText || card.textContent || '';
        if (text.indexOf('Tagesrezept:') === -1) { _done.add(card); return; }
        var recipe = parseRecipe(text);
        _done.add(card);
        if (recipe) render(card, recipe);
    });
}

/* v1.1: Kein MutationObserver (Projekt-Regel). Interval-Scan ist durch das
   WeakSet-Guard billig: bereits geprueften Cards kostet der Lauf nichts. */
setTimeout(scan, 800);
setTimeout(scan, 2000);
setInterval(scan, 3000);

console.log('[gl-recipe] v1.4 ready');
})();
