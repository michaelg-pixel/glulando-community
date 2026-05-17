<?php
/**
 * Exit-Intent Popup für /sale
 * Lockt austrittswillige User in die kostenlose Community.
 * v1.2 — Test-Modus via ?popup=1, Tab-Switch-Trigger, kürzerer Mobile-Timer
 */
$communityUrl = 'https://community.glulando.de/register?ref=sale_exit';
?>
<style>
.gx-pop-back{position:fixed;inset:0;background:rgba(10,10,10,.72);backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px);z-index:9998;opacity:0;visibility:hidden;transition:opacity .3s ease,visibility .3s}
.gx-pop-back.on{opacity:1;visibility:visible}
.gx-pop{position:fixed;left:50%;top:50%;transform:translate(-50%,-46%) scale(.94);width:calc(100% - 32px);max-width:520px;background:#fff;border-radius:20px;box-shadow:0 30px 80px -10px rgba(0,0,0,.45);z-index:9999;opacity:0;visibility:hidden;transition:opacity .35s ease,transform .35s cubic-bezier(.16,1,.3,1),visibility .35s;overflow:hidden;max-height:92vh;overflow-y:auto}
.gx-pop.on{opacity:1;visibility:visible;transform:translate(-50%,-50%) scale(1)}
.gx-pop-hd{background:linear-gradient(135deg,#0f0f0f,#1a1a1a);color:#fff;padding:28px 28px 22px;text-align:center;position:relative}
.gx-pop-hd::before{content:"";position:absolute;inset:0;background:radial-gradient(circle at 30% 0%,rgba(232,201,122,.18),transparent 60%);pointer-events:none}
.gx-pop-close{position:absolute;top:12px;right:12px;width:34px;height:34px;border:0;background:rgba(255,255,255,.08);color:#fff;border-radius:50%;cursor:pointer;font-size:18px;line-height:1;display:grid;place-items:center;transition:background .2s;z-index:2}
.gx-pop-close:hover{background:rgba(255,255,255,.18)}
.gx-pop-eye{display:inline-flex;align-items:center;gap:6px;font-size:11px;letter-spacing:1.5px;text-transform:uppercase;font-weight:800;color:#e8c97a;margin-bottom:10px;position:relative}
.gx-pop-eye::before{content:"";width:6px;height:6px;border-radius:50%;background:#e8c97a;box-shadow:0 0 0 0 #e8c97a;animation:gxPulse 1.6s infinite}
@keyframes gxPulse{0%{box-shadow:0 0 0 0 rgba(232,201,122,.6)}70%{box-shadow:0 0 0 8px rgba(232,201,122,0)}100%{box-shadow:0 0 0 0 rgba(232,201,122,0)}}
.gx-pop-hd h3{font-size:24px;line-height:1.2;margin:0;font-weight:900;letter-spacing:-.5px;position:relative}
.gx-pop-hd h3 b{background:linear-gradient(135deg,#b88a30,#e8c97a 60%,#f3d98e);background-clip:text;-webkit-background-clip:text;-webkit-text-fill-color:transparent}
.gx-pop-bd{padding:24px 28px 26px}
.gx-pop-sub{color:#555;font-size:15px;line-height:1.55;margin:0 0 18px;text-align:center}
.gx-pop-list{list-style:none;padding:0;margin:0 0 20px;display:flex;flex-direction:column;gap:10px}
.gx-pop-list li{display:flex;align-items:flex-start;gap:10px;font-size:14.5px;color:#222;line-height:1.45}
.gx-pop-list li::before{content:"";flex-shrink:0;width:22px;height:22px;border-radius:50%;background:linear-gradient(135deg,#e8c97a,#b88a30);color:#fff;font-size:13px;font-weight:900;display:grid;place-items:center;margin-top:1px}
.gx-pop-list li:nth-child(1)::before{content:"🎓"}
.gx-pop-list li:nth-child(2)::before{content:"🔥"}
.gx-pop-list li:nth-child(3)::before{content:"💎"}
.gx-pop-list li:nth-child(4)::before{content:"⚡"}
.gx-pop-list li b{color:#0f0f0f;font-weight:700}
.gx-pop-scar{display:flex;align-items:center;justify-content:center;gap:8px;padding:10px 14px;background:#fff7e0;border:1px dashed #e8c97a;border-radius:10px;color:#7a5a18;font-size:13px;font-weight:700;margin-bottom:16px}
.gx-pop-scar::before{content:"⏳";font-size:15px}
.gx-pop-cta{display:block;width:100%;background:linear-gradient(135deg,#0f0f0f,#1a1a1a);color:#e8c97a;text-decoration:none;text-align:center;padding:16px 20px;border-radius:12px;font-weight:800;font-size:15.5px;letter-spacing:.3px;transition:transform .2s,box-shadow .2s;box-shadow:0 8px 24px -6px rgba(15,15,15,.4)}
.gx-pop-cta:hover{transform:translateY(-2px);box-shadow:0 12px 28px -6px rgba(15,15,15,.55)}
.gx-pop-cta small{display:block;font-size:11.5px;color:#888;font-weight:500;margin-top:4px;letter-spacing:.5px}
.gx-pop-meta{text-align:center;color:#888;font-size:11.5px;margin:12px 0 0;line-height:1.4}
.gx-pop-meta b{color:#0f0f0f}
@media(max-width:520px){
  .gx-pop-hd{padding:24px 20px 18px}
  .gx-pop-hd h3{font-size:21px}
  .gx-pop-bd{padding:20px 20px 22px}
  .gx-pop-list li{font-size:14px}
}
</style>

<div class="gx-pop-back" id="gxPopBack" aria-hidden="true"></div>
<div class="gx-pop" id="gxPop" role="dialog" aria-modal="true" aria-labelledby="gxPopTitle" aria-hidden="true">
  <div class="gx-pop-hd">
    <button class="gx-pop-close" id="gxPopClose" aria-label="Schließen">✕</button>
    <span class="gx-pop-eye">Warte · gratis Insider-Zugang</span>
    <h3 id="gxPopTitle">Bevor du gehst — <b>schau dir an, wie's funktioniert.</b></h3>
  </div>
  <div class="gx-pop-bd">
    <p class="gx-pop-sub">Tritt der <b>Glulando-Insider-Community</b> bei. Komplett kostenlos. Du siehst die KI-Verkaufsmaschine live in Aktion — bevor du etwas kaufst.</p>
    <ul class="gx-pop-list">
      <li><b>Gratis Videokurse</b> — Nischenwahl, Traffic, KI-Setup</li>
      <li><b>Insider-Strategien</b> die nirgendwo anders zu finden sind</li>
      <li><b>Live-Demos</b> echter Communities die täglich Sales generieren</li>
      <li><b>Direkter Kontakt</b> zum Gründer-Team + KI-Experten</li>
    </ul>
    <div class="gx-pop-scar">Diese Woche kostenlos · Limitierter Zugang</div>
    <a href="<?= htmlspecialchars($communityUrl) ?>" class="gx-pop-cta" id="gxPopCta">
      Jetzt GRATIS beitreten →
      <small>Kein Abo · Keine Kreditkarte · Sofort-Zugang</small>
    </a>
    <p class="gx-pop-meta">Bereits <b id="gxPopCount">287</b> Insider dabei · Server in EU · DSGVO-konform</p>
  </div>
</div>

<script>
(function(){
  var KEY='gx_exit_pop_v1', COOLDOWN=7*24*3600*1000;

  // TEST-MODUS: ?popup=1 zeigt sofort, ignoriert Cooldown
  var isTest = /[?&]popup=1\b/.test(location.search);

  if(!isTest){
    try{ var t=parseInt(localStorage.getItem(KEY)||'0',10); if(t && (Date.now()-t)<COOLDOWN) return; }catch(e){}
  }

  var back=document.getElementById('gxPopBack'),
      pop=document.getElementById('gxPop'),
      closeBtn=document.getElementById('gxPopClose'),
      cta=document.getElementById('gxPopCta'),
      countEl=document.getElementById('gxPopCount'),
      shown=false, armed=false, triggerSrc='';

  if(countEl){
    var base=287+Math.floor(Math.random()*15);
    countEl.textContent=base.toLocaleString('de-DE');
  }

  function track(event, extra){
    try{
      var payload=Object.assign({event:event, popup_id:'sale_exit_v1', trigger:triggerSrc||'unknown'}, extra||{});
      window.dataLayer=window.dataLayer||[];
      window.dataLayer.push(payload);
      if(typeof window.plausible==='function'){
        window.plausible(event,{props:{trigger:triggerSrc||'unknown'}});
      }
    }catch(e){}
  }

  function dismiss(){
    if(isTest) return; // im Test-Modus keinen Cooldown setzen
    try{ localStorage.setItem(KEY, String(Date.now())); }catch(e){}
  }
  function show(src){
    if(shown) return;
    shown=true; triggerSrc=src||'unknown';
    pop.classList.add('on'); back.classList.add('on');
    pop.setAttribute('aria-hidden','false');
    document.body.style.overflow='hidden';
    track('exit_popup_shown');
  }
  function hide(reason){
    pop.classList.remove('on'); back.classList.remove('on');
    pop.setAttribute('aria-hidden','true');
    document.body.style.overflow='';
    dismiss();
    track('exit_popup_dismissed',{reason:reason||'unknown'});
  }

  closeBtn.addEventListener('click', function(){ hide('close_btn'); });
  back.addEventListener('click', function(){ hide('backdrop'); });
  cta.addEventListener('click', function(){
    dismiss();
    track('exit_popup_cta_click',{href:cta.getAttribute('href')});
  });
  document.addEventListener('keydown', function(e){
    if(e.key==='Escape' && shown) hide('escape');
  });

  // TEST-MODUS: sofort zeigen
  if(isTest){
    armed=true;
    setTimeout(function(){ show('test_param'); }, 300);
    return;
  }

  // Erst nach 6 Sek scharfstellen
  setTimeout(function(){ armed=true; }, 6000);

  // DESKTOP: mouseleave nach oben (Toleranz 5px für unzuverlässige Browser)
  document.addEventListener('mouseleave', function(e){
    if(!armed || shown) return;
    if(e.clientY <= 5) show('mouseleave_top');
  });

  // TAB-SWITCH / Browser-Wechsel = klares Exit-Signal
  document.addEventListener('visibilitychange', function(){
    if(!armed || shown) return;
    if(document.visibilityState === 'hidden'){
      // Beim Zurückkommen zeigen (sonst sieht User es nicht)
      var once = function(){
        if(document.visibilityState === 'visible' && !shown){
          show('tab_switch');
        }
        document.removeEventListener('visibilitychange', once);
      };
      document.addEventListener('visibilitychange', once);
    }
  });

  // MOBILE: schneller Scroll-Hoch + 25-Sek-Fallback
  var isTouch = ('ontouchstart' in window) || navigator.maxTouchPoints>0;
  if(isTouch){
    var lastY=window.scrollY, lastT=Date.now();
    window.addEventListener('scroll', function(){
      if(!armed || shown) return;
      var y=window.scrollY, t=Date.now(), dy=lastY-y, dt=t-lastT;
      if(y>200 && dy>180 && dt<400 && y < (document.body.scrollHeight*0.6)){
        show('mobile_scrollup');
      }
      lastY=y; lastT=t;
    }, {passive:true});
    setTimeout(function(){
      if(!shown && armed && window.scrollY>100) show('mobile_timer');
    }, 25000);
  }

  // Back-Button-Trigger
  try{
    if(history && history.pushState){
      history.pushState({gx:1}, '', location.href);
      window.addEventListener('popstate', function(){
        if(armed && !shown){
          show('back_button');
          history.pushState({gx:1}, '', location.href);
        }
      });
    }
  }catch(e){}
})();
</script>
