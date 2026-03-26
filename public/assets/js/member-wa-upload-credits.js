/**
 * member-wa-upload-credits.js v1.0
 * Dynamische Credit-Kosten aus DB laden + Balance im Attachment-Menue anzeigen
 * Haengt sich in wa-input-bar ein und ueberschreibt showAttach
 */
(function(){
'use strict';

var _costs = null;
var _balance = null;
var _loading = false;

/* Credit-Kosten + Balance parallel laden */
async function loadCostData(){
    if(_loading) return;
    _loading = true;
    try {
        var [costsRes, balRes] = await Promise.all([
            API.get('/credits/upload-costs'),
            API.get('/credits/balance')
        ]);
        if(costsRes?.costs) _costs = costsRes.costs;
        _balance = balRes?.balance ?? null;
    } catch(e){}
    _loading = false;
}

/* Beim Dashboard-Laden vorbereiten */
function init(){
    loadCostData();
    patchAttach();
}

/* Attach-Button abfangen und erweitertes Menue zeigen */
function patchAttach(){
    var _timer = setInterval(function(){
        var btn = document.getElementById('wa-attach');
        if(!btn) return;
        if(btn.dataset.creditPatched) return;
        btn.dataset.creditPatched = '1';
        clearInterval(_timer);

        btn.addEventListener('click', function(e){
            e.stopPropagation();
            e.preventDefault();
            showEnhancedMenu();
        }, true);
    }, 500);
}

function getCost(type){
    if(_costs && _costs[type]) return _costs[type].credits;
    var fallback = {image:2, video:5, voice:1, document:1};
    return fallback[type] || 1;
}

function showEnhancedMenu(){
    var old = document.getElementById('wa-am');
    if(old){ old.remove(); return; }

    var foot = document.querySelector('.wa-ct-foot');
    if(!foot) return;

    /* Balance refreshen */
    loadCostData();

    var balText = _balance !== null ? _balance + ' Credits' : '...';
    var items = [
        {t:'image', ico:'&#128247;', label:'Foto', color:'#7c3aed'},
        {t:'video', ico:'&#127909;', label:'Video', color:'#e74c3c'},
        {t:'document', ico:'&#128196;', label:'Dokument', color:'#3b82f6'}
    ];

    var m = document.createElement('div');
    m.id = 'wa-am';
    m.className = 'wa-attach-menu';
    m.style.display = 'flex';

    var balHtml = '<div style="padding:8px 14px;font-size:12px;color:#667781;border-bottom:1px solid #e9edef;display:flex;justify-content:space-between;align-items:center">' +
        '<span>Dein Guthaben</span>' +
        '<span style="font-weight:700;color:' + (_balance !== null && _balance < 5 ? '#e74c3c' : '#00a884') + '">' +
        '&#128142; ' + balText + '</span></div>';

    var itemsHtml = items.map(function(it){
        var cost = getCost(it.t);
        var canAfford = _balance === null || _balance >= cost;
        return '<div class="wa-am-item' + (canAfford ? '' : ' wa-am-disabled') + '" data-t="' + it.t + '" ' +
            (canAfford ? '' : 'title="Nicht genuegend Credits"') + '>' +
            '<div class="wa-am-ico" style="background:' + it.color + '">' + it.ico + '</div>' +
            '<div style="flex:1">' +
                '<div style="font-weight:600;font-size:14px">' + it.label + '</div>' +
                '<div style="font-size:12px;color:#667781">&#128142; ' + cost + ' Credit' + (cost !== 1 ? 's' : '') + '</div>' +
            '</div>' +
            (canAfford ? '' : '<span style="font-size:11px;color:#e74c3c;white-space:nowrap">&#9888;</span>') +
        '</div>';
    }).join('');

    m.innerHTML = balHtml + itemsHtml;
    foot.appendChild(m);

    m.querySelectorAll('.wa-am-item:not(.wa-am-disabled)').forEach(function(it){
        it.addEventListener('click', function(){
            var t = it.dataset.t;
            var fi = document.getElementById('wa-file-in');
            if(!fi) return;
            fi.accept = t === 'image' ? 'image/*' : t === 'video' ? 'video/*' : '.pdf,.doc,.docx,.txt';
            fi.dataset.ut = t;
            fi.click();
            m.remove();
        });
    });

    m.querySelectorAll('.wa-am-disabled').forEach(function(it){
        it.addEventListener('click', function(e){
            e.stopPropagation();
            Toast.error('Nicht genuegend Credits. Lade Credits auf.');
        });
    });

    setTimeout(function(){
        document.addEventListener('click', function rm(){
            m.remove();
            document.removeEventListener('click', rm);
        }, {once: true});
    }, 50);
}

/* CSS fuer disabled Items */
if(!document.getElementById('wa-upload-cr-css')){
    var s = document.createElement('style');
    s.id = 'wa-upload-cr-css';
    s.textContent = '.wa-am-disabled{opacity:.45;cursor:not-allowed!important}.wa-am-disabled:hover{background:transparent!important}';
    document.head.appendChild(s);
}

/* Init wenn Dashboard aktiv */
var _lastP = '';
setInterval(function(){
    if(location.pathname !== _lastP){
        _lastP = location.pathname;
        if(_lastP === '/dashboard') setTimeout(init, 600);
    }
}, 400);
if(location.pathname === '/dashboard') setTimeout(init, 800);

})();
