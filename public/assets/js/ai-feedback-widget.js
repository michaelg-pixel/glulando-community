/**
 * ai-feedback-widget.js v1.0
 * Zentrales 👍/👎 Widget fuer KI-Antworten.
 * Beobachtet DOM via MutationObserver und injiziert dezente Feedback-Buttons
 * unter KI-Nachrichten in Bubble-Chat, Community-Replies, Coaching, Experten-Antworten.
 *
 * Config via data-Attributes am Message-Element:
 *   data-ai-message="1"         — markiert als KI-Antwort (required)
 *   data-ai-provider="gemini"   — Provider-Slug (optional, fallback: default aus /admin/settings/ai)
 *   data-ai-function="chat"     — function_key (optional, fallback: aus context ermittelt)
 *   data-ai-context="bubble"    — context_type (optional, fallback: aus URL-Path)
 *   data-ai-message-id="42"     — eindeutige Message-ID (optional, fuer context_id)
 *
 * Zusaetzliche Fallback-Selektoren fuer bestehende UI ohne data-Attrs:
 *   .bubble-message--assistant, .agent-reply, .ai-generated-reply, [data-role="assistant"]
 */
(function(){
'use strict';

var DEFAULTS = null; // {provider_coaching, provider_content, provider_image, ...}
var DEFAULTS_PROMISE = null;
var ATTACHED = new WeakSet();
var FEEDBACK_SENT = new Set(); // stores message IDs where feedback already sent

var SELECTORS = [
 '[data-ai-message]',
 '[data-role="assistant"]',
 '.bubble-message--assistant',
 '.agent-reply',
 '.ai-generated-reply',
 '.ai-expert-reply'
].join(', ');

// Load default providers lazily (only when first KI-msg appears)
async function loadDefaults(){
 if (DEFAULTS) return DEFAULTS;
 if (DEFAULTS_PROMISE) return DEFAULTS_PROMISE;
 DEFAULTS_PROMISE = API.get('/admin/settings/ai')
  .then(function(r){ DEFAULTS = r || {}; return DEFAULTS; })
  .catch(function(){ DEFAULTS = {}; return DEFAULTS; });
 return DEFAULTS_PROMISE;
}

function guessFunction(ctxType){
 if (ctxType === 'bubble' || ctxType === 'admin_home') return 'chat';
 if (ctxType === 'coaching') return 'coaching';
 if (ctxType === 'community_reply' || ctxType === 'expert_reply') return 'content';
 if (ctxType === 'support') return 'support';
 return 'chat';
}

function guessContext(){
 var p = location.pathname || '';
 if (p.indexOf('/admin') === 0) return 'admin_home';
 if (p.indexOf('/community') === 0 || p.indexOf('/feed') === 0) return 'community_reply';
 if (p.indexOf('/coaching') === 0 || p.indexOf('/coach') === 0) return 'coaching';
 if (p.indexOf('/support') === 0) return 'support';
 return 'other';
}

function pickProvider(fn){
 if (!DEFAULTS) return null;
 var map = { chat:'provider_coaching', coaching:'provider_coaching', content:'provider_content', support:'provider_support', image:'provider_image', voice:'provider_voice' };
 var col = map[fn] || 'provider_content';
 return DEFAULTS[col] || DEFAULTS.provider_content || null;
}

async function attach(el){
 if (!el || ATTACHED.has(el)) return;
 // Skip if widget already present
 if (el.querySelector('.ai-fb-widget')) { ATTACHED.add(el); return; }
 ATTACHED.add(el);

 await loadDefaults();

 var ctxType = el.getAttribute('data-ai-context') || guessContext();
 var fn = el.getAttribute('data-ai-function') || guessFunction(ctxType);
 var provider = el.getAttribute('data-ai-provider') || pickProvider(fn);
 if (!provider) return; // no provider -> no widget (silent)

 var msgId = el.getAttribute('data-ai-message-id') || '';
 var model = el.getAttribute('data-ai-model') || '';

 var w = document.createElement('div');
 w.className = 'ai-fb-widget';
 w.style.cssText = 'display:inline-flex;gap:4px;align-items:center;margin-top:6px;opacity:.55;transition:opacity .2s';
 w.onmouseenter = function(){ w.style.opacity='1'; };
 w.onmouseleave = function(){ if (!w.dataset.done) w.style.opacity='.55'; };

 w.innerHTML =
  '<button type="button" data-rating="1" title="Hilfreich" style="background:none;border:1px solid #e2e8f0;border-radius:6px;padding:2px 6px;cursor:pointer;font-size:11px;color:#64748b;line-height:1">👍</button>'+
  '<button type="button" data-rating="-1" title="Nicht hilfreich" style="background:none;border:1px solid #e2e8f0;border-radius:6px;padding:2px 6px;cursor:pointer;font-size:11px;color:#64748b;line-height:1">👎</button>';

 w.querySelectorAll('button[data-rating]').forEach(function(b){
  b.onclick = function(ev){
   ev.preventDefault(); ev.stopPropagation();
   var rating = parseInt(b.dataset.rating, 10);
   send(w, { rating: rating, provider: provider, function_key: fn, model: model || null, context_type: ctxType, context_id: msgId || null });
  };
 });

 el.appendChild(w);
}

async function send(wrapperEl, payload){
 var key = payload.provider + ':' + payload.function_key + ':' + (payload.context_id || Math.random());
 if (FEEDBACK_SENT.has(key)) return;
 FEEDBACK_SENT.add(key);

 // Optimistic UI
 wrapperEl.dataset.done = '1';
 wrapperEl.style.opacity = '1';
 wrapperEl.innerHTML = payload.rating === 1
  ? '<span style="font-size:11px;color:#16a34a">✓ Danke!</span>'
  : '<span style="font-size:11px;color:#ef4444">✓ Notiert</span>';

 try {
  await API.post('/admin/ai-feedback', payload);
 } catch(e){
  // revert on error
  wrapperEl.innerHTML = '<span style="font-size:11px;color:#94a3b8">Fehler — nicht gespeichert</span>';
  FEEDBACK_SENT.delete(key);
 }
}

// Observe DOM for new KI messages
var observer = new MutationObserver(function(mutations){
 for (var i=0;i<mutations.length;i++){
  var m = mutations[i];
  for (var j=0;j<m.addedNodes.length;j++){
   var n = m.addedNodes[j];
   if (n.nodeType !== 1) continue;
   if (n.matches && n.matches(SELECTORS)) attach(n);
   if (n.querySelectorAll){
    n.querySelectorAll(SELECTORS).forEach(attach);
   }
  }
 }
});

function start(){
 if (!document.body) { setTimeout(start, 200); return; }
 // Initial scan
 document.querySelectorAll(SELECTORS).forEach(attach);
 observer.observe(document.body, { childList: true, subtree: true });
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
else start();

// Expose manual hook for other scripts
window.AiFeedback = {
 attach: attach,
 refresh: function(){ document.querySelectorAll(SELECTORS).forEach(attach); }
};

})();
