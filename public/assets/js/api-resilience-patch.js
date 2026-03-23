/**
 * api-resilience-patch.js v1.1
 * v1.1: Timeout (25s) + 1x Retry bei Netzwerkfehler auf Mobile
 * v1.0: Stille GET-Fehler, robustes JSON-Parsing
 */
(function(){
if(typeof API==='undefined') return;

var IS_MOBILE = window.innerWidth <= 768;
var TIMEOUT_MS = IS_MOBILE ? 25000 : 30000;

API.request = async function(method, path, body, _retry){
    var headers = {'Content-Type':'application/json','Accept':'application/json'};
    if(State.token) headers['Authorization'] = 'Bearer '+State.token;
    var opts = {method:method, headers:headers, credentials:'include'};
    if(body && method!=='GET') opts.body = JSON.stringify(body);

    // AbortController fuer Timeout
    var ctrl = new AbortController();
    opts.signal = ctrl.signal;
    var timer = setTimeout(function(){ ctrl.abort(); }, TIMEOUT_MS);

    try {
        var res = await fetch(this.base + path, opts);
        clearTimeout(timer);

        var data;
        try { data = await res.json(); }
        catch(parseErr){
            console.warn('[API] JSON parse error on', method, path, res.status);
            return null;
        }

        if(res.status === 401 && State.token){
            var refreshed = await this.refreshToken();
            if(refreshed) return this.request(method, path, body);
            Auth.handleSessionExpired();
            return null;
        }

        if(!res.ok){
            // 402 = Credits-Fehler — als Error werfen damit Caller reagieren kann
            if(res.status === 402){
                var err = new Error(data.message || 'Nicht genug Credits');
                err.status = 402;
                err.data = data;
                throw err;
            }
            if(method !== 'GET'){
                Toast.error(data.message || 'Fehler aufgetreten');
            } else {
                console.warn('[API] GET error', path, data.message || res.status);
            }
            return null;
        }

        return data.data || data;
    } catch(e){
        clearTimeout(timer);

        // 402 durchreichen
        if(e.status === 402) throw e;

        // Timeout oder Netzwerkfehler — 1x Retry (nur wenn nicht schon Retry)
        if(!_retry && (e.name === 'AbortError' || e.name === 'TypeError')){
            console.warn('[API] Retry', method, path);
            return this.request(method, path, body, true);
        }

        if(method !== 'GET'){
            Toast.error('Verbindungsfehler — bitte erneut versuchen');
        } else {
            console.warn('[API] Network error on GET', path);
        }
        return null;
    }
};

console.log('[API-Resilience] v1.1 — timeout + retry');
})();
