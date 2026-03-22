/**
 * glulando — Bubble Auth Guard v1.0
 * Erkennt ob Admin oder Member eingeloggt ist.
 * Blockiert proaktive KI-Nachrichten wenn kein User eingeloggt.
 * Zeigt Login-Hinweis wenn unauthentifiziert gesendet wird.
 */
(function(){

// ══════════════════════════════════════
// BUBBLE AUTH HELPER
// ══════════════════════════════════════
window.BubbleAuth = {
    /** Gibt die Rolle zurück: 'admin' | 'superadmin' | 'member' | null */
    getRole: function(){
        return State?.user?.role || null;
    },
    isLoggedIn: function(){
        return !!State?.token;
    },
    isAdmin: function(){
        var r = this.getRole();
        return r === 'admin' || r === 'superadmin';
    },
    isMember: function(){
        return this.getRole() === 'member';
    },
    /** Nicht-logged-in Nachricht im Bubble anzeigen */
    showLoginHint: function(){
        if(typeof BubbleAgent === 'undefined') return;
        var msgs = BubbleAgent._getMsgs?.();
        if(!msgs) return;
        var exists = msgs.querySelector('.ba-auth-hint');
        if(exists) return; // Nicht doppelt anzeigen
        var div = document.createElement('div');
        div.className = 'ba-msg ba-msg-ai ba-auth-hint';
        div.innerHTML = [
            '<div style="display:flex;align-items:center;gap:8px;margin-bottom:6px">',
            '<span style="font-size:18px">&#128274;</span>',
            '<strong>Nicht eingeloggt</strong>',
            '</div>',
            'Bitte melde dich an, um mit mir zu chatten.',
            '<div class="ba-action-chips" style="margin-top:10px">',
            '<button class="ba-action-chip ba-achip-nav" data-action="navigate" data-target="/login">',
            '&#128274; Zum Login</button>',
            '</div>'
        ].join('');
        msgs.appendChild(div);
        BubbleAgent._scrollToBottom?.(msgs);
    }
};

// ══════════════════════════════════════
// SEND GUARD — API-Call nur wenn eingeloggt
// ══════════════════════════════════════
if(typeof BubbleAgent !== 'undefined' && typeof BubbleAgent.send === 'function'){
    var _origSend = BubbleAgent.send.bind(BubbleAgent);
    BubbleAgent.send = async function(text){
        if(!BubbleAuth.isLoggedIn()){
            // User-Nachricht noch anzeigen (UI-Feedback)
            var msgs = this._getMsgs?.();
            if(msgs && text?.trim()){
                var div = document.createElement('div');
                div.className = 'ba-msg ba-msg-user';
                div.textContent = text;
                msgs.appendChild(div);
                this._scrollToBottom?.(msgs);
            }
            BubbleAuth.showLoginHint();
            return;
        }
        return _origSend(text);
    };
}

// ══════════════════════════════════════
// PROAKTIVER GUARD — kein API-Call ohne Login
// Überschreibt globale Proaktiv-Logik
// ══════════════════════════════════════
var _origProactiveTimeout = null;

// Globales Flag: Proaktive Nachrichten nur bei eingeloggtem User
window.BubbleProactiveAllowed = function(){
    return BubbleAuth.isLoggedIn() && typeof BubbleAgent !== 'undefined' && BubbleAgent.initialized;
};

// AgentBubble (member-agent-bubble.js) sendMessage Guard
if(typeof AgentBubble !== 'undefined' && typeof AgentBubble.sendMessage === 'function'){
    var _origAgentSend = AgentBubble.sendMessage.bind(AgentBubble);
    AgentBubble.sendMessage = async function(text){
        if(!BubbleAuth.isLoggedIn()){
            var msgs = document.getElementById('gl-bubble-msgs');
            if(msgs && text?.trim()){
                var div = document.createElement('div');
                div.className = 'gl-bmsg gl-bmsg-user';
                div.textContent = text;
                msgs.appendChild(div);
                msgs.scrollTop = msgs.scrollHeight;
            }
            // Login-Hinweis als AI-Nachricht
            if(msgs){
                var hint = document.createElement('div');
                hint.className = 'gl-bmsg gl-bmsg-ai';
                hint.innerHTML = '&#128274; Bitte melde dich an, um den KI-Chat zu nutzen.';
                msgs.appendChild(hint);
                msgs.scrollTop = msgs.scrollHeight;
            }
            return;
        }
        return _origAgentSend(text);
    };
}

// ══════════════════════════════════════
// CONTEXT-LABEL: Rolle im Panel anzeigen
// ══════════════════════════════════════
function injectRoleLabel(){
    var role = BubbleAuth.getRole();
    if(!role) return;
    var statusEl = document.querySelector('.ba-panel-status');
    if(statusEl && !statusEl.dataset.roleSet){
        statusEl.dataset.roleSet = '1';
        var label = role === 'admin' || role === 'superadmin' ? 'Admin-Modus' : 'Member-Modus';
        statusEl.innerHTML = '<span class="ba-role-dot ba-role-'+role+'"></span> ' + label;
    }
}

// Nach jedem Route-Resolve prüfen
if(typeof Router !== 'undefined'){
    var _authOrigResolve = Router.resolve.bind(Router);
    Router.resolve = async function(){
        var r = await _authOrigResolve();
        setTimeout(injectRoleLabel, 600);
        return r;
    };
}

// ══════════════════════════════════════
// CSS — Rolle-Dot + Auth-Hint
// ══════════════════════════════════════
var css = document.createElement('style');
css.id = 'ba-auth-guard-css';
css.textContent = [
'.ba-role-dot{display:inline-block;width:7px;height:7px;border-radius:50%;vertical-align:middle;margin-right:4px}',
'.ba-role-admin{background:#f59e0b}',
'.ba-role-superadmin{background:#ef4444}',
'.ba-role-member{background:#22c55e}',
'.ba-auth-hint{border-left:3px solid rgba(239,68,68,0.5)!important}',
'@media(max-width:640px){.ba-auth-hint{font-size:13px}}'
].join('\n');
if(document.getElementById('ba-auth-guard-css')) document.getElementById('ba-auth-guard-css').remove();
document.head.appendChild(css);

console.log('[BubbleAuthGuard] v1.0 — Rollen: ' + (BubbleAuth.getRole() || 'nicht eingeloggt'));
})();
