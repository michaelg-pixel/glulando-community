/**
 * admin-home-smart-actions.js v4.1
 * v4.1: Klare Kostenkommunikation im Toggle — Admin sieht sofort was es kostet
 * v4.0: KI-Analyse Toggle
 */
(function(){

var STORAGE_KEY = 'gl_ki_analyse_on';

function isAnalyseOn(){ return localStorage.getItem(STORAGE_KEY) === '1'; }
function setAnalyse(on){ localStorage.setItem(STORAGE_KEY, on ? '1' : '0'); }

function injectToggle(){
    if(document.getElementById('ah-analyse-toggle')) return;
    var bar = document.getElementById('ah-bar');
    if(!bar) return;

    var on = isAnalyseOn();
    var btn = document.createElement('button');
    btn.id = 'ah-analyse-toggle';
    btn.className = 'ah-at-btn' + (on ? ' ah-at-on' : '');
    btn.title = on ? 'KI-Tiefenanalyse aktiv — l\u00e4dt alle Plattform-Daten (~3 Credits/Analyse)' : 'KI-Tiefenanalyse aus — normaler Chat ohne Extra-Credits';
    btn.innerHTML = '<span class="ah-at-ico">' + (on ? '&#9889;' : '&#128564;') + '</span>' +
        '<span class="ah-at-label">' + (on ? 'Tiefenanalyse' : 'Standard') + '</span>';

    btn.addEventListener('click', function(e){
        e.stopPropagation();
        var now = !isAnalyseOn();
        setAnalyse(now);
        btn.className = 'ah-at-btn' + (now ? ' ah-at-on' : '');
        btn.title = now ? 'KI-Tiefenanalyse aktiv — l\u00e4dt alle Plattform-Daten (~3 Credits/Analyse)' : 'KI-Tiefenanalyse aus — normaler Chat ohne Extra-Credits';
        btn.querySelector('.ah-at-ico').innerHTML = now ? '&#9889;' : '&#128564;';
        btn.querySelector('.ah-at-label').textContent = now ? 'Tiefenanalyse' : 'Standard';
        if(typeof Toast !== 'undefined'){
            Toast.show(now
                ? '&#9889; Tiefenanalyse AN \u2014 Followups laden echte Daten (~3 Credits)'
                : '&#128564; Standard-Modus \u2014 normaler Chat, keine Extra-Credits');
        }
    });
    bar.appendChild(btn);
}

var css = document.createElement('style');
css.id = 'ah-smart-css';
css.textContent = [
    '.ah-at-btn{display:flex;align-items:center;gap:4px;padding:4px 10px;border-radius:16px;',
    'border:1.5px solid #e2e8f0;background:#f8fafc;font-size:11px;font-weight:600;',
    'cursor:pointer;transition:all .2s;color:#94a3b8;white-space:nowrap;margin-left:auto}',
    '.ah-at-btn:hover{border-color:#6366f1;color:#6366f1}',
    '.ah-at-on{background:linear-gradient(135deg,#eef2ff,#e0e7ff);border-color:#6366f1;color:#4f46e5}',
    '.ah-at-on:hover{background:linear-gradient(135deg,#e0e7ff,#c7d2fe)}',
    '.ah-at-ico{font-size:14px;line-height:1}',
    '.ah-at-label{line-height:1}',
    '@media(max-width:640px){.ah-at-label{display:none}.ah-at-btn{padding:4px 8px}}'
].join('\n');
if(document.getElementById('ah-smart-css')) document.getElementById('ah-smart-css').remove();
document.head.appendChild(css);

async function loadFullContext(){
    var ctx = {};
    var fetches = [
        {key:'dashboard', url:'/admin/dashboard'},
        {key:'courses',   url:'/admin/courses'},
        {key:'webinars',  url:'/admin/webinars'},
        {key:'funnels',   url:'/admin/funnels'},
        {key:'pages',     url:'/admin/landing-pages'},
        {key:'posts',     url:'/admin/bubble/actions/posts?limit=5'},
        {key:'autopost',  url:'/admin/community-autopost/analytics'},
        {key:'scheduled', url:'/admin/scheduled-posts'},
        {key:'quizzes',   url:'/admin/quizzes'},
        {key:'analytics', url:'/admin/analytics'}
    ];
    var results = await Promise.all(fetches.map(function(f){
        return API.get(f.url).then(function(d){ return {key:f.key, data:d}; }).catch(function(){ return {key:f.key, data:null}; });
    }));
    results.forEach(function(r){ if(r.data) ctx[r.key] = r.data; });
    return ctx;
}

function buildPrompt(label, ctx){
    var lines = ['Der Admin hat auf "'+label+'" geklickt.','','ECHTE PLATTFORM-DATEN:'];
    if(ctx.dashboard){
        var m = ctx.dashboard.members||{}, c = ctx.dashboard.credits||{};
        lines.push('MEMBERS: gesamt='+(m.total||0)+', neu='+(m.new_today||0)+', aktiv 7d='+(m.active_7d||0)+', online='+(m.active_today||0));
        lines.push('CREDITS: Guthaben='+(c.balance||0)+', 30d verbr.='+(c.usage_30d||0)+', Umsatz='+((c.usage_30d||0)*0.09).toFixed(2)+'\u20AC');
    }
    if(ctx.courses){var cl=ctx.courses.data||ctx.courses;if(Array.isArray(cl)){lines.push('KURSE: '+cl.length);cl.slice(0,5).forEach(function(c){lines.push('  - "'+((c.title||'?').substring(0,40))+'" ('+(c.published?'live':'Entwurf')+')');});}}
    if(ctx.funnels){var fl=ctx.funnels.data||ctx.funnels;if(Array.isArray(fl)){lines.push('FUNNELS: '+fl.length);fl.slice(0,3).forEach(function(f){lines.push('  - "'+((f.name||f.title||'?').substring(0,40))+'" ('+(f.leads_count||0)+' Leads)');});}}
    if(ctx.autopost){var ap=ctx.autopost;lines.push('AUTOPOST: '+(ap.enabled?'aktiv':'inaktiv')+', '+(ap.total_posts||0)+' Posts');}
    lines.push('','Antworte konkret und datenbasiert. Nutze echte Zahlen. Gib Handlungsempfehlungen.');
    return lines.join('\n');
}

var _busy = false;
async function sendEnriched(label){
    if(_busy) return;
    _busy = true;
    var msgs = document.getElementById('ah-msgs');
    if(!msgs){ _busy = false; return; }
    msgs.appendChild(Object.assign(document.createElement('div'),{className:'ah-msg ah-msg-u',innerHTML:'<div class="ah-bub">'+H.esc(label)+'</div>'}));
    var typDiv = document.createElement('div');
    typDiv.className = 'ah-msg ah-msg-ai'; typDiv.id = 'ah-smart-typ';
    typDiv.innerHTML = '<div class="ah-dot"></div><div class="ah-bub"><span class="ah-typing"><span></span><span></span><span></span></span><div style="font-size:10px;color:#94a3b8;margin-top:6px">&#9889; Tiefenanalyse l\u00e4dt Plattform-Daten...</div></div>';
    msgs.appendChild(typDiv);
    msgs.scrollTop = msgs.scrollHeight;

    var ctx = await loadFullContext();
    var prompt = buildPrompt(label, ctx);
    var statusEl = typDiv.querySelector('div[style]');
    if(statusEl) statusEl.textContent = 'Analysiere mit echten Daten...';

    try {
        var res = await API.post('/bubble/message', {message: prompt, context: {type:'admin_full_analysis',page:'/admin/home',page_title:label,page_content:prompt}});
        document.getElementById('ah-smart-typ')?.remove();
        if(res?.message){
            var html = typeof renderMarkdown === 'function' ? renderMarkdown(res.message) : H.esc(res.message);
            if(typeof window.parseAndRenderActions === 'function') html = window.parseAndRenderActions(html);
            var d = document.createElement('div'); d.className = 'ah-msg ah-msg-ai';
            d.innerHTML = '<div class="ah-dot"></div><div class="ah-bub">'+html+'</div>';
            msgs.appendChild(d);
            if(res.credits?.used > 0){var ce=document.createElement('div');ce.className='ba-credit-cost';ce.innerHTML='-'+res.credits.used+' &#128142;';d.querySelector('.ah-bub')?.appendChild(ce);}
        }
    } catch(e){
        document.getElementById('ah-smart-typ')?.remove();
        if(e?.status===402) msgs.innerHTML+='<div class="ah-msg ah-msg-ai"><div class="ah-dot"></div><div class="ah-bub">&#9888; Nicht genug Credits. <a href="#" onclick="Router.navigate(\'/admin/credits\');return false;">Aufladen</a></div></div>';
        else msgs.innerHTML+='<div class="ah-msg ah-msg-ai"><div class="ah-dot"></div><div class="ah-bub" style="opacity:.5">Fehler bei der Analyse.</div></div>';
    }
    msgs.scrollTop = msgs.scrollHeight;
    _busy = false;
}

document.addEventListener('click', function(e){
    if(location.pathname !== '/admin/home') return;
    if(!isAnalyseOn()) return;
    var chip = e.target.closest('.ba-action-chip, .ah-action-chip');
    if(!chip) return;
    var inChat = chip.closest('#ah-msgs, .ah-bub, .ah-msg');
    if(!inChat) return;
    var action = chip.dataset.action || 'followup';
    if(action === 'navigate') return;
    e.stopImmediatePropagation();
    e.preventDefault();
    sendEnriched(chip.textContent?.trim() || chip.dataset.target || 'Analyse');
}, true);

var _togObs = new MutationObserver(function(){
    if(location.pathname === '/admin/home') injectToggle();
});
_togObs.observe(document.body, {childList:true, subtree:true});
setTimeout(function(){ if(location.pathname === '/admin/home') injectToggle(); }, 500);

})();
