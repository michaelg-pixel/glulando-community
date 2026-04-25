<?php /** Marketing Layout End v2.1 — Footer + Cookie-Banner + Scripts */ ?>
<footer style="background:var(--surface);border-top:1px solid var(--border);padding:60px 0 28px">
  <div class="container">
    <div class="grid grid-4" style="gap:40px;margin-bottom:48px">
      <div>
        <div class="logo mb-24"><span class="logo-mark">g</span><span>glulando</span></div>
        <p style="color:var(--mute);font-size:14px;line-height:1.7">Die KI-Community-Plattform für Coaches, Online-Unternehmer und alle, die online Geld verdienen wollen.</p>
      </div>
      <div>
        <div style="font-weight:700;margin-bottom:14px;font-size:14px">Plattform</div>
        <div style="display:flex;flex-direction:column;gap:10px;color:var(--mute);font-size:14px">
          <a href="/features">Funktionen</a>
          <a href="/ki-coach">KI-Coach</a>
          <a href="/preise">Preise</a>
          <a href="/demo">Demo</a>
          <a href="https://app.glulando.de/signup?plan=starter">Kostenlos testen</a>
        </div>
      </div>
      <div>
        <div style="font-weight:700;margin-bottom:14px;font-size:14px">Ressourcen</div>
        <div style="display:flex;flex-direction:column;gap:10px;color:var(--mute);font-size:14px">
          <a href="/founders">Founders-Liste</a>
          <a href="/partner">Partner-Programm</a>
          <a href="https://community.glulando.de/register">Community beitreten</a>
          <a href="https://app.glulando.de/login">Login</a>
        </div>
      </div>
      <div>
        <div style="font-weight:700;margin-bottom:14px;font-size:14px">Rechtliches</div>
        <div style="display:flex;flex-direction:column;gap:10px;color:var(--mute);font-size:14px">
          <a href="/legal/impressum">Impressum</a>
          <a href="/legal/datenschutz">Datenschutz</a>
          <a href="/legal/agb">AGB</a>
          <a href="#" onclick="GlCookies.show();return false">Cookie-Einstellungen</a>
        </div>
      </div>
    </div>
    <div style="display:flex;justify-content:space-between;align-items:center;padding-top:28px;border-top:1px solid var(--border);color:var(--dim);font-size:13px;flex-wrap:wrap;gap:12px">
      <div>© <?= date('Y') ?> Glulando. Made with care in Germany.</div>
      <div style="display:flex;gap:8px"><span class="chip chip-accent">●&nbsp;Alle Systeme online</span></div>
    </div>
  </div>
</footer>

<!-- COOKIE BANNER -->
<div id="cookieBar" style="display:none;position:fixed;bottom:0;left:0;right:0;z-index:1000;background:#fff;border-top:1px solid var(--border-2);box-shadow:0 -8px 32px rgba(0,0,0,.08);padding:18px 20px">
  <div style="max-width:980px;margin:0 auto;display:flex;gap:18px;align-items:center;flex-wrap:wrap">
    <div style="flex:1;min-width:240px;font-size:13.5px;color:var(--ink-2);line-height:1.55">
      <strong style="color:var(--ink)">Wir nutzen Cookies.</strong> Technisch notwendige Cookies sind immer aktiv. Optional: Analyse-Cookies, damit wir Glulando verbessern können. <a href="/legal/datenschutz" style="color:#8a6a1f;font-weight:600">Mehr erfahren</a>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <button onclick="GlCookies.set('essential')" style="padding:10px 16px;background:#fff;border:1px solid var(--border-2);border-radius:8px;font-size:13px;font-weight:600;color:var(--ink-2);cursor:pointer">Nur notwendige</button>
      <button onclick="GlCookies.show(true)" style="padding:10px 16px;background:#fff;border:1px solid var(--border-2);border-radius:8px;font-size:13px;font-weight:600;color:var(--ink-2);cursor:pointer">Einstellungen</button>
      <button onclick="GlCookies.set('all')" style="padding:10px 18px;background:var(--gold);border:1px solid var(--gold);border-radius:8px;font-size:13px;font-weight:700;color:var(--ink);cursor:pointer">Alle akzeptieren</button>
    </div>
  </div>
</div>

<!-- COOKIE SETTINGS MODAL -->
<div id="cookieModal" style="display:none;position:fixed;inset:0;z-index:1001;background:rgba(15,15,15,.5);backdrop-filter:blur(4px);align-items:center;justify-content:center;padding:20px">
  <div style="background:#fff;border-radius:16px;max-width:520px;width:100%;padding:32px 28px;box-shadow:0 24px 60px rgba(0,0,0,.2)">
    <h3 style="font-size:20px;margin-bottom:8px">Cookie-Einstellungen</h3>
    <p style="color:var(--mute);font-size:14px;margin-bottom:24px;line-height:1.55">Wähle, welche Cookies du zulassen möchtest. Notwendige Cookies sind immer aktiv.</p>
    <div style="display:flex;justify-content:space-between;align-items:center;padding:14px 0;border-bottom:1px solid var(--border)">
      <div><div style="font-weight:700;font-size:14px;color:var(--ink)">Notwendige Cookies</div><div style="font-size:12px;color:var(--mute);margin-top:2px">Session, Sicherheit · immer aktiv</div></div>
      <label style="position:relative;width:42px;height:24px"><input type="checkbox" checked disabled style="opacity:0;width:0;height:0"><span style="position:absolute;inset:0;background:var(--gold);border-radius:24px;cursor:not-allowed"><span style="position:absolute;left:21px;top:3px;width:18px;height:18px;border-radius:50%;background:#fff"></span></span></label>
    </div>
    <div style="display:flex;justify-content:space-between;align-items:center;padding:14px 0">
      <div><div style="font-weight:700;font-size:14px;color:var(--ink)">Analyse-Cookies</div><div style="font-size:12px;color:var(--mute);margin-top:2px">Anonyme Nutzungsstatistiken</div></div>
      <label style="position:relative;width:42px;height:24px;cursor:pointer"><input type="checkbox" id="ckAnalytics" style="opacity:0;width:0;height:0" onchange="document.getElementById('ckAnalyticsSlider').style.background=this.checked?'var(--gold)':'#cbcbcb';document.getElementById('ckAnalyticsKnob').style.left=this.checked?'21px':'3px'"><span id="ckAnalyticsSlider" style="position:absolute;inset:0;background:#cbcbcb;border-radius:24px;transition:background .2s"><span id="ckAnalyticsKnob" style="position:absolute;left:3px;top:3px;width:18px;height:18px;border-radius:50%;background:#fff;transition:left .2s"></span></span></label>
    </div>
    <div style="display:flex;gap:10px;margin-top:24px">
      <button onclick="GlCookies.set('essential')" style="flex:1;padding:12px;background:#fff;border:1px solid var(--border-2);border-radius:10px;font-size:14px;font-weight:600;cursor:pointer">Nur notwendige</button>
      <button onclick="GlCookies.saveCustom()" style="flex:1;padding:12px;background:var(--gold);border:none;border-radius:10px;font-size:14px;font-weight:700;color:var(--ink);cursor:pointer">Speichern</button>
    </div>
  </div>
</div>

<script>
// ════════ Cookie-Consent (DSGVO) ════════
window.GlCookies={
  show(modal){if(modal){document.getElementById('cookieModal').style.display='flex'}else{document.getElementById('cookieBar').style.display='block'}},
  hide(){document.getElementById('cookieBar').style.display='none';document.getElementById('cookieModal').style.display='none'},
  set(val){try{localStorage.setItem('gl_cookie_consent',val);localStorage.setItem('gl_cookie_consent_at',new Date().toISOString())}catch(e){}this.hide();},
  saveCustom(){const a=document.getElementById('ckAnalytics').checked;this.set(a?'analytics':'essential')},
  has(){try{return !!localStorage.getItem('gl_cookie_consent')}catch(e){return false}}
};
if(!GlCookies.has()){setTimeout(()=>GlCookies.show(),900)}

// ════════ Layout & UX ════════
const navToggle=document.getElementById('navToggle'),navLinks=document.getElementById('navLinks'),mainNav=document.getElementById('mainNav');
if(navToggle){navToggle.addEventListener('click',()=>navLinks.classList.toggle('open'))}
document.querySelectorAll('[data-mega-toggle]').forEach(t=>{t.addEventListener('click',e=>{if(window.innerWidth<=980){e.preventDefault();t.closest('.nav-item').classList.toggle('expanded')}})});
if(window.matchMedia('(hover:hover)').matches){const sp=document.getElementById('spotlight');let tx=0,ty=0,cx=0,cy=0;document.addEventListener('mousemove',e=>{tx=e.clientX;ty=e.clientY});(function loop(){cx+=(tx-cx)*0.12;cy+=(ty-cy)*0.12;sp.style.transform=`translate(${cx}px,${cy}px) translate(-50%,-50%)`;requestAnimationFrame(loop)})()}
const io=new IntersectionObserver((entries)=>{entries.forEach(e=>{if(e.isIntersecting){e.target.classList.add('in');io.unobserve(e.target)}})},{threshold:0.12,rootMargin:'0px 0px -50px 0px'});
document.querySelectorAll('[data-reveal]').forEach(el=>io.observe(el));
let lastY=0;window.addEventListener('scroll',()=>{const y=window.scrollY;if(y>10)mainNav.classList.add('scrolled');else mainNav.classList.remove('scrolled');if(y>140&&y>lastY)mainNav.style.transform='translateY(-100%)';else mainNav.style.transform='translateY(0)';lastY=y},{passive:true});
document.querySelectorAll('[data-parallax]').forEach(el=>{const speed=parseFloat(el.dataset.parallax)||0.3;window.addEventListener('scroll',()=>{el.style.transform=`translateY(${window.scrollY*speed}px)`},{passive:true})});
</script>

<!-- Anonymous Push Subscribe Helper -->
<script>
window.GlAnonPush={
  async subscribe(email){
    if(!('serviceWorker' in navigator)||!('PushManager' in window))return false;
    if(Notification.permission==='denied')return false;
    try{
      const perm=Notification.permission==='granted'?'granted':await Notification.requestPermission();
      if(perm!=='granted')return false;
      const reg=await navigator.serviceWorker.register('/sw.js',{scope:'/'});
      const vr=await fetch('/api/v1/push/vapid-key');const vd=await vr.json();
      if(!vd.publicKey)return false;
      const pad='='.repeat((4-vd.publicKey.length%4)%4);
      const b64=(vd.publicKey+pad).replace(/-/g,'+').replace(/_/g,'/');
      const raw=atob(b64);const arr=new Uint8Array(raw.length);
      for(let i=0;i<raw.length;i++)arr[i]=raw.charCodeAt(i);
      let sub=await reg.pushManager.getSubscription();
      if(!sub)sub=await reg.pushManager.subscribe({userVisibleOnly:true,applicationServerKey:arr});
      const json=sub.toJSON();
      const r=await fetch('/api/v1/marketing/push-subscribe',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({email:email||null,endpoint:json.endpoint,keys:json.keys})});
      return r.ok;
    }catch(e){console.warn('[AnonPush]',e);return false}
  }
};
</script>
</body>
</html>
