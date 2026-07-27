/**
 * member-wa-group-composer-extras.js v1.1
 * Emoji-Picker fuer den Gruppen-Feed-Composer.
 *
 * v1.1: Robustere Anker-Suche (Bild-Label-Zeile -> Posten-Button-Zeile),
 *       offsetParent-Guard entfernt (lieferte in manchen Layouts null),
 *       frueheres/haeufigeres Mounten, Marker window.__GLGCE zur Diagnose.
 * v1.0: Erstversion.
 *
 * Grund: member-emoji-picker-v2.js kennt nur wfc-ta / wa-input / wa-post-ta /
 * cf-post-ta. Der Gruppen-Composer (#wgf-txt bzw. #gf-m-txt) ging leer aus.
 * Additiver Patch statt Rewrite der Emoji-Bibliothek.
 *
 * Regeln: kein MutationObserver auf body/subtree, gl-Prefix, \uXXXX-Escapes,
 * dark-safe ueber CSS-Variablen.
 */
(function () {
'use strict';

var TARGETS = [
    { ta: 'wgf-txt',  anchor: 'wgf-img',  post: 'wgf-post'  },
    { ta: 'gf-m-txt', anchor: 'gf-m-img', post: 'gf-m-post' }
];

var EM = [
    '\uD83D\uDE00','\uD83D\uDE03','\uD83D\uDE04','\uD83D\uDE01','\uD83D\uDE02','\uD83E\uDD23','\uD83D\uDE0A','\uD83D\uDE09',
    '\uD83D\uDE0D','\uD83E\uDD70','\uD83D\uDE18','\uD83D\uDE0E','\uD83E\uDD14','\uD83D\uDE05','\uD83D\uDE34','\uD83E\uDD73',
    '\uD83D\uDE22','\uD83D\uDE2D','\uD83D\uDE21','\uD83D\uDE31','\uD83D\uDE44','\uD83D\uDE33','\uD83E\uDD17','\uD83E\uDD29',
    '\uD83D\uDC4D','\uD83D\uDC4E','\uD83D\uDC4C','\u270C\uFE0F','\uD83D\uDE4F','\uD83D\uDC4F','\uD83D\uDCAA','\uD83D\uDE4C',
    '\uD83D\uDC4B','\uD83E\uDD1D','\u2764\uFE0F','\uD83D\uDC9A','\uD83D\uDC99','\uD83E\uDDE1','\uD83D\uDC9C','\uD83D\uDD25',
    '\u2728','\u2B50','\uD83C\uDF89','\uD83C\uDF8A','\uD83C\uDF81','\uD83D\uDCA1','\uD83D\uDE80','\uD83C\uDFAF',
    '\uD83D\uDCAF','\u2705','\u274C','\u26A0\uFE0F','\uD83C\uDFC6','\uD83D\uDCC8','\uD83D\uDCB0','\u2615',
    '\uD83C\uDF40','\uD83C\uDF1E','\uD83C\uDF08','\uD83D\uDCAC','\uD83D\uDCC5','\uD83D\uDD50','\uD83D\uDC36','\uD83C\uDF39'
];

function css() {
    if (document.getElementById('gl-gce-css')) return;
    var s = document.createElement('style');
    s.id = 'gl-gce-css';
    s.textContent =
        '.gl-gce-wrap{position:relative;display:inline-flex;flex-shrink:0}' +
        '.gl-gce-btn{background:none;border:none;cursor:pointer;font-size:13px;padding:5px 9px;' +
        'border-radius:8px;line-height:1;display:inline-flex;align-items:center;gap:4px;' +
        'color:var(--text-muted,#54656f);font-family:inherit;font-weight:500;white-space:nowrap;' +
        '-webkit-tap-highlight-color:transparent}' +
        '.gl-gce-btn:active{background:var(--bg-hover,rgba(127,127,127,.18))}' +
        '.gl-gce-pop{position:absolute;bottom:calc(100% + 8px);left:0;z-index:1200;' +
        'background:var(--bg-card,#fff);border:1px solid var(--border,#e5e7eb);border-radius:12px;' +
        'padding:8px;box-shadow:0 6px 26px rgba(0,0,0,.28);display:none;width:288px;' +
        'max-width:calc(100vw - 32px)}' +
        '.gl-gce-pop.on{display:block}' +
        '.gl-gce-grid{display:grid;grid-template-columns:repeat(8,1fr);gap:2px;' +
        'max-height:46vh;overflow-y:auto;-webkit-overflow-scrolling:touch}' +
        '.gl-gce-grid button{background:none;border:none;font-size:20px;padding:6px 0;cursor:pointer;' +
        'border-radius:8px;line-height:1;-webkit-tap-highlight-color:transparent}' +
        '.gl-gce-grid button:active{background:var(--bg-hover,rgba(127,127,127,.2));transform:scale(.92)}' +
        '@media(max-width:480px){.gl-gce-pop{width:calc(100vw - 32px)}}';
    document.head.appendChild(s);
}

function grid() {
    var h = '<div class="gl-gce-grid">';
    for (var i = 0; i < EM.length; i++) {
        h += '<button type="button" data-em="' + EM[i] + '">' + EM[i] + '</button>';
    }
    return h + '</div>';
}

function closeAll() {
    var pops = document.querySelectorAll('.gl-gce-pop.on');
    for (var i = 0; i < pops.length; i++) pops[i].classList.remove('on');
}

function insert(taId, em) {
    var ta = document.getElementById(taId);
    if (!ta) return;
    var s = ta.selectionStart, e = ta.selectionEnd;
    if (typeof s !== 'number') { s = e = ta.value.length; }
    ta.value = ta.value.substring(0, s) + em + ta.value.substring(e);
    var p = s + em.length;
    try { ta.focus(); ta.setSelectionRange(p, p); } catch (err) {}
    /* Zeichenzaehler (0/5000) aktualisieren */
    ta.dispatchEvent(new Event('input', { bubbles: true }));
}

/* Anker: 1) Zeile mit dem Bild-Label  2) Zeile mit dem Posten-Button */
function findRow(cfg) {
    var f = document.getElementById(cfg.anchor);
    if (f) {
        var lbl = f.closest('label') || f.parentElement;
        if (lbl && lbl.parentNode) return lbl.parentNode;
    }
    var p = document.getElementById(cfg.post);
    if (p && p.parentNode) return p.parentNode;
    return null;
}

function inject(cfg) {
    var ta = document.getElementById(cfg.ta);
    if (!ta) return;
    if (ta.dataset.glGce === '1') return;

    var row = findRow(cfg);
    if (!row) return;
    if (row.querySelector('.gl-gce-wrap')) { ta.dataset.glGce = '1'; return; }

    var wrap = document.createElement('div');
    wrap.className = 'gl-gce-wrap';

    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'gl-gce-btn';
    btn.title = 'Emoji einf\u00fcgen';
    btn.innerHTML = '<span style="font-size:16px;line-height:1">\uD83D\uDE0A</span><span>Emoji</span>';

    var pop = document.createElement('div');
    pop.className = 'gl-gce-pop';
    pop.innerHTML = grid();

    btn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var open = pop.classList.contains('on');
        closeAll();
        if (!open) pop.classList.add('on');
    });

    pop.addEventListener('click', function (e) {
        e.stopPropagation();
        var b = e.target.closest ? e.target.closest('button[data-em]') : null;
        if (!b) return;
        insert(cfg.ta, b.dataset.em);
    });

    wrap.appendChild(btn);
    wrap.appendChild(pop);

    /* Bei Fallback (Posten-Zeile) vor den Posten-Button setzen */
    var postBtn = document.getElementById(cfg.post);
    if (postBtn && postBtn.parentNode === row) row.insertBefore(wrap, postBtn);
    else row.appendChild(wrap);

    ta.dataset.glGce = '1';
}

document.addEventListener('click', closeAll);
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closeAll();
});

function tick() {
    for (var i = 0; i < TARGETS.length; i++) inject(TARGETS[i]);
}

css();
window.__GLGCE = '1.1';
setTimeout(tick, 300);
setTimeout(tick, 900);
setTimeout(tick, 2000);
setInterval(tick, 1000);

console.log('[gl-gce] v1.1 ready');
})();
