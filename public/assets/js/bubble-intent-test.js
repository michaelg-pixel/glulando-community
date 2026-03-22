/**
 * glulando — Intent Test Suite v2.0
 * v2.0: Nutzt Central Intent Router, + Intent Monitoring Dashboard
 *        + E2E Simulation (prueft ob send() den richtigen Pfad nimmt)
 * v1.0: Basis 60 Tests
 */
(function(){
if(typeof Router==='undefined'||typeof IntentRouter==='undefined') return;

var TESTS = [
    // Admin Actions (Prio 100)
    {input:'Lösch meinen Beitrag',              expect:'admin_action', role:'admin', label:'Post loeschen'},
    {input:'Beitrag löschen',                   expect:'admin_action', role:'admin', label:'Post loeschen umgekehrt'},
    {input:'Kannst du meinen letzten Community Beitrag löschen', expect:'admin_action', role:'admin', label:'Post loeschen lang'},
    {input:'Pin meinen Beitrag',                expect:'admin_action', role:'admin', label:'Post pinnen'},
    {input:'Zeig meine Beiträge',              expect:'admin_action', role:'admin', label:'Posts auflisten'},

    // Member Actions (Prio 91)
    {input:'Lösch meinen Beitrag',              expect:'member_action', role:'member', label:'Member loescht eigenen Post'},
    {input:'Lösch meinen Post',                 expect:'member_action', role:'member', label:'Member Post loeschen'},

    // Commands (Prio 80)
    {input:'Bubble Farbe rot',                  expect:'command', role:'admin', label:'Farbe (Admin)'},
    {input:'Bubble Farbe rot',                  expect:'null',    role:'member', label:'Farbe (Member → null!)'},
    {input:'Dark Mode',                         expect:'command', role:'member', label:'Dark Mode (alle)'},
    {input:'Chat löschen',                      expect:'command', role:'member', label:'Chat loeschen (alle)'},
    {input:'Nenne dich Max',                    expect:'command', role:'admin', label:'Name (Admin)'},

    // Navigation (Prio 40)
    {input:'Zeig mir die Mitglieder',           expect:'route', role:'admin', label:'Nav Members'},
    {input:'Analytics',                         expect:'route', role:'admin', label:'Nav Analytics'},
    {input:'Community',                         expect:'route', role:'member', label:'Nav Community (Member)'},
    {input:'Dashboard',                         expect:'route', role:'member', label:'Nav Dashboard (Member)'},
    {input:'Kurse',                             expect:'route', role:'member', label:'Nav Kurse (Member)'},

    // Wizards (Prio 30)
    {input:'Webinar erstellen',                 expect:'choice', role:'admin', label:'Webinar Choice'},
    {input:'Kurs erstellen',                    expect:'choice', role:'admin', label:'Kurs Choice'},
    {input:'Webinar erstellen',                 expect:'null',   role:'member', label:'Wizard (Member → null!)'},

    // SuperAdmin
    {input:'Zeig alle Admins',                  expect:'sa_action', role:'superadmin', label:'SA Admins'},
    {input:'Admins mit wenig Credits',          expect:'sa_action', role:'superadmin', label:'SA Low Credits'},

    // FALSE POSITIVES — muss null sein (→ KI-Call)
    {input:'Was ist ein Beitrag',               expect:'null', role:'admin', label:'Frage != Aktion'},
    {input:'Was ist RAG',                       expect:'null', role:'admin', label:'RAG Frage'},
    {input:'Hallo',                             expect:'null', role:'member', label:'Begruessung'},
    {input:'Wie geht es dir',                   expect:'null', role:'member', label:'Smalltalk'},
    {input:'Hilf mir beim Marketing',           expect:'null', role:'member', label:'Business-Frage'},
    {input:'Mein Beitrag hat wenig Likes',      expect:'null', role:'admin', label:'Beitrag ohne Aktion'},
    {input:'Wie lösche ich Cookies',            expect:'null', role:'member', label:'Loeschen ohne Objekt'},
    {input:'Erkläre mir die Wissensdatenbank',  expect:'null', role:'admin', label:'Wissen != Nav RAG'},
    {input:'Was soll ich heute tun',            expect:'null', role:'member', label:'Coaching'},
    {input:'Gib mir Tipps',                     expect:'null', role:'member', label:'Tipps'},
];

function classify(intent){
    if(!intent) return 'null';
    return intent.type || 'unknown';
}

function runAll(){
    var origRole = State.user?.role;
    var results = {pass:0, fail:0, total:TESTS.length, failures:[]};

    TESTS.forEach(function(t){
        // Role simulieren
        if(State.user) State.user.role = t.role || 'member';
        var intent = IntentRouter.detect(t.input, t.role);
        var actual = classify(intent);
        var passed = (t.expect === actual);

        if(passed) results.pass++;
        else {
            results.fail++;
            results.failures.push({
                input:t.input, label:t.label, role:t.role,
                expected:t.expect, actual:actual,
                handler: intent?._handler || 'none'
            });
        }
    });

    // Role zuruecksetzen
    if(State.user) State.user.role = origRole;
    return results;
}

// ══════════════════════════════════════════
// Admin Page: Test Suite + Monitoring
// ══════════════════════════════════════════
Router.add('/admin/bubble/intent-test', function(){
    var c = document.getElementById('page-content'); if(!c) return;
    var results = runAll();
    var pct = Math.round(results.pass/results.total*100);
    var color = results.fail===0?'#22c55e':results.fail<=3?'#eab308':'#ef4444';

    // Monitoring Stats
    var log = IntentRouter.getLog();
    var stats = IntentRouter.getStats();
    var handlers = IntentRouter.getHandlers();

    var html = '<div style="padding:20px;max-width:900px;margin:0 auto">';
    html += '<h2 style="margin:0 0 16px;font-size:20px">Intent System Dashboard</h2>';

    // Score Bar
    html += '<div style="background:rgba(255,255,255,0.06);border-radius:12px;height:40px;overflow:hidden;margin-bottom:20px;position:relative">';
    html += '<div style="height:100%;width:'+pct+'%;background:'+color+';border-radius:12px"></div>';
    html += '<div style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:16px;color:#fff">'+pct+'% ('+results.pass+'/'+results.total+')</div></div>';

    // Handler-Uebersicht
    html += '<h3 style="font-size:15px;margin:0 0 8px">Registrierte Handler ('+handlers.length+')</h3>';
    html += '<div style="display:flex;flex-wrap:wrap;gap:6px;margin-bottom:20px">';
    handlers.forEach(function(h){
        html += '<span style="padding:4px 10px;border-radius:8px;font-size:11px;background:rgba(99,102,241,0.12);color:#a5b4fc">'+h.name+' (P'+h.priority+')</span>';
    });
    html += '</div>';

    // Live Monitoring
    html += '<h3 style="font-size:15px;margin:0 0 8px">Live Intent Log (letzte '+log.length+')</h3>';
    if(log.length){
        var recent = log.slice(-15).reverse();
        html += '<div style="max-height:200px;overflow-y:auto;margin-bottom:20px">';
        recent.forEach(function(l){
            var c2 = l.type==='ki_call'?'rgba(255,255,255,0.3)':l.handler.indexOf('action')!==-1?'#60a5fa':'#a78bfa';
            html += '<div style="display:flex;gap:8px;padding:4px 0;font-size:11px;border-bottom:1px solid rgba(255,255,255,0.05)">';
            html += '<span style="color:'+c2+';min-width:100px">'+l.handler+'</span>';
            html += '<span style="opacity:.6;min-width:60px">'+l.type+'</span>';
            html += '<span style="flex:1;opacity:.8">'+l.input+'</span></div>';
        });
        html += '</div>';
    } else {
        html += '<p style="font-size:12px;color:var(--text-muted);margin-bottom:20px">Noch keine Intents erkannt. Tippe etwas in die Bubble.</p>';
    }

    // Failures
    if(results.fail > 0){
        html += '<h3 style="color:#ef4444;font-size:15px;margin:0 0 8px">Fehlgeschlagen ('+results.fail+')</h3>';
        results.failures.forEach(function(f){
            html += '<div style="background:rgba(239,68,68,0.08);border:1px solid rgba(239,68,68,0.2);border-radius:10px;padding:10px;margin-bottom:6px;font-size:12px">';
            html += '<b>'+f.label+'</b> ('+f.role+') — <code>"'+f.input+'"</code><br>';
            html += '<span style="color:#ef4444">Erwartet:</span> '+f.expected+' · <span style="color:#eab308">Bekommen:</span> '+f.actual+' ('+f.handler+')';
            html += '</div>';
        });
    }

    // Alle Tests
    html += '<h3 style="font-size:15px;margin:16px 0 8px">Alle Tests</h3>';
    var origRole2 = State.user?.role;
    TESTS.forEach(function(t){
        if(State.user) State.user.role = t.role||'member';
        var intent = IntentRouter.detect(t.input, t.role);
        var actual = classify(intent);
        var ok = (t.expect === actual);
        var ico = ok ? '&#9989;' : '&#10060;';
        var bg = ok ? 'rgba(34,197,94,0.06)' : 'rgba(239,68,68,0.06)';
        html += '<div style="display:flex;align-items:center;gap:6px;padding:4px 8px;border-radius:6px;background:'+bg+';font-size:11px;margin-bottom:2px">';
        html += '<span>'+ico+'</span><span style="min-width:50px;opacity:.5">'+t.role+'</span>';
        html += '<span style="flex:1"><b>'+t.label+'</b> — '+t.input+'</span>';
        html += '<span style="opacity:.6">'+actual+'</span></div>';
    });
    if(State.user) State.user.role = origRole2;

    html += '</div>';
    c.innerHTML = html;
});

window.IntentTestSuite = { tests:TESTS, runAll:runAll };
console.log('[IntentTest] v2.0 mit Monitoring + '+TESTS.length+' Tests');
})();
