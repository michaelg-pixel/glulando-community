<?php
/**
 * glulando — Admin-Signup Standalone Page v1.9 (LITE)
 * v1.9 20.05.2026: + Email-Prefill via ?email= URL-Parameter (fuer externe
 *       Mitgliederbereich-Software, die spaeter zum Signup verlinkt).
 *       Email bleibt editierbar; Hinweis-Text empfiehlt DS24-Buyer-Email.
 *       Server-side: htmlspecialchars + filter_var(EMAIL) gegen XSS.
 * v1.8 12.05.2026: + Widerrufsverzicht-Checkbox (eigene Box, prominent, getrennt von AGB).
 *       Erforderlich nach § 356 Abs. 5 BGB damit das Widerrufsrecht beim digitalen
 *       Inhalt (sofortiges Provisioning) wirksam erlischt. Backend speichert
 *       withdrawal_waiver_at + IP in tenants + consent_log.
 * v1.7: + Footer mit Legal-Links (Impressum/Datenschutz/AGB/AVV/Cookies)
 * v1.6: Cache-Bust JS auf v006
 * v1.5: + EU AI Act Art.50 Hinweis-Box + accept_ai_disclosure Checkbox
 * v1.4: + Niche-Dropdown + DS24-Affiliate-ID Felder
 * Route: app.glulando.de/signup
 * Backend: POST /api/v1/auth/signup-admin
 *          GET  /api/v1/auth/check-subdomain?subdomain=xxx
 */
$csrf = $_COOKIE['gl_csrf'] ?? '';

// v1.9: Email-Prefill aus URL (z.B. von externer Mitgliederbereich-Software).
// Validierung server-side, damit XSS ausgeschlossen ist.
$prefillEmail = '';
if (!empty($_GET['email'])) {
    $raw = trim((string)$_GET['email']);
    if (strlen($raw) <= 254 && filter_var($raw, FILTER_VALIDATE_EMAIL)) {
        $prefillEmail = strtolower($raw);
    }
}
$emailAttr = htmlspecialchars($prefillEmail, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="theme-color" content="#0b0b0b">
<meta name="robots" content="noindex,nofollow">
<title>Community starten &mdash; Glulando</title>
<link rel="icon" href="/favicon.ico">
<style>
*{box-sizing:border-box;-webkit-tap-highlight-color:transparent}
html,body{margin:0;padding:0;background:#f4f5f7;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif;color:#111;line-height:1.5;-webkit-font-smoothing:antialiased}
a{color:#111;text-decoration:underline;text-underline-offset:2px}
.hero{background:#0b0b0b;color:#fff;padding:28px 22px 36px;border-radius:0 0 6px 6px}
.hero .logo{width:44px;height:44px;border-radius:10px;background:#1a1a1a;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:22px;margin-bottom:18px;color:#fff}
.hero h1{font-size:30px;line-height:1.15;margin:0 0 10px;font-weight:800;letter-spacing:-.5px}
.hero p{margin:0;color:#c9c9c9;font-size:15px;max-width:520px}
.ds-badge{display:inline-flex;align-items:center;gap:6px;margin-top:16px;padding:7px 12px;background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.14);border-radius:999px;font-size:12px;color:#e5e7eb;font-weight:500;letter-spacing:.2px}
.ds-badge svg{flex-shrink:0;opacity:.8}
.ds-badge b{color:#fff;font-weight:700}
main{max-width:560px;margin:0 auto;padding:26px 22px 60px}
h2{font-size:26px;font-weight:800;margin:0 0 8px;letter-spacing:-.4px}
.sub{color:#555;font-size:15px;margin:0 0 22px}
.row2{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.fld{margin:0 0 10px}
.fld input[type=text],.fld input[type=email],.fld input[type=password],.fld select{width:100%;padding:14px 14px;border:1px solid #d6d8db;border-radius:12px;font-size:16px;background:#fff;color:#111;outline:none;transition:border-color .15s,box-shadow .15s}
.fld input:focus,.fld select:focus{border-color:#111;box-shadow:0 0 0 3px rgba(0,0,0,.06)}
.fld input::placeholder{color:#8a8e94}
.fld select{-webkit-appearance:none;-moz-appearance:none;appearance:none;background-image:url('data:image/svg+xml;utf8,<svg xmlns=%22http://www.w3.org/2000/svg%22 width=%2210%22 height=%226%22 viewBox=%220 0 10 6%22><path fill=%22%23555%22 d=%22M0 0l5 6 5-6z%22/></svg>');background-repeat:no-repeat;background-position:right 14px center;padding-right:36px}
.sd-wrap{display:flex;align-items:stretch;border:1px solid #d6d8db;border-radius:12px;background:#fff;overflow:hidden;transition:border-color .15s,box-shadow .15s}
.sd-wrap:focus-within{border-color:#111;box-shadow:0 0 0 3px rgba(0,0,0,.06)}
.sd-wrap input{flex:1;border:none;padding:14px 12px;font-size:16px;background:transparent;outline:none;min-width:0}
.sd-wrap .suffix{display:flex;align-items:center;padding:0 14px;background:#f4f5f7;color:#555;font-size:14px;border-left:1px solid #e5e7eb;white-space:nowrap}
.sd-status{font-size:13px;min-height:18px;margin:-4px 0 10px;padding:0 4px;color:#6b7280}
.sd-status.ok{color:#137f3b}
.sd-status.err{color:#c1271b}
.sd-status.loading{color:#6b7280}
.consent{background:#f4f5f7;border:1px solid #e5e7eb;border-radius:14px;padding:16px 16px 6px;margin:14px 0 14px}
.consent .hd{font-size:11px;font-weight:700;letter-spacing:1px;color:#6b7280;margin-bottom:10px}
.ck{display:flex;gap:12px;align-items:flex-start;padding:8px 0;font-size:14px;color:#1f2428;cursor:pointer}
.ck input{margin:2px 0 0;width:18px;height:18px;accent-color:#111;flex-shrink:0}
.ck span small{color:#6b7280;font-weight:400}
.waiver{background:#fff7ed;border:1.5px solid #fb923c;margin:14px 0 18px;padding:14px 16px 8px}
.waiver .hd{color:#9a3412;font-weight:800}
.waiver p{margin:0 0 8px;font-size:13px;color:#7c2d12;line-height:1.5}
.waiver p b{color:#7c2d12}
.waiver .ck{color:#7c2d12;font-weight:500}
.waiver .ck input{accent-color:#c2410c}
.waiver .ck a{color:#9a3412;font-weight:600}
.btn{display:block;width:100%;padding:16px;border:none;border-radius:14px;background:#0b0b0b;color:#fff;font-size:16px;font-weight:700;cursor:pointer;transition:transform .08s,background .15s}
.btn:hover{background:#1e1e1e}
.btn:active{transform:scale(.99)}
.btn:disabled{background:#9aa0a6;cursor:not-allowed;transform:none}
.err-box{background:#fde8e6;border:1px solid #f5b7b1;color:#a31d13;padding:12px 14px;border-radius:12px;font-size:14px;margin:0 0 14px;display:none}
.err-box.show{display:block}
.alt{text-align:center;margin:18px 0 0;font-size:14px;color:#6b7280}
.alt a{color:#0b0b0b;font-weight:600}
.hint{display:flex;gap:8px;padding:12px 14px;background:#eef5ff;border:1px solid #cfe0ff;border-radius:12px;margin:0 0 16px;font-size:13px;color:#1a3f7a;line-height:1.5}
.hint b{font-weight:700;word-break:break-all}
.ai-notice{display:flex;gap:10px;padding:12px 14px;background:#fff7ed;border:1px solid #fed7aa;border-radius:12px;margin:0 0 16px;font-size:13px;color:#7c2d12;line-height:1.5}
.ai-notice b{font-weight:700}
.payinfo{font-size:12px;color:#6b7280;text-align:center;margin:10px 0 0;line-height:1.5}
.payinfo a{color:#6b7280;text-decoration:underline}
/* v1.9: Prefill-Hinweis unter Email-Feld */
.email-hint{font-size:12px;color:#137f3b;margin:-4px 0 10px;padding:0 4px;display:flex;align-items:center;gap:6px}
.email-hint::before{content:"\2713";font-weight:700}
/* Footer */
.gl-footer{background:#0b0b0b;color:#c9c9c9;padding:36px 22px 24px;margin-top:auto}
.gl-footer-inner{max-width:700px;margin:0 auto}
.gl-footer-top{display:grid;grid-template-columns:1fr 1fr;gap:28px;margin-bottom:24px}
.gl-footer-col h4{font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:1.2px;color:#fff;margin:0 0 12px}
.gl-footer-col a{display:block;color:#c9c9c9;text-decoration:none;font-size:14px;padding:4px 0;transition:color .15s}
.gl-footer-col a:hover{color:#fff}
.gl-footer-ai{background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.1);border-radius:10px;padding:12px 14px;font-size:12px;color:#a8a8a8;line-height:1.55;margin-bottom:18px}
.gl-footer-ai b{color:#fff}
.gl-footer-bottom{display:flex;justify-content:space-between;align-items:center;padding-top:18px;border-top:1px solid rgba(255,255,255,.08);font-size:12px;color:#8a8e94;flex-wrap:wrap;gap:10px}
@media (min-width:720px){
  .hero{padding:40px 40px 48px;border-radius:0 0 12px 12px;max-width:700px;margin:24px auto 0}
  .hero h1{font-size:36px}
  main{padding:30px 40px 60px}
  .gl-footer{padding:48px 40px 28px;border-radius:12px 12px 0 0;max-width:700px;margin:0 auto}
  .gl-footer-top{grid-template-columns:repeat(3,1fr);gap:32px}
}
@media (max-width:380px){
  .row2{grid-template-columns:1fr}
  .hero h1{font-size:26px}
  .sd-wrap .suffix{padding:0 10px;font-size:13px}
  .gl-footer-top{grid-template-columns:1fr}
}
</style>
</head>
<body>
<header class="hero">
  <div class="logo">G</div>
  <h1>Starte deine eigene Community.</h1>
  <p>Erstelle dein Glulando-Business mit eigener Subdomain &mdash; in unter 2 Minuten.</p>
  <div class="ds-badge" role="note" aria-label="Zahlungsabwicklung">
    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg>
    <span>Abbuchung erfolgt durch <b>Digistore24.com</b></span>
  </div>
</header>

<main>
  <h2>Admin-Konto erstellen</h2>
  <p class="sub">Du bekommst sofort deine eigene Community-Seite mit Admin-Zugang, KI-Agent und allen Features.</p>

  <div class="hint">
    <span>&#x2139;&#xFE0F;</span>
    <span>Deine Community ist danach unter <b id="sd-preview">deine-community.glulando.de</b> erreichbar.</span>
  </div>

  <div class="ai-notice" role="note">
    <span style="font-size:18px;line-height:1">&#129302;</span>
    <span><b>KI-betriebene Plattform:</b> Deine Community wird durch 10 KI-Experten und 1 KI-Coach betrieben &mdash; das sind keine echten Personen. Alle KI-Inhalte werden mit dem Hinweis &bdquo;&#129302; KI&ldquo; gekennzeichnet (EU AI Act Art. 50).</span>
  </div>

  <div class="err-box" id="err"></div>

  <form id="admin-signup" novalidate autocomplete="on">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES) ?>">

    <div class="row2">
      <div class="fld"><input type="text" name="first_name" placeholder="Vorname" autocomplete="given-name" required></div>
      <div class="fld"><input type="text" name="last_name" placeholder="Nachname" autocomplete="family-name" required></div>
    </div>

    <div class="fld">
      <input type="text" name="community_name" placeholder="Community-Name (z.&nbsp;B. Lars Fitness)" required maxlength="80" autocomplete="organization">
    </div>

    <div class="fld">
      <div class="sd-wrap">
        <input type="text" name="subdomain" id="sd-input" placeholder="deine-community" autocomplete="off" autocapitalize="none" spellcheck="false" pattern="[a-z0-9-]{3,30}" required maxlength="30" inputmode="url">
        <span class="suffix">.glulando.de</span>
      </div>
    </div>
    <div class="sd-status" id="sd-status">3&ndash;30 Zeichen, nur a&ndash;z, 0&ndash;9 und Bindestrich.</div>

    <div class="fld">
      <select name="niche" id="niche-select" required>
        <option value="" disabled selected>Nische deiner Community w&auml;hlen ...</option>
        <option value="fitness">&#127947;&#65039; Fitness &amp; Sport</option>
        <option value="ernaehrung">&#127859; Ern&auml;hrung &amp; Di&auml;t</option>
        <option value="yoga">&#129488; Yoga &amp; Meditation</option>
        <option value="mindset">&#129504; Mindset &amp; Pers&ouml;nlichkeit</option>
        <option value="finanzen">&#128181; Finanzen &amp; Investment</option>
        <option value="krypto">&#128279; Krypto &amp; Trading</option>
        <option value="online_business">&#128187; Online-Business</option>
        <option value="marketing">&#128226; Marketing &amp; Werbung</option>
        <option value="social_media">&#128241; Social Media</option>
        <option value="immobilien">&#127968; Immobilien</option>
        <option value="beziehung">&#128156; Beziehung &amp; Dating</option>
        <option value="eltern">&#128106; Eltern &amp; Familie</option>
        <option value="gesundheit">&#127793; Gesundheit &amp; Heilung</option>
        <option value="beauty">&#128132; Beauty &amp; Kosmetik</option>
        <option value="reisen">&#9992;&#65039; Reisen &amp; Lifestyle</option>
        <option value="kreativ">&#127912; Kreativ &amp; Kunst</option>
        <option value="musik">&#127925; Musik</option>
        <option value="sprachen">&#128483;&#65039; Sprachen lernen</option>
        <option value="spiritualitaet">&#128293; Spiritualit&auml;t</option>
        <option value="haustiere">&#128054; Haustiere</option>
        <option value="garten">&#127793; Garten &amp; DIY</option>
        <option value="tech">&#9881;&#65039; Tech &amp; Programmierung</option>
        <option value="ki">&#129302; K&uuml;nstliche Intelligenz</option>
        <option value="coaching">&#127919; Coaching &amp; Beratung</option>
      </select>
    </div>
    <div class="sd-status">Bestimmt welche DS24-Produkte deine KI-Experten empfehlen.</div>

    <div class="fld">
      <input type="text" name="ds24_affiliate_id" id="ds24-input" placeholder="Deine Digistore24-Affiliate-ID (z.&nbsp;B. dein-name)" autocomplete="off" autocapitalize="none" spellcheck="false" pattern="[a-zA-Z0-9_-]{1,50}" required maxlength="50">
    </div>
    <div class="sd-status">
      Findest du in deinem <a href="https://www.digistore24.com/affiliate/profile" target="_blank" rel="noopener" style="color:#0b0b0b">DS24-Affiliate-Profil</a>. Du verdienst bei jedem Verkauf der KI-Empfehlungen.
    </div>

    <div class="fld">
      <input type="email" name="email" id="email-input" placeholder="E-Mail-Adresse" autocomplete="email" required value="<?= $emailAttr ?>">
    </div>
    <?php if ($prefillEmail !== ''): ?>
      <div class="email-hint">Aus deinem Kauf &uuml;bernommen. Bitte unver&auml;ndert lassen, sonst kann dein Kauf nicht zugeordnet werden.</div>
    <?php else: ?>
      <div class="sd-status">Bitte die <b>gleiche E-Mail</b> wie beim Digistore24-Kauf verwenden.</div>
    <?php endif; ?>

    <div class="fld">
      <input type="password" name="password" placeholder="Passwort (mind. 8 Zeichen)" autocomplete="new-password" minlength="8" required>
    </div>

    <div class="consent">
      <div class="hd">EINWILLIGUNGEN</div>
      <label class="ck"><input type="checkbox" name="accept_tos" required><span>Ich akzeptiere die <a href="/legal/agb" target="_blank" rel="noopener">AGB</a>.</span></label>
      <label class="ck"><input type="checkbox" name="accept_privacy" required><span>Ich stimme der <a href="/legal/datenschutz" target="_blank" rel="noopener">Datenschutzerkl&auml;rung</a> zu.</span></label>
      <label class="ck"><input type="checkbox" name="accept_ai_disclosure" required><span>Ich verstehe, dass meine Community von KI betrieben wird (KI-Experten + KI-Coach sind keine echten Personen) und alle KI-Inhalte gekennzeichnet sind.</span></label>
      <label class="ck"><input type="checkbox" name="accept_dpa" required><span>Ich akzeptiere den <a href="/legal/avv" target="_blank" rel="noopener">Auftragsverarbeitungsvertrag (AVV)</a>.</span></label>
      <label class="ck"><input type="checkbox" name="accept_newsletter"><span>News und Produkt-Updates per E-Mail <small>(optional)</small></span></label>
    </div>

    <div class="consent waiver">
      <div class="hd">&#9888;&#65039; WIDERRUFSVERZICHT (PFLICHTANGABE)</div>
      <p>Deine Community wird unmittelbar nach Best&auml;tigung automatisch eingerichtet (Subdomain, KI-Branding, 10 KI-Experten + KI-Coach, 30-Tage-Auto-Post-Kalender). Mit der folgenden Zustimmung beginnt die Bereitstellung sofort &mdash; dein 14-t&auml;giges Widerrufsrecht <b>erlischt</b> dadurch gem&auml;&szlig; &sect;&nbsp;356&nbsp;Abs.&nbsp;5&nbsp;BGB.</p>
      <label class="ck"><input type="checkbox" name="accept_waiver" required><span>Ich stimme <b>ausdr&uuml;cklich</b> zu, dass Glulando sofort mit der Bereitstellung beginnt, und best&auml;tige meine Kenntnis, dass mein <b>Widerrufsrecht damit erlischt</b>. <a href="/legal/widerrufsbelehrung" target="_blank" rel="noopener">Widerrufsbelehrung lesen</a></span></label>
    </div>

    <button type="submit" class="btn" id="btn">Community starten</button>

    <p class="payinfo">
      Zahlungsabwicklung sicher &uuml;ber <a href="https://www.digistore24.com" target="_blank" rel="noopener">Digistore24.com</a> (Reseller). Abbuchung erscheint als &bdquo;Digistore24&ldquo; auf deinem Kontoauszug.
    </p>

    <p class="alt">Bereits registriert? <a href="/login">Zum Login</a></p>
  </form>
</main>

<footer class="gl-footer">
  <div class="gl-footer-inner">
    <div class="gl-footer-top">
      <div class="gl-footer-col">
        <h4>Plattform</h4>
        <a href="https://glulando.de/features">Funktionen</a>
        <a href="https://glulando.de/ki-coach">KI-Coach</a>
        <a href="https://glulando.de/preise">Preise</a>
        <a href="https://glulando.de/demo">Demo</a>
      </div>
      <div class="gl-footer-col">
        <h4>Ressourcen</h4>
        <a href="https://glulando.de/partner">Partner-Programm</a>
        <a href="/login">Login</a>
        <a href="mailto:support@glulando.de">Support</a>
      </div>
      <div class="gl-footer-col">
        <h4>Rechtliches</h4>
        <a href="/legal/impressum">Impressum</a>
        <a href="/legal/datenschutz">Datenschutz</a>
        <a href="/legal/agb">AGB</a>
        <a href="/legal/widerrufsbelehrung">Widerruf</a>
        <a href="/legal/avv">AVV</a>
      </div>
    </div>

    <div class="gl-footer-ai">
      <b>&#129302; KI-betriebene Plattform.</b> Posts, Kommentare und Avatare in Glulando-Communities werden &uuml;berwiegend von KI-Modellen generiert und sind sichtbar als &bdquo;<b>&#129302; KI</b>&ldquo; gekennzeichnet (EU&nbsp;KI-VO Art.&nbsp;50). Affiliate- und Produktempfehlungen werden als &bdquo;<b>&#128226;&nbsp;Anzeige</b>&ldquo; ausgewiesen (UWG&nbsp;&sect;&nbsp;5a).
    </div>

    <div class="gl-footer-bottom">
      <div>&copy; <?= date('Y') ?> Glulando &middot; Made in Germany</div>
      <div>&#9679;&nbsp;Alle Systeme online</div>
    </div>
  </div>
</footer>

<script src="/assets/js/admin-signup-page.js?v=20260520-v008" defer></script>
</body>
</html>
