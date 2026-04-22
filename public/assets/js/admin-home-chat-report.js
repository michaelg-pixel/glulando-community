/**
 * admin-home-chat-report v1.0
 * ---------------------------------------------------------------------------
 * Erweitert den Admin-Home Chat um:
 *   1. Zeit-basiertes Auto-Briefing beim ersten Seitenaufruf am Tag
 *      (Morgen / Mittag / Nachmittag / Abend)
 *   2. On-Demand Chips: "Tagesreport", "Heute-Todo", "Wochencheck"
 *      -> On-demand Report-Karte im Chat, KEIN KI-Call, KEINE Credits.
 *
 * Nutzt existierenden Endpoint: GET /admin/home-insights
 * Keine Backend-Aenderung. Mobile-first. Max 300 Zeilen.
 * ---------------------------------------------------------------------------
 */
(function(){

var LS_KEY_PREFIX = 'glu:home:briefing:';
var _injected = false;
var _dataCache = null;

function isAdminHome(){ return location.pathname === '/admin/home'; }

function todayKey(){
    var d = new Date();
    return d.getFullYear()+'-'+(d.getMonth()+1)+'-'+d.getDate();
}

function timePeriod(){
    var h = new Date().getHours();
    if (h >= 5  && h < 11) return 'morning';
    if (h >= 11 && h < 14) return 'midday';
    if (h >= 14 && h < 18) return 'afternoon';
    if (h >= 18 && h < 23) return 'evening';
    return 'night';
}

function greeting(period){
    return {
        morning:   'Guten Morgen!',
        midday:    'Mahlzeit!',
        afternoon: 'Hey!',
        evening:   'N\u0027 Abend!',
        night:     'Noch wach?'
    }[period] || 'Hey!';
}

/* ============================================================
 *  Daten laden
 * ============================================================ */
async function loadData(){
    if (_dataCache) return _dataCache;
    try {
        var data = await API.get('/admin/home-insights');
        _dataCache = data;
        return data;
    } catch(e){ return null; }
}

/* ============================================================
 *  Karten bauen
 * ============================================================ */
function fmtDelta(values){
    if (!values || values.length < 2) return { today: 0, yesterday: 0, delta: 0 };
    var today = values[values.length-1]?.value || 0;
    var yesterday = values[values.length-2]?.value || 0;
    return { today: today, yesterday: yesterday, delta: today - yesterday };
}

function buildBriefingCard(data, period){
    if (!data) return '';
    var sp = data.sparklines || {};
    var ins = data.insights || [];
    var br = data.burn_rate || {};
    var on = data.online_users || {};

    var newMembers = fmtDelta(sp.member_growth || []);
    var posts7d = (sp.posts || []).reduce(function(a,b){return a+(b.value||0);}, 0);
    var chats7d = (sp.chats || []).reduce(function(a,b){return a+(b.value||0);}, 0);

    var title, lines = [];
    if (period === 'morning'){
        title = '\u2600\ufe0f Morgen-Briefing';
        lines.push('Gestern: <b>'+newMembers.yesterday+' neue Member</b>, '+(sp.posts?.[sp.posts.length-2]?.value||0)+' Posts.');
        if (br.level === 'critical') lines.push('\u26a0\ufe0f <b>'+br.balance+' Credits</b> \u2014 reicht ca. '+br.days_left+' Tage.');
        else if (br.level === 'warning') lines.push('Credits: '+br.balance+' \u2014 '+br.days_left+' Tage Reichweite.');
        var churn = ins.find(function(i){return i.type==='churn_warning';});
        if (churn) lines.push('Heute wichtig: <b>'+churn.members.length+' Member</b> drohen abzuspringen (KI-Push l\u00e4uft).');
        lines.push('\u{1F3AF} Fokus heute: 1 Content erstellen, Community-Feed checken.');
    } else if (period === 'midday'){
        title = '\u{1F55B} Mittags-Check';
        lines.push('Heute bisher: <b>'+newMembers.today+' neue Member</b>, '+(on.total_online||0)+' gerade online.');
        lines.push('Woche: '+posts7d+' Posts, '+chats7d+' KI-Chats.');
        if (br.used_24h > br.daily_avg * 1.5 && br.daily_avg > 0){
            lines.push('\u{1F4CA} Heute <b>'+br.used_24h+' Credits</b> \u2014 \u00fcber Tagesschnitt ('+br.daily_avg+').');
        }
    } else if (period === 'afternoon'){
        title = '\u{1F4C8} Nachmittags-Stand';
        lines.push('Heute: <b>'+newMembers.today+' neue Member</b>, '+(on.total_online||0)+' online.');
        var topPost = ins.find(function(i){return i.type==='top_post';});
        if (topPost) lines.push('\u{1F525} Top-Post: '+topPost.multiplier+'x \u00fcber Schnitt \u2014 von '+topPost.author+'.');
        else lines.push('Noch kein Top-Post heute \u2014 gute Zeit f\u00fcr einen neuen Beitrag.');
    } else if (period === 'evening'){
        title = '\u{1F319} Tages-Bilanz';
        lines.push('<b>Heute:</b> '+newMembers.today+' neue Member, '+(sp.posts?.[sp.posts.length-1]?.value||0)+' Posts, '+(sp.chats?.[sp.chats.length-1]?.value||0)+' KI-Chats.');
        var deltaEmoji = newMembers.delta > 0 ? '\u2705 +'+newMembers.delta : (newMembers.delta < 0 ? '\u2193 '+newMembers.delta : '\u2192 0');
        lines.push('Vs. gestern: '+deltaEmoji+' Member.');
        if (data.auto_push_sent > 0) lines.push('\u{1F916} KI hat '+data.auto_push_sent+' Re-Engagement Push gesendet.');
        lines.push('\u{1F4A4} Morgen startet mit frischem Briefing.');
    } else {
        return '';
    }

    return '<div class="ahr-card ahr-briefing">'+
        '<div class="ahr-head"><span class="ahr-greet">'+greeting(period)+'</span><span class="ahr-time">'+new Date().toLocaleTimeString('de-DE',{hour:'2-digit',minute:'2-digit'})+'</span></div>'+
        '<div class="ahr-title">'+title+'</div>'+
        '<div class="ahr-body">'+lines.map(function(l){return '<div class="ahr-line">'+l+'</div>';}).join('')+'</div>'+
    '</div>';
}

function buildTodoCard(data){
    if (!data) return '';
    var ins = data.insights || [];
    var br = data.burn_rate || {};
    var todos = [];

    if (br.level === 'critical') todos.push({ t:'Credits aufladen', sub:'Nur noch '+br.balance+' \u2014 dringend', to:'/admin/credits', icon:'\u{1F4B0}' });
    var funnel = ins.find(function(i){return i.type==='funnel_anomaly';});
    if (funnel) todos.push({ t:'Funnel "'+funnel.funnel_name+'" optimieren', sub:funnel.dropoff+'% Drop-off', to:'/admin/funnels', icon:'\u{1F4C9}' });
    var top = ins.find(function(i){return i.type==='top_post';});
    if (top) todos.push({ t:'Top-Post nachschieben', sub:'Dein letzter Post l\u00e4uft '+top.multiplier+'x besser', to:'/admin/community', icon:'\u{1F525}' });
    var courses = ins.find(function(i){return i.type==='course_completions';});
    if (courses) todos.push({ t:'Gratulations-Post schreiben', sub:courses.count+' Member haben gestern einen Kurs fertig gemacht', to:'/admin/community', icon:'\u{1F393}' });
    if (todos.length < 3) todos.push({ t:'Content f\u00fcr morgen planen', sub:'ContentFlow', to:'/admin/contentflow', icon:'\u{1F4DD}' });
    if (todos.length < 3) todos.push({ t:'Community-Feed moderieren', sub:'Neue Posts pr\u00fcfen', to:'/admin/community', icon:'\u{1F4AC}' });

    var rows = todos.slice(0,5).map(function(t){
        return '<button class="ahr-todo" data-nav="'+t.to+'"><span class="ahr-todo-ico">'+t.icon+'</span><div class="ahr-todo-txt"><div class="ahr-todo-t">'+t.t+'</div><div class="ahr-todo-s">'+t.sub+'</div></div><span class="ahr-todo-arr">\u203a</span></button>';
    }).join('');

    return '<div class="ahr-card"><div class="ahr-title">\u{1F3AF} Deine Top-Aufgaben heute</div><div class="ahr-todos">'+rows+'</div></div>';
}

function buildWeekCard(data){
    if (!data) return '';
    var sp = data.sparklines || {};
    var sum = function(arr){ return (arr||[]).reduce(function(a,b){return a+(b.value||0);},0); };
    var mg = sum(sp.member_growth), cu = sum(sp.credit_usage), ps = sum(sp.posts), au = sum(sp.active_users);
    return '<div class="ahr-card"><div class="ahr-title">\u{1F4CA} Wochen-Check (7 Tage)</div>'+
        '<div class="ahr-grid">'+
          '<div class="ahr-kpi"><div class="ahr-kv">'+mg+'</div><div class="ahr-kl">Neue Member</div></div>'+
          '<div class="ahr-kpi"><div class="ahr-kv">'+ps+'</div><div class="ahr-kl">Posts</div></div>'+
          '<div class="ahr-kpi"><div class="ahr-kv">'+au+'</div><div class="ahr-kl">Aktive</div></div>'+
          '<div class="ahr-kpi"><div class="ahr-kv">'+cu+'</div><div class="ahr-kl">Credits</div></div>'+
        '</div></div>';
}

/* ============================================================
 *  Rendern
 * ============================================================ */
function appendCard(html, id){
    var msgs = document.getElementById('ah-msgs');
    if (!msgs || !html) return;
    var old = id ? document.getElementById(id) : null;
    if (old) old.remove();
    var div = document.createElement('div');
    div.className = 'ah-msg ah-msg-ai';
    if (id) div.id = id;
    div.innerHTML = '<div class="ah-dot"></div><div class="ah-bub" style="max-width:92%;width:100%;padding:0;background:transparent;border:0">'+html+'</div>';
    msgs.appendChild(div);
    msgs.scrollTop = msgs.scrollHeight;
}

async function showBriefing(){
    var data = await loadData();
    if (!data) return;
    appendCard(buildBriefingCard(data, timePeriod()), 'ahr-briefing-msg');
}

async function showTodo(){
    _dataCache = null; // fresh reload
    var data = await loadData();
    appendCard(buildTodoCard(data), 'ahr-todo-msg');
}

async function showWeek(){
    _dataCache = null;
    var data = await loadData();
    appendCard(buildWeekCard(data), 'ahr-week-msg');
}

async function showReport(){
    _dataCache = null;
    var data = await loadData();
    if (!data) return;
    var html = buildBriefingCard(data, timePeriod()) + buildTodoCard(data);
    appendCard(html, 'ahr-report-msg');
}

/* ============================================================
 *  Auto-Briefing einmal pro Tages-Zeitraum
 * ============================================================ */
async function autoBriefingIfNew(){
    var period = timePeriod();
    if (period === 'night') return;
    var key = LS_KEY_PREFIX + todayKey() + ':' + period;
    try { if (localStorage.getItem(key)) return; } catch(e){}
    setTimeout(async function(){
        await showBriefing();
        try { localStorage.setItem(key, '1'); } catch(e){}
    }, 2800);
}

/* ============================================================
 *  Chips injizieren
 * ============================================================ */
function injectChips(){
    var box = document.getElementById('ah-chips');
    if (!box || box.dataset.ahrInjected === '1') return;
    box.dataset.ahrInjected = '1';
    var items = [
        { l:'\u{1F4CA} Tagesreport', fn: showReport },
        { l:'\u{1F3AF} Heute-Todo',  fn: showTodo },
        { l:'\u{1F4C8} Wochencheck', fn: showWeek }
    ];
    items.forEach(function(it){
        var b = document.createElement('button');
        b.className = 'ah-chip ahr-chip';
        b.textContent = it.l;
        b.addEventListener('click', function(e){ e.preventDefault(); e.stopPropagation(); it.fn(); });
        box.insertBefore(b, box.firstChild);
    });
}

/* ============================================================
 *  CSS
 * ============================================================ */
function injectCSS(){
    if (document.getElementById('ahr-css')) return;
    var s = document.createElement('style'); s.id = 'ahr-css';
    s.textContent = [
        '.ahr-card{background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:12px 14px;margin-bottom:8px}',
        '.ahr-briefing{background:linear-gradient(135deg,#eef2ff,#f0fdf4);border-color:#c7d2fe}',
        '.ahr-head{display:flex;justify-content:space-between;align-items:baseline;margin-bottom:4px}',
        '.ahr-greet{font-size:13px;font-weight:700;color:#4f46e5}',
        '.ahr-time{font-size:10px;color:#94a3b8}',
        '.ahr-title{font-size:13px;font-weight:700;color:#1e293b;margin:2px 0 8px}',
        '.ahr-body .ahr-line{font-size:12px;line-height:1.55;color:#475569;margin:3px 0}',
        '.ahr-body b{color:#1e293b}',
        '.ahr-todos{display:flex;flex-direction:column;gap:6px;margin-top:6px}',
        '.ahr-todo{display:flex;align-items:center;gap:10px;padding:8px 10px;border-radius:10px;border:1px solid #e2e8f0;background:#f8fafc;cursor:pointer;text-align:left;transition:all .15s;width:100%}',
        '.ahr-todo:hover{background:#eef2ff;border-color:#818cf8;transform:translateX(2px)}',
        '.ahr-todo-ico{font-size:18px;flex-shrink:0}',
        '.ahr-todo-txt{flex:1;min-width:0}',
        '.ahr-todo-t{font-size:12px;font-weight:600;color:#1e293b;line-height:1.3}',
        '.ahr-todo-s{font-size:10px;color:#64748b;margin-top:1px}',
        '.ahr-todo-arr{color:#94a3b8;font-size:18px;font-weight:700}',
        '.ahr-grid{display:grid;grid-template-columns:1fr 1fr 1fr 1fr;gap:6px;margin-top:6px}',
        '.ahr-kpi{background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:8px;text-align:center}',
        '.ahr-kv{font-size:18px;font-weight:800;color:#4f46e5;line-height:1.1}',
        '.ahr-kl{font-size:9px;text-transform:uppercase;color:#64748b;margin-top:2px;font-weight:600}',
        '.ahr-chip{background:#eef2ff!important;border-color:#c7d2fe!important;color:#4f46e5!important;font-weight:600!important}',
        '.ahr-chip:hover{background:#e0e7ff!important;color:#3730a3!important}',
        '@media(max-width:640px){',
        ' .ahr-grid{grid-template-columns:1fr 1fr}',
        ' .ahr-kv{font-size:15px}',
        ' .ahr-todo-ico{font-size:16px}',
        ' .ahr-todo-t{font-size:11px}',
        '}'
    ].join('\n');
    document.head.appendChild(s);
}

/* ============================================================
 *  Init + Route-Watch
 * ============================================================ */
function init(){
    if (!isAdminHome() || _injected) return;
    _injected = true;
    injectCSS();
    var tries = 0;
    var iv = setInterval(function(){
        tries++;
        if (document.getElementById('ah-chips') && document.getElementById('ah-msgs')){
            injectChips();
            autoBriefingIfNew();
            clearInterval(iv);
        } else if (tries > 30){ clearInterval(iv); }
    }, 200);
}

var _lastPath = '';
setInterval(function(){
    if (location.pathname !== _lastPath){
        _lastPath = location.pathname;
        if (!isAdminHome()) _injected = false;
    }
    if (isAdminHome() && !_injected) init();
}, 500);

if (isAdminHome()) init();

console.log('[admin-home-chat-report] v1.0 geladen');
})();
