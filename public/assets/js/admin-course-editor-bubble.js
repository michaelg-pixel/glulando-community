/**
 * admin-course-editor-bubble.js v1.0
 * Wenn openCourseEditor() im Edit-Modus aufgerufen wird:
 * → Bubble-Panel oeffnen (falls noch nicht offen)
 * → Sofort kursspecifischen KI-Analyse-Prompt senden
 * Credit-gebunden wie normaler Chat.
 */
(function(){

var _orig = null;

function buildPrompt(courseId, courseData){
    var d = courseData || {};
    var title = d.title || 'Unbekannter Kurs';
    var modules = d.modules || [];
    var totalLessons = modules.reduce(function(s, m){ return s + (m.lessons||[]).length; }, 0);
    var status = d.status || 'draft';
    var videos = totalLessons;

    var parts = [
        'Ich habe gerade den Kurs "' + title + '" zum Bearbeiten geoeffnet.',
        'Status: ' + (status === 'published' ? 'Veroeffentlicht' : 'Entwurf') + '.',
        'Aufbau: ' + modules.length + ' Module, ' + totalLessons + ' Lektionen.',
    ];

    if(d.description) parts.push('Beschreibung: ' + d.description.substring(0, 120));
    if(d.access_level) parts.push('Zugangslevel: ' + d.access_level);

    // Lektionen ohne Video
    var emptyLessons = 0;
    modules.forEach(function(m){
        (m.lessons||[]).forEach(function(l){
            if(!l.video_url) emptyLessons++;
        });
    });
    if(emptyLessons > 0) parts.push(emptyLessons + ' Lektionen haben noch keine Video-URL.');

    // Lektionen ohne Transkript
    var noTranscript = 0;
    modules.forEach(function(m){
        (m.lessons||[]).forEach(function(l){
            if(l.video_url && !l.transcript) noTranscript++;
        });
    });
    if(noTranscript > 0) parts.push(noTranscript + ' Lektionen haben noch kein Transkript (KI kann automatisch transkribieren).');

    parts.push('');
    parts.push('Analysiere diesen Kurs und sag mir konkret:');
    parts.push('1. Was fehlt oder ist verbesserungswuerdig (Titel, Beschreibung, Struktur, Videos)?');
    parts.push('2. Was soll ich als naechstes tun um diesen Kurs zu optimieren?');
    parts.push('3. Gibt es inhaltliche Luecken oder Verbesserungen fuer die Member-Erfahrung?');
    parts.push('Sei direkt und konkret, keine allgemeinen Ratschlaege.');

    return parts.join(' ');
}

function triggerBubble(courseId, courseData){
    if(typeof BubbleAgent === 'undefined') return;

    /* Bubble muss im Feature-Modus sein (nicht Home) */
    var wrap = document.getElementById('ba-feature-wrap');
    if(!wrap){
        /* Bubble noch nicht gerendert — kurz warten */
        setTimeout(function(){ triggerBubble(courseId, courseData); }, 400);
        return;
    }

    /* Panel oeffnen */
    if(!BubbleAgent.panelOpen) BubbleAgent.togglePanel();

    /* Kurze Einleitung */
    var msgs = BubbleAgent._getMsgs();
    if(msgs){
        var intro = document.createElement('div');
        intro.className = 'ba-msg ba-msg-ai';
        intro.innerHTML = '&#128202; Analysiere Kurs&hellip;';
        msgs.appendChild(intro);
        BubbleAgent._scrollToBottom(msgs);
        /* Nach kurzer Pause Intro ersetzen + Prompt senden */
        setTimeout(function(){
            if(intro.parentNode) intro.remove();
            BubbleAgent.send(buildPrompt(courseId, courseData));
        }, 500);
    } else {
        setTimeout(function(){
            BubbleAgent.send(buildPrompt(courseId, courseData));
        }, 500);
    }
}

function hookOpenCourseEditor(){
    if(typeof openCourseEditor !== 'function') return false;
    if(_orig) return true; /* Bereits gehooked */

    _orig = openCourseEditor;
    window.openCourseEditor = function(courseId, courseData, onSave){
        /* Original-Funktion aufrufen */
        _orig(courseId, courseData, onSave);

        /* Nur bei Edit-Modus (courseId vorhanden) Bubble triggern */
        if(courseId){
            setTimeout(function(){ triggerBubble(courseId, courseData); }, 300);
        }
    };
    return true;
}

/* Warten bis openCourseEditor definiert ist */
var _attempts = 0;
var _interval = setInterval(function(){
    _attempts++;
    if(hookOpenCourseEditor()){
        clearInterval(_interval);
        console.log('[CourseBubble] v1.0 — openCourseEditor Hook aktiv');
    }
    if(_attempts > 60) clearInterval(_interval);
}, 100);

})();
