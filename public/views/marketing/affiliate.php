<?php
/**
 * /affiliate — Affiliate-Promo-Seite fuer das WordPress-Plugin "MemberPilot".
 * Ziel: Affiliates geben ihre Digistore24-ID ein und erhalten sofort ihren
 * fertigen Promolink (https://glulando.de/memberpilot#aff=ID&cam=KEY) plus
 * fertige Promo-Mails zum Kopieren. Rein clientseitig (kein Backend noetig).
 * Aufbau analog /memberpilot: Standard-Nav/Footer per CSS aus, eigener Logo-
 * Header, Mini-Footer. Produktbild (cover_url) live aus wp_plugins.
 * v1.0 02.07.2026: Initial.
 * v1.1 02.07.2026: + Social-Media-Grafiken (Feed 1:1 + Story 9:16) via Canvas
 *      zum Download + Social-Captions mit Link (affiliate-social.js).
 */
use Glulando\Core\Database;

$cover = '/uploads/wp-plugin-covers/memberpilot_cf0a166b_full.png';
$ds24Product = '700807';
try {
    $db = Database::getInstance();
    $row = $db->queryOne("SELECT cover_url, ds24_product_id FROM wp_plugins WHERE slug = 'memberpilot' LIMIT 1");
    if ($row) {
        if (!empty($row->cover_url))       $cover = $row->cover_url;
        if (!empty($row->ds24_product_id)) $ds24Product = $row->ds24_product_id;
    }
} catch (\Throwable $e) { error_log('[Affiliate cover] ' . $e->getMessage()); }

$meta = [
  'title'       => 'MemberPilot bewerben &mdash; Affiliate-Programm &middot; Glulando',
  'description' => 'Bewirb MemberPilot als Affiliate: Trag deine Digistore24-ID ein, hol dir deinen Promolink und fertige Werbe-Mails &mdash; in unter einer Minute startklar.',
  'canonical'   => 'https://glulando.de/affiliate',
  'active'      => 'affiliate',
];
require __DIR__.'/_layout-start.php';
?>
<style>
.nav{display:none!important}
footer:not(.mp-mini-footer){display:none!important}
.af-head{border-bottom:1px solid var(--border);padding:18px 0}
.af-head .in{display:flex;align-items:center;justify-content:space-between}
.af-head .logo{display:flex;align-items:center;gap:10px;font-weight:800;font-size:18px;color:var(--ink)}
.af-head .logo-mark{width:32px;height:32px;border-radius:9px;background:var(--gold);display:grid;place-items:center;color:var(--ink);font-weight:900;font-size:18px;box-shadow:0 4px 12px -4px rgba(232,201,122,.6)}
.af-head .hcta{font-size:14px;font-weight:700;color:#8a6a1f}
.af-hero{padding:60px 0 30px;text-align:center;position:relative}
/* Produktbox */
.af-prod{max-width:920px;margin:0 auto;background:#fff;border:1px solid var(--border);border-radius:var(--r);box-shadow:var(--shadow);overflow:hidden;display:grid;grid-template-columns:minmax(0,380px) 1fr}
.af-prod-img{background:var(--surface);display:flex;align-items:center;justify-content:center;padding:26px}
.af-prod-img img{width:100%;height:auto;border-radius:10px;box-shadow:0 8px 24px -10px rgba(0,0,0,.25)}
.af-prod-body{padding:30px 30px 30px;text-align:left}
.af-prod-body .badge{display:inline-flex;align-items:center;gap:6px;padding:4px 11px;border-radius:999px;background:var(--gold-bg);border:1px solid var(--gold);color:#8a6a1f;font-size:12px;font-weight:700;margin-bottom:14px}
.af-prod-body h2{font-size:23px;margin-bottom:10px}
.af-prod-body p{color:var(--mute);font-size:14.5px;line-height:1.6;margin-bottom:16px}
.af-prod-meta{display:flex;flex-wrap:wrap;gap:10px}
.af-prod-meta span{font-size:12.5px;font-weight:600;color:var(--ink-2);background:var(--surface);border:1px solid var(--border);border-radius:8px;padding:6px 11px}
/* Generator */
.af-gen{max-width:920px;margin:34px auto 0;background:#fff;border:1px solid var(--border);border-radius:var(--r);box-shadow:var(--shadow);padding:30px}
.af-gen h3{font-size:19px;margin-bottom:6px}
.af-gen .sub{color:var(--mute);font-size:14px;margin-bottom:22px}
.af-field{margin-bottom:16px}
.af-field label{display:block;font-size:13px;font-weight:700;color:var(--ink-2);margin-bottom:7px}
.af-field input{width:100%;padding:13px 15px;border:1.5px solid var(--border-2);border-radius:10px;font-size:15px;color:var(--ink);background:#fff;transition:border-color .15s}
.af-field input:focus{outline:none;border-color:var(--gold)}
.af-field .hint{font-size:12px;color:var(--dim);margin-top:6px}
.af-row{display:grid;grid-template-columns:1fr 1fr;gap:16px}
.af-out{margin-top:8px;padding:16px;background:var(--gold-bg);border:1px solid var(--gold);border-radius:12px}
.af-out .lbl{font-size:12px;font-weight:700;color:#8a6a1f;text-transform:uppercase;letter-spacing:.4px;margin-bottom:8px}
.af-copywrap{display:flex;gap:8px;align-items:stretch}
.af-copywrap input{flex:1;min-width:0;padding:12px 14px;border:1.5px solid var(--gold);border-radius:9px;font-size:14px;background:#fff;color:var(--ink);font-family:ui-monospace,SFMono-Regular,Menlo,monospace}
.af-copybtn{flex-shrink:0;padding:0 18px;background:var(--gold);border:none;border-radius:9px;font-size:14px;font-weight:700;color:var(--ink);cursor:pointer;transition:background .15s}
.af-copybtn:hover{background:var(--gold-2)}
.af-copybtn.ok{background:var(--accent);color:#fff}
.af-warn{margin-top:8px;font-size:13px;color:var(--warn);font-weight:600;display:none}
.af-warn.show{display:block}
/* Mails */
.af-mails{max-width:920px;margin:34px auto 0}
.af-mails h3{font-size:19px;margin-bottom:6px}
.af-mails .sub{color:var(--mute);font-size:14px;margin-bottom:20px}
.af-mail{background:#fff;border:1px solid var(--border);border-radius:12px;overflow:hidden;margin-bottom:16px}
.af-mail-head{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:15px 18px;background:var(--surface);border-bottom:1px solid var(--border);flex-wrap:wrap}
.af-mail-head .t{font-weight:700;font-size:14.5px;color:var(--ink)}
.af-mail-body{padding:18px}
.af-mail-body .subj{font-size:13px;color:var(--mute);margin-bottom:10px}
.af-mail-body .subj b{color:var(--ink-2)}
.af-mail-body pre{white-space:pre-wrap;word-wrap:break-word;font-family:inherit;font-size:14px;line-height:1.65;color:var(--ink-2);margin:0}
.af-mailcopy{flex-shrink:0;padding:8px 15px;background:#fff;border:1.5px solid var(--border-2);border-radius:8px;font-size:13px;font-weight:700;color:var(--ink-2);cursor:pointer;transition:all .15s}
.af-mailcopy:hover{border-color:var(--gold);color:var(--ink)}
.af-mailcopy.ok{background:var(--accent);border-color:var(--accent);color:#fff}
/* Social */
.af-social-wrap{max-width:920px;margin:0 auto}
.af-socgrid{display:grid;grid-template-columns:1fr 1fr;gap:18px;margin-bottom:24px}
.af-soc{background:#fff;border:1px solid var(--border);border-radius:12px;overflow:hidden}
.af-soc-prev{background:var(--surface);display:flex;align-items:center;justify-content:center;padding:16px;min-height:120px}
.af-soc-prev img{width:auto;max-width:100%;max-height:340px;border-radius:8px;box-shadow:0 6px 20px -8px rgba(0,0,0,.35)}
.af-soc-meta{display:flex;align-items:center;justify-content:space-between;gap:10px;padding:13px 16px;flex-wrap:wrap}
.af-soc-t{font-weight:700;font-size:13.5px;color:var(--ink)}
.af-soc-dl{flex-shrink:0;padding:9px 15px;background:var(--gold);border:none;border-radius:8px;font-size:13px;font-weight:700;color:var(--ink);cursor:pointer;transition:background .15s}
.af-soc-dl:hover{background:var(--gold-2)}
/* Mini-Footer */
.mp-mini-footer{background:var(--surface);border-top:1px solid var(--border);padding:28px 0;margin-top:60px}
.mp-mini-footer .mf{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;font-size:13px;color:var(--mute)}
.mp-mini-footer .mf a{color:var(--mute);transition:color .15s}
.mp-mini-footer .mf a:hover{color:var(--ink)}
.mp-mini-footer .mf-links{display:flex;gap:20px;flex-wrap:wrap}
@media(max-width:760px){
  .af-prod{grid-template-columns:1fr}
  .af-prod-img{padding:24px 24px 0}
  .af-prod-body{padding:22px}
  .af-row{grid-template-columns:1fr}
  .af-hero{padding:40px 0 20px}
  .af-gen,.af-mail-body{padding:20px}
  .af-socgrid{grid-template-columns:1fr}
  .mp-mini-footer .mf{justify-content:center;text-align:center}
}
</style>

<!-- LOGO-HEADER -->
<header class="af-head">
  <div class="container in">
    <a href="/" class="logo"><span class="logo-mark">g</span><span>glulando</span></a>
    <a href="#generator" class="hcta">Link erstellen &rarr;</a>
  </div>
</header>

<!-- HERO -->
<section class="af-hero">
  <div class="container" style="position:relative;z-index:2;max-width:820px">
    <span class="eyebrow" data-reveal><span class="dot"></span>&#129309; Affiliate-Programm</span>
    <h1 data-reveal data-reveal-delay="1">Bewirb <span class="gold-grad">MemberPilot</span> &mdash; und verdiene mit.</h1>
    <p class="lead" data-reveal data-reveal-delay="2" style="margin:20px auto 0">Trag deine Digistore24-ID ein, kopier deinen fertigen Promolink und leg mit den vorbereiteten Werbe-Mails direkt los. In unter einer Minute startklar.</p>
  </div>
</section>

<!-- PRODUKTBOX -->
<section style="padding-top:10px">
  <div class="container">
    <div class="af-prod" data-reveal>
      <div class="af-prod-img">
        <img src="<?= htmlspecialchars($cover) ?>" alt="MemberPilot &mdash; Kursbereich f&uuml;r WordPress" loading="lazy">
      </div>
      <div class="af-prod-body">
        <span class="badge">&#127873; 5&nbsp;&euro; Einstiegsprodukt</span>
        <h2>MemberPilot f&uuml;r WordPress</h2>
        <p>Der komplette Kursbereich f&uuml;r WordPress: Videokurse, KI-Kursgenerator, Quizzes, Zertifikate und Digistore24-Anbindung. Ein starkes 5&nbsp;&euro;-Frontend-Produkt, das leicht konvertiert &mdash; ideal f&uuml;r deine Liste.</p>
        <div class="af-prod-meta">
          <span>&#128179; 5&nbsp;&euro; zzgl. MwSt.</span>
          <span>&#9889; Sofort-Download</span>
          <span>&#128274; DSGVO-konform</span>
          <span>&#128221; DS24-Produkt <?= htmlspecialchars($ds24Product) ?></span>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- LINK-GENERATOR -->
<section id="generator" style="padding-top:0">
  <div class="container">
    <div class="af-gen" data-reveal>
      <h3>&#128279; Dein Promolink</h3>
      <p class="sub">Gib deine Digistore24-ID ein &mdash; dein pers&ouml;nlicher Werbelink wird sofort erzeugt.</p>
      <div class="af-row">
        <div class="af-field">
          <label for="afId">Deine Digistore24-ID</label>
          <input type="text" id="afId" placeholder="z.&nbsp;B. maxmueller" autocomplete="off" spellcheck="false" inputmode="text">
          <div class="hint">Findest du in deinem Digistore24-Konto unter &bdquo;Profil&ldquo;.</div>
          <div class="af-warn" id="afWarn">Bitte gib deine Digistore24-ID ein.</div>
        </div>
        <div class="af-field">
          <label for="afCam">Kampagnen-Schl&uuml;ssel <span style="font-weight:500;color:var(--dim)">(optional)</span></label>
          <input type="text" id="afCam" placeholder="z.&nbsp;B. newsletter" autocomplete="off" spellcheck="false" inputmode="text">
          <div class="hint">Zum Tracken einzelner Kan&auml;le. Leer lassen ist ok.</div>
        </div>
      </div>
      <div class="af-out">
        <div class="lbl">Dein Werbelink</div>
        <div class="af-copywrap">
          <input type="text" id="afLink" readonly value="https://glulando.de/memberpilot">
          <button class="af-copybtn" id="afLinkCopy" type="button">Kopieren</button>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- PROMO-MAILS -->
<section id="mails" class="subtle">
  <div class="container">
    <div class="af-mails">
      <div class="text-center" style="max-width:640px;margin:0 auto 28px">
        <span class="chip chip-gold mb-12" data-reveal>Fertige Vorlagen</span>
        <h3 data-reveal data-reveal-delay="1" style="font-size:clamp(1.5rem,3.4vw,2.2rem)">Promo-Mails zum Kopieren</h3>
        <p class="sub" data-reveal data-reveal-delay="2" style="margin:10px auto 0">Dein Link ist bereits eingesetzt. Trag oben deine ID ein &mdash; die Mails aktualisieren sich automatisch.</p>
      </div>
      <div id="afMailList"></div>
    </div>
  </div>
</section>

<!-- SOCIAL-MEDIA-GRAFIKEN -->
<section id="social">
  <div class="container">
    <div class="af-social-wrap">
      <div class="text-center" style="max-width:640px;margin:0 auto 28px">
        <span class="chip chip-gold mb-12" data-reveal>Fertige Grafiken</span>
        <h3 data-reveal data-reveal-delay="1" style="font-size:clamp(1.5rem,3.4vw,2.2rem)">Bilder f&uuml;r Instagram &amp; Meta</h3>
        <p class="sub" data-reveal data-reveal-delay="2" style="color:var(--mute);font-size:14px;margin:10px auto 0">Lad dir fertige Post-Grafiken herunter &mdash; im Feed- und Story-Format. Kombinier sie mit einer der Captions unten (dein Link ist schon drin).</p>
      </div>
      <div class="af-socgrid" id="afSocial" data-reveal data-reveal-delay="3"></div>
      <div id="afCapList"></div>
    </div>
  </div>
</section>

<!-- MINI-FOOTER -->
<footer class="mp-mini-footer">
  <div class="container">
    <div class="mf">
      <div>&copy; <?= date('Y') ?> Glulando &middot; Michael Gluska</div>
      <div class="mf-links">
        <a href="/memberpilot">Zur Produktseite</a>
        <a href="/legal/impressum">Impressum</a>
        <a href="/legal/datenschutz">Datenschutz</a>
        <a href="/legal/agb">AGB</a>
      </div>
    </div>
  </div>
</footer>

<script>
(function(){
  var BASE='https://glulando.de/memberpilot';
  var idEl=document.getElementById('afId'),
      camEl=document.getElementById('afCam'),
      linkEl=document.getElementById('afLink'),
      warnEl=document.getElementById('afWarn'),
      listEl=document.getElementById('afMailList');

  // Promo-Mail-Vorlagen. {LINK} wird durch den generierten Link ersetzt.
  var MAILS=[
    {
      t:'Kurz & knackig',
      subj:'Kompletter Kursbereich f\u00fcr WordPress \u2013 f\u00fcr 5 \u20ac',
      body:'Hey,\n\nkurze Empfehlung f\u00fcr alle mit WordPress: MemberPilot macht aus deiner Seite einen vollwertigen Kursbereich \u2013 Videokurse, KI-Kursgenerator, Quizzes, Zertifikate, Digistore24-Anbindung.\n\nAktuell gibt\u2019s das Plugin als Einstiegsangebot f\u00fcr nur 5 \u20ac statt 199 \u20ac/Jahr:\n\n\u2192 {LINK}\n\nWer online Kurse verkaufen will, sollte da zugreifen.\n\nBeste Gr\u00fc\u00dfe'
    },
    {
      t:'Story / pers\u00f6nlich',
      subj:'So baust du deinen Kursbereich in einem Nachmittag',
      body:'Hallo,\n\nich werde oft gefragt, womit man am einfachsten einen Mitgliederbereich in WordPress aufsetzt \u2013 ohne teure Monatsabos und ohne Technik-Chaos.\n\nMeine aktuelle Empfehlung: MemberPilot. Das Plugin bringt alles mit, was du f\u00fcr Online-Kurse brauchst:\n\n\u2022 Kurse, Module & Lektionen mit modernem Videoplayer\n\u2022 KI-Kursgenerator \u2013 komplette Struktur per Knopfdruck\n\u2022 Quizzes mit Bestehensgrenze + automatische Zertifikate\n\u2022 Drip-Content & E-Mail-Sequenzen\n\u2022 Direkte Digistore24-Anbindung\n\nNormal kosten vergleichbare L\u00f6sungen weit \u00fcber 300 \u20ac im Jahr. MemberPilot bekommst du gerade als Einstiegsangebot f\u00fcr einmalig 5 \u20ac:\n\n\u2192 {LINK}\n\nSchau es dir an \u2013 f\u00fcr den Preis kann man nichts falsch machen.\n\nLiebe Gr\u00fc\u00dfe'
    },
    {
      t:'Nutzen-Fokus',
      subj:'5 \u20ac statt 199 \u20ac/Jahr: dein WordPress-Kursbereich',
      body:'Hey,\n\nkennst du das? Du willst online Kurse verkaufen, aber die Tools daf\u00fcr kosten ein Verm\u00f6gen \u2013 Kurs-Plugin, KI-Tools, Quiz-Erweiterung, alles einzeln.\n\nMemberPilot b\u00fcndelt das in einem einzigen WordPress-Plugin:\n\n\u2713 Videokurse mit Fortschrittsanzeige\n\u2713 KI-Kursgenerator & KI-Design-Studio\n\u2713 Quizzes, Zertifikate, Gamification\n\u2713 Digistore24-Anbindung f\u00fcr automatische Freischaltung\n\nStatt 199 \u20ac/Jahr zahlst du gerade einmalig nur 5 \u20ac:\n\n\u2192 {LINK}\n\nEinmalig, kein Abo, sofort einsatzbereit.\n\nViele Gr\u00fc\u00dfe'
    }
  ];

  function sanitize(v){ return (v||'').trim().replace(/[^a-zA-Z0-9_\-]/g,''); }

  function buildLink(){
    var id=sanitize(idEl.value);
    var cam=sanitize(camEl.value);
    if(!id) return BASE;
    var url=BASE+'#aff='+encodeURIComponent(id);
    if(cam) url+='&cam='+encodeURIComponent(cam);
    return url;
  }

  function renderMails(link){
    var html='';
    MAILS.forEach(function(m,i){
      var body=m.body.replace(/\{LINK\}/g, link);
      html+='<div class="af-mail">'
        +'<div class="af-mail-head"><span class="t">'+m.t+'</span>'
        +'<button class="af-mailcopy" type="button" data-mail="'+i+'">Mail kopieren</button></div>'
        +'<div class="af-mail-body"><div class="subj"><b>Betreff:</b> '+escapeHtml(m.subj)+'</div>'
        +'<pre id="afMailPre'+i+'">'+escapeHtml(body)+'</pre></div></div>';
    });
    listEl.innerHTML=html;
  }

  function escapeHtml(s){
    return s.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
  }

  function currentMailText(i){
    var m=MAILS[i];
    var link=buildLink();
    return 'Betreff: '+m.subj+'\n\n'+m.body.replace(/\{LINK\}/g, link);
  }

  function update(){
    var link=buildLink();
    linkEl.value=link;
    renderMails(link);
  }

  function copyText(text, btn, okLabel){
    var done=function(){
      var orig=btn.textContent;
      btn.textContent=okLabel; btn.classList.add('ok');
      setTimeout(function(){ btn.textContent=orig; btn.classList.remove('ok'); },1600);
    };
    if(navigator.clipboard && navigator.clipboard.writeText){
      navigator.clipboard.writeText(text).then(done).catch(function(){ fallback(text); done(); });
    } else { fallback(text); done(); }
  }
  function fallback(text){
    var ta=document.createElement('textarea');
    ta.value=text; ta.style.position='fixed'; ta.style.opacity='0';
    document.body.appendChild(ta); ta.select();
    try{ document.execCommand('copy'); }catch(e){}
    document.body.removeChild(ta);
  }

  idEl.addEventListener('input',function(){ warnEl.classList.remove('show'); update(); });
  camEl.addEventListener('input',update);

  document.getElementById('afLinkCopy').addEventListener('click',function(){
    if(!sanitize(idEl.value)){ warnEl.classList.add('show'); idEl.focus(); return; }
    copyText(linkEl.value, this, 'Kopiert!');
  });

  listEl.addEventListener('click',function(e){
    var btn=e.target.closest('.af-mailcopy');
    if(!btn) return;
    if(!sanitize(idEl.value)){ warnEl.classList.add('show'); idEl.focus();
      window.scrollTo({top:document.getElementById('generator').offsetTop-20,behavior:'smooth'}); return; }
    copyText(currentMailText(parseInt(btn.dataset.mail,10)), btn, 'Kopiert!');
  });

  update();
})();
</script>

<?php $__afCoverJs = json_encode($cover); ?>
<script>window.AF_COVER=<?= $__afCoverJs ?>;</script>
<script src="/assets/js/affiliate-social.js" defer></script>

<?php require __DIR__.'/_layout-end.php'; ?>
