/**
 * api-resilience-patch.js v1.0
 * FIX: API.request crasht wenn Backend HTML statt JSON liefert (500er).
 * - res.json() wird jetzt sicher gewrappt
 * - Nicht-kritische Fehler werden NICHT als Toast gezeigt
 * - Nur explizite User-Actions zeigen Toasts
 * Laedt NACH app.js, VOR allen anderen Scripts.
 */
(function(){
if(typeof API==='undefined') return;

var _origRequest = API.request.bind(API);

API.request = async function(method, path, body){
    var headers = {'Content-Type':'application/json','Accept':'application/json'};
    if(State.token) headers['Authorization'] = 'Bearer '+State.token;
    var opts = {method:method, headers:headers, credentials:'include'};
    if(body && method!=='GET') opts.body = JSON.stringify(body);

    try {
        var res = await fetch(this.base + path, opts);

        // JSON sicher parsen
        var data;
        try { data = await res.json(); }
        catch(parseErr){
            console.warn('[API] JSON parse error on', method, path, '— Status:', res.status);
            if(res.status >= 500) return null; // Server-Crash → silent
            return null;
        }

        // 401 → Token refresh
        if(res.status === 401 && State.token){
            var refreshed = await this.refreshToken();
            if(refreshed) return this.request(method, path, body);
            Auth.handleSessionExpired();
            return null;
        }

        // Nicht-OK → nur Toast wenn es ein POST/PATCH/DELETE war (User-Aktion)
        if(!res.ok){
            if(method !== 'GET'){
                Toast.error(data.message || 'Fehler aufgetreten');
            } else {
                console.warn('[API] GET error', path, data.message || res.status);
            }
            return null;
        }

        return data.data || data;
    } catch(e){
        // Echte Netzwerkfehler nur bei User-Aktionen zeigen
        if(method !== 'GET'){
            Toast.error('Netzwerkfehler');
        } else {
            console.warn('[API] Network error on GET', path);
        }
        return null;
    }
};

console.log('[API-Resilience] v1.0 — stille GET-Fehler, robustes JSON-Parsing');
})();
