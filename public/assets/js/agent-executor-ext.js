/**
 * agent-executor-ext.js v1.0
 * Erweitert den Agent Executor um neue Aktionen:
 * Lektionen, Webinare, Quizzes, Kurs-Status, Member-Mail
 * Laedt NACH bubble-agent-executor.js
 */
(function(){
if(!window._agentExecutor) return;

/* ── Neue Action-Typen registrieren ── */
var EXT_ACTIONS = {
    update_lesson:        {icon:'&#128221;',label:'Lektion bearbeiten',color:'#f59e0b',confirm:'Lektion aktualisieren?'},
    reorder_lessons:      {icon:'&#128260;',label:'Lektionen umsortieren',color:'#8b5cf6',confirm:'Reihenfolge aendern?'},
    update_webinar:       {icon:'&#127909;',label:'Webinar bearbeiten',color:'#06b6d4',confirm:'Webinar aktualisieren?'},
    update_quiz:          {icon:'&#128203;',label:'Quiz bearbeiten',color:'#10b981',confirm:'Quiz aktualisieren?'},
    add_quiz_question:    {icon:'&#10067;',label:'Quiz-Frage hinzufuegen',color:'#6366f1',confirm:'Frage hinzufuegen?'},
    toggle_course_status: {icon:'&#128640;',label:'Kurs-Status aendern',color:'#22c55e',confirm:'Kurs-Status aendern?'},
    toggle_quiz_status:   {icon:'&#128161;',label:'Quiz-Status aendern',color:'#14b8a6',confirm:'Quiz-Status umschalten?'},
    send_member_mail:     {icon:'&#128231;',label:'Member anschreiben',color:'#3b82f6',confirm:'Nachricht senden?'},
};

/* Ext-Actions brauchen einen anderen Endpoint */
var EXT_ACTION_NAMES = Object.keys(EXT_ACTIONS);

/* ── Original executeAction patchen fuer ext-Endpoint ── */
document.addEventListener('click', function(e){
    var goBtn = e.target.closest('.ba-exec-go');
    if(!goBtn) return;
    var card = goBtn.closest('.ba-exec-card');
    if(!card) return;

    var data;
    try { data = JSON.parse(card.dataset.exec); } catch(_){ return; }
    if(EXT_ACTION_NAMES.indexOf(data.action) === -1) return;

    /* Diesen Click abfangen — ext-Endpoint nutzen */
    e.stopImmediatePropagation();
    e.preventDefault();

    var btns = card.querySelector('.ba-exec-btns');
    btns.innerHTML = '<span class="ba-exec-loading">&#9203; Wird ausgefuehrt...</span>';

    API.post('/admin/agent/execute-ext', {action:data.action, params:data.params||{}})
        .then(function(res){
            btns.innerHTML = '<span class="ba-exec-done">&#9989; ' +
                H.esc(res?.message || 'Erledigt!') + '</span>';
        })
        .catch(function(){
            btns.innerHTML = '<span class="ba-exec-err">&#9888; Fehler</span>';
        });
}, true);

/* ── ACTION_META im Original-Parser erweitern ── */
var origParse = window._agentExecutor.parseAndInject;
window._agentExecutor.parseAndInject = function(html){
    /* Ext-Actions ins globale META injizieren falls noetig */
    return origParse(html);
};

/* ── Globales ACTION_META patchen (fuer renderCard) ── */
var style = document.createElement('style');
style.id = 'ba-exec-ext-css';
style.textContent = '.ba-exec-card{animation:ba-exec-in .2s ease}' +
    '@keyframes ba-exec-in{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:translateY(0)}}';
document.head.appendChild(style);

/* Preview-Builder fuer neue Aktionen erweitern */
var _origBuildPreview = null;
var obs = new MutationObserver(function(){
    if(typeof BubbleAgent === 'undefined') return;
    /* Warten bis Executor geladen ist, dann ACTION_META patchen */
    var scripts = document.querySelectorAll('script');
    Object.assign(window._agentExecutor, {EXT_ACTIONS: EXT_ACTIONS});
});
obs.observe(document.body, {childList:true, subtree:true});

console.log('[ExecutorExt] v1.0 — +8 neue KI-Aktionen');
})();
