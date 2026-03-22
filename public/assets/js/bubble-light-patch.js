/**
 * glulando — Bubble Light Mode + Dark Mode Contrast Patch v1.1
 * v1.1: Dark-Mode Kontrast massiv verbessert — Input, Buttons, Toggle, Plus ALLE sichtbar
 * v1.0: Light Mode + SVG Icons
 */
(function(){
if(typeof BubbleAgent==='undefined')return;

var SVG_MIC='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="18" height="18"><path d="M12 1a3 3 0 00-3 3v8a3 3 0 006 0V4a3 3 0 00-3-3z"/><path d="M19 10v2a7 7 0 01-14 0v-2"/><line x1="12" y1="19" x2="12" y2="23"/><line x1="8" y1="23" x2="16" y2="23"/></svg>';
var SVG_SEND='<svg viewBox="0 0 24 24" fill="currentColor" width="18" height="18"><path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/></svg>';
var SVG_MIC_STOP='<svg viewBox="0 0 24 24" fill="currentColor" width="18" height="18"><rect x="6" y="6" width="12" height="12" rx="2"/></svg>';

function replaceIcons(){
    document.querySelectorAll('.ba-mic').forEach(function(btn){
        if(btn.dataset.svgDone)return;
        btn.dataset.svgDone='1';
        if(!btn.classList.contains('ba-recording')) btn.innerHTML=SVG_MIC;
    });
    document.querySelectorAll('.ba-send').forEach(function(btn){
        if(btn.dataset.svgDone)return;
        btn.dataset.svgDone='1';
        btn.innerHTML=SVG_SEND;
    });
}

var _origRH=BubbleAgent.renderHome.bind(BubbleAgent);
BubbleAgent.renderHome=function(){
    _origRH();
    setTimeout(replaceIcons,30);
};

var _origRF=BubbleAgent.renderFeature.bind(BubbleAgent);
BubbleAgent.renderFeature=function(){
    _origRF();
    setTimeout(replaceIcons,30);
};

if(typeof BubbleVoice!=='undefined'){
    var _origStartV=BubbleVoice.start;
    if(_origStartV){
        BubbleVoice.start=function(){
            _origStartV.apply(this,arguments);
            document.querySelectorAll('.ba-mic.ba-recording').forEach(function(b){b.innerHTML=SVG_MIC_STOP});
        };
    }
    var _origStopV=BubbleVoice.stop;
    if(_origStopV){
        BubbleVoice.stop=function(){
            _origStopV.apply(this,arguments);
            document.querySelectorAll('.ba-mic').forEach(function(b){b.innerHTML=SVG_MIC;b.dataset.svgDone='1'});
        };
    }
}

var css=document.createElement('style');
css.id='ba-light-patch-css';
css.textContent=[

/* ════════════════════════════════════════════
   DARK MODE — Alles klar sichtbar machen
   ════════════════════════════════════════════ */

/* ── Input-Bar DARK: heller Hintergrund + weisse Schrift ── */
'.dark .ba-input-bar{background:rgba(255,255,255,0.1)!important;border:1.5px solid rgba(255,255,255,0.2)!important;box-shadow:0 2px 12px rgba(0,0,0,0.3)!important}',
'.dark .ba-input-bar input{color:#e2e8f0!important}',
'.dark .ba-input-bar input::placeholder{color:rgba(255,255,255,0.45)!important}',

/* ── Mic + Send DARK: kraeftige Farben ── */
'.dark .ba-mic{color:rgba(255,255,255,0.65)!important}',
'.dark .ba-mic:hover{color:#60a5fa!important;background:rgba(96,165,250,0.15)!important}',
'.dark .ba-send{color:#60a5fa!important}',
'.dark .ba-send:hover{color:#fff!important;background:rgba(96,165,250,0.3)!important;border-radius:50%}',
'.ba-mic svg,.ba-send svg{display:block}',

/* ── Theme-Toggle (oben links) DARK: SICHTBAR ── */
'.dark .ba-theme-toggle{background:rgba(255,255,255,0.12)!important;border:1.5px solid rgba(255,255,255,0.25)!important;color:#e2e8f0!important;font-size:18px!important}',
'.dark .ba-theme-toggle:hover{background:rgba(255,255,255,0.2)!important;color:#fbbf24!important;border-color:rgba(251,191,36,0.4)!important}',

/* ── Plus-Button (oben rechts) DARK: SICHTBAR ── */
'.dark .ba-quick-toggle{background:rgba(255,255,255,0.12)!important;border:1.5px solid rgba(255,255,255,0.25)!important;color:#e2e8f0!important;font-size:20px!important}',
'.dark .ba-quick-toggle:hover,.dark .ba-quick-toggle.ba-active{background:rgba(96,165,250,0.2)!important;color:#60a5fa!important;border-color:rgba(96,165,250,0.4)!important}',

/* ── Quick-Menu DARK: sichtbar ── */
'.dark .ba-qm-item{background:rgba(255,255,255,0.08)!important;border:1px solid rgba(255,255,255,0.15)!important;color:#e2e8f0!important}',
'.dark .ba-qm-item:hover{background:rgba(96,165,250,0.15)!important;border-color:rgba(96,165,250,0.3)!important;color:#60a5fa!important}',
'.dark .ba-qm-item span{color:rgba(255,255,255,0.7)!important}',

/* ── Greeting DARK ── */
'.dark .ba-greet{color:#f1f5f9!important}',
'.dark .ba-sub{color:rgba(255,255,255,0.55)!important}',

/* ── Chips DARK ── */
'.dark .ba-chip{background:rgba(255,255,255,0.08)!important;border:1px solid rgba(255,255,255,0.18)!important;color:#e2e8f0!important}',
'.dark .ba-chip:hover{border-color:rgba(96,165,250,0.4)!important;color:#60a5fa!important;background:rgba(96,165,250,0.1)!important}',

/* ── Widget Cards DARK ── */
'.dark .ba-widget-card{background:rgba(255,255,255,0.06)!important;border-color:rgba(255,255,255,0.12)!important}',
'.dark .ba-widget-card:hover{border-color:rgba(96,165,250,0.3)!important;background:rgba(255,255,255,0.1)!important}',
'.dark .ba-widget-card span:last-child{color:rgba(255,255,255,0.6)!important}',

/* ── Bubble Circle Ring DARK: roter Ring deutlicher ── */
'.dark .ba-inner{border-color:rgba(99,102,241,0.5)!important}',

/* ── Credit Badge DARK ── */
'.dark .ba-credit-badge{background:rgba(99,102,241,0.15)!important;border-color:rgba(99,102,241,0.3)!important;color:#a5b4fc!important}',

/* ── Panel (Feature Mode) DARK ── */
'.dark .ba-panel{background:rgba(15,15,30,0.95)!important;border-color:rgba(255,255,255,0.1)!important}',
'.dark .ba-panel-head{border-color:rgba(255,255,255,0.1)!important;color:#e2e8f0!important}',
'.dark .ba-panel-input{background:rgba(255,255,255,0.05)!important;border-color:rgba(255,255,255,0.1)!important}',
'.dark .ba-panel-input input{color:#e2e8f0!important}',

/* ════════════════════════════════════════════
   LIGHT MODE — Original-Patch (unveraendert)
   ════════════════════════════════════════════ */

'body:not(.dark) .ba-greet{color:#0f172a!important;font-weight:800!important;letter-spacing:-0.3px}',
'body:not(.dark) .ba-sub{color:#475569!important;font-weight:400}',
'body:not(.dark) .ba-home{background:#f1f5f9!important}',
'body:not(.dark) .ba-fullscreen{background:#f1f5f9!important}',
'body:not(.dark) .ba-home::before{background-image:linear-gradient(rgba(59,108,245,0.04) 1px,transparent 1px),linear-gradient(90deg,rgba(59,108,245,0.04) 1px,transparent 1px)!important}',

'body:not(.dark) .ba-input-bar{background:#fff!important;border:1.5px solid #e2e8f0!important;box-shadow:0 2px 12px rgba(0,0,0,0.06)!important}',
'body:not(.dark) .ba-input-bar input{color:#1e293b!important}',
'body:not(.dark) .ba-input-bar input::placeholder{color:#94a3b8!important}',

'body:not(.dark) .ba-mic{color:#64748b!important}',
'body:not(.dark) .ba-mic:hover{color:#3b82f6!important;background:rgba(59,130,246,0.08)!important}',
'body:not(.dark) .ba-send{color:#3b82f6!important}',
'body:not(.dark) .ba-send:hover{color:#fff!important;background:#3b82f6!important;border-radius:50%}',

'.ba-widget-card span:last-child{white-space:normal!important;overflow:visible!important;text-overflow:clip!important;font-size:9px!important;line-height:1.2!important}',
'body:not(.dark) .ba-widget-card{background:rgba(255,255,255,0.9)!important;border-color:#e2e8f0!important;box-shadow:0 1px 4px rgba(0,0,0,0.04)}',
'body:not(.dark) .ba-widget-card span:last-child{color:#475569!important}',
'body:not(.dark) .ba-widget-card:hover{border-color:#3b82f6!important;background:#fff!important}',

'body:not(.dark) .ba-theme-toggle,body:not(.dark) .ba-quick-toggle{background:#fff!important;border-color:#e2e8f0!important;color:#475569!important;box-shadow:0 1px 4px rgba(0,0,0,0.04)}',
'body:not(.dark) .ba-theme-toggle:hover,body:not(.dark) .ba-quick-toggle:hover{background:#f1f5f9!important;color:#3b6cf5!important}',

'body:not(.dark) .ba-inner{box-shadow:0 0 30px rgba(59,108,245,0.2),0 0 60px rgba(59,108,245,0.08),inset 0 0 15px rgba(255,255,255,0.4)!important}',
'body:not(.dark) .ba-initials{background:radial-gradient(circle at 40% 35%,#e0e7ff,#c7d2fe 75%)!important;color:#4f46e5!important;font-weight:700}',
'body:not(.dark) .ba-initials svg{stroke:#4f46e5!important}',

'body:not(.dark) .ba-chip{background:#fff!important;border:1.5px solid #e2e8f0!important;color:#334155!important;box-shadow:0 1px 3px rgba(0,0,0,0.04)}',
'body:not(.dark) .ba-chip:hover{border-color:#3b82f6!important;color:#3b82f6!important;background:#eff6ff!important;box-shadow:0 2px 8px rgba(59,130,246,0.1)}',

'body:not(.dark) .ba-msg-ai{background:#fff!important;border:1px solid #e2e8f0!important;color:#1e293b!important;box-shadow:0 1px 4px rgba(0,0,0,0.04)}',
'body:not(.dark) .ba-msg-user{background:linear-gradient(135deg,#3b82f6,#6366f1)!important;box-shadow:0 2px 12px rgba(59,130,246,0.25)}',

'body:not(.dark) .ba-credit-badge{background:rgba(99,102,241,0.06)!important;border-color:rgba(99,102,241,0.15)!important;color:#4f46e5!important}',

'@media(max-width:768px){'+
  'body:not(.dark) .ba-greet{font-size:22px!important}'+
  'body:not(.dark) .ba-sub{font-size:13px!important;max-width:300px}'+
  '.ba-widget-card{min-width:72px!important}'+
  '.ba-widget-card span:last-child{font-size:9px!important}'+
'}'

].join('\n');

if(document.getElementById('ba-light-patch-css')) document.getElementById('ba-light-patch-css').remove();
document.head.appendChild(css);
})();
