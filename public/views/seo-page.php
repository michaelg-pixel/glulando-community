<?php
/**
 * glulando.de — SEO-optimierte Public Landing Page v1.1
 * Standalone HTML — KEIN SPA-Overhead (kein scripts.json, kein app.css)
 * Nur body_html + SEO Meta + minimales JS fuer Countdown/Counter/Optin
 *
 * v1.1 24.05.2026: + KI-Transparenzhinweis (EU AI Act Art. 50), nur wenn
 *      landing_pages.ai_generated = 1. Dezenter, zentrierter Footer-Block.
 *      Default 0 -> Salespages bleiben unberuehrt (Admin-Toggle steuert).
 *
 * Variables: $page (object), $seoMeta (string), $baseUrl (string)
 */
$title = htmlspecialchars($page->meta_title ?: $page->title ?: 'Willkommen', ENT_QUOTES);
$bg    = $page->background_color ?: '#ffffff';
$txt   = $page->text_color ?: '#1f2937';
$font  = $page->font_family ?: 'Inter';
$css   = $page->custom_css ?? '';
$slug  = $page->slug;
$hasOptin = !empty($page->optin_enabled);
$aiGen    = !empty($page->ai_generated);
$favicon = '';
if (!empty($GLOBALS['webapp_id'])) {
    $db = \Glulando\Core\Database::getInstance();
    $wb = $db->queryOne("SELECT favicon_url, logo_url FROM webapps WHERE id=?", [$GLOBALS['webapp_id']]);
    $favicon = $wb->favicon_url ?? '';
}
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0,viewport-fit=cover">
<?= $seoMeta ?>
<?php if ($favicon): ?><link rel="icon" href="<?= htmlspecialchars($favicon) ?>"><?php endif; ?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="preconnect" href="https://cdnjs.cloudflare.com">
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:'<?= htmlspecialchars($font) ?>',system-ui,-apple-system,sans-serif;background:<?= htmlspecialchars($bg) ?>;color:<?= htmlspecialchars($txt) ?>;line-height:1.6;-webkit-font-smoothing:antialiased}
img{max-width:100%;height:auto}a{color:inherit}
@media(max-width:768px){section>div>div[style*='grid']{grid-template-columns:1fr!important}[style*='grid-template-columns']{grid-template-columns:1fr!important}}
.gl-optin-wrap{max-width:520px;margin:0 auto;padding:0 20px 56px}
.gl-optin{background:<?= htmlspecialchars($bg === '#FFFFFF' || $bg === '#ffffff' ? '#F8FAFC' : $bg . '22') ?>;border-radius:16px;padding:32px 28px;text-align:center}
.gl-optin input{width:100%;padding:14px;border:1px solid #e2e8f0;border-radius:10px;font-size:16px;font-family:inherit;text-align:center;margin-bottom:12px}
.gl-optin input:focus{outline:none;border-color:<?= htmlspecialchars($page->primary_color ?: '#1E40AF') ?>}
.gl-optin button{width:100%;padding:16px;border:none;border-radius:10px;font-size:17px;font-weight:700;cursor:pointer;color:#fff;background:<?= htmlspecialchars($page->cta_color ?? $page->primary_color ?? '#1E40AF') ?>}
.gl-optin button:hover{opacity:.9}
.gl-optin .note{font-size:12px;opacity:.55;margin-top:8px}
.gl-toast{position:fixed;bottom:20px;left:50%;transform:translateX(-50%);background:#10b981;color:#fff;padding:12px 24px;border-radius:10px;font-weight:600;font-size:14px;z-index:9999;display:none}
.gl-aihint{max-width:680px;margin:0 auto;padding:18px 20px 32px;text-align:center;font-size:12px;line-height:1.5;opacity:.5}
</style>
<?php if ($css): ?><style><?= $css ?></style><?php endif; ?>
</head>
<body>
<main id="lp-content">
<?= $page->body_html ?>
</main>
<?php if ($hasOptin): ?>
<div class="gl-optin-wrap">
<div class="gl-optin">
<?php if (!empty($page->optin_headline)): ?><h2 style="font-size:22px;font-weight:700;margin-bottom:24px"><?= htmlspecialchars($page->optin_headline) ?></h2><?php endif; ?>
<input id="gl-name" placeholder="Dein Vorname" autocomplete="given-name">
<input id="gl-email" type="email" placeholder="Deine E-Mail-Adresse" autocomplete="email">
<button id="gl-submit"><?= htmlspecialchars($page->optin_button_text ?: 'Jetzt kostenlos anmelden') ?> &rarr;</button>
<p class="note">&#128274; Kein Spam. Jederzeit abmeldbar.</p>
</div>
</div>
<?php endif; ?>
<?php if ($aiGen): ?>
<!-- KI-Transparenzhinweis (EU AI Act Art. 50) — nur wenn ai_generated=1 -->
<p class="gl-aihint">Hinweis: Die Inhalte dieser Seite wurden mithilfe von Künstlicher Intelligenz erstellt.</p>
<?php endif; ?>
<div class="gl-toast" id="gl-toast"></div>
<script>
/* Minimal JS: Optin + Counter + Countdown — kein Framework */
<?php if ($hasOptin): ?>
document.getElementById('gl-submit').addEventListener('click',function(){
  var email=document.getElementById('gl-email').value.trim();
  var name=document.getElementById('gl-name').value.trim();
  if(!email||!/\S+@\S+\.\S+/.test(email)){document.getElementById('gl-email').style.borderColor='#ef4444';return;}
  var btn=this;btn.disabled=true;btn.textContent='...';
  fetch('/api/v1/p/<?= htmlspecialchars($slug) ?>/optin',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({email:email,name:name})})
  .then(function(r){return r.json()}).then(function(d){
    var t=document.getElementById('gl-toast');t.textContent='Du bist dabei!';t.style.display='block';
    setTimeout(function(){
      var rd=d?.data?.redirect_url||'<?= htmlspecialchars($page->optin_redirect_url ?? '') ?>';
      if(rd)window.location.href=rd;
    },1500);
  }).catch(function(){btn.disabled=false;btn.textContent='<?= htmlspecialchars($page->optin_button_text ?: 'Nochmal versuchen') ?>';});
});
['gl-name','gl-email'].forEach(function(id){var el=document.getElementById(id);if(el)el.addEventListener('keydown',function(e){if(e.key==='Enter')document.getElementById('gl-submit').click();});});
<?php endif; ?>
/* Counter animation */
document.querySelectorAll('[data-cnt]').forEach(function(el){
  var t=parseFloat(el.dataset.cnt)||0,s=el.dataset.cntSuffix||'',d=(parseFloat(el.dataset.cntDur)||2)*1000,st=performance.now(),isF=String(t).indexOf('.')>=0;
  function step(n){var p=Math.min((n-st)/d,1);p=1-Math.pow(1-p,3);el.textContent=((t*p).toFixed(isF?1:0)).replace(/\B(?=(\d{3})+(?!\d))/g,'.')+s;if(p<1)requestAnimationFrame(step);}
  requestAnimationFrame(step);
});
/* Re-execute inline scripts from body_html */
document.getElementById('lp-content').querySelectorAll('script').forEach(function(old){var ns=document.createElement('script');if(old.src)ns.src=old.src;else ns.textContent=old.textContent;old.parentNode.replaceChild(ns,old);});
</script>
</body>
</html>
