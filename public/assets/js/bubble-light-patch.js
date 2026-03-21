/**
 * glulando — Bubble Light Mode + Icon Patch v1.0
 * - SVG Mic/Send statt Emojis (Android-kompatibel)
 * - Light Mode Schrift/Kontrast optimiert
 * - Widget-Labels nicht abschneiden
 * - Input-Bar besser sichtbar
 */
(function(){
if(typeof BubbleAgent==='undefined')return;

// ── SVG Icons (statt Emojis die auf Android schlecht rendern) ──
var SVG_MIC='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="18" height="18"><path d="M12 1a3 3 0 00-3 3v8a3 3 0 006 0V4a3 3 0 00-3-3z"/><path d="M19 10v2a7 7 0 01-14 0v-2"/><line x1="12" y1="19" x2="12" y2="23"/><line x1="8" y1="23" x2="16" y2="23"/></svg>';
var SVG_SEND='<svg viewBox="0 0 24 24" fill="currentColor" width="18" height="18"><path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/></svg>';
var SVG_MIC_STOP='<svg viewBox="0 0 24 24" fill="currentColor" width="18" height="18"><rect x="6" y="6" width="12" height="12" rx="2"/></svg>';

// ── Patch: Ersetze Emoji-Buttons nach jedem Render ──
function replaceIcons(){
    document.querySelectorAll('.ba-mic').forEach(function(btn){
        if(btn.dataset.svgDone)return;
        btn.dataset.svgDone='1';
        if(!btn.classList.contains('ba-recording')){
            btn.innerHTML=SVG_MIC;
        }
    });
    document.querySelectorAll('.ba-send').forEach(function(btn){
        if(btn.dataset.svgDone)return;
        btn.dataset.svgDone='1';
        btn.innerHTML=SVG_SEND;
    });
}

// ── Patch renderHome ──
var _origRH=BubbleAgent.renderHome.bind(BubbleAgent);
BubbleAgent.renderHome=function(){
    _origRH();
    setTimeout(replaceIcons,30);
};

// ── Patch renderFeature ──
var _origRF=BubbleAgent.renderFeature.bind(BubbleAgent);
BubbleAgent.renderFeature=function(){
    _origRF();
    setTimeout(replaceIcons,30);
};

// ── Patch toggleVoice für SVG-Icon-Wechsel ──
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

// ── CSS Overrides: Light Mode + Typography + Widgets ──
var css=document.createElement('style');
css.id='ba-light-patch-css';
css.textContent=
/* ── Light Mode: Stärkerer Kontrast ── */
'body:not(.dark) .ba-greet{color:#0f172a!important;font-weight:800!important;letter-spacing:-0.3px}'+
'body:not(.dark) .ba-sub{color:#475569!important;font-weight:400}'+
'body:not(.dark) .ba-home{background:#f1f5f9!important}'+
'body:not(.dark) .ba-fullscreen{background:#f1f5f9!important}'+
'body:not(.dark) .ba-home::before{background-image:linear-gradient(rgba(59,108,245,0.04) 1px,transparent 1px),linear-gradient(90deg,rgba(59,108,245,0.04) 1px,transparent 1px)!important}'+

/* ── Input Bar Light Mode ── */
'body:not(.dark) .ba-input-bar{background:#fff!important;border:1.5px solid #e2e8f0!important;box-shadow:0 2px 12px rgba(0,0,0,0.06)!important}'+
'body:not(.dark) .ba-input-bar input{color:#1e293b!important}'+
'body:not(.dark) .ba-input-bar input::placeholder{color:#94a3b8!important}'+

/* ── Mic + Send Buttons Light Mode ── */
'body:not(.dark) .ba-mic{color:#64748b!important}'+
'body:not(.dark) .ba-mic:hover{color:#3b82f6!important;background:rgba(59,130,246,0.08)!important}'+
'body:not(.dark) .ba-send{color:#3b82f6!important}'+
'body:not(.dark) .ba-send:hover{color:#fff!important;background:#3b82f6!important;border-radius:50%}'+
/* ── Mic + Send Dark Mode ── */
'.ba-mic svg,.ba-send svg{display:block}'+
'.ba-mic{color:rgba(200,215,255,0.5)}'+
'.ba-send{color:rgba(100,150,255,0.7)}'+
'.ba-send:hover{color:#fff;background:rgba(100,150,255,0.2)}'+

/* ── Widget Cards: Labels nicht abschneiden ── */
'.ba-widget-card span:last-child{white-space:normal!important;overflow:visible!important;text-overflow:clip!important;font-size:9px!important;line-height:1.2!important}'+
'body:not(.dark) .ba-widget-card{background:rgba(255,255,255,0.9)!important;border-color:#e2e8f0!important;box-shadow:0 1px 4px rgba(0,0,0,0.04)}'+
'body:not(.dark) .ba-widget-card span:last-child{color:#475569!important}'+
'body:not(.dark) .ba-widget-card:hover{border-color:#3b82f6!important;background:#fff!important}'+

/* ── Topbar Buttons Light Mode ── */
'body:not(.dark) .ba-theme-toggle,body:not(.dark) .ba-quick-toggle{background:#fff!important;border-color:#e2e8f0!important;color:#475569!important;box-shadow:0 1px 4px rgba(0,0,0,0.04)}'+
'body:not(.dark) .ba-theme-toggle:hover,body:not(.dark) .ba-quick-toggle:hover{background:#f1f5f9!important;color:#3b6cf5!important}'+

/* ── Bubble Inner Light Mode (weicherer Glow) ── */
'body:not(.dark) .ba-inner{box-shadow:0 0 30px rgba(59,108,245,0.2),0 0 60px rgba(59,108,245,0.08),inset 0 0 15px rgba(255,255,255,0.4)!important}'+
'body:not(.dark) .ba-initials{background:radial-gradient(circle at 40% 35%,#e0e7ff,#c7d2fe 75%)!important;color:#4f46e5!important;font-weight:700}'+
'body:not(.dark) .ba-initials svg{stroke:#4f46e5!important}'+

/* ── Chips Light Mode ── */
'body:not(.dark) .ba-chip{background:#fff!important;border:1.5px solid #e2e8f0!important;color:#334155!important;box-shadow:0 1px 3px rgba(0,0,0,0.04)}'+
'body:not(.dark) .ba-chip:hover{border-color:#3b82f6!important;color:#3b82f6!important;background:#eff6ff!important;box-shadow:0 2px 8px rgba(59,130,246,0.1)}'+

/* ── Messages Light Mode ── */
'body:not(.dark) .ba-msg-ai{background:#fff!important;border:1px solid #e2e8f0!important;color:#1e293b!important;box-shadow:0 1px 4px rgba(0,0,0,0.04)}'+
'body:not(.dark) .ba-msg-user{background:linear-gradient(135deg,#3b82f6,#6366f1)!important;box-shadow:0 2px 12px rgba(59,130,246,0.25)}'+

/* ── Credit Badge Light Mode ── */
'body:not(.dark) .ba-credit-badge{background:rgba(99,102,241,0.06)!important;border-color:rgba(99,102,241,0.15)!important;color:#4f46e5!important}'+

/* ── Mobile: Greet etwas groesser ── */
'@media(max-width:768px){'+
  'body:not(.dark) .ba-greet{font-size:22px!important}'+
  'body:not(.dark) .ba-sub{font-size:13px!important;max-width:300px}'+
  '.ba-widget-card{min-width:72px!important}'+
  '.ba-widget-card span:last-child{font-size:9px!important}'+
'}';

document.head.appendChild(css);
})();
