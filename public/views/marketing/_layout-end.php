<?php /** Marketing Layout End v2.0 — Footer (Light Theme) + Scripts */ ?>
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
        </div>
      </div>
    </div>
    <div style="display:flex;justify-content:space-between;align-items:center;padding-top:28px;border-top:1px solid var(--border);color:var(--dim);font-size:13px;flex-wrap:wrap;gap:12px">
      <div>© <?= date('Y') ?> Glulando. Made with care in Germany.</div>
      <div style="display:flex;gap:8px"><span class="chip chip-accent">●&nbsp;Alle Systeme online</span></div>
    </div>
  </div>
</footer>
<script>
const navToggle=document.getElementById('navToggle'),navLinks=document.getElementById('navLinks'),mainNav=document.getElementById('mainNav');
if(navToggle){navToggle.addEventListener('click',()=>navLinks.classList.toggle('open'));}
// Mobile mega-menu accordion
document.querySelectorAll('[data-mega-toggle]').forEach(t=>{t.addEventListener('click',e=>{if(window.innerWidth<=980){e.preventDefault();t.closest('.nav-item').classList.toggle('expanded');}});});
// Cursor Spotlight
if(window.matchMedia('(hover:hover)').matches){
  const sp=document.getElementById('spotlight');let tx=0,ty=0,cx=0,cy=0;
  document.addEventListener('mousemove',e=>{tx=e.clientX;ty=e.clientY});
  (function loop(){cx+=(tx-cx)*0.12;cy+=(ty-cy)*0.12;sp.style.transform=`translate(${cx}px,${cy}px) translate(-50%,-50%)`;requestAnimationFrame(loop)})();
}
// Scroll Reveal
const io=new IntersectionObserver((entries)=>{entries.forEach(e=>{if(e.isIntersecting){e.target.classList.add('in');io.unobserve(e.target)}})},{threshold:0.12,rootMargin:'0px 0px -50px 0px'});
document.querySelectorAll('[data-reveal]').forEach(el=>io.observe(el));
// Sticky nav shadow + auto-hide
let lastY=0;
window.addEventListener('scroll',()=>{const y=window.scrollY;if(y>10)mainNav.classList.add('scrolled');else mainNav.classList.remove('scrolled');if(y>140&&y>lastY)mainNav.style.transform='translateY(-100%)';else mainNav.style.transform='translateY(0)';lastY=y},{passive:true});
// Parallax
document.querySelectorAll('[data-parallax]').forEach(el=>{const speed=parseFloat(el.dataset.parallax)||0.3;window.addEventListener('scroll',()=>{el.style.transform=`translateY(${window.scrollY*speed}px)`},{passive:true})});
</script>
</body>
</html>
