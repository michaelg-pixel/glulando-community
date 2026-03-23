/**
 * bubble-offline-queue.js v1.0
 * Feature 7: Offline-Queue — Nachrichten bei fehlendem Internet speichern,
 * automatisch senden wenn Verbindung wiederhergestellt ist.
 */
(function(){
if(typeof BubbleAgent==='undefined') return;

var QUEUE_KEY = 'glulando_bubble_queue';
var _isOnline = navigator.onLine;
var _indicatorEl = null;

// ── Queue-Verwaltung ──────────────────────────────────────

function loadQueue(){
    try { return JSON.parse(localStorage.getItem(QUEUE_KEY) || '[]'); } catch(_){ return []; }
}

function saveQueue(q){
    try { localStorage.setItem(QUEUE_KEY, JSON.stringify(q)); } catch(_){}
}

function enqueue(text){
    var q = loadQueue();
    q.push({ text: text, ts: Date.now() });
    saveQueue(q);
}

function clearQueue(){
    try { localStorage.removeItem(QUEUE_KEY); } catch(_){}
}

// ── Offline-Indikator ─────────────────────────────────────

function showOfflineIndicator(){
    if(_indicatorEl) return;
    var el = document.createElement('div');
    el.id = 'boq-indicator';
    el.className = 'boq-indicator';
    el.innerHTML = '📵 Offline — Nachrichten werden gespeichert';
    var wrap = document.getElementById('ba-home-wrap') || document.getElementById('ba-agent-wrap') || document.body;
    wrap.appendChild(el);
    _indicatorEl = el;
    requestAnimationFrame(function(){ el.classList.add('boq-visible'); });
}

function hideOfflineIndicator(){
    if(!_indicatorEl) return;
    _indicatorEl.classList.remove('boq-visible');
    setTimeout(function(){
        _indicatorEl?.remove();
        _indicatorEl = null;
    }, 300);
}

function showReconnectToast(count){
    var el = document.createElement('div');
    el.className = 'boq-reconnect';
    el.innerHTML = '✅ Wieder online — sende '+count+' Nachricht'+(count>1?'en':'')+'\u2026';
    document.body.appendChild(el);
    requestAnimationFrame(function(){ el.classList.add('boq-visible'); });
    setTimeout(function(){ el.classList.remove('boq-visible'); setTimeout(function(){ el.remove(); }, 350); }, 3500);
}

// ── Send-Pipeline Override ────────────────────────────────

var _origSend = BubbleAgent.send;
BubbleAgent.send = async function(text){
    if(!_isOnline){
        // Offline: in Queue speichern + User-Feedback
        enqueue(text);
        var msgs = this._getMsgs?.();
        if(msgs){
            var el = document.createElement('div');
            el.className = 'ba-msg ba-msg-user boq-queued';
            el.innerHTML = H.esc(text) + '<span class="boq-badge">📵 Wird gesendet wenn online</span>';
            msgs.appendChild(el);
            this._scrollToBottom?.(msgs);
        }
        return;
    }
    return _origSend.call(this, text);
};

// ── Online/Offline Events ─────────────────────────────────

window.addEventListener('offline', function(){
    _isOnline = false;
    showOfflineIndicator();
});

window.addEventListener('online', async function(){
    _isOnline = true;
    hideOfflineIndicator();

    var q = loadQueue();
    if(!q.length) return;

    // Stale Messages (>30min) verwerfen
    var cutoff = Date.now() - 30 * 60 * 1000;
    var fresh = q.filter(function(item){ return item.ts > cutoff; });

    if(!fresh.length){ clearQueue(); return; }

    showReconnectToast(fresh.length);
    clearQueue();

    // Queued Messages sequentiell senden
    for(var i=0; i<fresh.length; i++){
        // Visuelles "queued" Badge entfernen
        var queuedEls = document.querySelectorAll('.boq-queued');
        if(queuedEls[i]){
            queuedEls[i].classList.remove('boq-queued');
            queuedEls[i].querySelector('.boq-badge')?.remove();
        }
        await _origSend.call(BubbleAgent, fresh[i].text);
        if(i < fresh.length-1) await new Promise(function(r){ setTimeout(r, 500); });
    }
});

// Queued-Nachrichten beim Start rendern (falls Seite neu geladen wurde)
(function renderStoredQueue(){
    var q = loadQueue();
    if(!q.length) return;
    var msgs = document.getElementById('ba-home-messages') || document.getElementById('ba-panel-msgs');
    if(!msgs) return;
    q.forEach(function(item){
        var el = document.createElement('div');
        el.className = 'ba-msg ba-msg-user boq-queued';
        el.innerHTML = H.esc(item.text) + '<span class="boq-badge">📵 Wartet auf Verbindung</span>';
        msgs.appendChild(el);
    });
})();

// CSS
var s = document.createElement('style');
s.id = 'boq-css';
s.textContent = [
'.boq-indicator{position:absolute;top:0;left:0;right:0;background:#ef4444;color:#fff;text-align:center;font-size:11px;font-weight:600;padding:4px 8px;border-radius:12px 12px 0 0;opacity:0;transition:opacity .3s;z-index:10}',
'.boq-indicator.boq-visible{opacity:1}',
'.boq-badge{display:block;font-size:10px;opacity:.65;margin-top:3px;font-style:italic}',
'.boq-queued{opacity:.6;border:1px dashed rgba(255,255,255,.25)!important}',
'.boq-reconnect{position:fixed;bottom:80px;left:50%;transform:translateX(-50%);background:#22c55e;color:#fff;padding:8px 18px;border-radius:20px;font-size:12px;font-weight:600;z-index:9999;opacity:0;transition:opacity .3s;white-space:nowrap}',
'.boq-reconnect.boq-visible{opacity:1}',
'@media(max-width:640px){.boq-reconnect{left:12px;right:12px;transform:none;text-align:center}}'
].join('\n');
if(!document.getElementById('boq-css')) document.head.appendChild(s);

console.log('[OfflineQueue] v1.0 — Nachrichten werden offline gespeichert');
})();
