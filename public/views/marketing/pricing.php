<?php
$meta=['title'=>'Preise — Glulando 14 Tage kostenlos testen, danach 699€/Jahr','description'=>'Teste Glulando 14 Tage kostenlos. Danach 699€/Jahr zzgl. MwSt. — alle Features inklusive, jederzeit kündbar.','canonical'=>'https://glulando.de/preise','active'=>'pricing'];
require __DIR__.'/_layout-start.php';
$ds24Url = 'https://www.digistore24.com/product/685858';
?>
<style>
  .pri-hero{padding:80px 0 20px;position:relative;text-align:center}
  .pri-box{max-width:560px;margin:40px auto 0;background:linear-gradient(180deg,#111,#0a0a0a);color:#fff;border-radius:20px;padding:44px 32px;text-align:center;box-shadow:0 24px 60px -16px rgba(0,0,0,.4)}
  .pri-box .trybadge{display:inline-block;background:linear-gradient(135deg,#16a34a,#15803d);color:#fff;font-size:12px;font-weight:800;letter-spacing:.5px;padding:6px 16px;border-radius:999px;margin-bottom:16px}
  .pri-box .label{font-size:12px;letter-spacing:1.5px;text-transform:uppercase;color:#888;font-weight:700;margin-bottom:14px}
  .pri-box .price{font-size:64px;font-weight:900;letter-spacing:-3px;line-height:1;color:var(--gold)}
  .pri-box .price small{font-size:14px;font-weight:600;color:#aaa;display:block;margin-top:10px;letter-spacing:.3px}
  .pri-box ul{list-style:none;text-align:left;max-width:400px;margin:26px auto;display:flex;flex-direction:column;gap:8px;padding:0}
  .pri-box ul li{padding-left:28px;position:relative;color:#ddd;font-size:14.5px;line-height:1.5}
  .pri-box ul li::before{content:"\2713";position:absolute;left:0;top:0;color:var(--gold);font-weight:900;font-size:16px}
  .pri-box ul li b{color:var(--gold)}
  .pri-box .btn{margin-top:12px;width:100%;max-width:400px;padding:18px 32px;font-size:16px}
  .pri-box .pay-meta{color:#777;font-size:12.5px;margin-top:12px}
  .pri-fn{max-width:560px;margin:14px auto 0;font-size:11.5px;line-height:1.6;color:var(--mute);text-align:center;padding:0 8px}
  .pri-fn a{color:#8a6a1f;font-weight:600}
  @media(max-width:640px){.pri-hero{padding:48px 0 12px}.pri-box{margin-top:28px;padding:32px 22px}.pri-box .price{font-size:52px}}
</style>
<section class="pri-hero">
  <div class="mesh"></div>
  <div class="container" style="position:relative;z-index:2;max-width:720px;margin:0 auto">
    <span class="eyebrow" data-reveal><span class="dot"></span>14 Tage kostenlos testen</span>
    <h1 data-reveal data-reveal-delay="1">Erst testen. <span class="gold-grad">Dann entscheiden.</span></h1>
    <p class="lead" data-reveal data-reveal-delay="2" style="margin:20px auto 0">Voller Zugang zu allen Features &mdash; 14 Tage gratis. Danach eine Jahreslizenz, jederzeit k&uuml;ndbar.</p>

    <div data-reveal data-reveal-delay="3">
      <div class="pri-box">
        <div class="trybadge">&#127381; 14 Tage gratis</div>
        <div class="label">Vollzugang</div>
        <div class="price">699&euro;<small>zzgl. MwSt. &middot; pro Jahr &middot; nach der Testphase</small></div>
        <ul>
          <li>10 KI-Experten + 1 KI-Coach (auto-postend)</li>
          <li>30 Tage Auto-Post-Kalender ab Tag 1</li>
          <li><b>Unbegrenzte Videokurse*</b> (Module, Lektionen, Bundles)</li>
          <li><b>Funnel- &amp; Page-Builder (KI-gest&uuml;tzt)</b></li>
          <li><b>RAG-Wissensdatenbank (PDF, YouTube, Text)</b></li>
          <li>Affiliate-Autopilot (Digistore24)</li>
          <li>AI-Branding + eigene Subdomain</li>
          <li>Push-Notifications &amp; Mobile-First</li>
        </ul>
        <a href="<?= htmlspecialchars($ds24Url) ?>" class="btn btn-primary">14 Tage kostenlos testen &rarr;</a>
        <div class="pay-meta">&Uuml;ber Digistore24 &middot; SEPA, Kreditkarte, PayPal &middot; jederzeit k&uuml;ndbar</div>
      </div>
      <p class="pri-fn">*Unbegrenzte Videokurse im Rahmen einer fairen Nutzung. Es gelten die in den <a href="/legal/agb">AGB</a> geregelten Fair-Use-Grenzen (z.&nbsp;B. Speicher- und Bandbreiten-Limits).</p>
    </div>

    <p data-reveal data-reveal-delay="4" style="margin-top:32px;font-size:13px;color:var(--mute)">Erst neugierig? <a href="/features" style="color:#8a6a1f;font-weight:600">Schau dir alle Features an →</a></p>
  </div>
</section>
<?php require __DIR__.'/_layout-end.php'; ?>
