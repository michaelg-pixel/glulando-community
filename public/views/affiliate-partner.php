<?php
// v3.0: Sofort-Generator (kein Backend) + Video-Serie + HAPS-Email-Akkordeon.
//        Promolink-Format: digistore24.com/redir/685858/{ID}/{CAMPAIGN}
// v2.2: Upsell-Stack (Hauptprodukt + 3 Upsells = bis 477€/Käufer).
// v2.1: Launch-Datum 04.06.2026.
$magnodesignMode        = $magnodesignMode        ?? false;
$magnodesignDs24Link    = $magnodesignDs24Link    ?? '#';
$magnodesignPartnerName = $magnodesignPartnerName ?? 'Dein Partner';

// Video-Serie — URLs hier später eintragen (Vimeo/YouTube)
$videos = [
  ['n'=>1,'t'=>'Hook & Vision: KI-Community in 60 Sekunden','url'=>''],
  ['n'=>2,'t'=>'Der eine Prompt der 80% der Arbeit automatisiert','url'=>''],
  ['n'=>3,'t'=>'Live-Walkthrough: Setup von 0 auf Live','url'=>''],
  ['n'=>4,'t'=>'Der Affiliate-Loop: Wie KI verkauft','url'=>''],
  ['n'=>5,'t'=>'Der Pitch: Glulando Lite — Lifetime-Angebot','url'=>''],
];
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
.hero .badge,.hero .sub{margin-left:auto;margin-right:auto}
.badge{display:inline-flex;align-items:center;gap:6px;background:#1a1a1a;border:1px solid #2e2e2e;border-radius:20px;padding:5px 12px 5px 8px;font-size:12px;color:#e8c97a;font-weight:600;letter-spacing:.3px;margin-bottom:22px}
.badge .dot{width:7px;height:7px;background:#e8c97a;border-radius:50%;animation:pulse 1.8s ease infinite}
@keyframes pulse{0%,100%{opacity:1}50%{opacity:.4}}
h1{font-size:clamp(28px,6vw,44px);font-weight:900;line-height:1.1;letter-spacing:-.5px;color:#f0ede8;margin-bottom:14px}
h1 span{color:#e8c97a}
.sub{font-size:16px;color:#c0c0c0;line-height:1.6;max-width:520px;margin-bottom:24px}
.cd{position:relative;background:linear-gradient(135deg,#e8c97a28,#e8c97a0a);border:1px solid #e8c97a80;border-radius:14px;padding:18px 16px;margin:0 0 22px;text-align:center;box-shadow:0 0 0 1px #e8c97a25,0 8px 32px -8px #e8c97a50,0 0 48px -12px #e8c97a40;animation:cdGlow 3s ease-in-out infinite}
@keyframes cdGlow{0%,100%{box-shadow:0 0 0 1px #e8c97a25,0 8px 32px -8px #e8c97a50,0 0 48px -12px #e8c97a40}50%{box-shadow:0 0 0 1px #e8c97a60,0 8px 44px -4px #e8c97a90,0 0 68px -6px #e8c97a70}}
.cd-lbl{font-size:10.5px;font-weight:800;color:#e8c97a;letter-spacing:1.3px;text-transform:uppercase;margin-bottom:10px}
.cd-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:6px;margin-bottom:10px}
.cd-c{background:#0f0f0f;border:1px solid #2e2e2e;border-radius:10px;padding:10px 4px}
.cd-c strong{display:block;font-size:22px;font-weight:900;color:#e8c97a;letter-spacing:-.5px;font-variant-numeric:tabular-nums;text-shadow:0 0 12px #e8c97a70}
.cd-c span{font-size:10px;color:#a0a0a0;text-transform:uppercase;letter-spacing:.5px;margin-top:2px;display:block;font-weight:600}
.cd-next{font-size:12.5px;color:#d0d0d0;font-weight:600;margin-top:2px}
.cd-next b{color:#e8c97a;font-weight:800}
.stats{display:grid;grid-template-columns:repeat(3,1fr);gap:1px;background:#2e2e2e;border:1px solid #2e2e2e;border-radius:14px;overflow:hidden;margin-bottom:16px}
.stat{background:#161616;padding:18px 10px;text-align:center}
.stat strong{display:block;font-size:22px;font-weight:900;color:#e8c97a;letter-spacing:-.5px}
.stat span{font-size:11px;color:#b4b4b4;margin-top:3px;display:block;line-height:1.35;font-weight:500}
.sec{padding:40px 0 0}
.sec-lbl{display:inline-block;font-size:11px;font-weight:800;color:#e8c97a;letter-spacing:1.2px;text-transform:uppercase;margin-bottom:10px}
.sec h2{font-size:clamp(22px,4.8vw,28px);font-weight:900;color:#f0ede8;margin-bottom:8px;letter-spacing:-.3px;line-height:1.2}
.sec .lead{font-size:14px;color:#b4b4b4;margin-bottom:22px;line-height:1.6}
.upsells{display:flex;flex-direction:column;gap:8px;margin-bottom:14px}
.upsell{background:#161616;border:1px solid #2e2e2e;border-radius:12px;padding:14px 16px;display:flex;justify-content:space-between;align-items:center;gap:12px}
.upsell.main{background:linear-gradient(135deg,#e8c97a18,#e8c97a05);border-color:#e8c97a60}
.upsell-l{flex:1;min-width:0}
.upsell-l b{display:block;font-size:14px;font-weight:700;color:#f0ede8;margin-bottom:2px;line-height:1.35}
.upsell.main .upsell-l b{color:#e8c97a}
.upsell-l span{font-size:12px;color:#a0a0a0;line-height:1.4}
.upsell-r{text-align:right;flex-shrink:0;min-width:88px}
.upsell-r strong{display:block;color:#e8c97a;font-size:17px;font-weight:900;letter-spacing:-.3px}
.upsell-r em{font-size:10.5px;color:#888;font-style:normal;text-transform:uppercase;letter-spacing:.4px;display:block;margin-top:1px}
.upsell-r .vk{display:block;color:#666;font-size:11px;font-weight:500;margin-bottom:2px}
.upsell-sum{background:#e8c97a12;border:1px solid #e8c97a40;border-radius:12px;padding:16px 18px;text-align:center;font-size:13.5px;color:#f0ede8;font-weight:600}
.upsell-sum b{color:#e8c97a;font-size:22px;display:block;margin-top:4px;letter-spacing:-.5px}
.upsell-sum small{display:block;color:#888;font-size:11px;font-weight:500;margin-top:4px;text-transform:uppercase;letter-spacing:.5px}
.gen{background:#161616;border:1px solid #2e2e2e;border-radius:18px;padding:24px 22px;margin-bottom:24px;scroll-margin-top:20px}
.gen h2{font-size:22px;font-weight:900;margin-bottom:4px}
.gen .hint{font-size:13px;color:#b4b4b4;margin-bottom:18px}
.fld{margin-bottom:11px}
.fld label{display:block;font-size:12px;font-weight:600;color:#b4b4b4;margin-bottom:5px;letter-spacing:.3px;text-transform:uppercase}
.fld label small{color:#666;font-weight:500;text-transform:none;letter-spacing:0;margin-left:6px}
.fld input{width:100%;padding:12px 14px;background:#0f0f0f;border:1px solid #2e2e2e;border-radius:10px;color:#f0ede8;font-size:15px;outline:none;transition:border-color .15s}
.fld input:focus{border-color:#e8c97a}
.fld input::placeholder{color:#555}
.btn-main{width:100%;padding:15px;background:#e8c97a;color:#0f0f0f;font-size:16px;font-weight:800;border:none;border-radius:12px;cursor:pointer;transition:opacity .15s,transform .1s;letter-spacing:.2px;margin-top:6px}
.btn-main:hover{opacity:.9}
.btn-main:active{transform:scale(.99)}
.cta-inline{display:block;width:100%;padding:14px;background:#e8c97a;color:#0f0f0f;font-size:15px;font-weight:800;border:none;border-radius:12px;cursor:pointer;text-align:center;text-decoration:none;margin-top:8px}
.err{background:#2a1212;border:1px solid #5a1a1a;color:#f8a8a8;border-radius:10px;padding:11px 14px;font-size:13px;margin-bottom:12px;display:none}
.err.show{display:block}
.assets{display:none}
.assets.show{display:block}
.link-box{background:#0f0f0f;border:1px solid #e8c97a40;border-radius:10px;padding:12px 14px;display:flex;gap:10px;align-items:center;margin-bottom:14px}
.link-box span{font-size:12.5px;color:#e8c97a;word-break:break-all;flex:1;font-family:monospace;line-height:1.5}
.copy-btn{background:#2e2e2e;color:#f0ede8;border:none;border-radius:7px;padding:8px 12px;font-size:12px;font-weight:600;cursor:pointer;white-space:nowrap;transition:background .15s;flex-shrink:0}
.copy-btn:hover{background:#3e3e3e}
.copy-btn.gold{background:#e8c97a;color:#0f0f0f}
.vids{display:flex;flex-direction:column;gap:8px;margin-bottom:14px}
.vid{background:#161616;border:1px solid #2e2e2e;border-radius:10px;padding:12px 14px;display:flex;gap:12px;align-items:center}
.vid-num{width:28px;height:28px;border-radius:50%;background:#e8c97a;color:#0f0f0f;font-size:12px;font-weight:900;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.vid-info{flex:1;min-width:0}
.vid-info b{display:block;font-size:13px;font-weight:700;color:#f0ede8;margin-bottom:2px;line-height:1.3}
.vid-info span{font-size:11.5px;color:#888;display:block;font-family:monospace;word-break:break-all}
.vid-info span.todo{color:#666;font-style:italic;font-family:inherit}
.vid-actions{display:flex;gap:6px;flex-shrink:0}
.faqs{display:flex;flex-direction:column;gap:8px;margin-bottom:14px}
.faq{background:#0f0f0f;border:1px solid #2e2e2e;border-radius:12px;overflow:hidden;transition:border-color .15s}
.faq[open]{border-color:#e8c97a40}
.faq summary{padding:14px 44px 14px 16px;font-size:13.5px;font-weight:700;color:#f0ede8;cursor:pointer;list-style:none;position:relative;line-height:1.4}
.faq summary::-webkit-details-marker{display:none}
.faq summary::after{content:"+";position:absolute;right:14px;top:50%;transform:translateY(-50%);font-size:22px;color:#e8c97a;font-weight:400;transition:transform .2s;line-height:1}
.faq[open] summary::after{transform:translateY(-50%) rotate(45deg)}
.faq summary small{display:block;font-size:11px;color:#888;font-weight:500;margin-top:2px}
.faq-body{padding:0 16px 14px}
.faq-body .mail-meta{font-size:11.5px;color:#888;margin-bottom:8px;line-height:1.5}
.faq-body .mail-meta b{color:#e8c97a}
.mail-text{background:#161616;border:1px solid #2e2e2e;border-radius:8px;padding:12px 14px;font-size:12.5px;color:#c8c8c8;line-height:1.65;white-space:pre-wrap;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;max-height:280px;overflow-y:auto;margin-bottom:8px}
.faq-body .copy-btn{margin-top:0}
.tmpl{background:#0f0f0f;border:1px solid #2e2e2e;border-radius:10px;padding:14px;margin-bottom:10px}
.tmpl-hdr{display:flex;justify-content:space-between;align-items:center;margin-bottom:8px}
.tmpl-label{font-size:11px;font-weight:700;color:#e8c97a;letter-spacing:.5px;text-transform:uppercase}
.tmpl-text{font-size:13px;color:#c8c8c8;line-height:1.6;white-space:pre-wrap}
footer{text-align:center;padding:30px 20px 50px;font-size:12.5px;color:#888;line-height:2}
footer a{margin:0 5px;color:#888}
footer a:hover{color:#e8c97a}
.cookie{position:fixed;bottom:0;left:0;right:0;background:#161616;border-top:1px solid #2e2e2e;padding:18px 20px;z-index:1100;box-shadow:0 -8px 32px rgba(0,0,0,.5);display:none}
.cookie.show{display:block}
.cookie-inner{max-width:640px;margin:0 auto}
.cookie-txt{font-size:13px;color:#c0c0c0;line-height:1.55;margin-bottom:14px}
.cookie-txt a{color:#e8c97a}
.cookie-btns{display:flex;gap:8px;flex-wrap:wrap}
.cookie-btns button{padding:10px 16px;font-size:13px;font-weight:700;border:none;border-radius:8px;cursor:pointer;flex:1;min-width:80px}
.c-acc{background:#e8c97a;color:#0f0f0f}
.c-rej{background:#2e2e2e;color:#f0ede8}
.c-set{background:transparent;border:1px solid #3e3e3e!important;color:#b4b4b4;font-weight:600}
@media(min-width:600px){.cookie-btns button{flex:initial}}
@media(max-width:400px){.stats{grid-template-columns:1fr 1fr}.stats .stat:last-child{grid-column:span 2}h1{font-size:26px}.upsell-r strong{font-size:15px}.upsell-r{min-width:78px}.cd-c strong{font-size:19px}.cookie-btns button{font-size:12px;padding:9px 10px}.vid-num{width:24px;height:24px;font-size:11px}.vid{padding:10px 12px;gap:9px}}
body.gate-on{overflow:hidden;height:100vh}
body.gate-on .hdr,body.gate-on .wrap,body.gate-on footer{filter:blur(8px);pointer-events:none;opacity:.35;user-select:none}
.gate{position:fixed;inset:0;background:rgba(15,15,15,.92);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);z-index:1000;display:flex;align-items:center;justify-content:center;padding:20px;overflow-y:auto}
.gate-card{max-width:460px;width:100%;background:#161616;border:1px solid #2e2e2e;border-radius:18px;padding:26px 22px;text-align:center;margin:auto}
.g-logo{width:54px;height:54px;background:#e8c97a;border-radius:12px;display:inline-flex;align-items:center;justify-content:center;font-weight:900;font-size:26px;color:#0f0f0f;margin-bottom:14px}
.gate-card h2{font-size:24px;font-weight:900;line-height:1.2;margin-bottom:10px;color:#f0ede8}
.gate-card h2 span{color:#e8c97a}
.g-sub{font-size:13.5px;color:#c0c0c0;line-height:1.55;margin-bottom:16px}
.gate-btn{display:block;width:100%;padding:15px;background:#e8c97a;color:#0f0f0f;font-size:15px;font-weight:800;border:none;border-radius:12px;cursor:pointer;text-decoration:none;text-align:center;letter-spacing:.2px}
</style>
</head>
<body<?= $magnodesignMode ? ' class="gate-prep"' : '' ?>>

<?php if ($magnodesignMode): ?>
<div class="gate" id="gate" style="display:none">
  <div class="gate-card">
    <div class="g-logo">G</div>
    <h2>Werde Affiliate-Partner.<br><span>Bis zu 477&euro; Provision pro K&auml;ufer.</span></h2>
    <p class="g-sub">Verkn&uuml;pfe dich in 30&nbsp;Sekunden mit Digistore24 &mdash; dann schalten wir dir die komplette Partnerseite frei.</p>
    <a href="<?= htmlspecialchars($magnodesignDs24Link) ?>" target="_blank" rel="noopener" class="gate-btn" onclick="unlockGate()">Jetzt bei Digistore24 verkn&uuml;pfen &rarr;</a>
  </div>
</div>
<script>
(function(){try{if(localStorage.getItem('magnodesign_unlocked')==='1')return;document.body.classList.add('gate-on');var g=document.getElementById('gate');if(g)g.style.display='flex';}catch(e){}})();
function unlockGate(){try{localStorage.setItem('magnodesign_unlocked','1');}catch(e){}var g=document.getElementById('gate');if(g){g.style.opacity='0';setTimeout(function(){g.style.display='none';document.body.classList.remove('gate-on');},320);}}
</script>
<?php endif; ?>

<div class="hdr">
  <div class="logo-mark">G</div>
  <span class="logo-txt">Glulando &mdash; Partner</span>
</div>

<div class="wrap">

<div class="hero">
  <div class="badge"><span class="dot"></span> Launch &middot; 4. Juni 2026 &middot; 20:00 Uhr</div>
  <h1>Verdiene bis zu <span>477&euro;</span> pro K&auml;ufer &mdash; Lifetime First-ID.</h1>
  <p class="sub">30% Provision auf Hauptprodukt + 3 Upsells. Kein Cookie, keine Registrierung n&ouml;tig &mdash; trag deine Digistore24-ID ein und du bekommst sofort Promolink, 5-Video-Serie und fertige Mail-Sequenz.</p>

  <div class="cd" id="cd">
    <div class="cd-lbl">Launch-Start in</div>
    <div class="cd-grid">
      <div class="cd-c"><strong id="cdD">00</strong><span>Tage</span></div>
      <div class="cd-c"><strong id="cdH">00</strong><span>Std</span></div>
      <div class="cd-c"><strong id="cdM">00</strong><span>Min</span></div>
      <div class="cd-c"><strong id="cdS">00</strong><span>Sek</span></div>
    </div>
    <div class="cd-next" id="cdNext">&nbsp;</div>
  </div>

  <div class="stats">
    <div class="stat"><strong>30%</strong><span>auf Hauptprodukt<br>+ alle Upsells</span></div>
    <div class="stat"><strong>477&euro;</strong><span>Maximum pro<br>K&auml;ufer m&ouml;glich</span></div>
    <div class="stat"><strong>5er-Serie</strong><span>HAPS-Mails<br>+ Video-Funnel</span></div>
  </div>

  <a href="#gen" class="cta-inline">Promolink + Mail-Vorlagen holen &rarr;</a>
</div>

<div class="sec">
  <span class="sec-lbl">Deine Provisionen</span>
  <h2>Hauptprodukt + 3 Upsells.</h2>
  <p class="lead">Der K&auml;ufer sieht im Checkout das Hauptprodukt &mdash; danach <strong style="color:#e8c97a">3 Upsells direkt im Flow</strong>. Du bekommst <strong style="color:#e8c97a">30% auf alles</strong>:</p>
  <div class="upsells">
    <div class="upsell main"><div class="upsell-l"><b>Hauptprodukt &mdash; Glulando Lite Lifetime</b><span>Setup + Lifetime-Plattform-Zugang</span></div><div class="upsell-r"><span class="vk">599&euro;</span><strong>179,70&euro;</strong><em>einmalig</em></div></div>
    <div class="upsell"><div class="upsell-l"><b>Upsell 1 &mdash; Dauerhafte Neuerungen</b><span>Lifetime auf alle k&uuml;nftigen Features</span></div><div class="upsell-r"><span class="vk">197&euro;</span><strong>59,10&euro;</strong><em>einmalig</em></div></div>
    <div class="upsell"><div class="upsell-l"><b>Upsell 2 &mdash; 5 zus&auml;tzliche Communitys</b><span>Mehr Subdomains, mehr Nischen</span></div><div class="upsell-r"><span class="vk">497&euro;</span><strong>149,10&euro;</strong><em>einmalig</em></div></div>
    <div class="upsell"><div class="upsell-l"><b>Upsell 3 &mdash; Unlimited Push-Nachrichten</b><span>Kein Tageslimit f&uuml;r KI-Pushes</span></div><div class="upsell-r"><span class="vk">297&euro;</span><strong>89,10&euro;</strong><em>einmalig</em></div></div>
  </div>
  <div class="upsell-sum">Maximum pro K&auml;ufer (alle Upsells)<b>477,00&euro;</b><small>1.590&euro; VK &middot; 30% Provision</small></div>
</div>

<div class="gen" id="gen">
  <h2>Promolink + Mail-Sequenz holen</h2>
  <p class="hint">Trag deine Digistore24-ID ein &mdash; alles wird sofort generiert. Keine Registrierung, kein Backend.</p>
  <div class="err" id="errBox"></div>
  <div class="fld"><label>Deine Digistore24-ID <small>(Pflicht)</small></label><input type="text" id="fdsid" placeholder="z.B. maxmuster123" autocomplete="off" spellcheck="false" autocapitalize="none"></div>
  <div class="fld"><label>Vorname <small>(optional &mdash; f&uuml;r personalisierte Texte)</small></label><input type="text" id="fname" placeholder="Max" autocomplete="given-name"></div>
  <div class="fld"><label>Kampagnen-Key <small>(optional &mdash; eigenes Tracking)</small></label><input type="text" id="fcamp" placeholder="z.B. instagram, mail, video" autocomplete="off" spellcheck="false"></div>
  <button class="btn-main" id="genBtn" onclick="doGen()">Jetzt generieren &rarr;</button>
</div>

<div class="assets" id="assets">

  <div class="sec" style="padding-top:0">
    <span class="sec-lbl">1. Dein Promolink</span>
    <h2>Direkt einsatzbereit.</h2>
    <p class="lead">DS24 trackt automatisch &mdash; First-ID-Logik schreibt deine ID dauerhaft auf den Lead.</p>
    <div class="link-box"><span id="promoLink"></span><button class="copy-btn gold" onclick="copy('promoLink')">Kopieren</button></div>
    <p style="font-size:11.5px;color:#888;line-height:1.5">Format: <code style="color:#e8c97a">digistore24.com/redir/685858/{deine ID}/{kampagne}</code></p>
  </div>

  <div class="sec">
    <span class="sec-lbl">2. Video-Serie (5 Teile)</span>
    <h2>Der HAPS-Funnel.</h2>
    <p class="lead">5 Videos &mdash; Hook, Mehrwert, Walkthrough, Loop, Pitch. Wir schicken die Links sobald produziert.</p>
    <div class="vids">
    <?php foreach($videos as $v): ?>
      <div class="vid">
        <div class="vid-num"><?= $v['n'] ?></div>
        <div class="vid-info">
          <b>Video <?= $v['n'] ?> &mdash; <?= htmlspecialchars($v['t']) ?></b>
          <?php if($v['url']): ?><span><?= htmlspecialchars($v['url']) ?></span><?php else: ?><span class="todo">Link folgt vor Launch</span><?php endif; ?>
        </div>
        <?php if($v['url']): ?><div class="vid-actions"><button class="copy-btn" onclick="copyText('<?= htmlspecialchars(addslashes($v['url'])) ?>')">Link</button></div><?php endif; ?>
      </div>
    <?php endforeach; ?>
    </div>
  </div>

  <div class="sec">
    <span class="sec-lbl">3. Mail-Sequenz (HAPS)</span>
    <h2>6 Mails &mdash; copy &amp; paste.</h2>
    <p class="lead">High Attendance &middot; Active Involvement &middot; Productive Value &middot; Sales. Vorname und Promolink sind eingebaut.</p>
    <div class="faqs" id="mails"></div>
  </div>

  <div class="sec">
    <span class="sec-lbl">4. Quick-Share</span>
    <h2>WhatsApp, Story, Kurz-Mail.</h2>
    <div class="tmpl"><div class="tmpl-hdr"><span class="tmpl-label">&#128241; WhatsApp</span><button class="copy-btn" onclick="copy('t0')">Kopieren</button></div><div class="tmpl-text" id="t0"></div></div>
    <div class="tmpl"><div class="tmpl-hdr"><span class="tmpl-label">&#128247; Story / Post</span><button class="copy-btn" onclick="copy('t1')">Kopieren</button></div><div class="tmpl-text" id="t1"></div></div>
    <div class="tmpl"><div class="tmpl-hdr"><span class="tmpl-label">&#9993; E-Mail kurz</span><button class="copy-btn" onclick="copy('t2')">Kopieren</button></div><div class="tmpl-text" id="t2"></div></div>
  </div>

</div>

<div class="sec">
  <span class="sec-lbl">FAQs</span>
  <h2>H&auml;ufige Fragen.</h2>
  <div class="faqs">
    <details class="faq"><summary>Muss ich mich irgendwo registrieren?</summary><div class="faq-body" style="font-size:13px;color:#b4b4b4;line-height:1.6">Nein. Du brauchst nur ein <b style="color:#e8c97a">Digistore24-Konto</b> (kostenlos auf digistore24.com) &mdash; und das Hauptprodukt 685858 als Affiliate freischalten. Den Promolink generierst du hier oben, ohne Backend.</div></details>
    <details class="faq"><summary>Wie funktioniert das First-ID-Tracking?</summary><div class="faq-body" style="font-size:13px;color:#b4b4b4;line-height:1.6">DS24 verkn&uuml;pft deine Affiliate-ID dauerhaft mit dem Lead &mdash; nicht in einem Cookie. Wer dich zuerst bringt, beh&auml;lt dich auch beim sp&auml;teren Kauf der Upsells.</div></details>
    <details class="faq"><summary>Was kostet mich die Partnerschaft?</summary><div class="faq-body" style="font-size:13px;color:#b4b4b4;line-height:1.6"><b style="color:#e8c97a">Nichts.</b> Keine Geb&uuml;hr, kein Abo, kein Mindestumsatz.</div></details>
    <details class="faq"><summary>Wann werde ich ausgezahlt?</summary><div class="faq-body" style="font-size:13px;color:#b4b4b4;line-height:1.6">Auszahlungen laufen direkt &uuml;ber <b style="color:#e8c97a">Digistore24</b> &mdash; automatisch und zuverl&auml;ssig nach Auszahlungsplan.</div></details>
  </div>
</div>

</div>

<footer>
  &copy; <?= date('Y') ?> glulando.de &mdash;
  <a href="/legal/impressum">Impressum</a> &middot;
  <a href="/legal/datenschutz">Datenschutz</a> &middot;
  <a href="/legal/agb">AGB</a> &middot;
  <a href="#" onclick="showCookie();return false">Cookies</a>
</footer>

<div class="cookie" id="cookieBar">
  <div class="cookie-inner">
    <p class="cookie-txt">Wir nutzen technisch notwendige Cookies. <a href="/legal/datenschutz" target="_blank">Mehr erfahren</a></p>
    <div class="cookie-btns">
      <button class="c-acc" onclick="cookieChoice('all')">Alle akzeptieren</button>
      <button class="c-rej" onclick="cookieChoice('essential')">Nur notwendige</button>
    </div>
  </div>
</div>

<script>
// COUNTDOWN
var LAUNCH_DATE='2026-06-04T20:00:00+02:00';
function pad(x){return x<10?'0'+x:''+x;}
function tick(){
  var now=new Date(),end=new Date(LAUNCH_DATE);
  if(end<=now){var cd=document.getElementById('cd');if(cd)cd.style.display='none';return;}
  var diff=end-now,d=Math.floor(diff/86400000),h=Math.floor((diff%86400000)/3600000),m=Math.floor((diff%3600000)/60000),s=Math.floor((diff%60000)/1000);
  var el;if(el=document.getElementById('cdD'))el.textContent=pad(d);if(el=document.getElementById('cdH'))el.textContent=pad(h);if(el=document.getElementById('cdM'))el.textContent=pad(m);if(el=document.getElementById('cdS'))el.textContent=pad(s);
  if(el=document.getElementById('cdNext'))el.innerHTML='Glulando Lite &middot; <b>04.06.2026 &middot; 20:00 Uhr</b>';
}
tick();setInterval(tick,1000);

// COOKIE
function showCookie(){document.getElementById('cookieBar').className='cookie show';}
function hideCookie(){document.getElementById('cookieBar').className='cookie';}
function cookieChoice(v){try{localStorage.setItem('gl_cookie',v);}catch(e){}hideCookie();}
(function(){try{if(!localStorage.getItem('gl_cookie'))setTimeout(showCookie,800);}catch(e){}})();

// COPY
function copyText(t){if(navigator.clipboard)navigator.clipboard.writeText(t).then(function(){flash();});else{var ta=document.createElement('textarea');ta.value=t;document.body.appendChild(ta);ta.select();document.execCommand('copy');document.body.removeChild(ta);flash();}}
function copy(id){var el=document.getElementById(id);copyText(el.innerText||el.textContent);}
function flash(){/* lightweight feedback could be added */}

// MAIL TEMPLATES (HAPS)
var MAILS=[
 {n:1,subj:'Tag 1 - Wie KI-Communitys 2026 wirklich funktionieren',meta:'Hook + Authority + Open Loop zu Tag 2',body:
"Hi {NAME},\n\n"+
"hier kommt der erste Teil meiner 5-teiligen Serie zum Thema KI-Communitys.\n\n"+
"In Video 1 zeige ich dir, warum 90% der Online-Coaches gerade auf das falsche Pferd setzen - und wie eine einzige Plattform-Entscheidung den Unterschied zwischen 'leerer Feed' und 'lebendige Community' macht.\n\n"+
"-> Hier ansehen: {VIDEO1}\n\n"+
"Im naechsten Mail (morgen) zeige ich dir den einen Prompt, mit dem ich 80% meiner Community-Arbeit automatisiere. Der allein ist die Serie wert.\n\n"+
"Bis morgen,\n{AFFNAME}\n\nPS: Mehr Infos zur Plattform: {LINK}"},

 {n:2,subj:'Tag 2 - Der eine Prompt, der 80% der Arbeit automatisiert',meta:'Active Involvement + Productive Value + Loop zu Tag 3',body:
"Hi {NAME},\n\n"+
"versprochen ist versprochen. Hier ist Video 2 mit dem Prompt, von dem ich gestern gesprochen habe.\n\n"+
"-> Schau dir an: {VIDEO2}\n\n"+
"Wenn du wirklich was davon haben willst: probier den Prompt direkt aus - mit deiner eigenen Nische - und antworte mir kurz auf diese Mail mit deinem Ergebnis. Ich lese jede Antwort.\n\n"+
"Morgen folgt der Live-Walkthrough: ich richte vor deinen Augen eine komplette KI-Community ein. Vom Klick bis zum ersten Auto-Post - in unter 60 Sekunden.\n\n"+
"Du wirst nicht glauben, wie wenig man dafuer braucht.\n\n"+
"Bis morgen,\n{AFFNAME}\n\nPS: {LINK}"},

 {n:3,subj:'Tag 3 - Live-Walkthrough: Setup von 0 auf live',meta:'Productive Value (Peak) + Social Proof + Loop zu Tag 4',body:
"Hi {NAME},\n\n"+
"das Video heute ist das herzstueck der Serie - und wahrscheinlich das wertvollste, das du diese Woche siehst.\n\n"+
"Ich richte komplett von Null eine fertige KI-Community ein. 10 KI-Experten posten autonom, 30 Tage Auto-Kalender ist gefuellt, Branding ist generiert. Alles in unter einer Minute.\n\n"+
"-> Walkthrough ansehen: {VIDEO3}\n\n"+
"Schreib mir gerne in die Antwort: in welcher Nische wuerdest du das aufsetzen? Ich antworte dir mit konkreten Affiliate-Produkten, die in deiner Nische am besten laufen.\n\n"+
"Morgen wird es interessant: ich zeige dir, wie der Affiliate-Loop funktioniert - die KI-Experten verlinken automatisch passende Produkte mit DEINER Digistore24-ID. So funktioniert passiver Umsatz wirklich.\n\n"+
"Bis morgen,\n{AFFNAME}\n\nPS: Wenn du nicht warten willst, hier alle Infos: {LINK}"},

 {n:4,subj:'Tag 4 - Wie KI fuer dich verkauft (auch wenn du schlaefst)',meta:'Pre-Pitch + Cliffhanger zu Tag 5',body:
"Hi {NAME},\n\n"+
"Tag 4 - und langsam wird klar, was hier passiert.\n\n"+
"In Video 4 zeige ich dir den Affiliate-Loop, der das ganze System zusammenhaelt. Wie deine KI-Experten autonom Produkte empfehlen, mit deiner Digistore24-ID verlinkt - und dabei nicht wie Spam wirken, sondern wie echter Mehrwert.\n\n"+
"-> Hier ansehen: {VIDEO4}\n\n"+
"Morgen zeige ich dir, wie du selbst ab heute starten kannst. Es gibt ein einmaliges Lifetime-Angebot, das nur waehrend der Launch-Woche verfuegbar ist - mit allen Upsells, die wir besprochen haben.\n\n"+
"Wenn du in den letzten Mails was Konkretes mitgenommen hast: morgen wird die logische Konsequenz draus.\n\n"+
"Bis morgen,\n{AFFNAME}\n\nPS: {LINK}"},

 {n:5,subj:'Tag 5 - Heute geht es live (Lifetime-Deal nur diese Woche)',meta:'Sales Conversion - Pitch + Stack + Verknappung',body:
"Hi {NAME},\n\n"+
"heute geht es live. Glulando Lite ist ab jetzt verfuegbar.\n\n"+
"In Video 5 zeige ich dir genau, was im Lifetime-Paket drin ist - und warum der Preis nur waehrend der Launch-Woche so gilt.\n\n"+
"-> Hier ansehen + sichern: {VIDEO5}\n\n"+
"Was du bekommst:\n"+
"- KI-Community-Plattform (Lifetime, eigene Subdomain)\n"+
"- 10 KI-Experten + 1 KI-Coach (auto-postend)\n"+
"- 30 Tage Auto-Post-Kalender ab Tag 1\n"+
"- AI-Branding (Logo, Farben, Slogan)\n"+
"- DS24-Affiliate-Integration mit deiner ID\n"+
"- Mobile-First Feed mit Push-Nachrichten\n\n"+
"Plus optionale Upsells (Dauerhafte Updates, 5 zusaetzliche Communitys, Unlimited Push) - nimmst du nur, was du brauchst.\n\n"+
"-> Direkt sichern: {LINK}\n\n"+
"Wenn du Fragen hast: einfach Antwort auf diese Mail.\n\n"+
"{AFFNAME}\n\nPS: Der Lifetime-Preis gilt nur waehrend der Launch-Woche. Danach geht der Preis hoch."},

 {n:6,subj:'Letzte Chance - Lifetime-Fenster schliesst heute',meta:'Last-Chance-Reminder (Tag 7)',body:
"Hi {NAME},\n\n"+
"kurze Erinnerung - das Lifetime-Fenster fuer Glulando Lite schliesst heute Abend.\n\n"+
"Falls du in den letzten Tagen die Videos angeschaut hast und dachtest 'das probiere ich spaeter mal' - heute ist der Tag.\n\n"+
"Nach heute:\n"+
"- Kein Lifetime mehr in dieser Form verfuegbar\n"+
"- Upsell-Konditionen aendern sich\n\n"+
"Was bleibt: das System lauft genau so wie in den Videos gezeigt. KI-Community in 60 Sekunden, autonomes Posting, Affiliate-Loop mit deiner ID.\n\n"+
"-> Jetzt sichern (letzter Tag): {LINK}\n\n"+
"Falls du nicht weitermachen willst - alles gut. Du hast 5 Videos mit echtem Mehrwert bekommen, ohne dass es dich was gekostet hat.\n\n"+
"{AFFNAME}\n\nPS: Bei Fragen einfach kurz antworten."}
];

// GENERATOR
function showErr(m){var e=document.getElementById('errBox');e.textContent=m;e.className='err show';}
function fillTemplate(s,vars){return s.replace(/\{NAME\}/g,vars.recipient||'').replace(/\{AFFNAME\}/g,vars.affname||'[Dein Name]').replace(/\{LINK\}/g,vars.link).replace(/\{VIDEO1\}/g,vars.v[0]).replace(/\{VIDEO2\}/g,vars.v[1]).replace(/\{VIDEO3\}/g,vars.v[2]).replace(/\{VIDEO4\}/g,vars.v[3]).replace(/\{VIDEO5\}/g,vars.v[4]);}

function doGen(){
  var dsid=(document.getElementById('fdsid').value||'').trim().toLowerCase().replace(/\s+/g,'');
  var name=(document.getElementById('fname').value||'').trim();
  var camp=(document.getElementById('fcamp').value||'').trim().toLowerCase().replace(/[^a-z0-9_-]/g,'');
  document.getElementById('errBox').className='err';
  if(!dsid||dsid.length<3)return showErr('Bitte g\u00fcltige Digistore24-ID eingeben (mind. 3 Zeichen).');

  var link='https://www.digistore24.com/redir/685858/'+dsid+'/'+(camp?camp+'/':'');
  document.getElementById('promoLink').textContent=link;

  // Video-URLs aus DOM (PHP-render). Fallback wenn leer:
  var phpVids=<?= json_encode(array_column($videos,'url')) ?>;
  var videoLinks=phpVids.map(function(u){return u||link;});

  var vars={recipient:'{Name des Empfaengers}',affname:name||'[Dein Name]',link:link,v:videoLinks};

  // Mails rendern
  var html='';
  MAILS.forEach(function(m){
    var body=fillTemplate(m.body,vars);
    var subj=m.subj;
    html+='<details class="faq"><summary>Mail '+m.n+': '+subj+'<small>'+m.meta+'</small></summary><div class="faq-body">'+
      '<div class="mail-meta"><b>Betreff:</b> '+subj+'</div>'+
      '<div class="mail-text" id="mail'+m.n+'">'+escHtml(body)+'</div>'+
      '<button class="copy-btn gold" onclick="copy(\'mail'+m.n+'\')">Mail kopieren</button>'+
      '</div></details>';
  });
  document.getElementById('mails').innerHTML=html;

  // Quick-Share
  var t0='Hey,\n\nschau dir das mal an - KI-Community in 60 Sekunden, eigene Subdomain, 10 KI-Experten posten f\u00fcr dich.\n\nKostenlos reinschauen:\n'+link+'\n\nLohnt sich.';
  var t1='\uD83D\uDC49 KI-Community in 60 Sekunden. Kostenlos reinschauen:\n\n'+link;
  var t2='Betreff: Kurze Empfehlung\n\nHallo,\n\nich m\u00f6chte dir kurz eine Plattform empfehlen, die KI-Communities in 60 Sekunden aufsetzt - mit 10 KI-Experten, die autonom Posts und Antworten produzieren.\n\nReinschnuppern:\n'+link+'\n\nViele Gr\u00fc\u00dfe,\n'+(name||'[Dein Name]');
  document.getElementById('t0').textContent=t0;
  document.getElementById('t1').textContent=t1;
  document.getElementById('t2').textContent=t2;

  document.getElementById('assets').className='assets show';
  setTimeout(function(){document.getElementById('assets').scrollIntoView({behavior:'smooth'});},80);
}

function escHtml(s){return s.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');}
</script>
</body>
</html>
