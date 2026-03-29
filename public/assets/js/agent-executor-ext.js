/**
 * agent-executor-ext.js v1.1
 * v1.1: + build_business Action (Full Business Builder)
 * Erweitert den Agent Executor um neue Aktionen.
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
    build_business:       {icon:'&#128640;',label:'Komplettes Business erstellen',color:'#7c3aed',confirm:'Business Builder starten? Erstellt Kurs + Webinar + Funnel + Pages + Push + E-Mails (ca. 20 Credits)'},
};

var EXT_ACTION_NAMES = Object.keys(EXT_ACTIONS);

/* ── Click Handler fuer ext-Endpoint ── */
document.addEventListener('click', function(e){
    var goBtn = e.target.closest('.ba-exec-go');
    if(!goBtn) return;
    var card = goBtn.closest('.ba-exec-card');
    if(!card) return;

    var data;
    try { data = JSON.parse(card.dataset.exec); } catch(_){ return; }

    /* build_business → eigener Handler in execute-prompt.js */
    if(data.action === 'build_business') return;

    if(EXT_ACTION_NAMES.indexOf(data.action) === -1) return;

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

window._agentExecutor.EXT_ACTIONS = EXT_ACTIONS;
console.log('[ExecutorExt] v1.1 \u2014 +9 Aktionen inkl. Business Builder');
})();
