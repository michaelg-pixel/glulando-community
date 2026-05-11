/**
 * member-perks-vault-awards-patch.js v1.0
 * Erweitert "Mein Tresor" um eine read-only Sektion "Meine Auszeichnungen"
 * Zeigt aktive Badges + Avatar-Frames die der Member eingelöst hat.
 * Diese sind nicht aktivierbar (laufen automatisch im Profil/Feed),
 * werden hier aber sichtbar gemacht, damit der Member weiß was er besitzt.
 *
 * Strategie: MutationObserver - kein Eingriff in member-perks-vault.js Kern.
 */
(function(){
'use strict';
if(typeof API==='undefined') return;

var cache = null;
var lastFetch = 0;

function isMember(){
    return typeof State!=='undefined' && State.user && State.user.role==='member';
}

function escHtml(s){
    return String(s||'').replace(/[&<>"']/g, function(c){
        return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
    });
}

async function fetchAwards(){
    var now = Date.now();
    if(cache !== null && (now - lastFetch) < 60000) return cache;
    try{
        var r = await API.get('/gamification/perks');
        var perks = (r && r.perks) || [];
        cache = perks.filter(function(p){
            return p.perk_type === 'badge' || p.perk_type === 'avatar_frame';
        });
        lastFetch = now;
    } catch(e){
        cache = [];
    }
    return cache;
}

function renderSection(awards){
    if(!awards || !awards.length) return '';
    var rows = awards.map(function(a){
        var isBadge = a.perk_type === 'badge';
        var meta = a.meta || {};
        var title = meta.title || (isBadge ? 'Abzeichen' : 'Avatar-Rahmen');
        var ico = isBadge ? '\u{1F3C6}' : '\u{1F39E}\u{FE0F}';
        var sub = isBadge
            ? 'Sichtbar neben deinem Namen im Feed'
            : 'Aktiv um dein Profilbild';
        var bg = isBadge
            ? 'background:linear-gradient(135deg,#7C3AED,#EC4899)'
            : 'background:linear-gradient(135deg,#FFD700,#FFA500);color:#5a3a00';
        return '<div class="m-pv-card">' +
               '<div class="m-pv-card-ico" style="' + bg + '">' + ico + '</div>' +
               '<div class="m-pv-card-info">' +
               '<div class="m-pv-card-title">' + escHtml(title) + '</div>' +
               '<div class="m-pv-card-sub">' + sub + '</div>' +
               '</div>' +
               '<span style="font-size:12px;color:#00a884;font-weight:600;white-space:nowrap;padding:0 4px">\u2713 Aktiv</span>' +
               '</div>';
    }).join('');
    return '<div class="m-pv-sec m-pv-awards-sec"><h3>Meine Auszeichnungen</h3>' + rows + '</div>';
}

async function injectIntoBody(body){
    if(!body) return;
    if(body.querySelector('.m-pv-awards-sec')) return;          // schon drin
    if(body.querySelector('.m-pv-ai-textarea')) return;          // Premium-AI-Modus offen
    var awards = await fetchAwards();
    if(!awards.length) return;
    var empty = body.querySelector('.m-pv-empty');
    if(empty){
        // Empty-State ersetzen wenn Auszeichnungen da sind
        var wrap = document.createElement('div');
        wrap.innerHTML = renderSection(awards);
        empty.replaceWith(wrap.firstChild);
    } else {
        body.insertAdjacentHTML('beforeend', renderSection(awards));
    }
}

function watchModal(modal){
    var body = modal.querySelector('#m-pv-body');
    if(!body) {
        setTimeout(function(){ watchModal(modal); }, 80);
        return;
    }
    injectIntoBody(body);
    // Body wird bei "Zurück" aus Premium-AI neu gerendert → re-inject
    var bodyObs = new MutationObserver(function(){
        injectIntoBody(body);
    });
    bodyObs.observe(body, {childList: true});
}

function init(){
    if(!isMember()) return;
    var observer = new MutationObserver(function(mutations){
        for(var i=0; i<mutations.length; i++){
            var added = mutations[i].addedNodes;
            for(var j=0; j<added.length; j++){
                var n = added[j];
                if(n.nodeType !== 1) continue;
                if(n.classList && n.classList.contains('m-pv-modal')){
                    watchModal(n);
                }
            }
        }
    });
    observer.observe(document.body, {childList: true});
}

var bootInt = setInterval(function(){
    if(typeof State !== 'undefined' && State.user){
        clearInterval(bootInt);
        init();
    }
}, 500);

})();
