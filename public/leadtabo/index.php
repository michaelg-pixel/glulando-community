<?php
/**
 * Leadtabo — Landingpage + Live-Konfigurator
 * Path: public/leadtabo/index.php
 *
 * Wird vom Webserver DIREKT ausgeliefert (.htaccess umgeht index.php).
 * Lädt Foundation via lib/db.php (Bootstrap-Fallback).
 * Form-POST → /leadtabo/register.php (PRG → ?status=...).
 *
 * Version: 1.1 — DSGVO Cookie-Consent (UTM erst nach Einwilligung)
 */

require_once __DIR__ . '/lib/config.php';
require_once __DIR__ . '/lib/db.php';

use Leadtabo\Config;
use Leadtabo\Db;

// ── UTM aus URL lesen (NICHT als Cookie setzen — DSGVO: erst nach
//    Consent, das übernimmt clientseitig der Cookie-Banner per JS) ──
$urlUtm = [
    'campaign' => substr((string)($_GET['utm_campaign'] ?? ''), 0, 128),
    'source'   => substr((string)($_GET['utm_source'] ?? ''), 0, 64),
    'medium'   => substr((string)($_GET['utm_medium'] ?? ''), 0, 64),
    'variant'  => substr((string)($_GET['variant'] ?? ''), 0, 64),
];

// ── Frühvogel-Counter (dynamisch aus DB, Fallback statisch) ─────────
$founderTotal = Config::FOUNDER_SLOTS_TOTAL;
try {
    $founderLeft = Db::isInstalled() ? Db::founderSlotsLeft() : 47;
} catch (\Throwable $e) {
    $founderLeft = 47;
}
$founderSoldOut = ($founderLeft <= 0);

// ── Status-Banner nach Redirect (PRG) ───────────────────────────────
$status = (string)($_GET['status'] ?? '');
$isFounder = !empty($_GET['founder']);
$banners = [
    'ok' => ['ok', $isFounder
        ? '🎉 Fast geschafft! Du hast dir einen Frühvogel-Platz gesichert. Bitte bestätige jetzt deine E-Mail — schau in dein Postfach.'
        : '✅ Fast geschafft! Bitte bestätige deine E-Mail — wir haben dir gerade einen Link geschickt.'],
    'email'     => ['err', 'Bitte gib eine gültige E-Mail-Adresse an.'],
    'company'   => ['err', 'Bitte gib deinen Firmennamen an.'],
    'website'   => ['err', 'Bitte gib eine gültige Website-URL an.'],
    'niche'     => ['err', 'Bitte wähle deine Branche aus.'],
    'bot'       => ['err', 'Sicherheitsprüfung fehlgeschlagen. Bitte versuche es erneut.'],
    'ratelimit' => ['err', 'Zu viele Anfragen. Bitte versuche es in einer Stunde erneut.'],
    'method'    => ['err', 'Ungültige Anfrage.'],
    'error'     => ['err', 'Ein technischer Fehler ist aufgetreten. Bitte versuche es erneut.'],
];
$banner = $banners[$status] ?? null;

// Cookie-Werte für versteckte Form-Felder
$ckCampaign = htmlspecialchars($_COOKIE['lt_utm_campaign'] ?? '');
$ckSource   = htmlspecialchars($_COOKIE['lt_utm_source'] ?? '');
$ckVariant  = htmlspecialchars($_COOKIE['lt_ad_variant'] ?? '');

// Turnstile (graceful)
$tsEnabled = \Glulando\Services\TurnstileVerifier::isEnabled();
$tsSiteKey = \Glulando\Services\TurnstileVerifier::siteKey();
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Leadtabo — Dein KI-Vertriebssystem in 30 Sekunden</title>
<meta name="description" content="KI-Vorqualifizierung für Solo-Dienstleister die schon laufen. In 30 Sekunden generiert. Im Design deiner Website. 299 €/Monat.">
<meta property="og:title" content="Leadtabo — KI-Vertriebssystem für Solo-Dienstleister">
<meta property="og:description" content="Top-Performer schließen 3 von 5 Anfragen ab. In 30 Sekunden hast du dein eigenes System.">
<meta property="og:type" content="website">
<?php if ($tsEnabled): ?>
<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
<?php endif; ?>
<style>
*{box-sizing:border-box;margin:0;padding:0}
html{scroll-behavior:smooth}
body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif;background:#0a0a0f;color:#f4f4f8;line-height:1.6;-webkit-font-smoothing:antialiased}
.container{max-width:1180px;margin:0 auto;padding:0 24px}
.header{padding:18px 0;border-bottom:1px solid rgba(255,255,255,.06);background:rgba(10,10,15,.85);backdrop-filter:blur(10px);position:sticky;top:0;z-index:100}
.header-inner{display:flex;justify-content:space-between;align-items:center}
.logo{font-weight:700;font-size:22px;letter-spacing:-.5px}
.logo span{color:#00d4a8}
.glulando-tag{font-size:12px;color:rgba(255,255,255,.5);margin-top:2px}
.header-cta{color:rgba(255,255,255,.7);font-size:14px;text-decoration:none}
.hero{padding:64px 0 40px;text-align:center}
.hero h1{font-size:clamp(32px,5vw,56px);font-weight:800;letter-spacing:-1.5px;line-height:1.1;margin-bottom:20px;background:linear-gradient(135deg,#fff 0%,#b8b8c8 100%);-webkit-background-clip:text;background-clip:text;-webkit-text-fill-color:transparent}
.hero .subline{font-size:clamp(17px,2vw,21px);color:rgba(255,255,255,.72);max-width:720px;margin:0 auto 16px}
.hero .topperf{display:inline-block;padding:6px 16px;background:rgba(0,212,168,.1);border:1px solid rgba(0,212,168,.3);border-radius:100px;color:#00d4a8;font-size:13px;font-weight:600;margin-bottom:24px}
.banner{max-width:580px;margin:0 auto 24px;padding:14px 20px;border-radius:12px;font-size:14px;text-align:center}
.banner.ok{background:rgba(0,212,168,.1);border:1px solid rgba(0,212,168,.3);color:#00d4a8}
.banner.err{background:rgba(255,107,107,.08);border:1px solid rgba(255,107,107,.3);color:#ff8a8a}
.configurator{max-width:580px;margin:32px auto 0;background:linear-gradient(180deg,#1a1a24 0%,#15151e 100%);border:1px solid rgba(255,255,255,.08);border-radius:20px;padding:36px 32px;box-shadow:0 20px 60px rgba(0,0,0,.4),0 0 0 1px rgba(0,212,168,.1)}
.config-title{font-size:14px;color:#00d4a8;font-weight:600;text-align:center;margin-bottom:4px;letter-spacing:.5px;text-transform:uppercase}
.config-headline{font-size:22px;font-weight:700;text-align:center;margin-bottom:28px;letter-spacing:-.3px}
.field{margin-bottom:18px}
.field label{display:block;font-size:13px;font-weight:600;color:rgba(255,255,255,.7);margin-bottom:8px}
.field input,.field select{width:100%;padding:14px 16px;background:#0a0a0f;border:1px solid rgba(255,255,255,.12);border-radius:10px;color:#fff;font-size:15px;font-family:inherit;transition:border-color .15s,background .15s}
.field input:focus,.field select:focus{outline:none;border-color:#00d4a8;background:#12121a}
.field input::placeholder{color:rgba(255,255,255,.3)}
.field-hint{font-size:12px;color:rgba(255,255,255,.45);margin-top:6px}
.cta-btn{width:100%;padding:17px;background:linear-gradient(135deg,#00d4a8 0%,#00b894 100%);border:none;border-radius:10px;color:#0a0a0f;font-size:16px;font-weight:700;cursor:pointer;transition:transform .1s,box-shadow .15s;margin-top:8px}
.cta-btn:hover{transform:translateY(-1px);box-shadow:0 8px 24px rgba(0,212,168,.35)}
.cta-btn:disabled{opacity:.5;cursor:not-allowed}
.config-foot{text-align:center;font-size:12px;color:rgba(255,255,255,.45);margin-top:16px}
.cf-turnstile{margin:8px 0;display:flex;justify-content:center}
.founder-bar{max-width:580px;margin:24px auto 0;padding:14px 20px;background:linear-gradient(135deg,rgba(255,193,7,.08) 0%,rgba(255,193,7,.04) 100%);border:1px solid rgba(255,193,7,.25);border-radius:12px;text-align:center;font-size:13px;color:rgba(255,255,255,.85)}
.founder-bar strong{color:#ffc107}
.founder-bar.soldout{background:rgba(255,255,255,.04);border-color:rgba(255,255,255,.15)}
.founder-bar.soldout strong{color:rgba(255,255,255,.7)}
.trust-bar{text-align:center;padding:32px 0;color:rgba(255,255,255,.5);font-size:13px}
.trust-bar span{margin:0 10px;display:inline-block}
.section{padding:64px 0}
.section-title{font-size:clamp(28px,4vw,40px);font-weight:800;text-align:center;margin-bottom:16px;letter-spacing:-1px}
.section-sub{text-align:center;color:rgba(255,255,255,.6);font-size:17px;max-width:620px;margin:0 auto 48px}
.compare-grid{display:grid;grid-template-columns:1fr 1fr;gap:20px;max-width:880px;margin:0 auto}
.compare-card{padding:32px;border-radius:16px;border:1px solid rgba(255,255,255,.08)}
.compare-card.bad{background:linear-gradient(180deg,#1a1014 0%,#15101a 100%)}
.compare-card.good{background:linear-gradient(180deg,#0a1f1a 0%,#0a1815 100%);border-color:rgba(0,212,168,.3)}
.compare-card h3{font-size:18px;margin-bottom:4px}
.compare-card .quote{font-size:38px;font-weight:800;margin-bottom:8px;letter-spacing:-1px}
.compare-card.bad .quote{color:#ff6b6b}
.compare-card.good .quote{color:#00d4a8}
.compare-card .label{font-size:13px;color:rgba(255,255,255,.5)}
.compare-card p{color:rgba(255,255,255,.6);margin-top:16px;font-size:14px}
.steps{display:grid;grid-template-columns:repeat(3,1fr);gap:24px;margin-top:40px}
.step{padding:28px;background:linear-gradient(180deg,#15151e 0%,#12121a 100%);border:1px solid rgba(255,255,255,.06);border-radius:16px}
.step-num{display:inline-block;width:32px;height:32px;background:rgba(0,212,168,.15);color:#00d4a8;border-radius:8px;font-weight:700;text-align:center;line-height:32px;margin-bottom:12px}
.step h4{font-size:17px;margin-bottom:8px}
.step p{color:rgba(255,255,255,.6);font-size:14px}
.pricing-card{max-width:480px;margin:0 auto;background:linear-gradient(180deg,#15151e 0%,#12121a 100%);border:1px solid rgba(0,212,168,.3);border-radius:20px;padding:40px;text-align:center}
.price-amount{font-size:56px;font-weight:800;letter-spacing:-2px}
.price-amount .currency{font-size:28px;vertical-align:super;margin-right:2px}
.price-amount .period{font-size:18px;color:rgba(255,255,255,.5);font-weight:500;margin-left:4px}
.price-sub{color:rgba(255,255,255,.6);font-size:14px;margin-top:6px}
.price-features{text-align:left;max-width:320px;margin:28px auto 28px;list-style:none}
.price-features li{padding:8px 0;color:rgba(255,255,255,.8);font-size:15px}
.price-features li::before{content:'✓';color:#00d4a8;font-weight:700;margin-right:12px}
.footer{border-top:1px solid rgba(255,255,255,.06);padding:40px 0;color:rgba(255,255,255,.4);font-size:13px;text-align:center}
.footer a{color:rgba(255,255,255,.55);text-decoration:none;margin:0 8px}
@media(max-width:768px){.hero{padding:40px 0 24px}.section{padding:48px 0}.compare-grid{grid-template-columns:1fr}.steps{grid-template-columns:1fr}.configurator{padding:28px 22px}.pricing-card{padding:32px 24px}.price-amount{font-size:44px}.trust-bar span{margin:4px 8px}}
</style>
</head>
<body>

<header class="header">
    <div class="container header-inner">
        <div>
            <div class="logo">Lead<span>tabo</span></div>
            <div class="glulando-tag">ein Produkt von Glulando</div>
        </div>
        <a href="#preis" class="header-cta">Preise</a>
    </div>
</header>

<section class="hero">
    <div class="container">
        <div class="topperf">Für Solo-Dienstleister die schon laufen</div>
        <h1>Top-Performer schließen 3&nbsp;von&nbsp;5 ab.<br>Wie viele schließt&nbsp;du&nbsp;ab?</h1>
        <p class="subline">KI-Vorqualifizierung in 30 Sekunden konfiguriert. Im Design deiner Website. Eine zusätzliche Buchung pro Monat zahlt das System schon.</p>

        <?php if ($banner): ?>
        <div class="banner <?= $banner[0] ?>"><?= htmlspecialchars($banner[1]) ?></div>
        <?php endif; ?>

        <div class="configurator" id="start">
            <div class="config-title">⚡ In 30 Sekunden konfiguriert</div>
            <div class="config-headline">Dein System. Deine Branche. Dein Design.</div>

            <form class="config-form" method="POST" action="/leadtabo/register.php">
                <input type="hidden" name="utm_campaign" value="<?= $ckCampaign ?>">
                <input type="hidden" name="utm_source" value="<?= $ckSource ?>">
                <input type="hidden" name="utm_medium" value="<?= htmlspecialchars($_COOKIE['lt_utm_medium'] ?? '') ?>">
                <input type="hidden" name="ad_variant" value="<?= $ckVariant ?>">

                <div class="field">
                    <label for="niche">Deine Branche</label>
                    <select id="niche" name="niche" required onchange="document.getElementById('nicheOther').style.display=this.value==='__other'?'block':'none'">
                        <option value="">— Branche wählen —</option>
                        <?php foreach (Config::NICHES as $key => $label): ?>
                        <option value="<?= htmlspecialchars($key) ?>"<?= ($status && ($_GET['n'] ?? '')===$key)?' selected':'' ?>><?= htmlspecialchars($label) ?></option>
                        <?php endforeach; ?>
                        <option value="__other">Meine Branche ist nicht dabei →</option>
                    </select>
                </div>

                <div class="field" id="nicheOther" style="display:none">
                    <label for="niche_other">Welche Branche?</label>
                    <input type="text" id="niche_other" name="niche_other" placeholder="z. B. Tierarztpraxis" maxlength="190">
                </div>

                <div class="field">
                    <label for="company_name">Dein Firmenname</label>
                    <input type="text" id="company_name" name="company_name" required placeholder="z. B. Müller Immobilien" autocomplete="organization" maxlength="190">
                </div>

                <div class="field">
                    <label for="website_url">Deine Website-URL</label>
                    <input type="text" id="website_url" name="website_url" required placeholder="meine-website.de" autocomplete="url">
                    <div class="field-hint">💡 KI übernimmt Logo, Farben und Inhalte automatisch</div>
                </div>

                <div class="field">
                    <label for="email">Deine E-Mail</label>
                    <input type="email" id="email" name="email" required placeholder="du@firma.de" autocomplete="email" maxlength="190">
                </div>

                <?php if ($tsEnabled): ?>
                <div class="cf-turnstile" data-sitekey="<?= htmlspecialchars($tsSiteKey) ?>"></div>
                <?php endif; ?>

                <button type="submit" class="cta-btn">🚀 Mein System jetzt generieren</button>
                <div class="config-foot">Keine Kreditkarte. Sandbox in 30 Sekunden bereit.</div>
            </form>
        </div>

        <?php if ($founderSoldOut): ?>
        <div class="founder-bar soldout">🎯 <strong>Frühvogel-Cohort ausverkauft</strong> — du startest zum regulären Preis (299 €/Monat).</div>
        <?php else: ?>
        <div class="founder-bar">🎯 <strong>Frühvogel-Cohort:</strong> Noch <strong><?= (int)$founderLeft ?> von <?= (int)$founderTotal ?></strong> Plätzen für <strong><?= Config::formatPrice(Config::PRICE_FOUNDER_CENT) ?>/Monat</strong> (<?= (int)Config::FOUNDER_MONTHS ?> Mo. Preis garantiert)</div>
        <?php endif; ?>
    </div>
</section>

<div class="trust-bar">
    <div class="container">
        <span>⚡ 30 Sek. Aufbau</span><span>🎨 In deinem Design</span><span>🔒 DSGVO-konform</span><span>🇩🇪 Hosting in Deutschland</span>
    </div>
</div>

<section class="section">
    <div class="container">
        <h2 class="section-title">Der Unterschied zwischen Durchschnitt und Top.</h2>
        <p class="section-sub">Bei 10 Anfragen entscheidet die Abschlussquote über deinen Monat.</p>
        <div class="compare-grid">
            <div class="compare-card bad">
                <h3>Ohne Vorqualifizierung</h3>
                <div class="quote">20 %</div>
                <div class="label">2 von 10 Anfragen → Auftrag</div>
                <p>Erstgespräche kosten Zeit. Budget-Fragen erst im Termin. Drei von vier Gesprächen führen nicht zum Abschluss.</p>
            </div>
            <div class="compare-card good">
                <h3>Mit KI-Vorqualifizierung</h3>
                <div class="quote">60 %</div>
                <div class="label">6 von 10 Anfragen → Auftrag</div>
                <p>Budget und Bedarf sind vor dem Telefonat klar. Du sprichst nur mit Kandidaten die wirklich passen.</p>
            </div>
        </div>
    </div>
</section>

<section class="section" style="background:#08080c">
    <div class="container">
        <h2 class="section-title">In 30 Sekunden zum eigenen System.</h2>
        <p class="section-sub">Kein Setup. Kein Verkaufsgespräch. Kein Tech-Stack nötig.</p>
        <div class="steps">
            <div class="step"><div class="step-num">1</div><h4>Branche + Website angeben</h4><p>Du wählst deine Nische, gibst Firmenname und deine Website-URL ein.</p></div>
            <div class="step"><div class="step-num">2</div><h4>KI baut dein System</h4><p>Logo, Farben, Angebote werden automatisch von deiner Website übernommen.</p></div>
            <div class="step"><div class="step-num">3</div><h4>Sandbox testen</h4><p>Du klickst dich durch dein fertiges CRM, Lead-Tool und Buchungskalender.</p></div>
        </div>
    </div>
</section>

<section class="section" id="preis">
    <div class="container">
        <h2 class="section-title">Ein Preis. Alles drin.</h2>
        <p class="section-sub">Kein Abo-Dschungel. Monatlich kündbar.</p>
        <div class="pricing-card">
            <div class="price-amount"><span class="currency">€</span>299<span class="period">/Monat</span></div>
            <div class="price-sub">oder <?= Config::formatPrice(Config::PRICE_YEARLY_CENT) ?>/Jahr (≈ 17 % sparen)</div>
            <ul class="price-features">
                <li>KI-Vorqualifizierung rund um die Uhr</li>
                <li>Im Design deiner Website</li>
                <li>CRM, Lead-Tool &amp; Buchungskalender</li>
                <li>DSGVO-konform, Hosting in Deutschland</li>
                <li>Monatlich kündbar</li>
            </ul>
            <a href="#start" class="cta-btn" style="display:block;text-decoration:none;text-align:center">Jetzt 30-Sek-Sandbox starten</a>
        </div>
    </div>
</section>

<footer class="footer">
    <div class="container">
        <a href="/leadtabo/legal.php?p=impressum">Impressum</a> · <a href="/leadtabo/legal.php?p=datenschutz">Datenschutz</a> · <a href="/leadtabo/legal.php?p=agb">AGB</a><br><br>
        Leadtabo — ein Produkt von Glulando · © <?= date('Y') ?>
    </div>
</footer>

<!-- Cookie-Consent (DSGVO opt-in) -->
<div id="ltCookie" style="display:none;position:fixed;left:16px;right:16px;bottom:16px;z-index:1100;max-width:560px;margin:0 auto;background:#15151e;border:1px solid rgba(255,255,255,.12);border-radius:14px;padding:18px 20px;box-shadow:0 12px 40px rgba(0,0,0,.5)">
    <div style="font-size:14px;color:rgba(255,255,255,.8);margin-bottom:14px">
        Wir verwenden nur technisch notwendige Cookies. Optionale Cookies zur Messung unserer Werbung (Kampagnen-Herkunft) setzen wir nur mit deiner Einwilligung. Mehr in der <a href="/leadtabo/legal.php?p=datenschutz" style="color:#00d4a8;text-decoration:none">Datenschutzerklärung</a>.
    </div>
    <div style="display:flex;gap:10px;flex-wrap:wrap">
        <button onclick="ltCookieConsent(true)" style="flex:1;min-width:130px;padding:11px;background:linear-gradient(135deg,#00d4a8,#00b894);border:none;border-radius:9px;color:#0a0a0f;font-weight:700;font-size:14px;cursor:pointer">Alle akzeptieren</button>
        <button onclick="ltCookieConsent(false)" style="flex:1;min-width:130px;padding:11px;background:transparent;border:1px solid rgba(255,255,255,.18);border-radius:9px;color:rgba(255,255,255,.7);font-weight:600;font-size:14px;cursor:pointer">Nur notwendige</button>
    </div>
</div>
<script>
(function(){
  var URLUTM = <?= json_encode($urlUtm, JSON_UNESCAPED_UNICODE) ?>;
  function getConsent(){try{return localStorage.getItem('lt_consent')}catch(e){return null}}
  function setCookie(n,v){if(!v)return;document.cookie=n+'='+encodeURIComponent(v)+';path=/;max-age='+(60*60*24*7)+';SameSite=Lax'+(location.protocol==='https:'?';Secure':'')}
  function applyTracking(){
    if(URLUTM.campaign)setCookie('lt_utm_campaign',URLUTM.campaign);
    if(URLUTM.source)setCookie('lt_utm_source',URLUTM.source);
    if(URLUTM.medium)setCookie('lt_utm_medium',URLUTM.medium);
    if(URLUTM.variant)setCookie('lt_ad_variant',URLUTM.variant);
  }
  window.ltCookieConsent=function(accept){
    try{localStorage.setItem('lt_consent',accept?'all':'necessary')}catch(e){}
    if(accept)applyTracking();
    var el=document.getElementById('ltCookie');if(el)el.style.display='none';
  };
  var c=getConsent();
  if(c==='all'){applyTracking();}
  else if(c!=='necessary'){var el=document.getElementById('ltCookie');if(el)el.style.display='block';}
})();
</script>

</body>
</html>
