/**
 * member-rewards-earn-info.js v1.0
 * Zeigt dem Member, WOFUER er Punkte bekommt.
 *
 * Mechanik:
 *  - DOM-Observer erkennt das Rewards-Modal (#wa-items wird befuellt)
 *  - Faedelt einen "So verdienst du Punkte"-Banner OBEN ein
 *  - Klick → expandiert Liste aller aktiven earn_rules, gruppiert nach Kategorie
 *  - Zeigt fuer jede Aktion: Icon, Label, Punkte (+ "max X/Tag" wenn relevant)
 */
(function(){
'use strict';
if(typeof API==='undefined') return;

var rulesCache = null;
var lastFetch = 0;
var booted = false;

var CATEGORY_META = {
    'daily':   { icon: '\u{1F31E}', title: 'Taeglich' },
    'engage':  { icon: '\u{1F4AC}', title: 'Aktivitaet & Engagement' },
    'learn':   { icon: '\u{1F393}', title: 'Lernen' },
    'once':    { icon: '\u{2728}',  title: 'Einmalig' },
    'special': { icon: '\u{1F31F}', title: 'Besondere Aktionen' }
};

function isMember(){
    return typeof State!=='undefined' && State.user && State.user.role==='member';
}
function escHtml(s){
    return String(s||'').replace(/[&<>"']/g, function(c){
        return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
    });
}

function injectCSS(){
    if(document.getElementById('m-rei-css')) return;
    var s = document.createElement('style');
    s.id = 'm-rei-css';
    s.textContent = [
        '.m-rei-banner{margin:12px 16px 8px;padding:12px 14px;border-radius:12px;',
        'background:linear-gradient(135deg,#10B981,#06B6D4);color:#fff;cursor:pointer;',
        'display:flex;align-items:center;gap:10px;box-shadow:0 2px 6px rgba(16,185,129,.3);',
        'transition:transform .15s ease;user-select:none}',
        '.m-rei-banner:hover{transform:translateY(-1px)}',
        '.m-rei-banner.m-rei-open{border-radius:12px 12px 0 0;margin-bottom:0}',
        '.m-rei-banner-ico{font-size:22px;flex-shrink:0}',
        '.m-rei-banner-text{flex:1;font-size:14px;font-weight:600;line-height:1.3}',
        '.m-rei-banner-text small{display:block;font-weight:400;opacity:.92;font-size:12px;margin-top:2px}',
        '.m-rei-chev{font-size:18px;transition:transform .25s ease}',
        '.m-rei-banner.m-rei-open .m-rei-chev{transform:rotate(180deg)}',
        // Expandable Content
        '.m-rei-content{margin:0 16px 14px;background:#f7f8fa;border-radius:0 0 12px 12px;',
        'padding:6px 0;max-height:0;overflow:hidden;transition:max-height .35s ease}',
        '.m-rei-content.m-rei-show{max-height:1500px}',
        '.m-rei-cat{padding:10px 14px 4px;font-size:11px;font-weight:700;text-transform:uppercase;',
        'color:#667781;letter-spacing:.5px;display:flex;align-items:center;gap:6px}',
        '.m-rei-rule{display:flex;align-items:center;gap:10px;padding:8px 14px;',
        'border-bottom:1px solid #eaecef}',
        '.m-rei-rule:last-child{border-bottom:none}',
        '.m-rei-rule-ico{font-size:18px;width:28px;text-align:center;flex-shrink:0}',
        '.m-rei-rule-info{flex:1;min-width:0}',
        '.m-rei-rule-label{font-size:13px;font-weight:600;color:#1f2937;line-height:1.3}',
        '.m-rei-rule-meta{font-size:11px;color:#667781;margin-top:1px}',
        '.m-rei-points{background:linear-gradient(135deg,#FFD700,#FFA500);color:#5a3a00;',
        'padding:3px 9px;border-radius:10px;font-size:12px;font-weight:700;flex-shrink:0;line-height:1}',
    ].join('');
    document.head.appendChild(s);
}

async function fetchRules(){
    var now = Date.now();
    if(rulesCache && now - lastFetch < 300000) return rulesCache; // 5 Min Cache
    lastFetch = now;
    try{
        var d = await API.get('/gamification/earn-rules');
        rulesCache = (d && (d.rules || d.earn_rules || d.items)) || [];
    } catch(e){ rulesCache = []; }
    return rulesCache;
}

function renderRulesHtml(rules){
    if(!rules.length){
        return '<div style="padding:20px;text-align:center;color:#667781;font-size:13px">Keine Regeln gefunden.</div>';
    }
    // Gruppieren nach category
    var groups = {};
    rules.forEach(function(r){
        var cat = r.category || 'special';
        if(!groups[cat]) groups[cat] = [];
        groups[cat].push(r);
    });
    var order = ['daily','engage','learn','once','special'];
    var html = '';
    order.forEach(function(cat){
        if(!groups[cat]) return;
        var meta = CATEGORY_META[cat] || { icon: '\u{2B50}', title: cat };
        html += '<div class="m-rei-cat"><span>' + meta.icon + '</span>' + escHtml(meta.title) + '</div>';
        groups[cat].forEach(function(r){
            var meta2 = '';
            if(r.is_once == 1 || r.is_once === true) meta2 = 'Einmalig';
            else if(r.max_per_day) meta2 = 'Max ' + r.max_per_day + '/Tag';
            html += '<div class="m-rei-rule">' +
                    '<div class="m-rei-rule-ico">' + escHtml(r.icon || '\u{2B50}') + '</div>' +
                    '<div class="m-rei-rule-info">' +
                    '<div class="m-rei-rule-label">' + escHtml(r.label) + '</div>' +
                    (meta2 ? '<div class="m-rei-rule-meta">' + meta2 + '</div>' : '') +
                    '</div>' +
                    '<div class="m-rei-points">+' + (parseInt(r.points,10) || 0) + '</div>' +
                    '</div>';
        });
    });
    return html;
}

// ─── Banner in das Rewards-Modal einfuegen ─────────────────
async function injectBanner(){
    var items = document.getElementById('wa-items');
    if(!items || items.dataset.reiInjected === '1') return;
    // Heuristik: Erscheint wa-items im Rewards-Mode? Pruefe nach Punktestand-Block
    var ct = document.getElementById('wa-ct');
    if(!ct) return;
    var welcome = ct.querySelector('.wa-welcome h3');
    var isRewards = items.querySelector('[data-reward]') ||
                    (welcome && /Reward/i.test(welcome.textContent || ''));
    // Auch zeigen wenn die Liste leer ist aber Header sagt Rewards
    if(!isRewards){
        // Pruefe ob items Inhalt hat, der Punktestand-Header enthaelt
        var firstChild = items.firstElementChild;
        if(!firstChild || firstChild.textContent.indexOf('\u{1F689}') === -1){
            // Trophy-Icon aus wa-gamification Code: \u{1F689} ist der Trophy-Char wird oben gerendert
            // Fallback: Banner trotzdem einfuegen wenn in /dashboard mit aktivem rewards-Tab
            var trophyActive = document.querySelector('.wa-rb.active[data-s="rewards"]');
            if(!trophyActive) return;
        }
    }
    items.dataset.reiInjected = '1';

    var rules = await fetchRules();

    var banner = document.createElement('div');
    banner.className = 'm-rei-banner';
    banner.innerHTML =
        '<div class="m-rei-banner-ico">\u{1F4A1}</div>' +
        '<div class="m-rei-banner-text">' +
        'So verdienst du Punkte' +
        '<small>Tippe um alle ' + rules.length + ' Aktionen zu sehen</small>' +
        '</div>' +
        '<div class="m-rei-chev">\u{25BC}</div>';

    var content = document.createElement('div');
    content.className = 'm-rei-content';
    content.innerHTML = renderRulesHtml(rules);

    // Direkt vor das erste Element in items einfuegen (vor Punkte-Header)
    items.parentNode.insertBefore(content, items);
    items.parentNode.insertBefore(banner, content);

    banner.addEventListener('click', function(){
        var open = banner.classList.toggle('m-rei-open');
        content.classList.toggle('m-rei-show', open);
    });
}

// Wenn Member zwischen Rewards/anderen Sections wechselt → Reset
function watchReset(){
    var lastTitle = '';
    setInterval(function(){
        var title = document.getElementById('wa-lh-title');
        var t = title ? (title.textContent || '').trim() : '';
        if(t !== lastTitle){
            lastTitle = t;
            // Banner entfernen wenn nicht mehr in Rewards
            if(t !== 'Rewards'){
                document.querySelectorAll('.m-rei-banner, .m-rei-content').forEach(function(el){ el.remove(); });
                var items = document.getElementById('wa-items');
                if(items) delete items.dataset.reiInjected;
            }
        }
    }, 700);
}

function init(){
    if(booted) return;
    if(!isMember()) return;
    booted = true;
    injectCSS();
    setInterval(injectBanner, 800);
    watchReset();
}

var bootInt = setInterval(function(){
    if(typeof State!=='undefined' && State.user){
        clearInterval(bootInt);
        init();
    }
}, 500);

})();
