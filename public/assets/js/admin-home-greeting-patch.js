/**
 * admin-home-greeting-patch.js v5.0
 * v5.0: Briefing-Label (Morgen/Mittag/Abend) + briefing_type Badge
 * v4.1: Besserer Fallback bei API-Fehler
 * v4.0: /admin/intelligence statt /bubble/message
 */
(function(){

var _running = false;

function showSkeleton(bub){
    bub.innerHTML =
        '<span class="ah-skel ah-skel-l"></span>' +
        '<span class="ah-skel ah-skel-m"></span>' +
        '<span class="ah-skel ah-skel-s"></span>';
    injectSkeletonCSS();
}

function injectSkeletonCSS(){
    if(document.getElementById('ah-skel-css')) return;
    var s = document.createElement('style'); s.id = 'ah-skel-css';
    s.textContent =
        '.ah-skel{display:block;border-radius:6px;margin:5px 0;animation:ahSk 1.4s ease-in-out infinite}' +
        '.dark .ah-skel{background:rgba(255,255,255,0.07)}' +
        'body:not(.dark) .ah-skel{background:rgba(0,0,0,0.07)}' +
        '.ah-skel-l{height:14px;width:92%}.ah-skel-m{height:14px;width:75%}.ah-skel-s{height:14px;width:55%}' +
        '@keyframes ahSk{0%,100%{opacity:.5}50%{opacity:1}}';
    document.head.appendChild(s);
}

function injectBriefingCSS(){
    if(document.getElementById('ah-brief-css')) return;
    var s = document.createElement('style'); s.id = 'ah-brief-css';
    s.textContent =
        '.ah-brief-label{display:inline-flex;align-items:center;gap:5px;font-size:11px;padding:3px 10px;border-radius:10px;margin-bottom:8px}' +
        '.dark .ah-brief-label{background:rgba(124,92,255,0.12);color:#a78bfa}' +
        'body:not(.dark) .ah-brief-label{background:rgba(79,70,229,0.08);color:#6366f1}' +
        '.ah-brief-icon{font-size:13px}' +
        '.ah-intel-badge{display:inline-flex;align-items:center;gap:4px;margin-top:8px;padding:4px 10px;border-radius:10px;font-size:11px;cursor:pointer;border:none;transition:all .2s}' +
        '.dark .ah-intel-badge{background:rgba(239,68,68,.15);color:#fca5a5}' +
        'body:not(.dark) .ah-intel-badge{background:#fef2f2;color:#dc2626}' +
        '.ah-intel-badge:hover{opacity:.8}';
    document.head.appendChild(s);
}

function briefingIcon(type){
    if(type === 'morning') return '&#9728;&#65039;';
    if(type === 'midday')  return '&#9749;';
    if(type === 'evening') return '&#127769;';
    return '&#128202;';
}

/** v4.1: Fallback-Greeting mit echten Dashboard-Daten */
async function buildFallbackGreeting(){
    var u = State.user || {};
    var name = u.first_name || u.name || 'Admin';
    var hour = new Date().getHours();
    var greet = hour < 12 ? 'Guten Morgen' : hour < 17 ? 'Hallo' : 'Guten Abend';
    var msg = greet + ', <strong>' + (typeof H !== 'undefined' ? H.esc(name) : name) + '</strong>! ';

    try {
        var dash = await API.get('/admin/dashboard');
        if(dash){
            var cr = dash.credits_balance || dash.credits || 0;
            var mb = dash.member_count || dash.members || 0;
            var parts = [];
            if(cr > 0) parts.push(cr.toLocaleString('de-DE') + ' Credits');
            if(mb > 0) parts.push(mb + ' Members');
            if(parts.length) msg += 'Dein Status: ' + parts.join(' | ') + '. ';
            msg += 'Was m&ouml;chtest du heute angehen?';
            msg += '<div class="ah-actions" style="margin-top:10px">';
            msg += '<button class="ah-act ah-act-p" onclick="Router.navigate(\'/admin/analytics\')">&#128200; Analytics</button>';
            msg += '<button class="ah-act" onclick="Router.navigate(\'/admin/members\')">&#128101; Members</button>';
            msg += '<button class="ah-act" onclick="Router.navigate(\'/admin/courses\')">&#128218; Kurse</button>';
            msg += '</div>';
            return msg;
        }
    } catch(e){}

    msg += 'Was m&ouml;chtest du heute angehen?';
    return msg;
}

async function dynamicGreeting(targetBub){
    if(location.pathname !== '/admin/home') return;
    if(_running) return;
    _running = true;

    var bub = targetBub || document.querySelector('#ah-msgs .ah-msg-ai:first-child .ah-bub');
    if(!bub){ _running = false; return; }

    showSkeleton(bub);
    injectBriefingCSS();

    try {
        var res = await API.get('/admin/intelligence');
        var finalBub = targetBub || document.querySelector('#ah-msgs .ah-msg-ai:first-child .ah-bub');
        if(!finalBub){ _running = false; return; }

        if(res && res.message){
            var html = '';

            // v5.0: Briefing-Label anzeigen
            if(res.briefing_label){
                html += '<div class="ah-brief-label"><span class="ah-brief-icon">' + briefingIcon(res.briefing_type) + '</span> ' + res.briefing_label + '</div>';
            }

            var body = typeof renderMarkdown === 'function' ? renderMarkdown(res.message) : res.message;
            if(typeof window.parseAndRenderActions === 'function') body = window.parseAndRenderActions(body);
            html += body;

            finalBub.innerHTML = html;
            finalBub.dataset.intelLoaded = '1';

            if(res.snapshot && res.snapshot.anomalies && res.snapshot.anomalies.length){
                var badge = document.createElement('div');
                badge.className = 'ah-intel-badge';
                badge.innerHTML = '&#9888; ' + res.snapshot.anomalies.length + ' Priorit\u00e4t(en)';
                badge.onclick = function(){ window._ahShowAnomalies && window._ahShowAnomalies(res.snapshot.anomalies); };
                finalBub.appendChild(badge);
            }
        } else {
            finalBub.innerHTML = await buildFallbackGreeting();
        }
    } catch(e){
        var fallBub = targetBub || document.querySelector('#ah-msgs .ah-msg-ai:first-child .ah-bub');
        if(fallBub) fallBub.innerHTML = await buildFallbackGreeting();
        console.warn('[Intelligence]', e);
    }

    _running = false;
}

/* Anomalie-Popup */
window._ahShowAnomalies = function(list){
    var old = document.getElementById('ah-anomaly-pop'); if(old) old.remove();
    var pop = document.createElement('div'); pop.id = 'ah-anomaly-pop';
    pop.innerHTML = '<div class="ah-ap-inner"><strong>&#9888; Offene Punkte</strong>' +
        list.map(function(a){ return '<p>'+a+'</p>'; }).join('') +
        '<button onclick="document.getElementById(\'ah-anomaly-pop\').remove()">Schliessen</button></div>';
    document.body.appendChild(pop);
    if(!document.getElementById('ah-ap-css')){
        var st = document.createElement('style'); st.id = 'ah-ap-css';
        st.textContent = '#ah-anomaly-pop{position:fixed;inset:0;z-index:9999;background:rgba(0,0,0,.5);display:flex;align-items:center;justify-content:center}' +
            '.ah-ap-inner{max-width:380px;border-radius:14px;padding:20px;font-size:13px;line-height:1.6}' +
            '.dark .ah-ap-inner{background:#1e2235;color:#e0e0e0} body:not(.dark) .ah-ap-inner{background:#fff;color:#1e293b}' +
            '.ah-ap-inner strong{display:block;margin-bottom:10px;font-size:14px}' +
            '.ah-ap-inner p{margin:6px 0;padding:8px 10px;border-radius:8px}' +
            '.dark .ah-ap-inner p{background:rgba(239,68,68,.1);color:#fca5a5} body:not(.dark) .ah-ap-inner p{background:#fef2f2;color:#dc2626}' +
            '.ah-ap-inner button{margin-top:12px;width:100%;padding:8px;border-radius:8px;border:none;cursor:pointer}' +
            '.dark .ah-ap-inner button{background:rgba(255,255,255,.08);color:#ccc} body:not(.dark) .ah-ap-inner button{background:#f1f5f9;color:#475569}';
        document.head.appendChild(st);
    }
};

window.ahDynamicGreeting = dynamicGreeting;

var _obsTriggered = false;
var _obs = new MutationObserver(function(muts){
    if(_obsTriggered || location.pathname !== '/admin/home') return;
    for(var i=0; i<muts.length; i++){
        for(var j=0; j<muts[i].addedNodes.length; j++){
            var n = muts[i].addedNodes[j];
            if(!n || n.nodeType !== 1) continue;
            if(n.id === 'ah-wrap' || n.querySelector && n.querySelector('#ah-wrap')){
                _obsTriggered = true;
                _obs.disconnect();
                setTimeout(dynamicGreeting, 80);
                return;
            }
        }
    }
});
_obs.observe(document.body, {childList:true, subtree:true});

var _lastPath = location.pathname;
setInterval(function(){
    var p = location.pathname;
    if(p !== _lastPath){
        if(p === '/admin/home'){
            _obsTriggered = false;
            _running = false;
            setTimeout(dynamicGreeting, 120);
        }
        _lastPath = p;
    }
}, 400);

})();
