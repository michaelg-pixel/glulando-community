/**
 * member-perks-vault-extras.js v1.0
 * Erweitert das Vault-Modal (member-perks-vault.js) um 2 Sektionen:
 *  - Event-VIP-Status (zeitbegrenzt, mit Restdauer)
 *  - Premium-Spaces (freigeschaltete mit Direkt-Link)
 *
 * Hooks via DOM-Observer in #m-pv-body — nicht-invasiv.
 */
(function(){
'use strict';
if(typeof API==='undefined') return;

var perksCache = null;
var spacesCache = null;
var lastFetch = 0;
var booted = false;

function isMember(){
    return typeof State!=='undefined' && State.user && State.user.role==='member';
}

function escHtml(s){
    return String(s||'').replace(/[&<>"']/g, function(c){
        return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
    });
}

function daysLeft(expiresAt){
    if(!expiresAt) return null;
    var ms = new Date(expiresAt).getTime() - Date.now();
    if(ms <= 0) return 0;
    return Math.max(1, Math.ceil(ms / (24 * 3600 * 1000)));
}

async function fetchData(){
    var now = Date.now();
    if(perksCache && now - lastFetch < 30000) return;
    lastFetch = now;
    try{
        var d = await API.get('/gamification/perks');
        perksCache = (d && d.perks) || [];
    } catch(e){ perksCache = []; }
}

async function fetchSpaceNames(spaceIds){
    if(!spaceIds.length) return {};
    if(spacesCache){
        var hit = {};
        var miss = [];
        spaceIds.forEach(function(id){
            if(spacesCache[id]) hit[id] = spacesCache[id];
            else miss.push(id);
        });
        if(!miss.length) return hit;
    }
    // Versuch: Spaces-Liste laden und cachen
    try{
        var d = await API.get('/spaces');
        var spaces = (d && (d.spaces || d.items)) || [];
        spacesCache = spacesCache || {};
        spaces.forEach(function(s){
            spacesCache[s.id] = { name: s.name, slug: s.slug, icon: s.icon };
        });
        var out = {};
        spaceIds.forEach(function(id){ if(spacesCache[id]) out[id] = spacesCache[id]; });
        return out;
    } catch(e){ return {}; }
}

// ─── Sektionen rendern und in Vault-Body einfuegen ─────────
async function enrichVault(body){
    if(!body || body.dataset.extrasApplied === '1') return;
    body.dataset.extrasApplied = '1';

    await fetchData();
    var perks = perksCache || [];

    var vipPerks = perks.filter(function(p){
        return p.perk_type === 'event_vip'
            && (!p.expires_at || new Date(p.expires_at).getTime() > Date.now());
    });
    var spacePerks = perks.filter(function(p){ return p.perk_type === 'space_premium' && p.perk_value; });

    var html = '';

    // Event-VIP
    if(vipPerks.length){
        html += '<div class="m-pv-sec"><h3>Event-VIP</h3>';
        vipPerks.forEach(function(p){
            var d = daysLeft(p.expires_at);
            html += '<div class="m-pv-card">' +
                    '<div class="m-pv-card-ico" style="background:linear-gradient(135deg,#FFD700,#FF6B35);color:#fff">\u{1F39F}</div>' +
                    '<div class="m-pv-card-info">' +
                    '<div class="m-pv-card-title">VIP-Pass aktiv</div>' +
                    '<div class="m-pv-card-sub">' +
                    (d ? ('Noch ' + d + ' Tag' + (d===1?'':'e') + ' \u2022 VIP-Abzeichen bei Live-Events') : 'Aktiv') +
                    '</div></div></div>';
        });
        html += '</div>';
    }

    // Premium-Spaces
    if(spacePerks.length){
        var ids = spacePerks.map(function(p){ return parseInt(p.perk_value,10); }).filter(Boolean);
        var names = await fetchSpaceNames(ids);
        html += '<div class="m-pv-sec"><h3>Premium-Spaces</h3>';
        spacePerks.forEach(function(p){
            var sid = parseInt(p.perk_value,10);
            var info = names[sid] || {};
            var name = info.name || ('Space #' + sid);
            var slug = info.slug || sid;
            var icon = info.icon || '\u{1F511}';
            html += '<div class="m-pv-card">' +
                    '<div class="m-pv-card-ico" style="background:linear-gradient(135deg,#7C3AED,#3B82F6);color:#fff">' + escHtml(icon) + '</div>' +
                    '<div class="m-pv-card-info">' +
                    '<div class="m-pv-card-title">' + escHtml(name) + '</div>' +
                    '<div class="m-pv-card-sub">Lebenslang freigeschaltet</div>' +
                    '</div>' +
                    '<button class="m-pv-btn" data-space-go="' + escHtml(String(slug)) + '">Oeffnen</button>' +
                    '</div>';
        });
        html += '</div>';
    }

    if(!html) return;

    // Kein Doppel-Insert: pruefen ob Sektion schon da ist
    if(body.querySelector('[data-extras-mark]')) return;
    var wrapper = document.createElement('div');
    wrapper.setAttribute('data-extras-mark','1');
    wrapper.innerHTML = html;
    body.appendChild(wrapper);

    // Click-Handler: Premium-Space oeffnen
    wrapper.querySelectorAll('[data-space-go]').forEach(function(btn){
        btn.addEventListener('click', function(){
            var slug = btn.getAttribute('data-space-go');
            var modal = document.querySelector('.m-pv-modal');
            if(modal) modal.remove();
            if(typeof Router !== 'undefined'){
                Router.navigate('/spaces/' + slug);
            } else {
                location.href = '/spaces/' + slug;
            }
        });
    });
}

// ─── Observer: erkenne Vault-Modal-Open ────────────────────
function init(){
    if(booted) return;
    if(!isMember()) return;
    booted = true;

    setInterval(function(){
        var body = document.getElementById('m-pv-body');
        if(body && body.dataset.extrasApplied !== '1'){
            enrichVault(body);
        }
    }, 600);
}

var bootInt = setInterval(function(){
    if(typeof State!=='undefined' && State.user){
        clearInterval(bootInt);
        init();
    }
}, 500);

})();
