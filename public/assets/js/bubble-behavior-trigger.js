/**
 * bubble-behavior-trigger.js v1.0
 * Feature 3: Proaktiver Kontext-Trigger — behavior-basiert, nicht nur timer
 * Loest bei Inaktivitaet (>45s) einen kontextsensitiven Hinweis aus.
 */
(function(){
if(typeof BubbleAgent==='undefined') return;

var IDLE_MS     = 45000;  // 45s ohne Interaktion
var COOLDOWN_MS = 300000; // 5min Pause nach einem Trigger
var _idleTimer  = null;
var _lastTrigger = 0;
var _triggered  = {};     // pro Pfad nur 1x

var PAGE_HINTS = {
    '/admin/courses':       'Du hast Kurse gelistet — soll ich dir helfen, einen neuen Kurs mit KI zu erstellen? 🎓',
    '/admin/funnels':       'Ich sehe du bist im Funnel-Bereich. Soll ich deinen letzten Funnel analysieren? 🔧',
    '/admin/landing-pages': 'Du bist auf Landing Pages — soll ich eine bestehende Seite fuer dich analysieren? 🔍',
    '/admin/members':       'Soll ich dir zeigen, welche Members diese Woche inaktiv waren? 👥',
    '/admin/emails':        'Ich kann dir eine komplette Email-Sequenz in 30 Sekunden erstellen — willst du das? ✉️',
    '/admin/webinars':      'Soll ich dir helfen, mehr Anmeldungen fuer dein naechstes Webinar zu bekommen? 🎥',
    '/admin/content':       '10 Content-Ideen fuer diese Woche? Ich generiere das in Sekunden. 💡',
    '/admin/crm':           'Soll ich die Leads nach Prioritaet sortieren und dir eine Follow-up-Strategie geben? 🎯',
    '/feed':                'Moechtest du einen Post erstellen? Ich schreibe ihn fuer dich. ✍️',
    '/courses':             'Du schaust dir Kurse an — brauchst du eine Zusammenfassung oder Lernplan-Hilfe? 📚',
};

function getHintForPath(path){
    // Exakter Match
    if(PAGE_HINTS[path]) return PAGE_HINTS[path];
    // Prefix-Match
    for(var key in PAGE_HINTS){
        if(path.startsWith(key)) return PAGE_HINTS[key];
    }
    return null;
}

function resetIdleTimer(){
    clearTimeout(_idleTimer);
    _idleTimer = setTimeout(triggerIfIdle, IDLE_MS);
}

function triggerIfIdle(){
    var now = Date.now();
    if(now - _lastTrigger < COOLDOWN_MS) return;
    var path = location.pathname;
    if(_triggered[path]) return;

    // Nur wenn Bubble existiert aber Panel geschlossen
    if(!document.getElementById('ba-home-wrap') && !document.getElementById('ba-agent-wrap')) return;
    if(BubbleAgent.panelOpen || BubbleAgent._sending) return;

    var hint = getHintForPath(path);
    if(!hint) return;

    _triggered[path] = true;
    _lastTrigger = now;
    showProactiveToast(hint);
}

function showProactiveToast(text){
    var existing = document.getElementById('bbt-toast');
    if(existing) existing.remove();

    var toast = document.createElement('div');
    toast.id = 'bbt-toast';
    toast.className = 'bbt-toast';
    toast.innerHTML = [
        '<div class="bbt-body">',
        '<span class="bbt-icon">💡</span>',
        '<span class="bbt-text">'+text+'</span>',
        '</div>',
        '<div class="bbt-actions">',
        '<button class="bbt-yes">Ja, hilf mir!</button>',
        '<button class="bbt-no">Nein, danke</button>',
        '</div>'
    ].join('');
    document.body.appendChild(toast);
    requestAnimationFrame(function(){ toast.classList.add('bbt-visible'); });

    toast.querySelector('.bbt-yes').addEventListener('click', function(){
        dismissToast(toast);
        // Bubble oeffnen und Kontext-Frage senden
        if(!BubbleAgent.panelOpen) BubbleAgent.togglePanel?.();
        setTimeout(function(){ BubbleAgent.send(text); }, 300);
    });
    toast.querySelector('.bbt-no').addEventListener('click', function(){
        dismissToast(toast);
    });

    // Auto-dismiss nach 12s
    setTimeout(function(){ dismissToast(toast); }, 12000);
}

function dismissToast(toast){
    toast.classList.remove('bbt-visible');
    setTimeout(function(){ toast?.remove(); }, 350);
}

// Interaktions-Events die den Timer zuruecksetzen
['mousemove','click','keydown','scroll','touchstart'].forEach(function(ev){
    document.addEventListener(ev, resetIdleTimer, {passive:true});
});

// Bei Route-Wechsel Timer neu starten + Triggered-Flag zuruecksetzen fuer neue Seite
if(typeof Router !== 'undefined'){
    var _origResolve = Router.resolve;
    Router.resolve = function(){
        var res = _origResolve.apply(Router, arguments);
        setTimeout(resetIdleTimer, 500);
        return res;
    };
}

resetIdleTimer();

// CSS
var s = document.createElement('style');
s.id = 'bbt-css';
s.textContent = [
'.bbt-toast{position:fixed;bottom:-120px;right:20px;max-width:320px;border-radius:16px;padding:14px 16px;z-index:9990;transition:bottom .35s cubic-bezier(.175,.885,.32,1.275);box-shadow:0 8px 32px rgba(0,0,0,.35)}',
'.dark .bbt-toast,.bbt-toast{background:#1e293b;border:1px solid rgba(139,92,246,.4);color:#e2e8f0}',
'body.light .bbt-toast{background:#fff;border:1px solid rgba(139,92,246,.3);color:#1e293b;box-shadow:0 8px 24px rgba(0,0,0,.12)}',
'.bbt-toast.bbt-visible{bottom:80px}',
'@media(max-width:640px){.bbt-toast{right:12px;left:12px;max-width:none;bottom:-120px}.bbt-toast.bbt-visible{bottom:72px}}',
'.bbt-body{display:flex;gap:10px;align-items:flex-start;margin-bottom:10px}',
'.bbt-icon{font-size:20px;flex-shrink:0}',
'.bbt-text{font-size:13px;line-height:1.5}',
'.bbt-actions{display:flex;gap:8px}',
'.bbt-yes{flex:1;background:rgba(139,92,246,.9);color:#fff;border:none;padding:7px 12px;border-radius:10px;font-size:12px;font-weight:600;cursor:pointer;transition:background .15s}',
'.bbt-yes:hover{background:#7c3aed}',
'.bbt-no{background:transparent;color:rgba(255,255,255,.4);border:1px solid rgba(255,255,255,.15);padding:7px 10px;border-radius:10px;font-size:12px;cursor:pointer}',
'body.light .bbt-no{color:rgba(0,0,0,.35);border-color:rgba(0,0,0,.12)}'
].join('\n');
if(!document.getElementById('bbt-css')) document.head.appendChild(s);

console.log('[BehaviorTrigger] v1.0 — Proaktiv bei 45s Inaktivitaet');
})();
