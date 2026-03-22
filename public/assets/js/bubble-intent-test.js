/**
 * glulando — Intent Test Suite v1.0
 * 60+ Testfaelle fuer das Bubble-Intent-System.
 * Verhindert Regressionen: Jede Aenderung am Intent-System wird hiergegen geprueft.
 *
 * Route: /admin/bubble/intent-test (nur Admin/SuperAdmin)
 * Kann auch headless per Konsole laufen: IntentTestSuite.runAll()
 */
(function(){
if(typeof Router==='undefined'||typeof BubbleAgent==='undefined')return;

var TESTS = [

    // ══════════════════════════════════════════
    // ADMIN ACTIONS — Posts loeschen/pinnen
    // ══════════════════════════════════════════
    {input:'Lösch meinen Beitrag',              expect:'admin_action', label:'Post loeschen (direkt)'},
    {input:'Beitrag löschen',                   expect:'admin_action', label:'Post loeschen (umgekehrt)'},
    {input:'Kannst du meinen letzten Community Beitrag löschen', expect:'admin_action', label:'Post loeschen (langer Satz)'},
    {input:'Lösche den Post',                   expect:'admin_action', label:'Post loeschen (Post statt Beitrag)'},
    {input:'Entferne meinen Beitrag',           expect:'admin_action', label:'Post entfernen'},
    {input:'Delete my post',                    expect:'admin_action', label:'Post loeschen (englisch)'},
    {input:'Pin meinen Beitrag',                expect:'admin_action', label:'Post pinnen'},
    {input:'Beitrag anpinnen',                  expect:'admin_action', label:'Post anpinnen (umgekehrt)'},
    {input:'Kommentar löschen',                 expect:'admin_action', label:'Kommentar loeschen'},
    {input:'Zeig meine Beiträge',              expect:'admin_action', label:'Posts auflisten'},
    {input:'Welche Posts habe ich',             expect:'admin_action', label:'Posts auflisten (Frage)'},

    // ══════════════════════════════════════════
    // COMMANDS — Farbe, Name, DarkMode, Chat loeschen
    // ══════════════════════════════════════════
    {input:'Bubble Farbe rot',                  expect:'command', label:'Farbe aendern'},
    {input:'Ändere die Farbe zu #FF5500',       expect:'command', label:'Farbe Hex'},
    {input:'Nenne dich Max',                    expect:'command', label:'Name aendern'},
    {input:'Dark Mode',                         expect:'command', label:'Dark Mode'},
    {input:'Light Mode',                        expect:'command', label:'Light Mode'},
    {input:'Chat löschen',                      expect:'command', label:'Chat loeschen'},
    {input:'Lösch den Chat',                    expect:'command', label:'Chat loeschen (variante)'},
    {input:'Neuer Chat',                        expect:'command', label:'Chat neu starten'},

    // ══════════════════════════════════════════
    // NAVIGATION — sollte zu Seiten fuehren
    // ══════════════════════════════════════════
    {input:'Zeig mir die Mitglieder',           expect:'route', expectRoute:'/admin/members', label:'Navigation Members'},
    {input:'Analytics anzeigen',                expect:'route', expectRoute:'/admin/analytics', label:'Navigation Analytics'},
    {input:'Öffne die Kurse',                   expect:'route', expectRoute:'/admin/courses', label:'Navigation Kurse'},
    {input:'Webinare',                          expect:'route', expectRoute:'/admin/webinars', label:'Navigation Webinare'},
    {input:'Funnels',                           expect:'route', expectRoute:'/admin/funnels', label:'Navigation Funnels'},
    {input:'Landing Pages',                     expect:'route', expectRoute:'/admin/landing-pages', label:'Navigation LPs'},
    {input:'Einstellungen',                     expect:'route', expectRoute:'/admin/settings', label:'Navigation Settings'},
    {input:'Dashboard',                         expect:'route', expectRoute:'/admin', label:'Navigation Dashboard'},
    {input:'Community',                         expect:'route', expectRoute:'/feed', label:'Navigation Community'},
    {input:'Credits',                           expect:'route', expectRoute:'/admin/credits', label:'Navigation Credits'},
    {input:'Support',                           expect:'route', expectRoute:'/admin/support', label:'Navigation Support'},
    {input:'Branding',                          expect:'route', expectRoute:'/admin/branding', label:'Navigation Branding'},
    {input:'Gamification',                      expect:'route', expectRoute:'/admin/gamification', label:'Navigation Gamification'},
    {input:'Spaces',                            expect:'route', expectRoute:'/admin/spaces', label:'Navigation Spaces'},
    {input:'Booking',                           expect:'route', expectRoute:'/admin/booking', label:'Navigation Booking'},

    // ══════════════════════════════════════════
    // WIZARDS — Erstellen mit KI
    // ══════════════════════════════════════════
    {input:'Webinar erstellen',                 expect:'choice', label:'Webinar erstellen (Choice)'},
    {input:'Kurs erstellen',                    expect:'choice', label:'Kurs erstellen (Choice)'},
    {input:'Landing Page erstellen',            expect:'choice', label:'LP erstellen (Choice)'},
    {input:'VSL erstellen',                     expect:'choice', label:'VSL erstellen (Choice)'},
    {input:'Webinar mit KI erstellen',          expect:'wizard', label:'Webinar KI-Wizard'},
    {input:'Kurs mit KI',                       expect:'wizard', label:'Kurs KI-Wizard'},

    // ══════════════════════════════════════════
    // FALSE POSITIVES — darf NICHT matchen (→ KI-Call)
    // ══════════════════════════════════════════
    {input:'Was ist ein Beitrag',               expect:'null', label:'Frage ueber Beitrag (kein Loeschen)'},
    {input:'Wie schreibe ich einen guten Post', expect:'null', label:'Frage ueber Posts (kein Loeschen)'},
    {input:'Was ist RAG',                       expect:'null', label:'RAG-Frage (nicht navigieren!)'},
    {input:'Erkläre mir die Wissensdatenbank',  expect:'null', label:'Wissens-Frage (nicht navigieren!)'},
    {input:'Hallo',                             expect:'null', label:'Begruessung'},
    {input:'Wie geht es dir',                   expect:'null', label:'Smalltalk'},
    {input:'Was soll ich heute tun',            expect:'null', label:'Coaching-Frage'},
    {input:'Wie viele Credits habe ich noch',   expect:'null', label:'Credit-Frage (nicht nav!)'},
    {input:'Hilf mir beim Marketing',           expect:'null', label:'Business-Frage'},
    {input:'Gib mir Tipps für Instagram',       expect:'null', label:'Content-Frage'},
    {input:'Wie erstelle ich einen Funnel',     expect:'null', label:'Howto-Frage (nicht erstellen!)'},
    {input:'Was ist ein Landing Page',          expect:'null', label:'Was-ist-Frage'},
    {input:'Mein Beitrag hat wenig Likes',      expect:'null', label:'Beitrag erwaehnt aber keine Aktion'},
    {input:'Der Post war gut',                  expect:'null', label:'Post erwaehnt aber keine Aktion'},
    {input:'Wie lösche ich Cookies',            expect:'null', label:'Loeschen ohne Post-Objekt'},
];

// ══════════════════════════════════════════
// Test Runner
// ══════════════════════════════════════════

function runAll(){
    var results = {pass:0, fail:0, total:TESTS.length, failures:[]};

    TESTS.forEach(function(t){
        var intent = BubbleAgent.detectIntent(t.input);
        var actual = classifyResult(intent);
        var passed = false;

        if(t.expect === 'null'){
            passed = (intent === null);
        } else if(t.expect === 'admin_action'){
            passed = (intent && intent.type === 'admin_action');
        } else if(t.expect === 'command'){
            passed = (intent && intent.type === 'command');
        } else if(t.expect === 'route'){
            passed = (intent && intent.type === 'route');
            if(passed && t.expectRoute){
                passed = (intent.to === t.expectRoute);
            }
        } else if(t.expect === 'choice'){
            passed = (intent && intent.type === 'choice');
        } else if(t.expect === 'wizard'){
            passed = (intent && intent.type === 'wizard');
        }

        if(passed){
            results.pass++;
        } else {
            results.fail++;
            results.failures.push({
                input: t.input,
                label: t.label,
                expected: t.expect + (t.expectRoute ? ' → ' + t.expectRoute : ''),
                actual: actual,
                intent: intent,
            });
        }
    });

    return results;
}

function classifyResult(intent){
    if(!intent) return 'null (→ KI-Call)';
    if(intent.type === 'admin_action') return 'admin_action:' + intent.fn;
    if(intent.type === 'command') return 'command:' + intent.fn;
    if(intent.type === 'route') return 'route → ' + intent.to;
    if(intent.type === 'choice') return 'choice:' + (intent.key || '?');
    if(intent.type === 'wizard') return 'wizard:' + (intent.fn || '?');
    return intent.type + ':' + JSON.stringify(intent);
}

// ══════════════════════════════════════════
// Admin Page: /admin/bubble/intent-test
// ══════════════════════════════════════════

Router.add('/admin/bubble/intent-test', function(){
    var c = document.getElementById('page-content');
    if(!c) return;

    var results = runAll();
    var pct = Math.round(results.pass / results.total * 100);
    var color = results.fail === 0 ? '#22c55e' : results.fail <= 3 ? '#eab308' : '#ef4444';

    var html = '<div style="padding:20px;max-width:800px;margin:0 auto">';
    html += '<h2 style="margin:0 0 4px;font-size:20px">Intent Test Suite</h2>';
    html += '<p style="margin:0 0 20px;color:var(--text-muted);font-size:13px">' + results.total + ' Tests, ' + results.pass + ' bestanden, ' + results.fail + ' fehlgeschlagen</p>';

    // Score-Bar
    html += '<div style="background:rgba(255,255,255,0.06);border-radius:12px;height:40px;overflow:hidden;margin-bottom:20px;position:relative">';
    html += '<div style="height:100%;width:' + pct + '%;background:' + color + ';border-radius:12px;transition:width .5s"></div>';
    html += '<div style="position:absolute;top:0;left:0;right:0;bottom:0;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:16px;color:#fff">' + pct + '% (' + results.pass + '/' + results.total + ')</div>';
    html += '</div>';

    if(results.fail > 0){
        html += '<h3 style="color:#ef4444;margin:0 0 12px;font-size:16px">Fehlgeschlagen (' + results.fail + ')</h3>';
        results.failures.forEach(function(f){
            html += '<div style="background:rgba(239,68,68,0.08);border:1px solid rgba(239,68,68,0.2);border-radius:10px;padding:12px;margin-bottom:8px">';
            html += '<div style="font-weight:600;font-size:13px;margin-bottom:4px">' + f.label + '</div>';
            html += '<div style="font-size:12px;color:var(--text-muted)">Input: <code>"' + f.input + '"</code></div>';
            html += '<div style="font-size:12px;margin-top:2px"><span style="color:#ef4444">Erwartet:</span> ' + f.expected + '</div>';
            html += '<div style="font-size:12px"><span style="color:#eab308">Bekommen:</span> ' + f.actual + '</div>';
            html += '</div>';
        });
    }

    // Alle Tests auflisten
    html += '<h3 style="margin:24px 0 12px;font-size:16px">Alle Tests</h3>';
    html += '<div style="display:flex;flex-direction:column;gap:4px">';
    TESTS.forEach(function(t){
        var intent = BubbleAgent.detectIntent(t.input);
        var actual = classifyResult(intent);
        var isPass = false;

        if(t.expect === 'null') isPass = (intent === null);
        else if(t.expect === 'admin_action') isPass = (intent && intent.type === 'admin_action');
        else if(t.expect === 'command') isPass = (intent && intent.type === 'command');
        else if(t.expect === 'route'){
            isPass = (intent && intent.type === 'route');
            if(isPass && t.expectRoute) isPass = (intent.to === t.expectRoute);
        }
        else if(t.expect === 'choice') isPass = (intent && intent.type === 'choice');
        else if(t.expect === 'wizard') isPass = (intent && intent.type === 'wizard');

        var icon = isPass ? '&#9989;' : '&#10060;';
        var bg = isPass ? 'rgba(34,197,94,0.06)' : 'rgba(239,68,68,0.06)';
        html += '<div style="display:flex;align-items:center;gap:8px;padding:6px 10px;border-radius:8px;background:' + bg + ';font-size:12px">';
        html += '<span>' + icon + '</span>';
        html += '<span style="flex:1;min-width:0"><b>' + t.label + '</b> — <code>' + t.input + '</code></span>';
        html += '<span style="color:var(--text-muted);white-space:nowrap">' + actual + '</span>';
        html += '</div>';
    });
    html += '</div></div>';

    c.innerHTML = html;
});

// Global verfuegbar fuer Konsole
window.IntentTestSuite = {
    tests: TESTS,
    runAll: runAll,
    runSingle: function(text){
        var intent = BubbleAgent.detectIntent(text);
        console.log('Input:', text);
        console.log('Intent:', intent);
        console.log('Class:', classifyResult(intent));
        return intent;
    },
};

console.log('[IntentTest] Suite geladen — /admin/bubble/intent-test oder IntentTestSuite.runAll()');
})();
