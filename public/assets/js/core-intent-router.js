/**
 * glulando — Central Intent Router v1.0
 * ERSETZT die fragmentierte detectIntent-Kette.
 * Plugins registrieren sich mit Prioritaet — kein gegenseitiges Ueberschreiben.
 *
 * Prioritaeten: 100=Admin-Actions, 80=Commands, 60=Member-Actions, 40=Navigation, 20=Wizards
 * Hoehere Prio gewinnt. Bei gleichem Level: zuerst registriert gewinnt.
 */
(function(){
if(typeof BubbleAgent==='undefined') return;

var _handlers = [];
var _sendMiddleware = [];
var _intentLog = [];

var IntentRouter = {
    /**
     * Intent-Handler registrieren.
     * @param {string} name — Eindeutiger Name
     * @param {number} priority — Hoeher = wird zuerst geprueft
     * @param {function} detect — (text, role) => intent|null
     * @param {function} execute — (intent, text) => Promise<bool> (true=handled)
     */
    register: function(name, priority, detect, execute){
        _handlers.push({name:name, priority:priority, detect:detect, execute:execute});
        _handlers.sort(function(a,b){ return b.priority - a.priority; });
    },

    /**
     * Send-Middleware registrieren (vor/nach KI-Call).
     * @param {string} phase — 'before'|'after'
     * @param {function} fn — (text, context) => text|void
     */
    onSend: function(phase, fn){
        _sendMiddleware.push({phase:phase, fn:fn});
    },

    /**
     * Intent erkennen — durchlaeuft alle Handler nach Prioritaet.
     */
    detect: function(text, role){
        role = role || (State.user?.role || 'member');
        for(var i=0; i<_handlers.length; i++){
            try {
                var intent = _handlers[i].detect(text, role);
                if(intent){
                    intent._handler = _handlers[i].name;
                    intent._priority = _handlers[i].priority;
                    // Logging
                    _intentLog.push({
                        input: text.substring(0,80),
                        handler: _handlers[i].name,
                        type: intent.type,
                        ts: Date.now()
                    });
                    if(_intentLog.length > 200) _intentLog.shift();
                    return intent;
                }
            } catch(e){
                console.warn('[IntentRouter] Handler "'+_handlers[i].name+'" error:', e);
            }
        }
        // Kein Match → KI-Call (null-Log)
        _intentLog.push({input:text.substring(0,80), handler:'none', type:'ki_call', ts:Date.now()});
        if(_intentLog.length > 200) _intentLog.shift();
        return null;
    },

    /**
     * Intent ausfuehren — findet den passenden Handler.
     */
    execute: async function(intent, text){
        if(!intent || !intent._handler) return false;
        var handler = _handlers.find(function(h){ return h.name === intent._handler; });
        if(!handler) return false;
        try {
            return await handler.execute(intent, text);
        } catch(e){
            console.warn('[IntentRouter] Execute "'+intent._handler+'" failed:', e);
            return false; // Fallback zu KI
        }
    },

    /** Alle registrierten Handler auflisten */
    getHandlers: function(){ return _handlers.map(function(h){ return {name:h.name, priority:h.priority}; }); },

    /** Intent-Log abrufen (fuer Monitoring) */
    getLog: function(){ return _intentLog; },

    /** Log-Statistiken */
    getStats: function(){
        var stats = {};
        _intentLog.forEach(function(l){
            var key = l.handler + ':' + l.type;
            stats[key] = (stats[key]||0) + 1;
        });
        return stats;
    },

    /** Send-Middleware ausfuehren */
    runMiddleware: function(phase, text, ctx){
        _sendMiddleware.filter(function(m){ return m.phase === phase; }).forEach(function(m){
            try { var r = m.fn(text, ctx); if(typeof r === 'string') text = r; } catch(e){}
        });
        return text;
    }
};

// BubbleAgent.detectIntent ersetzen
BubbleAgent.detectIntent = function(text){
    return IntentRouter.detect(text);
};

window.IntentRouter = IntentRouter;
console.log('[IntentRouter] Central Intent Router v1.0 geladen');
})();
