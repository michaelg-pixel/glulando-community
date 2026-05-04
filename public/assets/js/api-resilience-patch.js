/**
 * api-resilience-patch.js v1.2
 * v1.2: 503 + error_code=AI_KEY_MISSING -> Spezial-Toast mit
 *       Direkt-Link auf /admin/integrations (kein generischer Fehler).
 *       Mobile-optimiert, dedupliziert, Auto-Hide nach 10s.
 * v1.1: Timeout (25s) + 1x Retry bei Netzwerkfehler auf Mobile
 * v1.0: Stille GET-Fehler, robustes JSON-Parsing
 */
(function(){
if(typeof API==='undefined') return;

var IS_MOBILE = window.innerWidth <= 768;
var TIMEOUT_MS = IS_MOBILE ? 25000 : 30000;

// v1.2: Spezial-Toast fuer fehlenden AI-Key (mit Direkt-CTA)
function showAiKeyMissingToast(msg){
    if(document.getElementById('gl-ai-key-toast')) return; // de-dupe
    var el = document.createElement('div');
    el.id = 'gl-ai-key-toast';
    el.setAttribute('role','alert');
    el.style.cssText = 'position:fixed;bottom:20px;left:50%;transform:translateX(-50%);'
        + 'background:#1f2937;color:#fff;padding:14px 18px;border-radius:12px;'
        + 'box-shadow:0 8px 24px rgba(0,0,0,.3);z-index:99999;'
        + 'max-width:92%;width:380px;font-size:14px;line-height:1.4;'
        + 'display:flex;flex-direction:column;gap:10px;';
    el.innerHTML = '<div>\u26A0\uFE0F ' + (msg || 'Kein KI-API-Key konfiguriert.') + '</div>'
        + '<button id="gl-ai-key-toast-btn" style="background:#10b981;color:#fff;border:0;'
        + 'padding:10px 14px;border-radius:8px;font-weight:600;cursor:pointer;font-size:14px;">'
        + 'Jetzt einrichten \u2192</button>';
    document.body.appendChild(el);
    document.getElementById('gl-ai-key-toast-btn').addEventListener('click', function(){
        try { el.parentNode && el.parentNode.removeChild(el); } catch(_){}
        location.href = '/admin/integrations';
    });
    setTimeout(function(){
        try { el.parentNode && el.parentNode.removeChild(el); } catch(_){}
    }, 10000);
}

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
            // v1.2: 503 + AI_KEY_MISSING -> Spezial-Toast (kein generischer Fehler)
            if(res.status === 503 && data && data.error_code === 'AI_KEY_MISSING'){
                showAiKeyMissingToast(data.message);
                return null;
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

console.log('[API-Resilience] v1.2 — timeout + retry + AI_KEY_MISSING toast');
})();
