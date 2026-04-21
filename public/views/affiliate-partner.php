<?php
// v1.1: Gate-Mode Support fuer /magnodesign Sub-Affiliate Recruitment.
// Wenn $magnodesignMode=true gesetzt ist (via index.php), wird ein Gate-Overlay
// angezeigt, das zum DS24-Empfehlungslink des werbenden Partners fuehrt.
// Nach Klick (oder Skip) wird localStorage gesetzt und der komplette Partner-
// Content freigeschaltet. Im Normalbetrieb (/partner) aendert sich nichts.
$magnodesignMode        = $magnodesignMode        ?? false;
$magnodesignDs24Link    = $magnodesignDs24Link    ?? '#';
$magnodesignPartnerName = $magnodesignPartnerName ?? 'Dein Partner';
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title><?= $magnodesignMode ? 'Eingeladen von ' . htmlspecialchars($magnodesignPartnerName) . ' &mdash; Glulando' : 'Partner werden &mdash; Glulando' ?></title>
<link rel="icon" href="/favicon.ico">
<style>
*{box-sizing:border-box;-webkit-tap-highlight-color:transparent;margin:0;padding:0}
body{background:#0f0f0f;color:#f0ede8;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;min-height:100vh;-webkit-font-smoothing:antialiased;line-height:1.5}
a{color:#e8c97a;text-underline-offset:3px}
img{max-width:100%;display:block}
.hdr{padding:22px 20px 0;max-width:640px;margin:0 auto;display:flex;align-items:center;gap:10px}
.logo-mark{width:36px;height:36px;background:#e8c97a;border-radius:6px;display:flex;align-items:center;justify-content:center;font-weight:900;font-size:18px;color:#0f0f0f;flex-shrink:0}
.logo-txt{font-weight:700;font-size:15px;color:#b4b4b4;letter-spacing:1px;text-transform:uppercase}
.wrap{max-width:640px;margin:0 auto;padding:0 20px}
.hero{padding:36px 0 0;text-align:center}
.hero .badge{margin-left:auto;margin-right:auto}
.hero .sub{margin-left:auto;margin-right:auto}
.badge{display:inline-flex;align-items:center;gap:6px;background:#1a1a1a;border:1px solid #2e2e2e;border-radius:20px;padding:5px 12px 5px 8px;font-size:12px;color:#e8c97a;font-weight:600;letter-spacing:.3px;margin-bottom:22px}
.badge .dot{width:7px;height:7px;background:#e8c97a;border-radius:50%;animation:pulse 1.8s ease infinite}
@keyframes pulse{0%,100%{opacity:1}50%{opacity:.4}}
h1{font-size:clamp(28px,6vw,44px);font-weight:900;line-height:1.1;letter-spacing:-.5px;color:#f0ede8;margin-bottom:14px}
h1 span{color:#e8c97a}
.sub{font-size:16px;color:#c0c0c0;line-height:1.6;max-width:520px;margin-bottom:24px}
.cd{position:relative;background:linear-gradient(135deg,#e8c97a28,#e8c97a0a);border:1px solid #e8c97a80;border-radius:14px;padding:18px 16px;margin:0 0 16px;text-align:center;box-shadow:0 0 0 1px #e8c97a25,0 8px 32px -8px #e8c97a50,0 0 48px -12px #e8c97a40;animation:cdGlow 3s ease-in-out infinite}
@keyframes cdGlow{0%,100%{box-shadow:0 0 0 1px #e8c97a25,0 8px 32px -8px #e8c97a50,0 0 48px -12px #e8c97a40}50%{box-shadow:0 0 0 1px #e8c97a60,0 8px 44px -4px #e8c97a90,0 0 68px -6px #e8c97a70}}
.cd-lbl{font-size:10.5px;font-weight:800;color:#e8c97a;letter-spacing:1.3px;text-transform:uppercase;margin-bottom:10px}
.cd-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:6px;margin-bottom:10px}
.cd-c{background:#0f0f0f;border:1px solid #2e2e2e;border-radius:10px;padding:10px 4px}
.cd-c strong{display:block;font-size:22px;font-weight:900;color:#e8c97a;letter-spacing:-.5px;font-variant-numeric:tabular-nums;text-shadow:0 0 12px #e8c97a70}
.cd-c span{font-size:10px;color:#a0a0a0;text-transform:uppercase;letter-spacing:.5px;margin-top:2px;display:block;font-weight:600}
.cd-next{font-size:12.5px;color:#d0d0d0;font-weight:600;margin-top:2px}
.cd-next b{color:#e8c97a;font-weight:800}
.hero-video{position:relative;aspect-ratio:16/9;background:linear-gradient(135deg,#1a1a1a,#0f0f0f);border:1px dashed #3a3a3a;border-radius:14px;overflow:hidden;margin-bottom:22px;display:flex;align-items:center;justify-content:center;flex-direction:column;gap:10px;cursor:pointer;transition:border-color .2s}
.hero-video:hover{border-color:#e8c97a}
.hero-video .play{width:58px;height:58px;border-radius:50%;background:#e8c97a;display:flex;align-items:center;justify-content:center;color:#0f0f0f;font-size:22px;box-shadow:0 8px 24px rgba(232,201,122,.25)}
.hero-video .play::before{content:"";border-left:14px solid #0f0f0f;border-top:9px solid transparent;border-bottom:9px solid transparent;margin-left:4px}
.hero-video .cap{font-size:13px;color:#b4b4b4;font-weight:600;text-align:center;padding:0 20px}
.stats{display:grid;grid-template-columns:repeat(3,1fr);gap:1px;background:#2e2e2e;border:1px solid #2e2e2e;border-radius:14px;overflow:hidden;margin-bottom:24px}
.stat{background:#161616;padding:18px 10px;text-align:center}
.stat strong{display:block;font-size:22px;font-weight:900;color:#e8c97a;letter-spacing:-.5px}
.stat span{font-size:11px;color:#b4b4b4;margin-top:3px;display:block;line-height:1.35;font-weight:500}
.sec{padding:40px 0 0}
.sec-lbl{display:inline-block;font-size:11px;font-weight:800;color:#e8c97a;letter-spacing:1.2px;text-transform:uppercase;margin-bottom:10px}
.sec h2{font-size:clamp(22px,4.8vw,28px);font-weight:900;color:#f0ede8;margin-bottom:8px;letter-spacing:-.3px;line-height:1.2}
.sec .lead{font-size:14px;color:#b4b4b4;margin-bottom:22px;line-height:1.6}
.quote{background:linear-gradient(135deg,#e8c97a18,#e8c97a05);border:1px solid #e8c97a40;border-radius:14px;padding:28px 22px 22px;margin:36px 0 0;position:relative}
.quote::before{content:"\201C";position:absolute;top:-2px;left:14px;font-size:64px;color:#e8c97a;font-family:Georgia,serif;line-height:1;opacity:.5}
.quote p{font-size:15.5px;color:#f0ede8;line-height:1.6;font-weight:500;position:relative}
.quote p b{color:#e8c97a;font-weight:800}
.feats{display:grid;grid-template-columns:repeat(2,1fr);gap:8px;margin-bottom:22px}
.feat{background:#161616;border:1px solid #2e2e2e;border-radius:10px;padding:13px 14px}
.feat-ico{font-size:20px;margin-bottom:6px;display:block;line-height:1}
.feat b{display:block;font-size:13px;font-weight:800;color:#f0ede8;margin-bottom:2px;line-height:1.25}
.feat span{font-size:11.5px;color:#a0a0a0;line-height:1.4;display:block}
.feat.hl{grid-column:span 2;background:linear-gradient(135deg,#e8c97a20,#e8c97a08);border-color:#e8c97a60;padding:16px 18px}
.feat.hl .feat-ico{font-size:26px}
.feat.hl b{color:#e8c97a;font-size:15px;margin-bottom:5px}
.feat.hl span{color:#d0d0d0;font-size:12.5px;line-height:1.55}
.timeline{position:relative;padding-left:28px;margin-top:8px}
.timeline::before{content:"";position:absolute;left:9px;top:6px;bottom:6px;width:2px;background:linear-gradient(to bottom,#e8c97a,#e8c97a22)}
.phase{position:relative;margin-bottom:26px}
.phase:last-child{margin-bottom:0}
.phase::before{content:"";position:absolute;left:-24px;top:4px;width:14px;height:14px;border-radius:50%;background:#e8c97a;border:3px solid #0f0f0f;box-shadow:0 0 0 2px #e8c97a}
.phase-lbl{display:inline-block;font-size:10.5px;font-weight:800;color:#0f0f0f;background:#e8c97a;padding:3px 9px;border-radius:4px;letter-spacing:.5px;text-transform:uppercase;margin-bottom:6px}
.phase h3{font-size:16px;font-weight:800;color:#f0ede8;margin-bottom:4px;line-height:1.3}
.phase-items{display:flex;flex-direction:column;gap:7px}
.phase-item{display:flex;gap:9px;font-size:13px;color:#c0c0c0;line-height:1.5}
.phase-item b{color:#f0ede8;font-weight:700}
.phase-item .arr{color:#e8c97a;flex-shrink:0;font-weight:900}
.nobrainer{display:flex;flex-direction:column;gap:10px}
.nb{background:#161616;border:1px solid #2e2e2e;border-radius:12px;padding:15px 17px}
.nb h3{font-size:14.5px;font-weight:800;color:#e8c97a;margin-bottom:5px;display:flex;align-items:center;gap:8px}
.nb h3 .nb-ico{font-size:16px}
.nb p{font-size:13px;color:#c0c0c0;line-height:1.55}
.upsells{display:flex;flex-direction:column;gap:8px;margin-bottom:14px}
.upsell{background:#161616;border:1px solid #2e2e2e;border-radius:12px;padding:14px 16px;display:flex;justify-content:space-between;align-items:center;gap:12px}
.upsell-l{flex:1;min-width:0}
.upsell-l b{display:block;font-size:14px;font-weight:700;color:#f0ede8;margin-bottom:2px;line-height:1.35}
.upsell-l span{font-size:12px;color:#a0a0a0;line-height:1.4}
.upsell-r{text-align:right;flex-shrink:0;min-width:88px}
.upsell-r strong{display:block;color:#e8c97a;font-size:17px;font-weight:900;letter-spacing:-.3px}
.upsell-r em{font-size:10.5px;color:#888;font-style:normal;text-transform:uppercase;letter-spacing:.4px;display:block;margin-top:1px}
.upsell-r .vk{display:block;color:#666;font-size:11px;font-weight:500;text-decoration:line-through;margin-bottom:2px}
.upsell-sum{background:#e8c97a12;border:1px solid #e8c97a40;border-radius:12px;padding:16px 18px;text-align:center;font-size:13.5px;color:#f0ede8;font-weight:600}
.upsell-sum b{color:#e8c97a;font-size:22px;display:block;margin-top:4px;letter-spacing:-.5px}
.upsell-sum small{display:block;color:#888;font-size:11px;font-weight:500;margin-top:4px;text-transform:uppercase;letter-spacing:.5px}
.steps{display:flex;flex-direction:column;margin-bottom:24px}
.step{display:flex;gap:16px;padding:18px 0;border-bottom:1px solid #1e1e1e}
.step:last-child{border:none}
.step-num{width:32px;height:32px;border-radius:50%;border:1.5px solid #e8c97a;display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:700;color:#e8c97a;flex-shrink:0;margin-top:2px}
.step h3{font-size:15px;font-weight:700;color:#f0ede8;margin-bottom:3px}
.step p{font-size:13.5px;color:#b4b4b4;line-height:1.55}
.form-wrap{background:#161616;border:1px solid #2e2e2e;border-radius:18px;padding:28px 22px;margin-bottom:32px;scroll-margin-top:20px}
.form-wrap h2{font-size:22px;font-weight:900;margin-bottom:4px}
.form-wrap .hint{font-size:13px;color:#b4b4b4;margin-bottom:22px}
.fld{margin-bottom:12px}
.fld label{display:block;font-size:12px;font-weight:600;color:#b4b4b4;margin-bottom:6px;letter-spacing:.3px;text-transform:uppercase}
.fld input{width:100%;padding:13px 14px;background:#0f0f0f;border:1px solid #2e2e2e;border-radius:10px;color:#f0ede8;font-size:15px;outline:none;transition:border-color .15s}
.fld input:focus{border-color:#e8c97a}
.fld input::placeholder{color:#555}
.btn-main{width:100%;padding:16px;background:#e8c97a;color:#0f0f0f;font-size:16px;font-weight:800;border:none;border-radius:12px;cursor:pointer;transition:opacity .15s,transform .1s;letter-spacing:.2px;margin-top:6px}
.btn-main:hover{opacity:.9}
.btn-main:active{transform:scale(.99)}
.btn-main:disabled{opacity:.4;cursor:not-allowed}
.cta-inline{display:block;width:100%;padding:14px;background:#e8c97a;color:#0f0f0f;font-size:15px;font-weight:800;border:none;border-radius:12px;cursor:pointer;text-align:center;text-decoration:none;margin-top:8px}
.err{background:#2a1212;border:1px solid #5a1a1a;color:#f8a8a8;border-radius:10px;padding:11px 14px;font-size:13px;margin-bottom:12px;display:none}
.err.show{display:block}
.result{display:none;background:#161616;border:1px solid #2e2e2e;border-radius:18px;padding:28px 22px;margin-bottom:32px}
.result.show{display:block}
.result-check{font-size:32px;margin-bottom:12px}
.result h2{font-size:22px;font-weight:900;margin-bottom:6px}
.result p{font-size:13.5px;color:#b4b4b4;margin-bottom:20px}
.link-box{background:#0f0f0f;border:1px solid #2e2e2e;border-radius:10px;padding:12px 14px;display:flex;gap:10px;align-items:center;margin-bottom:20px}
.link-box span{font-size:13px;color:#e8c97a;word-break:break-all;flex:1;font-family:monospace}
.copy-btn{background:#2e2e2e;color:#f0ede8;border:none;border-radius:7px;padding:8px 12px;font-size:12px;font-weight:600;cursor:pointer;white-space:nowrap;transition:background .15s}
.copy-btn:hover{background:#3e3e3e}
.templates h3{font-size:14px;font-weight:700;color:#c0c0c0;margin-bottom:12px;letter-spacing:.3px;text-transform:uppercase}
.tmpl{background:#0f0f0f;border:1px solid #2e2e2e;border-radius:10px;padding:14px;margin-bottom:10px}
.tmpl-hdr{display:flex;justify-content:space-between;align-items:center;margin-bottom:8px}
.tmpl-label{font-size:11px;font-weight:700;color:#e8c97a;letter-spacing:.5px;text-transform:uppercase}
.tmpl-text{font-size:13px;color:#c8c8c8;line-height:1.6;white-space:pre-wrap}
.faqs{display:flex;flex-direction:column;gap:8px;margin-bottom:32px}
.faq{background:#161616;border:1px solid #2e2e2e;border-radius:12px;overflow:hidden;transition:border-color .15s}
.faq[open]{border-color:#e8c97a40}
.faq summary{padding:15px 44px 15px 17px;font-size:14px;font-weight:700;color:#f0ede8;cursor:pointer;list-style:none;position:relative;line-height:1.4}
.faq summary::-webkit-details-marker{display:none}
.faq summary::after{content:"+";position:absolute;right:16px;top:50%;transform:translateY(-50%);font-size:24px;color:#e8c97a;font-weight:400;transition:transform .2s;line-height:1}
.faq[open] summary::after{transform:translateY(-50%) rotate(45deg)}
.faq-body{padding:0 17px 16px;font-size:13px;color:#b4b4b4;line-height:1.6}
.faq-body b{color:#e8c97a;font-weight:700}
footer{text-align:center;padding:30px 20px 120px;font-size:12.5px;color:#888}
footer a{margin:0 4px}
.cookie{position:fixed;bottom:0;left:0;right:0;background:#161616;border-top:1px solid #2e2e2e;padding:16px 20px;z-index:100;box-shadow:0 -8px 32px rgba(0,0,0,.5);display:none}
.cookie.show{display:block}
.cookie-wrap{max-width:640px;margin:0 auto;display:flex;gap:12px;flex-direction:column}
.cookie p{font-size:13px;color:#c0c0c0;line-height:1.5}
.cookie p a{color:#e8c97a}
.cookie-btns{display:flex;gap:8px}
.cookie-btns button{flex:1;padding:11px;font-size:13px;font-weight:700;border:none;border-radius:8px;cursor:pointer}
.c-acc{background:#e8c97a;color:#0f0f0f}
.c-rej{background:#2e2e2e;color:#f0ede8}
.toast{position:fixed;bottom:20px;left:20px;background:#161616;border:1px solid #2e2e2e;border-radius:12px;padding:11px 14px 11px 12px;display:flex;align-items:center;gap:10px;max-width:290px;box-shadow:0 12px 32px rgba(0,0,0,.6),0 0 0 1px #e8c97a20;transform:translateX(-130%);transition:transform .45s cubic-bezier(.2,.8,.2,1),bottom .25s;z-index:90}
.toast.show{transform:translateX(0)}
.t-ico{width:30px;height:30px;background:#e8c97a;color:#0f0f0f;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:900;flex-shrink:0;font-size:15px}
.t-txt{font-size:12.5px;color:#f0ede8;line-height:1.35;min-width:0}
.t-txt b{color:#e8c97a;font-weight:800}
.t-txt small{display:block;color:#999;font-size:10.5px;margin-top:1px;font-weight:500}
@media(min-width:600px){.cookie-wrap{flex-direction:row;align-items:center}.cookie p{flex:1}.cookie-btns{width:auto}.cookie-btns button{padding:10px 22px;flex:initial}}
@media(max-width:400px){.stats{grid-template-columns:1fr 1fr}.stats .stat:last-child{grid-column:span 2}h1{font-size:26px}.upsell-r strong{font-size:15px}.upsell-r{min-width:78px}.toast{left:12px;right:12px;max-width:none;bottom:12px}.cd-c strong{font-size:19px}}
/* v1.1: Magnodesign Gate-Overlay */
body.gate-on{overflow:hidden;height:100vh}
body.gate-on .hdr,body.gate-on .wrap,body.gate-on footer,body.gate-on .toast,body.gate-on .cookie{filter:blur(8px);pointer-events:none;opacity:.35;user-select:none}
.gate{position:fixed;inset:0;background:rgba(15,15,15,.92);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);z-index:1000;display:flex;align-items:center;justify-content:center;padding:20px;overflow-y:auto;animation:gateFadeIn .35s ease}
@keyframes gateFadeIn{from{opacity:0}to{opacity:1}}
.gate-card{max-width:460px;width:100%;background:#161616;border:1px solid #2e2e2e;border-radius:18px;padding:30px 22px;text-align:center;box-shadow:0 24px 60px rgba(0,0,0,.6),0 0 0 1px #e8c97a18;margin:auto}
.g-logo{width:54px;height:54px;background:#e8c97a;border-radius:12px;display:inline-flex;align-items:center;justify-content:center;font-weight:900;font-size:26px;color:#0f0f0f;margin-bottom:14px}
.g-pretitle{font-size:11px;font-weight:800;color:#e8c97a;letter-spacing:1.3px;text-transform:uppercase;margin-bottom:8px}
.gate-card h2{font-size:24px;font-weight:900;line-height:1.2;margin-bottom:10px;color:#f0ede8;letter-spacing:-.3px}
.gate-card h2 span{color:#e8c97a}
.g-sub{font-size:13.5px;color:#c0c0c0;line-height:1.55;margin-bottom:20px}
.g-sub b{color:#f0ede8;font-weight:700}
.gate-steps{text-align:left;background:#0f0f0f;border:1px solid #2e2e2e;border-radius:12px;padding:12px 14px;margin-bottom:18px}
.gate-step{display:flex;gap:11px;align-items:flex-start;padding:7px 0;font-size:12.5px;color:#b4b4b4;line-height:1.5}
.gate-step b{color:#f0ede8;display:block;margin-bottom:1px;font-size:13px;font-weight:700}
.gate-step-num{width:20px;height:20px;border-radius:50%;background:#e8c97a;color:#0f0f0f;font-size:11px;font-weight:900;display:flex;align-items:center;justify-content:center;flex-shrink:0;margin-top:2px}
.gate-btn{display:block;width:100%;padding:15px;background:#e8c97a;color:#0f0f0f;font-size:15px;font-weight:800;border:none;border-radius:12px;cursor:pointer;text-decoration:none;text-align:center;margin-bottom:8px;letter-spacing:.2px;transition:opacity .15s}
.gate-btn:hover{opacity:.9}
.gate-skip{background:none;border:none;color:#888;font-size:12px;cursor:pointer;padding:8px;text-decoration:underline;text-underline-offset:3px}
.gate-skip:hover{color:#b4b4b4}
.gate-note{font-size:11px;color:#777;margin-top:12px;line-height:1.5}
</style>
</head>
<body<?= $magnodesignMode ? ' class="gate-prep"' : '' ?>>

<?php if ($magnodesignMode): ?>
<div class="gate" id="gate" style="display:none">
  <div class="gate-card">
    <div class="g-logo">G</div>
    <div class="g-pretitle">Eingeladen von <?= htmlspecialchars($magnodesignPartnerName) ?></div>
    <h2>Werde Affiliate-Partner.<br><span>30% Provision &mdash; lebenslang.</span></h2>
    <p class="g-sub">Du wurdest von <b><?= htmlspecialchars($magnodesignPartnerName) ?></b> eingeladen. Verkn&uuml;pfe dich in 30&nbsp;Sekunden mit Digistore24 &mdash; dann schalten wir dir die komplette Partnerseite frei.</p>
    <div class="gate-steps">
      <div class="gate-step"><div class="gate-step-num">1</div><div><b>Klick auf den Button unten</b>&Ouml;ffnet Digistore24 im neuen Tab. Einloggen (oder kostenlos registrieren) &mdash; fertig.</div></div>
      <div class="gate-step"><div class="gate-step-num">2</div><div><b>Zur&uuml;ck zu dieser Seite</b>Die komplette Partnerseite wird automatisch freigeschaltet.</div></div>
    </div>
    <a href="<?= htmlspecialchars($magnodesignDs24Link) ?>" target="_blank" rel="noopener" class="gate-btn" onclick="unlockGate()">Jetzt bei Digistore24 verkn&uuml;pfen &rarr;</a>
    <button type="button" class="gate-skip" onclick="unlockGate()">Schon erledigt &mdash; weiter zur Seite</button>
    <p class="gate-note">Der Klick ist n&ouml;tig, damit <?= htmlspecialchars($magnodesignPartnerName) ?> seine Empfehlungsprovision erh&auml;lt.</p>
  </div>
</div>
<script>
(function(){
  try{
    if(localStorage.getItem('magnodesign_unlocked')==='1')return;
    document.body.classList.add('gate-on');
    var g=document.getElementById('gate');if(g)g.style.display='flex';
  }catch(e){}
})();
function unlockGate(){
  try{localStorage.setItem('magnodesign_unlocked','1');}catch(e){}
  var g=document.getElementById('gate');
  if(g){g.style.transition='opacity .3s';g.style.opacity='0';setTimeout(function(){g.style.display='none';document.body.classList.remove('gate-on');},320);}
}
</script>
<?php endif; ?>

<div class="hdr">
  <div class="logo-mark">G</div>
  <span class="logo-txt">Glulando &mdash; Partner</span>
</div>

<div class="wrap">

<div class="hero">
  <div class="badge"><span class="dot"></span> 8 Launches &middot; Deine First-ID z&auml;hlt f&uuml;r alle</div>
  <h1>Verdiene <span>30%</span> &mdash; &uuml;ber 8 Launches. Auf Lebenszeit.</h1>
  <p class="sub">Schick deine Kontakte in die kostenlose Community. Die KI-Agents &uuml;bernehmen Nurturing, Coaching &amp; Closing. Deine ID bleibt f&uuml;r immer im System.</p>

  <div class="cd" id="cd">
    <div class="cd-lbl">N&auml;chster Launch in</div>
    <div class="cd-grid">
      <div class="cd-c"><strong id="cdD">00</strong><span>Tage</span></div>
      <div class="cd-c"><strong id="cdH">00</strong><span>Std</span></div>
      <div class="cd-c"><strong id="cdM">00</strong><span>Min</span></div>
      <div class="cd-c"><strong id="cdS">00</strong><span>Sek</span></div>
    </div>
    <div class="cd-next" id="cdNext">&nbsp;</div>
  </div>

  <div class="hero-video">
    <div class="play"></div>
    <div class="cap">Glulando in 90 Sekunden<br><span style="opacity:.7">(Demo-Video folgt vor Launch)</span></div>
  </div>

  <div class="stats">
    <div class="stat"><strong>30%</strong><span>Provision<br>je Verkauf</span></div>
    <div class="stat"><strong>8</strong><span>Launch-Zyklen<br>&uuml;ber 2 Jahre</span></div>
    <div class="stat"><strong>First-ID</strong><span>Lifetime &mdash;<br>kein Last-Cookie</span></div>
  </div>
  <a href="#form" class="cta-inline">Jetzt Partner-Link sichern &rarr;</a>
</div>

<div class="quote">
  <p>Wir verkaufen kein Tool &mdash; <b>wir bauen ein Imperium.</b> Du schickst die Leads in unsere kostenlose Community &mdash; unsere KI-Agents &uuml;bernehmen das Nurturing, das Coaching und das Closing. <b>Deine ID bleibt f&uuml;r immer im System gespeichert.</b></p>
</div>

<div class="sec">
  <span class="sec-lbl">Was im Paket steckt</span>
  <h2>11 Features. Ein Imperium.</h2>
  <p class="lead">Das bekommt der K&auml;ufer nach dem Kauf wirklich &mdash; kein Vaporware, alles live:</p>
  <div class="hero-video">
    <div class="play"></div>
    <div class="cap">Feature-Walkthrough<br><span style="opacity:.7">(Video folgt vor Launch)</span></div>
  </div>
  <div class="feats">
    <div class="feat hl">
      <span class="feat-ico">&#127873;</span>
      <b>Member-empfiehlt-Member &mdash; viraler Multiplikator</b>
      <span>Jeder Kunde hat ein eingebautes Empfehlungsprogramm: Members sammeln Punkte und schalten damit Premium-Kurse frei. F&uuml;r dich: mehr aktive Community = mehr Upsells = mehr Provision &mdash; automatisch.</span>
    </div>
    <div class="feat"><span class="feat-ico">&#127912;</span><b>Page Builder</b><span>Drag &amp; Drop, 18+ Elemente</span></div>
    <div class="feat"><span class="feat-ico">&#128260;</span><b>Funnel Builder</b><span>Komplette Sales-Funnels</span></div>
    <div class="feat"><span class="feat-ico">&#128203;</span><b>SmartCRM</b><span>KI-Lead-Scoring &amp; Pipeline</span></div>
    <div class="feat"><span class="feat-ico">&#129504;</span><b>KI-Experten pro Nische</b><span>15+ Branchen</span></div>
    <div class="feat"><span class="feat-ico">&#128101;</span><b>Gruppencoaching-Agent</b><span>KI moderiert 24/7</span></div>
    <div class="feat"><span class="feat-ico">&#10024;</span><b>ContentFlow</b><span>KI-Content-Kalender</span></div>
    <div class="feat"><span class="feat-ico">&#9889;</span><b>KI-Kurs-Autopilot</b><span>Videokurse in Minuten</span></div>
    <div class="feat"><span class="feat-ico">&#127984;</span><b>Lounge-Funnel</b><span>Exklusive Community-Phase</span></div>
    <div class="feat"><span class="feat-ico">&#127909;</span><b>Webinar &amp; VSL Wizard</b><span>Automatisch mit KI</span></div>
    <div class="feat"><span class="feat-ico">&#127942;</span><b>Gamification</b><span>Punkte, Badges, Levels</span></div>
  </div>
</div>

<div class="sec">
  <span class="sec-lbl">Launch-Kalender &mdash; 8 Drops, alle 3 Monate</span>
  <h2>Die Evolution des Online-Business.</h2>
  <p class="lead">Einmal werben &mdash; und bei <strong style="color:#e8c97a">jedem neuen Launch</strong> erneut mitverdienen. Das kommt wirklich:</p>
  <div class="timeline">

    <div class="phase">
      <span class="phase-lbl">11. Juni 2026</span>
      <h3>Launch #1 &mdash; Genesis</h3>
      <div class="phase-items">
        <div class="phase-item"><span class="arr">&#128266;</span><span><b>Community Feed</b> &middot; Social Feed mit Posts, Kommentaren, Likes</span></div>
        <div class="phase-item"><span class="arr">&#129302;</span><span><b>KI-Coach</b> &middot; Personalisierter KI-Chat-Agent mit RAG-Wissen</span></div>
        <div class="phase-item"><span class="arr">&#127891;</span><span><b>Video-Kurse</b> &middot; Modular mit Fortschritts-Tracking</span></div>
        <div class="phase-item"><span class="arr">&#128640;</span><span><b>Onboarding-Flow</b> &middot; KI-gef&uuml;hrter Willkommens-Prozess</span></div>
        <div class="phase-item"><span class="arr">&#128287;</span><span><b>Support-System</b> &middot; Tickets mit KI-Vorqualifizierung</span></div>
        <div class="phase-item"><span class="arr">&#128203;</span><span><b>SmartCRM</b> &middot; KI-Deal-Scoring &amp; Pipeline</span></div>
        <div class="phase-item"><span class="arr">&#128197;</span><span><b>SmartBooking</b> &middot; Terminbuchung mit Zahlungen</span></div>
        <div class="phase-item"><span class="arr">&#128188;</span><span><b>KI-Verkaufsagent</b> &middot; Autonome Verkaufsgespr&auml;che im Chat</span></div>
        <div class="phase-item"><span class="arr">&#128218;</span><span><b>Wissens-Datenbank</b> &middot; Zentrale RAG-Wissensbasis</span></div>
        <div class="phase-item"><span class="arr">&#128200;</span><span><b>Analytics &amp; Insights</b> &middot; Live-Dashboards</span></div>
        <div class="phase-item"><span class="arr">&#127942;</span><span><b>Gamification</b> &middot; Punkte, Badges, Levels</span></div>
        <div class="phase-item"><span class="arr">&#128081;</span><span><b>Lifetime-Zugang</b> auf alle zuk&uuml;nftigen Features</span></div>
      </div>
    </div>

    <div class="phase">
      <span class="phase-lbl">11. September 2026</span>
      <h3>Launch #2 &mdash; Sales &amp; Video</h3>
      <div class="phase-items">
        <div class="phase-item"><span class="arr">&#127916;</span><span><b>VSL-Builder</b> &middot; Video-Sales-Letter mit KI-Skript-Generator</span></div>
        <div class="phase-item"><span class="arr">&#128225;</span><span><b>Webinare</b> &middot; Live + Evergreen mit Erinnerungen</span></div>
      </div>
    </div>

    <div class="phase">
      <span class="phase-lbl">11. Dezember 2026</span>
      <h3>Launch #3 &mdash; Builder Suite</h3>
      <div class="phase-items">
        <div class="phase-item"><span class="arr">&#127912;</span><span><b>Landing Page Builder</b> &middot; Drag-and-Drop mit 15+ Templates</span></div>
        <div class="phase-item"><span class="arr">&#128260;</span><span><b>Funnel Builder 3.0</b> &middot; Canvas-Editor mit KI-Wizard &amp; Split-Tests</span></div>
      </div>
    </div>

    <div class="phase">
      <span class="phase-lbl">11. M&auml;rz 2027</span>
      <h3>Launch #4 &mdash; Voice &amp; Content</h3>
      <div class="phase-items">
        <div class="phase-item"><span class="arr">&#9742;&#65039;</span><span><b>KI-Telefonie</b> &middot; Retell / Vapi / Bland-basierte KI-Calls</span></div>
        <div class="phase-item"><span class="arr">&#128241;</span><span><b>ContentFlow</b> &middot; Automatische Social-Media-Produktion</span></div>
      </div>
    </div>

    <div class="phase">
      <span class="phase-lbl">11. Juni 2027</span>
      <h3>Launch #5 &mdash; Coaching Power</h3>
      <div class="phase-items">
        <div class="phase-item"><span class="arr">&#128101;</span><span><b>1:1-Coaching</b> &middot; Individuelle Sessions mit Video-R&auml;umen</span></div>
        <div class="phase-item"><span class="arr">&#128107;</span><span><b>Gruppen-Coaching</b> &middot; KI-moderiert mit Pitch-Funktionen</span></div>
        <div class="phase-item"><span class="arr">&#129303;</span><span><b>Buddy-System</b> &middot; KI-Matching als Accountability-Partner</span></div>
      </div>
    </div>

    <div class="phase">
      <span class="phase-lbl">11. September 2027</span>
      <h3>Launch #6 &mdash; Autopilot</h3>
      <div class="phase-items">
        <div class="phase-item"><span class="arr">&#127909;</span><span><b>KI-Avatar Studio</b> &middot; Pers&ouml;nliche Coach-Avatare</span></div>
        <div class="phase-item"><span class="arr">&#128760;</span><span><b>Auto-Pilot Mode</b> &middot; 30-Tage-KI-Workflow baut das Business auf</span></div>
        <div class="phase-item"><span class="arr">&#127908;</span><span><b>Voice-Clone</b> &middot; ElevenLabs-basiertes Stimm-Klonen</span></div>
        <div class="phase-item"><span class="arr">&#11088;</span><span><b>Premium-Coach-Profil</b> &middot; Verifizierte Profilseiten</span></div>
      </div>
    </div>

    <div class="phase">
      <span class="phase-lbl">11. Dezember 2027</span>
      <h3>Launch #7 &mdash; Growth Engine</h3>
      <div class="phase-items">
        <div class="phase-item"><span class="arr">&#129504;</span><span><b>Done-For-You Funnel AI</b> &middot; Komplette Funnels auf Knopfdruck</span></div>
        <div class="phase-item"><span class="arr">&#129309;</span><span><b>Affiliate-System</b> &middot; Provisionen f&uuml;r Community-Mitglieder</span></div>
        <div class="phase-item"><span class="arr">&#128276;</span><span><b>Push-Nachrichten</b> &middot; Browser- &amp; Mobile-Push</span></div>
        <div class="phase-item"><span class="arr">&#128200;</span><span><b>Launch-Content-System</b> &middot; Event-Marketing automatisiert</span></div>
      </div>
    </div>

    <div class="phase">
      <span class="phase-lbl">11. M&auml;rz 2028</span>
      <h3>Launch #8 &mdash; Finale</h3>
      <div class="phase-items">
        <div class="phase-item"><span class="arr">&#127909;</span><span><b>Webinar Reels-Autopilot</b> &middot; Auto-Clips aus Webinaren f&uuml;r Shorts/Reels</span></div>
        <div class="phase-item"><span class="arr">&#128187;</span><span><b>Member-Landing-Pages</b> &middot; Pers&ouml;nliche Seiten f&uuml;r jedes Mitglied</span></div>
      </div>
    </div>

  </div>
</div>

<div class="sec">
  <span class="sec-lbl">Warum ein No-Brainer</span>
  <h2>5 Gr&uuml;nde, die den Unterschied machen.</h2>
  <div class="nobrainer">
    <div class="nb"><h3><span class="nb-ico">&#128274;</span>Kein Last-Cookie</h3><p>Wer den Lead zuerst bringt, beh&auml;lt ihn. Deine Provision ist sicher.</p></div>
    <div class="nb"><h3><span class="nb-ico">&#128293;</span>Lounge statt Webinar</h3><p>H&ouml;here Abschlussquoten durch sanftes Hei&szlig;machen.</p></div>
    <div class="nb"><h3><span class="nb-ico">&#128640;</span>8 Launch-Zyklen</h3><p>Einmal werben &mdash; &uuml;ber 2 Jahre bei jedem Feature-Upgrade erneut mitverdienen.</p></div>
    <div class="nb"><h3><span class="nb-ico">&#129302;</span>KI-Closing</h3><p>Die Agents &uuml;bernehmen das Follow-up f&uuml;r dich.</p></div>
    <div class="nb"><h3><span class="nb-ico">&#127919;</span>First-Mover Markt</h3><p>Der deutsche Markt hat so etwas noch nicht gesehen.</p></div>
  </div>
</div>

<div class="sec">
  <span class="sec-lbl">Deine Provisionen im Funnel</span>
  <h2>Hauptkauf + 4 Upsells.</h2>
  <p class="lead">Jeder K&auml;ufer durchl&auml;uft den Funnel. Du bekommst <strong style="color:#e8c97a">30% auf jeden Abschluss</strong>:</p>
  <div class="upsells">
    <div class="upsell">
      <div class="upsell-l"><b>Hauptkauf &mdash; Glulando Starter</b><span>Lifetime-Zugang zur Plattform</span></div>
      <div class="upsell-r"><span class="vk">599&euro;</span><strong>179,70&euro;</strong><em>f&uuml;r dich</em></div>
    </div>
    <div class="upsell">
      <div class="upsell-l"><b>Upsell 1 &mdash; Wissens-Datenbank</b><span>RAG-System &mdash; KI-gesteuerte Wissensbasis</span></div>
      <div class="upsell-r"><span class="vk">189&euro;</span><strong>56,70&euro;</strong><em>f&uuml;r dich</em></div>
    </div>
    <div class="upsell">
      <div class="upsell-l"><b>Upsell 2 &mdash; KI-Verkaufsagent</b><span>Verkauft 24/7 deine Produkte in der Community</span></div>
      <div class="upsell-r"><span class="vk">297&euro;</span><strong>89,10&euro;</strong><em>f&uuml;r dich</em></div>
    </div>
    <div class="upsell">
      <div class="upsell-l"><b>Upsell 3 &mdash; Unlimitierte Communities</b><span>Beliebig viele Communities anlegen</span></div>
      <div class="upsell-r"><span class="vk">397&euro;</span><strong>119,10&euro;</strong><em>f&uuml;r dich</em></div>
    </div>
    <div class="upsell">
      <div class="upsell-l"><b>Upsell 4 &mdash; Auto-Upgrades Lifetime</b><span>Automatisch alle zuk&uuml;nftigen Funktionen freigeschaltet</span></div>
      <div class="upsell-r"><span class="vk">497&euro;</span><strong>149,10&euro;</strong><em>f&uuml;r dich</em></div>
    </div>
  </div>
  <div class="upsell-sum">M&ouml;gliche Provision pro K&auml;ufer<b>593,70&euro;</b><small>bei vollem Funnel-Abschluss &middot; aus 1.979&euro; Verkaufspreis</small></div>
</div>

<div class="sec">
  <span class="sec-lbl">So einfach</span>
  <h2>In 3 Schritten zu deiner Provision.</h2>
  <div class="steps" style="margin-top:16px">
    <div class="step"><div class="step-num">1</div><div><h3>Digistore24-ID eintragen</h3><p>Einmal Partner-ID hinterlegen &mdash; wer sich &uuml;ber deinen Link anmeldet, geh&ouml;rt dir dauerhaft.</p></div></div>
    <div class="step"><div class="step-num">2</div><div><h3>Link teilen &mdash; fertige Texte</h3><p>Du bekommst WhatsApp-, Story- und E-Mail-Texte. Einfach kopieren und senden.</p></div></div>
    <div class="step"><div class="step-num">3</div><div><h3>Wir pitchen &mdash; du kassierst</h3><p>Deine Kontakte treten bei. Wir verkaufen. Digistore24 zahlt automatisch aus.</p></div></div>
  </div>
</div>

<div class="form-wrap" id="form">
  <h2>Jetzt Affiliate-Link sichern</h2>
  <p class="hint">Nur einmal eintragen &mdash; deine ID ist ab sofort aktiv.</p>
  <div class="err" id="errBox"></div>
  <div class="fld"><label>Vorname</label><input type="text" id="fname" placeholder="Max" autocomplete="given-name"></div>
  <div class="fld"><label>E-Mail</label><input type="email" id="femail" placeholder="max@beispiel.de" autocomplete="email"></div>
  <div class="fld"><label>Deine Digistore24-ID</label><input type="text" id="fdsid" placeholder="z.B. maxmuster123" autocomplete="off" spellcheck="false" autocapitalize="none"></div>
  <button class="btn-main" id="submitBtn" onclick="doSubmit()">Meinen Partner-Link generieren &rarr;</button>
</div>

<div class="result" id="resultWrap">
  <div class="result-check">&#10003;</div>
  <h2>Dein Link ist aktiv!</h2>
  <p>Deine ID wurde gespeichert. Teile jetzt deinen pers&ouml;nlichen Link:</p>
  <div class="link-box"><span id="generatedLink"></span><button class="copy-btn" onclick="copyLink()">Kopieren</button></div>
  <div class="templates">
    <h3>Fertige Texte zum Teilen</h3>
    <div class="tmpl"><div class="tmpl-hdr"><span class="tmpl-label">&#128241; WhatsApp</span><button class="copy-btn" onclick="copyTmpl(0)">Kopieren</button></div><div class="tmpl-text" id="t0"></div></div>
    <div class="tmpl"><div class="tmpl-hdr"><span class="tmpl-label">&#128247; Story / Post</span><button class="copy-btn" onclick="copyTmpl(1)">Kopieren</button></div><div class="tmpl-text" id="t1"></div></div>
    <div class="tmpl"><div class="tmpl-hdr"><span class="tmpl-label">&#9993; E-Mail</span><button class="copy-btn" onclick="copyTmpl(2)">Kopieren</button></div><div class="tmpl-text" id="t2"></div></div>
  </div>
</div>

<div class="sec" style="padding-top:0">
  <span class="sec-lbl">Antworten</span>
  <h2>H&auml;ufige Fragen.</h2>
  <p class="lead">Kurz und ehrlich &mdash; die wichtigsten Punkte vor deinem Start:</p>
  <div class="faqs">
    <details class="faq"><summary>Was kostet mich die Partnerschaft?</summary><div class="faq-body"><b>Nichts.</b> Keine Geb&uuml;hr, kein Abo, kein Mindestumsatz. Du brauchst nur eine kostenlose Digistore24-ID &mdash; und Kontakte, die du in die Community schickst.</div></details>
    <details class="faq"><summary>Wie funktioniert das First-ID-Tracking genau?</summary><div class="faq-body">Sobald sich jemand &uuml;ber deinen Link in der Community anmeldet, wird deine <b>Digistore24-ID dauerhaft mit diesem Nutzer verkn&uuml;pft</b> &mdash; nicht in einem Cookie, sondern direkt im User-Profil. Egal wann dieser Nutzer kauft (heute, in 3 Monaten, in 2 Jahren) &mdash; die Provision geht an dich.</div></details>
    <details class="faq"><summary>Wann und wie werde ich ausgezahlt?</summary><div class="faq-body">Auszahlungen laufen direkt &uuml;ber <b>Digistore24</b> &mdash; wir sind nur Verk&auml;ufer. Digistore zahlt dir nach deren Standard-Rhythmus aus (meist w&ouml;chentlich/monatlich, je nach Einstellung). Wir haben damit nichts zu tun und keinen Einblick in deine Zahlungen.</div></details>
    <details class="faq"><summary>Was passiert, wenn ein Kunde zur&uuml;ckgibt oder storniert?</summary><div class="faq-body">Bei Widerruf oder Chargeback wird die Provision automatisch von Digistore24 zur&uuml;ckgezogen &mdash; das ist Standard bei jedem Affiliate-Programm. Unsere Zielgruppe und das Produkt sind so aufgestellt, dass die R&uuml;ckgabequote sehr niedrig sein sollte.</div></details>
    <details class="faq"><summary>Was genau verdiene ich pro Kunde?</summary><div class="faq-body"><b>30% auf jeden Abschluss</b> im Funnel: 179,70&euro; beim Hauptkauf (599&euro;), plus bis zu <b>414&euro; zus&auml;tzlich</b> aus den 4 Upsells. Maximum pro Kunde: <b>593,70&euro; Provision</b> bei vollem Funnel. Und das bei jedem der 8 Launch-Zyklen erneut.</div></details>
    <details class="faq"><summary>Muss ich selbst verkaufen oder beraten?</summary><div class="faq-body">Nein. Du schickst Kontakte nur in die <b>kostenlose Community</b> &mdash; den Rest &uuml;bernehmen unsere KI-Agents: Nurturing, Coaching, Beantwortung von Fragen, Closing. Du machst reines Lead-Sourcing.</div></details>
    <details class="faq"><summary>Wie werbe ich am besten?</summary><div class="faq-body">Nach der Anmeldung bekommst du sofort <b>fertige Texte</b> f&uuml;r WhatsApp, Instagram-Story und E-Mail &mdash; alle mit deinem Link drin. Einfach kopieren, anpassen wenn du magst, senden. F&uuml;r Fortgeschrittene: Blog-Posts, YouTube, Newsletter, Podcasts.</div></details>
    <details class="faq"><summary>Was passiert mit meinen Daten?</summary><div class="faq-body">Wir speichern nur das N&ouml;tigste: <b>Name, E-Mail, Digistore24-ID</b>. DSGVO-konform, Server in Deutschland. Keine Weitergabe an Dritte au&szlig;er an Mailjet (E-Mail-Versand) und Digistore24 (Abrechnung). Details siehe <a href="/legal/datenschutz">Datenschutz</a>.</div></details>
    <details class="faq"><summary>Kann ich meine Digistore24-ID sp&auml;ter &auml;ndern?</summary><div class="faq-body">Die ID wird beim Erstellen fest zugeordnet &mdash; alle Nutzer, die sich vorher &uuml;ber deinen Link registriert haben, bleiben mit dieser ID verkn&uuml;pft. Schreib uns bei &Auml;nderungswunsch einfach an <a href="mailto:partner@glulando.de">partner@glulando.de</a>.</div></details>
    <details class="faq"><summary>Ab wann kann ich starten?</summary><div class="faq-body"><b>Sofort.</b> Deine ID ist ab der Anmeldung aktiv &mdash; auch jetzt schon, vor dem Genesis Launch am 11.06.2026. Jeder Kontakt, der sich ab jetzt &uuml;ber deinen Link registriert, ist dauerhaft deiner. Fr&uuml;h dran sein = gr&ouml;&szlig;ter Vorteil.</div></details>
  </div>
</div>

</div>

<footer>glulando.de &mdash; <a href="/legal/impressum">Impressum</a> &middot; <a href="/legal/datenschutz">Datenschutz</a> &middot; <a href="#" onclick="showCookie();return false">Cookies</a></footer>

<div class="cookie" id="cookieBar">
  <div class="cookie-wrap">
    <p>Wir nutzen nur technisch notwendige Cookies. Keine Tracker. <a href="/legal/datenschutz">Mehr</a></p>
    <div class="cookie-btns"><button class="c-rej" onclick="cookieChoice(0)">Nur notwendige</button><button class="c-acc" onclick="cookieChoice(1)">Alle akzeptieren</button></div>
  </div>
</div>

<div class="toast" id="toast">
  <div class="t-ico">&#10003;</div>
  <div class="t-txt"><b id="tName">Max</b> aus <span id="tCity">Berlin</span><small>gerade als Partner aktiviert</small></div>
</div>

<script>
var LAUNCHES=[
  {d:'2026-06-11T00:00:00+02:00',n:'Launch #1 &mdash; Genesis'},
  {d:'2026-09-11T00:00:00+02:00',n:'Launch #2 &mdash; Sales &amp; Video'},
  {d:'2026-12-11T00:00:00+01:00',n:'Launch #3 &mdash; Builder Suite'},
  {d:'2027-03-11T00:00:00+01:00',n:'Launch #4 &mdash; Voice &amp; Content'},
  {d:'2027-06-11T00:00:00+02:00',n:'Launch #5 &mdash; Coaching Power'},
  {d:'2027-09-11T00:00:00+02:00',n:'Launch #6 &mdash; Autopilot'},
  {d:'2027-12-11T00:00:00+01:00',n:'Launch #7 &mdash; Growth Engine'},
  {d:'2028-03-11T00:00:00+01:00',n:'Launch #8 &mdash; Finale'}
];
function pad(x){return x<10?'0'+x:''+x;}
function tick(){
  var now=new Date(),nxt=null;
  for(var i=0;i<LAUNCHES.length;i++){if(new Date(LAUNCHES[i].d)>now){nxt=LAUNCHES[i];break;}}
  if(!nxt){document.getElementById('cd').style.display='none';return;}
  var diff=new Date(nxt.d)-now;
  var d=Math.floor(diff/86400000),h=Math.floor((diff%86400000)/3600000),m=Math.floor((diff%3600000)/60000),s=Math.floor((diff%60000)/1000);
  document.getElementById('cdD').textContent=pad(d);
  document.getElementById('cdH').textContent=pad(h);
  document.getElementById('cdM').textContent=pad(m);
  document.getElementById('cdS').textContent=pad(s);
  var dt=new Date(nxt.d);
  document.getElementById('cdNext').innerHTML=nxt.n+' &middot; <b>'+pad(dt.getDate())+'.'+pad(dt.getMonth()+1)+'.'+dt.getFullYear()+'</b>';
}
tick();setInterval(tick,1000);

var NAMES=['Sandra','Markus','Julia','Thomas','Lisa','Michael','Anna','Stefan','Nicole','Daniel','Jessica','Andreas','Sabine','Philipp','Carolin','Tobias','Christian','Melanie','Alexander','Katrin','Benjamin','Franziska','Oliver','Vanessa','Sebastian'];
var CITIES=['Berlin','M\u00fcnchen','Hamburg','K\u00f6ln','Frankfurt','Stuttgart','Wien','Z\u00fcrich','D\u00fcsseldorf','Leipzig','Dresden','Bremen','N\u00fcrnberg','Dortmund','Essen','Basel','Salzburg','Graz','Bern','Linz','Innsbruck','Hannover','Mannheim'];
function showToast(){
  var t=document.getElementById('toast');if(!t)return;
  var cb=document.getElementById('cookieBar');
  t.style.bottom=(cb&&cb.className.indexOf('show')>-1)?'180px':'20px';
  document.getElementById('tName').textContent=NAMES[Math.floor(Math.random()*NAMES.length)];
  document.getElementById('tCity').textContent=CITIES[Math.floor(Math.random()*CITIES.length)];
  t.className='toast show';
  setTimeout(function(){t.className='toast';},5200);
}
function loopToast(){showToast();setTimeout(loopToast,22000+Math.random()*18000);}
setTimeout(loopToast,9500);

var partnerLink='';
function doSubmit(){
  var name=document.getElementById('fname').value.trim();
  var email=document.getElementById('femail').value.trim();
  var dsid=document.getElementById('fdsid').value.trim().toLowerCase().replace(/\s+/g,'');
  document.getElementById('errBox').className='err';
  if(!name)return showErr('Bitte Vornamen eingeben.');
  if(!email||!email.includes('@'))return showErr('Bitte g\u00fcltige E-Mail eingeben.');
  if(!dsid||dsid.length<3)return showErr('Bitte Digistore24-ID eingeben (mind. 3 Zeichen).');
  var btn=document.getElementById('submitBtn');
  btn.disabled=true;btn.textContent='Wird gespeichert\u2026';
  fetch('/api/v1/affiliate/preregister',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({name:name,email:email,digistore_id:dsid})})
    .then(function(r){return r.json();}).then(function(d){
      if(!d.success){showErr((d.data&&d.data.message)||d.message||'Fehler.');btn.disabled=false;btn.textContent='Meinen Partner-Link generieren \u2192';return;}
      showResult(name,dsid,d.data.promo_link);
    }).catch(function(){showErr('Verbindungsfehler.');btn.disabled=false;btn.textContent='Meinen Partner-Link generieren \u2192';});
}
function showErr(msg){var e=document.getElementById('errBox');e.textContent=msg;e.className='err show';}
function showResult(name,dsid,link){
  partnerLink=link;
  document.getElementById('generatedLink').textContent=link;
  document.getElementById('form').style.display='none';
  var t0='Hey,\n\nich wollte dir kurz was zeigen \u2014 ich bin gerade einer Community beigetreten, die wirklich anders ist.\n\nKostenlos reinschauen:\n'+link+'\n\nLohnt sich. \uD83D\uDE09';
  var t1='\uD83D\uDC49 Einfach mal reinschauen. Kostenlos.\n\n'+link;
  var t2='Betreff: Kurze Empfehlung von mir\n\nHallo,\n\nich m\u00f6chte dir kurz eine Community empfehlen, die ich gerade selbst nutze.\n\nEinfach kostenfrei reinschnuppern \u2014 ohne Verpflichtung:\n'+link+'\n\nViele Gr\u00fc\u00dfe,\n'+name;
  document.getElementById('t0').textContent=t0;document.getElementById('t1').textContent=t1;document.getElementById('t2').textContent=t2;
  window._tmpls=[t0,t1,t2];
  document.getElementById('resultWrap').className='result show';
  document.getElementById('resultWrap').scrollIntoView({behavior:'smooth'});
}
function copyLink(){navigator.clipboard.writeText(partnerLink).then(function(){alert('Link kopiert!');});}
function copyTmpl(i){navigator.clipboard.writeText(window._tmpls[i]).then(function(){alert('Text kopiert!');});}
function showCookie(){document.getElementById('cookieBar').className='cookie show';}
function cookieChoice(all){try{localStorage.setItem('gl_cookie',all?'all':'essential');}catch(e){}document.getElementById('cookieBar').className='cookie';}
(function(){try{if(!localStorage.getItem('gl_cookie'))setTimeout(showCookie,800);}catch(e){}})();
</script>
</body>
</html>
