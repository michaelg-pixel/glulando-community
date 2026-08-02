<?php
/**
 * Meta-Pixel — consent-gated Include v1.1
 * Einbinden vor </body>:
 *   <?php $GL_PIXEL_ID = '1633440674139110'; include __DIR__.'/_meta-pixel.php'; ?>
 *
 * Verhalten:
 *  - Pixel laedt AUSSCHLIESSLICH nach aktiver Marketing-Einwilligung
 *    (Art. 6 Abs. 1 lit. a DSGVO, Paragraf 25 Abs. 1 TDDDG).
 *  - Kein <noscript>-Fallback: ohne JS ist keine Einwilligung moeglich.
 *  - Consent-Key identisch zum Haupt-Layout: localStorage 'gl_cookie_consent'
 *    ('essential' | 'analytics' | 'all'). Marketing nur bei 'all' / 'marketing'.
 *  - Eigener Balken nur, wenn die Seite kein _layout-end.php (#cookieBar) nutzt.
 *  - Widerruf loescht _fbp/_fbc.
 *  - Trackt PageView + 'Lead' bei Klick auf Terminbuchungs-Links.
 * v1.1: Cookie-Cleanup bei Widerruf.
 */
$GL_PIXEL_ID = $GL_PIXEL_ID ?? '1633440674139110';
?>
<style>
#glPxBar{display:none;position:fixed;left:0;right:0;bottom:0;z-index:9999;background:#fff;border-top:1px solid var(--border,#ececea);box-shadow:0 -8px 32px rgba(0,0,0,.10);padding:16px 18px;font-size:13.5px;line-height:1.55;color:#1a1a1a}
#glPxBar .inner{max-width:900px;margin:0 auto;display:flex;gap:14px;align-items:center;flex-wrap:wrap}
#glPxBar .txt{flex:1;min-width:240px}
#glPxBar .txt strong{color:#0f0f0f}
#glPxBar .txt a{color:#8a6a1f;font-weight:600;text-decoration:underline}
#glPxBar .acts{display:flex;gap:8px;flex-wrap:wrap}
#glPxBar button{padding:11px 16px;border-radius:8px;font-size:13.5px;font-weight:700;cursor:pointer;border:1px solid var(--border-2,#dad8d2);background:#fff;color:#1a1a1a;font-family:inherit}
#glPxBar button.ok{background:var(--gold,#e8c97a);border-color:var(--gold,#e8c97a);color:#0f0f0f}
@media(max-width:560px){
  #glPxBar{padding:14px 14px calc(14px + env(safe-area-inset-bottom));font-size:13px}
  #glPxBar .acts{width:100%}
  #glPxBar button{flex:1;min-width:140px;padding:13px 12px}
}
</style>

<div id="glPxBar" role="dialog" aria-label="Cookie-Hinweis">
  <div class="inner">
    <div class="txt">
      <strong>Cookies &amp; Marketing.</strong> Technisch notwendige Cookies sind immer aktiv.
      Mit &bdquo;Alle akzeptieren&ldquo; erlaubst du zus&auml;tzlich <strong>Marketing-Cookies</strong> &mdash;
      konkret den <strong>Meta-Pixel</strong> (Facebook/Instagram), mit dem wir messen, welche Anzeigen funktionieren.
      Dabei werden Daten an Meta Platforms Ireland Ltd. &uuml;bertragen. Widerruf jederzeit m&ouml;glich.
      <a href="/legal/datenschutz">Datenschutz</a>
    </div>
    <div class="acts">
      <button type="button" onclick="GlPixel.decline()">Nur notwendige</button>
      <button type="button" class="ok" onclick="GlPixel.accept()">Alle akzeptieren</button>
    </div>
  </div>
</div>

<script>
(function(){
  var PX = '<?= htmlspecialchars($GL_PIXEL_ID, ENT_QUOTES, 'UTF-8') ?>';
  var KEY = 'gl_cookie_consent';
  var loaded = false;

  function val(){ try { return localStorage.getItem(KEY) || ''; } catch(e){ return ''; } }
  function ok(){ var v = val(); return v === 'all' || v === 'marketing'; }
  function bar(){ return document.getElementById('glPxBar'); }
  function hide(){ var b = bar(); if(b) b.style.display = 'none'; }

  function drop(n){
    ['/', location.pathname].forEach(function(p){
      document.cookie = n + '=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=' + p;
      document.cookie = n + '=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=' + p + '; domain=.' + location.hostname.split('.').slice(-2).join('.');
    });
  }

  function loadPixel(){
    if(loaded || window.fbq) return;
    loaded = true;
    try {
      !function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?
      n.callMethod.apply(n,arguments):n.queue.push(arguments)};
      if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';
      n.queue=[];t=b.createElement(e);t.async=!0;
      t.src=v;s=b.getElementsByTagName(e)[0];
      s.parentNode.insertBefore(t,s)}(window, document,'script',
      'https://connect.facebook.net/en_US/fbevents.js');
      fbq('init', PX);
      fbq('track', 'PageView');
    } catch(e){ console.warn('[GlPixel]', e); }
  }

  function save(v){
    try {
      localStorage.setItem(KEY, v);
      localStorage.setItem('gl_cookie_consent_at', new Date().toISOString());
    } catch(e){}
    hide();
    if(ok()) loadPixel(); else { drop('_fbp'); drop('_fbc'); }
  }

  window.GlPixel = {
    accept:  function(){ save('all'); },
    decline: function(){ save('essential'); },
    open:    function(){ var b = bar(); if(b) b.style.display = 'block'; },
    track:   function(ev, p){ if(window.fbq && ok()){ try { fbq('track', ev, p || {}); } catch(e){} } }
  };

  /* CTA-Tracking: Klick auf Terminbuchung = Lead */
  document.addEventListener('click', function(e){
    var t = e.target;
    if(!t || !t.closest) return;
    var a = t.closest('a');
    if(a && a.href && a.href.indexOf('/termin/') > -1) window.GlPixel.track('Lead');
  }, true);

  if(ok()){ loadPixel(); return; }           /* Einwilligung liegt vor */
  if(val()){ return; }                        /* bewusst abgelehnt */

  if(document.getElementById('cookieBar')){   /* Haupt-Layout regelt Consent */
    document.addEventListener('gl:consent', function(){ if(ok()) loadPixel(); });
    return;
  }
  setTimeout(function(){ var b = bar(); if(b) b.style.display = 'block'; }, 700);
})();
</script>
