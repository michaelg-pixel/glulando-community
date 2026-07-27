/* member-emoji-picker-v2.js v1.0 — Emoji-Bibliothek fuer den Composer.
   Bottom-Sheet (mobil-first), Kategorien, Suche, Favoriten (Long-Press) +
   "Zuletzt" via localStorage. Kein MutationObserver auf body -> setInterval.
   Ziel-Textareas: #wfc-ta, #wa-input, #wa-post-ta, #cf-post-ta */
(function () {
'use strict';

var LS_FAV = 'gl_emoji_fav';
var LS_REC = 'gl_emoji_recent';
var TA_IDS = ['wfc-ta', 'wa-input', 'wa-post-ta', 'cf-post-ta'];
var _ta = null, _sheet = null, _cat = 'fav', _q = '';

/* ── Daten (Komma-getrennt: ZWJ/Variation-Selector-sicher) ── */
var CATS = [
    ['fav', '\u2B50', 'Favoriten', ''],
    ['rec', '\uD83D\uDD58', 'Zuletzt', ''],
    ['smi', '\uD83D\uDE00', 'Smileys', '😀,😃,😄,😁,😆,😅,🤣,😂,🙂,🙃,😉,😊,😇,🥰,😍,🤩,😘,😗,😚,😙,😋,😛,😜,🤪,😝,🤗,🤭,🤫,🤔,🤨,😐,😑,😶,😏,😒,🙄,😬,😌,😔,😪,🤤,😴,😷,🤒,🤕,🤢,🤮,🥵,🥶,🥴,😵,🤯,🤠,🥳,😎,🤓,🧐,😕,😟,🙁,😮,😯,😲,😳,🥺,😦,😨,😰,😥,😢,😭,😱,😖,😞,😓,😩,😫,🥱,😤,😡,😠,🤬,😈,💀,🤡,👻,👽,🤖,😺,😻,🙀'],
    ['ges', '\uD83D\uDC4D', 'Gesten', '👍,👎,👌,✌️,🤞,🤟,🤘,🤙,👈,👉,👆,👇,☝️,✋,🤚,🖐️,🖖,👋,🤝,🙏,✍️,💅,🤳,💪,🦵,🦶,👂,👃,🧠,👀,👁️,👅,👄,🫶,👏,🙌,👐,🤲,🤜,🤛,✊,👊,🖕,🫰,🫵'],
    ['hrz', '\u2764\uFE0F', 'Herzen', '❤️,🧡,💛,💚,💙,💜,🖤,🤍,🤎,💔,❣️,💕,💞,💓,💗,💖,💘,💝,💟,♥️,💌,😍,🥰,😘,💋,🌹,🫀,✨,💫,⭐,🌟,💥,🔥,💯,🎉,🎊,🥂,🎁,💐,🌺'],
    ['tie', '\uD83D\uDC36', 'Tiere & Natur', '🐶,🐱,🐭,🐹,🐰,🦊,🐻,🐼,🐨,🐯,🦁,🐮,🐷,🐸,🐵,🙈,🙉,🙊,🐔,🐧,🐦,🐤,🦆,🦅,🦉,🦇,🐺,🐗,🐴,🦄,🐝,🦋,🐌,🐞,🐢,🐍,🐙,🦑,🦐,🐠,🐟,🐬,🐳,🦈,🐊,🐅,🦓,🦍,🐘,🦒,🐄,🐖,🐑,🐐,🦌,🐕,🐈,🐇,🐿️,🦔,🌵,🎄,🌲,🌳,🌴,🌱,🌿,☘️,🍀,🎍,🍃,🍂,🍁,🌾,💐,🌷,🌹,🌺,🌸,🌼,🌻,🌞,🌝,🌚,🌙,⭐,🌟,🌈,☁️,⛅,🌤️,🌧️,⛈️,❄️,⛄,💧,🌊'],
    ['ess', '\uD83C\uDF55', 'Essen', '🍏,🍎,🍐,🍊,🍋,🍌,🍉,🍇,🍓,🫐,🍈,🍒,🍑,🥭,🍍,🥥,🥝,🍅,🥑,🥦,🥬,🥒,🌶️,🌽,🥕,🧄,🧅,🥔,🍠,🥐,🥯,🍞,🥖,🧀,🥚,🍳,🧈,🥞,🧇,🥓,🍗,🍖,🌭,🍔,🍟,🍕,🥪,🌮,🌯,🥗,🥘,🍝,🍜,🍲,🍛,🍣,🍱,🥟,🍤,🍚,🍘,🍥,🥠,🍦,🍰,🎂,🧁,🥧,🍫,🍬,🍭,🍩,🍪,☕,🍵,🧃,🥤,🧋,🍺,🍻,🥂,🍷,🥃,🍸,🍹,🧉,🥛,🍽️,🍴,🥄'],
    ['akt', '\u26BD', 'Aktivität', '⚽,🏀,🏈,⚾,🥎,🎾,🏐,🏉,🥏,🎱,🏓,🏸,🥊,🥋,⛳,⛸️,🎣,🤿,🎽,🎿,🛷,🥌,🎯,🪀,🎮,🕹️,🎲,🧩,♟️,🎭,🎨,🧵,🎼,🎤,🎧,🎷,🎸,🎹,🎺,🎻,🥁,🏆,🥇,🥈,🥉,🏅,🎖️,🏃,🚴,🏋️,🧘,🤸,🏊,🚵,⛹️,🤺,🤾,🧗,🏇'],
    ['rei', '\u2708\uFE0F', 'Reise', '🚗,🚕,🚙,🚌,🚎,🏎️,🚓,🚑,🚒,🚐,🚚,🚛,🚜,🛴,🚲,🛵,🏍️,🚨,🚔,🚍,🚝,🚄,🚅,🚈,🚂,🚆,🚇,🚊,🚉,✈️,🛫,🛬,🛩️,💺,🚁,🚀,🛸,🚢,⛵,🛶,⚓,⛽,🚦,🚧,🗺️,🗿,🗽,🗼,🏰,🏯,🏟️,🎡,🎢,🎠,⛲,⛱️,🏖️,🏝️,🏜️,🌋,⛰️,🏔️,🗻,🏕️,⛺,🏠,🏡,🏘️,🏢,🏬,🏣,🏤,🏥,🏦,🏨,🏪,🏫,🏩,💒,🏛️,⛪,🕌,🕍,🛕,🌆,🌇,🌃,🌉,🌌'],
    ['obj', '\uD83D\uDCA1', 'Objekte', '⌚,📱,💻,⌨️,🖥️,🖨️,🖱️,💽,💾,💿,📀,📷,📸,📹,🎥,📽️,📺,📻,🎙️,⏰,⏱️,⏲️,🕰️,📡,🔋,🔌,💡,🔦,🕯️,🧯,🛢️,💸,💵,💴,💶,💷,💰,💳,💎,⚖️,🔧,🔨,⚒️,🛠️,⛏️,🔩,⚙️,🧰,🧲,🔫,💣,🧨,🔪,🛡️,⚰️,🏺,🔮,📿,💈,🔭,🔬,🕳️,💊,💉,🩹,🩺,🚪,🛏️,🛋️,🚽,🚿,🛁,🧴,🧷,🧹,🧺,🧻,🧼,🧽,🛒,📦,📫,📮,📝,📄,📃,📑,📊,📈,📉,🗂️,📅,📆,🗓️,📇,🗃️,🗄️,📋,📁,📂,🗞️,📰,📓,📔,📒,📕,📗,📘,📙,📚,📖,🔖,🏷️,💼,🎒,👓,🕶️,👔,👕,👖,🧣,🧤,🧥,👗,👙,👠,👟,🥾,👑,💍,👜,🎩'],
    ['sym', '\uD83D\uDD23', 'Symbole', '✅,☑️,✔️,❌,❎,➕,➖,➗,✖️,♾️,❗,❓,❕,❔,‼️,⁉️,💯,🔴,🟠,🟡,🟢,🔵,🟣,⚫,⚪,🟤,🔺,🔻,🔸,🔹,🔶,🔷,🔳,🔲,▶️,⏸️,⏹️,⏺️,⏭️,⏮️,⏩,⏪,🔀,🔁,🔂,🔼,🔽,⏫,⏬,➡️,⬅️,⬆️,⬇️,↗️,↘️,↙️,↖️,↕️,↔️,🔄,🔃,🔝,🔙,🔚,🔛,🔜,🆕,🆓,🆒,🆗,🆙,🆖,🔔,🔕,📢,📣,💬,💭,🗯️,♻️,⚠️,🚫,⛔,🔞,☢️,☣️,🔒,🔓,🔐,🔑,🗝️,🧿,🕐,©️,®️,™️'],
    ['fla', '\uD83C\uDFC1', 'Flaggen', '🏁,🚩,🎌,🏴,🏳️,🇩🇪,🇦🇹,🇨🇭,🇪🇺,🇺🇸,🇬🇧,🇫🇷,🇮🇹,🇪🇸,🇳🇱,🇧🇪,🇵🇱,🇵🇹,🇬🇷,🇸🇪,🇳🇴,🇩🇰,🇫🇮,🇨🇿,🇭🇺,🇷🇴,🇹🇷,🇷🇺,🇺🇦,🇨🇦,🇧🇷,🇲🇽,🇦🇷,🇦🇺,🇳🇿,🇯🇵,🇨🇳,🇰🇷,🇮🇳,🇹🇭,🇮🇩,🇿🇦,🇦🇪,🇮🇱,🇪🇬']
];

/* Suchbegriffe (deutsch) fuer haeufige Emojis */
var KW = {
    '😀':'lachen freude','😂':'lachen traenen lol','🤣':'lachen lol','😍':'liebe verliebt herz','🥰':'liebe verliebt',
    '😊':'freundlich lachen','😉':'zwinkern','😎':'cool sonnenbrille','🤔':'denken nachdenken','😢':'traurig weinen',
    '😭':'weinen traurig','😡':'wut sauer','🥳':'party feiern','😴':'schlafen muede','🙏':'danke beten bitte',
    '👍':'daumen gut ok like','👎':'daumen schlecht','👏':'klatschen applaus','💪':'kraft muskel stark','🙌':'jubel hoch',
    '👋':'winken hallo tschuess','🤝':'hand deal einig','✍️':'schreiben','👀':'augen schauen','❤️':'herz liebe',
    '🔥':'feuer hot geil','✨':'glitzer sterne','⭐':'stern favorit','🎉':'party feiern konfetti','🎊':'party konfetti',
    '💡':'idee licht lampe','🚀':'rakete start wachstum','🎯':'ziel target','💯':'hundert top perfekt','✅':'haken ok erledigt',
    '❌':'kreuz falsch nein','⚠️':'warnung achtung','🏆':'pokal gewinner sieg','🥇':'gold erster','📈':'wachstum chart hoch',
    '📉':'chart runter verlust','💰':'geld money','💳':'karte zahlen','📱':'handy smartphone','💻':'laptop computer',
    '📷':'foto kamera','🎥':'video film','🎤':'mikrofon podcast','📚':'buecher lernen','📝':'notiz schreiben',
    '📅':'kalender termin','⏰':'wecker zeit','☕':'kaffee','🍕':'pizza essen','🍎':'apfel obst','🥗':'salat gesund',
    '🥑':'avocado','🍓':'erdbeere','🍺':'bier','🍷':'wein','🥂':'anstossen feiern','💧':'wasser tropfen',
    '🏃':'laufen sport joggen','🧘':'yoga meditation entspannung','🏋️':'gym fitness training','🚴':'fahrrad radfahren',
    '🐶':'hund','🐱':'katze','🌹':'rose blume','🌻':'sonnenblume','🌸':'blume kirschbluete','🌈':'regenbogen',
    '☀️':'sonne','🌙':'mond nacht','🎁':'geschenk','💎':'diamant wertvoll','🔒':'schloss sicher','🔑':'schluessel',
    '📢':'ankuendigung laut','💬':'nachricht kommentar','🤖':'ki roboter ai','🇩🇪':'deutschland flagge'
};

/* ── Storage ── */
function lsGet(k) { try { return JSON.parse(localStorage.getItem(k) || '[]'); } catch (e) { return []; } }
function lsSet(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) {} }

function toggleFav(em) {
    var f = lsGet(LS_FAV), i = f.indexOf(em), added = false;
    if (i >= 0) f.splice(i, 1); else { f.unshift(em); added = true; }
    lsSet(LS_FAV, f.slice(0, 60));
    return added;
}
function pushRecent(em) {
    var r = lsGet(LS_REC).filter(function (x) { return x !== em; });
    r.unshift(em);
    lsSet(LS_REC, r.slice(0, 32));
}

/* ── CSS ── */
function css() {
    if (document.getElementById('gl-em-css')) return;
    var s = document.createElement('style');
    s.id = 'gl-em-css';
    s.textContent =
'.gl-em-ov{position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:99998;display:none}' +
'.gl-em-ov.on{display:block}' +
'.gl-em-sheet{position:fixed;left:0;right:0;bottom:0;z-index:99999;background:var(--bg-card,#1e2d3d);border-radius:16px 16px 0 0;box-shadow:0 -6px 24px rgba(0,0,0,.35);transform:translateY(100%);transition:transform .2s ease;max-width:560px;margin:0 auto;display:flex;flex-direction:column;max-height:52vh}' +
'.gl-em-sheet.on{transform:translateY(0)}' +
'.gl-em-hd{display:flex;align-items:center;gap:8px;padding:10px 12px 6px}' +
'.gl-em-hd input{flex:1;padding:9px 12px;border:1px solid var(--border,#33475b);border-radius:10px;background:var(--bg,#12202e);color:var(--text,#e7edf3);font-size:14px;font-family:inherit;box-sizing:border-box}' +
'.gl-em-x{background:none;border:none;color:var(--text-muted,#8fa3b6);font-size:22px;line-height:1;cursor:pointer;padding:4px 6px}' +
'.gl-em-tabs{display:flex;gap:4px;overflow-x:auto;padding:4px 10px 6px;-webkit-overflow-scrolling:touch}' +
'.gl-em-tabs::-webkit-scrollbar{display:none}' +
'.gl-em-tab{flex:0 0 auto;background:none;border:none;font-size:19px;line-height:1;padding:6px 8px;border-radius:9px;cursor:pointer;opacity:.55;-webkit-tap-highlight-color:transparent}' +
'.gl-em-tab.on{opacity:1;background:var(--bg-hover,rgba(255,255,255,.09))}' +
'.gl-em-grid{flex:1;overflow-y:auto;display:grid;grid-template-columns:repeat(8,1fr);gap:2px;padding:4px 10px 16px;-webkit-overflow-scrolling:touch}' +
'.gl-em-i{background:none;border:none;font-size:23px;line-height:1;height:40px;border-radius:9px;cursor:pointer;position:relative;-webkit-tap-highlight-color:transparent;user-select:none}' +
'.gl-em-i:active{background:var(--bg-hover,rgba(255,255,255,.12));transform:scale(.92)}' +
'.gl-em-i.fav:after{content:"\\2605";position:absolute;top:1px;right:2px;font-size:8px;color:#f5b301}' +
'.gl-em-empty{grid-column:1/-1;text-align:center;color:var(--text-muted,#8fa3b6);font-size:13px;padding:22px 8px;line-height:1.5}' +
'.gl-em-btn{background:#f3f4f6;border:none;border-radius:8px;padding:6px 12px;cursor:pointer;font-size:13px;display:inline-flex;align-items:center;gap:6px;color:#374151;font-family:inherit;font-weight:500;line-height:1;height:32px;white-space:nowrap}' +
'body.gl-em-open{overflow:hidden}' +
'@media(min-width:560px){.gl-em-grid{grid-template-columns:repeat(10,1fr)}}';
    document.head.appendChild(s);
}

/* ── Sheet ── */
function listFor(cat) {
    if (cat === 'fav') return lsGet(LS_FAV);
    if (cat === 'rec') return lsGet(LS_REC);
    for (var i = 0; i < CATS.length; i++) if (CATS[i][0] === cat) return CATS[i][3] ? CATS[i][3].split(',') : [];
    return [];
}
function searchAll(q) {
    q = q.toLowerCase().trim();
    var out = [], seen = {};
    for (var i = 2; i < CATS.length; i++) {
        var arr = CATS[i][3].split(',');
        var catName = CATS[i][2].toLowerCase();
        for (var j = 0; j < arr.length; j++) {
            var em = arr[j];
            if (seen[em]) continue;
            var hay = (KW[em] || '') + ' ' + catName;
            if (em === q || hay.indexOf(q) >= 0) { seen[em] = 1; out.push(em); }
        }
    }
    return out.slice(0, 120);
}

function render() {
    var grid = _sheet.querySelector('.gl-em-grid');
    var favs = lsGet(LS_FAV);
    var list = _q ? searchAll(_q) : listFor(_cat);
    if (!list.length) {
        grid.innerHTML = '<div class="gl-em-empty">' +
            (_q ? 'Nichts gefunden.' : (_cat === 'fav'
                ? '\u2B50 Noch keine Favoriten.<br>Lange auf ein Emoji tippen zum Merken.'
                : 'Noch nichts verwendet.')) + '</div>';
        return;
    }
    var h = '';
    for (var i = 0; i < list.length; i++) {
        var em = list[i];
        h += '<button type="button" class="gl-em-i' + (favs.indexOf(em) >= 0 ? ' fav' : '') +
             '" data-em="' + em + '">' + em + '</button>';
    }
    grid.innerHTML = h;
    _sheet.querySelectorAll('.gl-em-tab').forEach(function (t) {
        t.classList.toggle('on', !_q && t.dataset.cat === _cat);
    });
}

function build() {
    css();
    var ov = document.createElement('div');
    ov.className = 'gl-em-ov';
    ov.addEventListener('click', close);
    document.body.appendChild(ov);

    var sh = document.createElement('div');
    sh.className = 'gl-em-sheet';
    var tabs = '';
    for (var i = 0; i < CATS.length; i++) {
        tabs += '<button type="button" class="gl-em-tab" data-cat="' + CATS[i][0] +
                '" title="' + CATS[i][2] + '">' + CATS[i][1] + '</button>';
    }
    sh.innerHTML =
        '<div class="gl-em-hd"><input type="search" placeholder="Emoji suchen…" ' +
        'autocomplete="off" autocorrect="off"><button type="button" class="gl-em-x">\u2715</button></div>' +
        '<div class="gl-em-tabs">' + tabs + '</div><div class="gl-em-grid"></div>';
    document.body.appendChild(sh);
    _sheet = sh;

    sh.querySelector('.gl-em-x').addEventListener('click', close);

    var inp = sh.querySelector('input'), t;
    inp.addEventListener('input', function () {
        clearTimeout(t);
        t = setTimeout(function () { _q = inp.value; render(); }, 150);
    });

    sh.querySelector('.gl-em-tabs').addEventListener('click', function (e) {
        var b = e.target.closest('.gl-em-tab');
        if (!b) return;
        _cat = b.dataset.cat; _q = ''; inp.value = '';
        render();
        sh.querySelector('.gl-em-grid').scrollTop = 0;
    });

    /* Tap = einfuegen | Long-Press / Rechtsklick = Favorit */
    var grid = sh.querySelector('.gl-em-grid'), lp = null, longed = false;
    grid.addEventListener('touchstart', function (e) {
        var b = e.target.closest('.gl-em-i'); if (!b) return;
        longed = false;
        lp = setTimeout(function () { longed = true; fav(b); }, 500);
    }, { passive: true });
    ['touchend', 'touchmove', 'touchcancel'].forEach(function (ev) {
        grid.addEventListener(ev, function () { clearTimeout(lp); }, { passive: true });
    });
    grid.addEventListener('contextmenu', function (e) {
        var b = e.target.closest('.gl-em-i'); if (!b) return;
        e.preventDefault(); fav(b);
    });
    grid.addEventListener('click', function (e) {
        var b = e.target.closest('.gl-em-i'); if (!b) return;
        if (longed) { longed = false; return; }
        insert(b.dataset.em);
    });

    function fav(b) {
        var added = toggleFav(b.dataset.em);
        b.classList.toggle('fav', added);
        if (navigator.vibrate) { try { navigator.vibrate(12); } catch (e) {} }
        if (typeof Toast !== 'undefined' && Toast.success) {
            Toast.success(added ? '\u2B50 Favorit gemerkt' : 'Favorit entfernt');
        }
        if (_cat === 'fav' && !_q) render();
    }
}

function insert(em) {
    if (!_ta) return;
    pushRecent(em);
    var s = _ta.selectionStart, e = _ta.selectionEnd;
    if (typeof s !== 'number') { s = e = _ta.value.length; }
    _ta.value = _ta.value.substring(0, s) + em + _ta.value.substring(e);
    var p = s + em.length;
    try { _ta.setSelectionRange(p, p); } catch (err) {}
    _ta.dispatchEvent(new Event('input', { bubbles: true }));
    if (_cat === 'rec' && !_q) render();
}

function open(ta) {
    if (!_sheet) build();
    _ta = ta;
    if (!lsGet(LS_FAV).length && _cat === 'fav') _cat = 'smi';
    _q = '';
    var inp = _sheet.querySelector('input');
    if (inp) inp.value = '';
    render();
    document.querySelector('.gl-em-ov').classList.add('on');
    _sheet.classList.add('on');
    document.body.classList.add('gl-em-open');
}

function close() {
    if (!_sheet) return;
    _sheet.classList.remove('on');
    var ov = document.querySelector('.gl-em-ov');
    if (ov) ov.classList.remove('on');
    document.body.classList.remove('gl-em-open');
    if (_ta) { try { _ta.focus(); } catch (e) {} }
}

document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && _sheet && _sheet.classList.contains('on')) close();
});

/* ── Button-Injection ── */
function activeTa() {
    for (var i = 0; i < TA_IDS.length; i++) {
        var ta = document.getElementById(TA_IDS[i]);
        if (ta && ta.offsetParent) return ta;
    }
    return null;
}

/* Button-Zeile: bevorzugt die von member-wa-composer-extras.js erzeugte Reihe */
function findRow() {
    var w = document.querySelector('.wce-btn[data-wce-pos="left"]');
    if (w && w.offsetParent && w.parentNode) return w.parentNode;
    var inps = document.querySelectorAll('input[type="file"]');
    for (var i = 0; i < inps.length; i++) {
        var inp = inps[i];
        if ((inp.accept || '').toLowerCase().indexOf('image') < 0) continue;
        if (inp.closest('#cg-modal-wrap, #cg-modal')) continue;
        var wrap = inp.closest('label') || inp.closest('button') || inp.parentElement;
        if (wrap && wrap.offsetParent && wrap.parentNode) return wrap.parentNode;
    }
    return null;
}

function inject() {
    var ta = activeTa();
    if (!ta) return;
    var row = findRow();
    if (!row) return;
    var old = row.querySelector('.gl-em-btn');
    if (old) { old.dataset.emTa = ta.id; return; }

    /* Alten Composer-Button aus community-emoji-picker.js entfernen */
    var ghosts = row.querySelectorAll('button.btn-ghost');
    for (var i = 0; i < ghosts.length; i++) {
        if ((ghosts[i].textContent || '').indexOf('Emoji') >= 0) ghosts[i].remove();
    }

    var b = document.createElement('button');
    b.type = 'button';
    b.className = 'gl-em-btn';
    b.title = 'Emoji einfügen';
    b.dataset.emTa = ta.id;
    b.innerHTML = '<span style="font-size:15px;line-height:1">\uD83D\uDE0A</span><span>Emoji</span>';
    b.addEventListener('click', function (e) {
        e.preventDefault(); e.stopPropagation();
        var t = document.getElementById(b.dataset.emTa) || activeTa();
        if (t) open(t);
    });
    row.appendChild(b);
}

setInterval(inject, 1200);
setTimeout(inject, 600);
setTimeout(inject, 2000);

console.log('[gl-emoji] v1.0 ready');
})();
