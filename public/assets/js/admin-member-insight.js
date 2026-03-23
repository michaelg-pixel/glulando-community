/**
 * admin-member-insight.js v1.0
 * Verhaltens-Analyse Modal fuer jeden Member.
 * Diagramme: Kurs-Fortschritt, Aktivitaets-Balken, KI-Analyse.
 * Oeffnet sich via data-insight-btn oder window.openMemberInsight(id).
 */
(function(){

/* ── CSS ──────────────────────────────────────────────────── */
function injectCSS(){
    if(document.getElementById('mi-css')) return;
    var s = document.createElement('style'); s.id = 'mi-css';
    s.textContent = [
        '#mi-modal{position:fixed;inset:0;z-index:10000;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,.65);padding:12px;}',
        '#mi-box{width:100%;max-width:660px;max-height:92vh;overflow-y:auto;border-radius:14px;color:var(--text-color,#1e293b);}',
        '.dark #mi-box{background:#131625;border:1px solid rgba(255,255,255,.07);}',
        'body:not(.dark) #mi-box{background:#fff;border:1px solid #e2e8f0;box-shadow:0 20px 60px rgba(0,0,0,.18);}',
        '#mi-head{padding:18px 20px 14px;display:flex;justify-content:space-between;align-items:flex-start;position:sticky;top:0;z-index:2;border-radius:14px 14px 0 0;}',
        '.dark #mi-head{background:#131625;border-bottom:1px solid rgba(255,255,255,.07);}',
        'body:not(.dark) #mi-head{background:#fff;border-bottom:1px solid #e2e8f0;}',
        '#mi-body{padding:16px 20px 24px;}',
        '.mi-section{margin-bottom:18px;}',
        '.mi-section-title{font-size:12px;font-weight:600;text-transform:uppercase;letter-spacing:.6px;margin:0 0 10px;color:var(--text-muted,#94a3b8);}',
        '.mi-stat-row{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin-bottom:16px;}',
        '.mi-stat{border-radius:10px;padding:10px 12px;text-align:center;}',
        '.dark .mi-stat{background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.07);}',
        'body:not(.dark) .mi-stat{background:#f8fafc;border:1px solid #e2e8f0;}',
        '.mi-stat-val{font-size:22px;font-weight:700;line-height:1;}',
        '.mi-stat-lbl{font-size:10px;color:var(--text-muted,#94a3b8);margin-top:3px;text-transform:uppercase;}',
        /* Kurs-Balken */
        '.mi-course{margin-bottom:10px;}',
        '.mi-course-top{display:flex;justify-content:space-between;font-size:13px;margin-bottom:4px;}',
        '.mi-bar-bg{height:8px;border-radius:4px;overflow:hidden;}',
        '.dark .mi-bar-bg{background:rgba(255,255,255,.08);}',
        'body:not(.dark) .mi-bar-bg{background:#e2e8f0;}',
        '.mi-bar-fill{height:100%;border-radius:4px;transition:width .6s ease;}',
        /* Aktivitaets-Chart */
        '.mi-act-chart{display:flex;align-items:flex-end;gap:4px;height:60px;padding:0 2px;}',
        '.mi-act-bar-wrap{flex:1;display:flex;flex-direction:column;align-items:center;gap:2px;}',
        '.mi-act-bar{width:100%;border-radius:3px 3px 0 0;min-height:2px;transition:height .4s ease;}',
        '.mi-act-lbl{font-size:9px;color:var(--text-muted,#94a3b8);}',
        /* KI-Karte */
        '.mi-ai-card{border-radius:12px;padding:14px 16px;margin-bottom:10px;}',
        '.dark .mi-ai-card{background:rgba(99,102,241,.1);border:1px solid rgba(99,102,241,.2);}',
        'body:not(.dark) .mi-ai-card{background:#eff6ff;border:1px solid #bfdbfe;}',
        '.mi-ai-card h4{margin:0 0 8px;font-size:13px;font-weight:600;}',
        '.mi-ai-list{margin:0;padding:0;list-style:none;}',
        '.mi-ai-list li{font-size:13px;line-height:1.5;padding:3px 0;display:flex;gap:6px;}',
        '.mi-ai-list li::before{content:"→";color:var(--primary,#6366f1);flex-shrink:0;}',
        /* Tags */
        '.mi-tag{display:inline-block;padding:3px 10px;border-radius:10px;font-size:11px;font-weight:600;margin:2px;}',
        '.mi-tag-green{background:rgba(34,197,94,.15);color:#16a34a;}',
        '.dark .mi-tag-green{color:#4ade80;}',
        '.mi-tag-red{background:rgba(239,68,68,.12);color:#dc2626;}',
        '.dark .mi-tag-red{color:#fca5a5;}',
        '.mi-tag-blue{background:rgba(59,130,246,.12);color:#2563eb;}',
        '.dark .mi-tag-blue{color:#93c5fd;}',
        /* Actions */
        '.mi-action-btn{display:inline-flex;align-items:center;gap:6px;padding:7px 14px;border-radius:8px;font-size:12px;font-weight:600;cursor:pointer;border:none;transition:all .2s;margin:3px;}',
        '.dark .mi-action-btn{background:rgba(255,255,255,.08);color:#ccc;border:1px solid rgba(255,255,255,.12);}',
        'body:not(.dark) .mi-action-btn{background:#f1f5f9;color:#475569;border:1px solid #e2e8f0;}',
        '.mi-action-btn:hover{transform:translateY(-1px);opacity:.9;}',
        '.mi-action-btn-primary{background:#6366f1!important;color:#fff!important;border-color:#6366f1!important;}',
        '@media(max-width:520px){.mi-stat-row{grid-template-columns:repeat(2,1fr);}.mi-act-chart{height:44px;}}'
    ].join('');
    document.head.appendChild(s);
}

/* ── Helpers ──────────────────────────────────────────────── */
function esc(s){ return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
function fmtDate(d){ return d ? new Date(d).toLocaleDateString('de-DE') : '–'; }
function daysSince(d){ return d ? Math.floor((Date.now()-new Date(d))/86400000) : 999; }

/* ── Engagement Score ─────────────────────────────────────── */
function calcScore(t, videos14d){
    var s = 0;
    s += Math.min((t.total_posts||0)*5, 30);
    s += Math.min((t.total_chats||0)*2, 20);
    s += Math.min((t.total_comments||0)*3, 15);
    s += Math.min((t.webinars||0)*10, 20);
    s += Math.min(videos14d*3, 15);
    return Math.min(s, 100);
}

function scoreLabel(s){
    if(s >= 70) return {label:'Sehr aktiv', cls:'mi-tag-green'};
    if(s >= 35) return {label:'Moderat', cls:'mi-tag-blue'};
    return {label:'Inaktiv', cls:'mi-tag-red'};
}

/* ── Main Modal ───────────────────────────────────────────── */
async function openInsight(memberId){
    document.getElementById('mi-modal')?.remove();
    injectCSS();

    // Skeleton
    var overlay = document.createElement('div'); overlay.id='mi-modal';
    overlay.innerHTML = '<div id="mi-box"><div id="mi-head"><div><div class="mi-skel" style="height:18px;width:180px;border-radius:6px;background:rgba(128,128,128,.15);animation:ahSk 1.4s infinite;"></div></div><button id="mi-close" style="background:none;border:none;font-size:22px;cursor:pointer;color:var(--text-muted,#94a3b8);">✕</button></div><div id="mi-body" style="padding:20px;"><div class="mi-skel" style="height:220px;border-radius:10px;background:rgba(128,128,128,.1);animation:ahSk 1.4s infinite;"></div></div></div>';
    document.body.appendChild(overlay);
    overlay.querySelector('#mi-close').addEventListener('click', ()=>overlay.remove());
    overlay.addEventListener('click', e=>{ if(e.target===overlay) overlay.remove(); });

    var d;
    try { d = await API.get('/admin/members/'+memberId+'/insight'); }
    catch(e){ document.getElementById('mi-body').innerHTML = '<p style="color:#ef4444;padding:20px;">Fehler beim Laden.</p>'; return; }

    if(!d){ document.getElementById('mi-body').innerHTML = '<p style="padding:20px;">Keine Daten.</p>'; return; }

    renderInsight(d, overlay);
}

/* ── Render ───────────────────────────────────────────────── */
function renderInsight(d, overlay){
    var m = d.member, beh = d.behavior, ai = d.analysis || {};
    var t = beh.totals || {};
    var name = m.first_name || m.name || m.email;
    var score = calcScore(t, beh.videos_14d||0);
    var sl = scoreLabel(score);
    var ds = daysSince(m.last_login_at);

    // Header
    document.getElementById('mi-head').innerHTML =
        '<div><h3 style="margin:0;font-size:17px;">'+esc(name)+'</h3>'+
        '<p style="margin:2px 0 0;font-size:12px;color:var(--text-muted,#94a3b8);">'+esc(m.email)+'</p></div>'+
        '<div style="display:flex;align-items:center;gap:8px;">'+
        '<span class="mi-tag '+sl.cls+'" style="font-size:12px;">'+sl.label+'</span>'+
        '<button id="mi-close" style="background:none;border:none;font-size:22px;cursor:pointer;color:var(--text-muted,#94a3b8);">✕</button>'+
        '</div>';
    document.getElementById('mi-close').addEventListener('click', ()=>overlay.remove());

    var body = document.getElementById('mi-body');

    /* — Stats — */
    var lastLogin = ds < 999 ? ds+'d ago' : 'Nie';
    body.innerHTML =
    '<div class="mi-stat-row">'+
        statBox(score+'%', 'Engagement')+
        statBox((t.total_posts||0)+(t.total_comments||0), 'Posts/Komm.')+
        statBox(t.total_chats||0, 'KI-Chats')+
        statBox(ds < 999 ? ds+'d' : '–', 'Letzter Login')+
    '</div>'+

    /* — Aktivitaets-Wochen-Chart — */
    actChart(beh.act_weekly||[])+

    /* — Kurs-Fortschritt — */
    courseSection(beh.courses||[])+

    /* — KI-Analyse — */
    aiSection(ai)+

    /* — Aktions-Buttons — */
    actionsSection(m, ai);

    bindActions(m.id, name, body, overlay);
}

function statBox(val, lbl){
    return '<div class="mi-stat"><div class="mi-stat-val">'+esc(val)+'</div><div class="mi-stat-lbl">'+esc(lbl)+'</div></div>';
}

function actChart(weekly){
    if(!weekly.length) return '';
    var max = Math.max(1, ...weekly.map(w=>(w.posts||0)+(w.chats||0)+(w.comments||0)));
    var labels = ['W-3','W-2','W-1','Jetzt'];
    // Sicherstellen: 4 Wochen, neueste zuerst
    var weeks = [0,1,2,3].map(function(i){
        var w = weekly.find(x=>parseInt(x.week_ago)===i);
        return w ? (parseInt(w.posts||0)+parseInt(w.chats||0)+parseInt(w.comments||0)) : 0;
    }).reverse();

    var bars = weeks.map(function(v,i){
        var h = Math.round((v/max)*52)+4;
        var isNow = i===3;
        return '<div class="mi-act-bar-wrap">'+
            '<div class="mi-act-bar" style="height:'+h+'px;background:'+(isNow?'#6366f1':'rgba(99,102,241,.35)')+';" title="'+v+' Aktionen"></div>'+
            '<div class="mi-act-lbl">'+labels[i]+'</div>'+
        '</div>';
    }).join('');

    return '<div class="mi-section">'+
        '<p class="mi-section-title">Aktivitaet (4 Wochen)</p>'+
        '<div class="mi-act-chart">'+bars+'</div>'+
    '</div>';
}

function courseSection(courses){
    if(!courses.length) return '<div class="mi-section"><p class="mi-section-title">Kurs-Fortschritt</p><p style="font-size:13px;color:var(--text-muted,#94a3b8);">Keine Einschreibungen.</p></div>';
    var rows = courses.map(function(c){
        var pct = Math.min(100, parseInt(c.progress_percent)||0);
        var color = c.completed ? '#22c55e' : pct > 50 ? '#6366f1' : '#f97316';
        return '<div class="mi-course">'+
            '<div class="mi-course-top"><span>'+esc(c.title)+'</span><span style="font-weight:600;">'+pct+'%'+(c.completed?' ✓':'')+'</span></div>'+
            '<div class="mi-bar-bg"><div class="mi-bar-fill" style="width:'+pct+'%;background:'+color+'"></div></div>'+
        '</div>';
    }).join('');
    return '<div class="mi-section"><p class="mi-section-title">Kurs-Fortschritt</p>'+rows+'</div>';
}

function aiSection(ai){
    if(!ai || !ai.profile) return '';
    var strengths = (ai.strengths||[]).map(s=>'<li>'+esc(s)+'</li>').join('');
    var risks     = (ai.risks||[]).map(s=>'<li>'+esc(s)+'</li>').join('');
    return '<div class="mi-section">'+
        '<p class="mi-section-title">KI-Analyse</p>'+
        '<div class="mi-ai-card">'+
            '<h4>&#129302; Profil</h4>'+
            '<p style="margin:0;font-size:13px;line-height:1.6;">'+esc(ai.profile)+'</p>'+
        '</div>'+
        (strengths ? '<div style="margin-bottom:8px;"><p style="font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.5px;color:#22c55e;margin:0 0 4px;">Staerken</p><ul class="mi-ai-list">'+strengths+'</ul></div>' : '')+
        (risks ? '<div><p style="font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.5px;color:#ef4444;margin:0 0 4px;">Risiken</p><ul class="mi-ai-list">'+risks+'</ul></div>' : '')+
    '</div>';
}

function actionsSection(m, ai){
    var actions = ai.actions || ['Nachricht senden', 'Zu Kurs einladen'];
    var btns = actions.map(function(a, i){
        return '<button class="mi-action-btn'+(i===0?' mi-action-btn-primary':'')+'" data-action="'+esc(a)+'">'+esc(a)+'</button>';
    }).join('');
    return '<div class="mi-section">'+
        '<p class="mi-section-title">Empfohlene Aktionen</p>'+
        '<div>'+btns+
        '<button class="mi-action-btn" data-action="__mail">✉️ E-Mail senden</button>'+
        '<button class="mi-action-btn" data-action="__login">🔑 Als Member einloggen</button>'+
        '</div>'+
    '</div>';
}

function bindActions(memberId, name, body, overlay){
    body.querySelectorAll('.mi-action-btn').forEach(function(btn){
        btn.addEventListener('click', async function(){
            var a = btn.dataset.action;
            if(a === '__mail'){
                var subject = prompt('Betreff?', 'Hey '+name+'!');
                if(!subject) return;
                var msg = prompt('Nachricht?');
                if(!msg) return;
                await API.post('/admin/members/'+memberId+'/mail', {subject, message: msg});
                if(typeof Toast !== 'undefined') Toast.success('E-Mail gesendet!');
            } else if(a === '__login'){
                var res = await API.post('/admin/members/'+memberId+'/login-as');
                if(res?.token) window.open(res.url+'?imp_token='+encodeURIComponent(res.token), '_blank');
            } else {
                if(typeof Toast !== 'undefined') Toast.info(a+' — Feature bald verfuegbar.');
            }
        });
    });
}

/* ── Public API ───────────────────────────────────────────── */
window.openMemberInsight = openInsight;

/* ── Hook in bestehende Member-Liste (👁️ Button) ─────────── */
document.addEventListener('click', function(e){
    var btn = e.target.closest('[data-insight-btn]');
    if(btn) openInsight(btn.dataset.insightBtn);
});

/* ── Detail-Button in admin-members-v2.js ergaenzen ──────── */
var _orig = window.PageAdminMembers;
if(typeof _orig === 'function'){
    window.PageAdminMembers = async function(p, el){
        await _orig(p, el);
        // Insight-Buttons nach Render einfuegen
        setTimeout(function(){
            document.querySelectorAll('.member-detail-btn').forEach(function(btn){
                var id = btn.dataset.id; if(!id) return;
                var ib = document.createElement('button');
                ib.className = 'btn btn-ghost btn-sm';
                ib.title = 'KI-Analyse';
                ib.innerHTML = '&#128202;';
                ib.dataset.insightBtn = id;
                btn.parentNode.insertBefore(ib, btn.nextSibling);
            });
        }, 400);
    };
}

})();
