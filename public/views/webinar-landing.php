<?php
/**
 * Webinar Landing Page — Server-seitiges Template
 * Templates: classic | bold | authority
 * Variablen: $webinar, $cfg, $ar, $legalLinks, $template
 */
$wid      = (int)$webinar->id;
$title    = htmlspecialchars($cfg['headline'] ?? $webinar->title, ENT_QUOTES);
$sub      = htmlspecialchars($cfg['subheadline'] ?? '', ENT_QUOTES);
$hostName = htmlspecialchars($cfg['host_name'] ?? '', ENT_QUOTES);
$hostBio  = htmlspecialchars($cfg['host_bio'] ?? '', ENT_QUOTES);
$hostImg  = htmlspecialchars($cfg['host_image'] ?? '', ENT_QUOTES);
$videoUrl = htmlspecialchars($webinar->video_url ?? '', ENT_QUOTES);
$thumbUrl = htmlspecialchars($webinar->thumbnail_url ?? '', ENT_QUOTES);
$duration = (int)($webinar->duration_minutes ?? 60);
$trust1   = htmlspecialchars($cfg['trust_1'] ?? '', ENT_QUOTES);
$trust2   = htmlspecialchars($cfg['trust_2'] ?? '', ENT_QUOTES);
$trust3   = htmlspecialchars($cfg['trust_3'] ?? '', ENT_QUOTES);
$btnText  = htmlspecialchars($cfg['cta_button'] ?? 'Jetzt kostenlos anmelden', ENT_QUOTES);
$accentColor = htmlspecialchars($cfg['accent_color'] ?? '#1E40AF', ENT_QUOTES);
$privacyUrl  = htmlspecialchars($legalLinks['privacy'] ?? '/datenschutz', ENT_QUOTES);
$imprintUrl  = htmlspecialchars($legalLinks['imprint'] ?? '/impressum', ENT_QUOTES);
$customLink1Label = htmlspecialchars($legalLinks['custom1_label'] ?? '', ENT_QUOTES);
$customLink1Url   = htmlspecialchars($legalLinks['custom1_url'] ?? '', ENT_QUOTES);
$showVideo   = !empty($videoUrl) && !empty($cfg['show_video_on_landing']);
$showThumb   = !$showVideo && !empty($thumbUrl);
$confirmed   = isset($_GET['confirmed']);
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $title ?></title>
<meta name="description" content="<?= $sub ?>">
<link rel="stylesheet" href="/assets/css/webinar-landing.css?v=20260306-v1">
<style>:root{--accent:<?= $accentColor ?>;}</style>
</head>
<body class="wl-body wl-tpl-<?= htmlspecialchars($template, ENT_QUOTES) ?>">

<!-- Cookie Banner -->
<div id="wl-cookie" class="wl-cookie" style="display:none;">
  <span>Wir verwenden Cookies für ein optimales Erlebnis.</span>
  <button onclick="wlAcceptCookies()" class="wl-cookie-btn">Akzeptieren</button>
  <a href="<?= $privacyUrl ?>">Mehr erfahren</a>
</div>

<!-- HERO -->
<section class="wl-hero">
  <div class="wl-container">
    <?php if ($template === 'bold'): ?>
      <div class="wl-badge">🔴 KOSTENLOS · <?= $duration ?> Minuten</div>
    <?php endif; ?>
    <h1 class="wl-headline"><?= $title ?></h1>
    <?php if ($sub): ?><p class="wl-sub"><?= $sub ?></p><?php endif; ?>

    <?php if ($showVideo): ?>
    <div class="wl-video-wrap">
      <iframe src="<?= $videoUrl ?>" frameborder="0" allowfullscreen loading="lazy"></iframe>
    </div>
    <?php elseif ($showThumb): ?>
    <div class="wl-thumb-wrap">
      <img src="<?= $thumbUrl ?>" alt="<?= $title ?>" loading="lazy">
    </div>
    <?php endif; ?>
  </div>
</section>

<!-- MAIN: Form + Host -->
<section class="wl-main">
  <div class="wl-container wl-two-col">

    <!-- REGISTRATION FORM -->
    <div class="wl-form-box">
      <?php if ($confirmed): ?>
        <div class="wl-success">
          <div class="wl-success-icon">✅</div>
          <h2>Anmeldung bestätigt!</h2>
          <p>Du wirst pünktlich erinnert. Schau in dein E-Mail-Postfach.</p>
        </div>
      <?php else: ?>
        <div class="wl-form-header">
          <span class="wl-form-badge">🎟️ Kostenlose Teilnahme sichern</span>
          <?php if ($template !== 'bold'): ?>
            <div class="wl-duration-badge">⏱️ <?= $duration ?> Minuten</div>
          <?php endif; ?>
        </div>
        <div id="wl-msg" class="wl-msg" style="display:none;"></div>
        <div id="wl-form">
          <div class="wl-field">
            <label>Vorname</label>
            <input type="text" id="wl-name" placeholder="Dein Vorname" autocomplete="given-name">
          </div>
          <div class="wl-field">
            <label>E-Mail-Adresse *</label>
            <input type="email" id="wl-email" placeholder="deine@email.de" autocomplete="email" required>
          </div>
          <button type="button" onclick="wlSubmit()" class="wl-cta-btn" id="wl-btn">
            <?= $btnText ?> →
          </button>
          <p class="wl-privacy-note">🔒 Deine Daten sind sicher. Kein Spam. Jederzeit abmeldbar. <a href="<?= $privacyUrl ?>">Datenschutz</a></p>
        </div>
      <?php endif; ?>
    </div>

    <!-- HOST / AUTHORITY -->
    <?php if ($template === 'authority' && ($hostName || $hostImg)): ?>
    <div class="wl-host">
      <?php if ($hostImg): ?><img src="<?= $hostImg ?>" alt="<?= $hostName ?>" class="wl-host-img" loading="lazy"><?php endif; ?>
      <?php if ($hostName): ?><h3 class="wl-host-name"><?= $hostName ?></h3><?php endif; ?>
      <?php if ($hostBio): ?><p class="wl-host-bio"><?= $hostBio ?></p><?php endif; ?>
    </div>
    <?php endif; ?>
  </div>
</section>

<!-- TRUST ELEMENTS -->
<?php if ($trust1 || $trust2 || $trust3): ?>
<section class="wl-trust">
  <div class="wl-container">
    <?php foreach ([$trust1,$trust2,$trust3] as $t): ?>
      <?php if ($t): ?><div class="wl-trust-item"><span class="wl-trust-icon">✓</span><?= $t ?></div><?php endif; ?>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<!-- HOST (classic/bold) -->
<?php if ($template !== 'authority' && ($hostName || $hostImg)): ?>
<section class="wl-host-section">
  <div class="wl-container wl-host-row">
    <?php if ($hostImg): ?><img src="<?= $hostImg ?>" alt="<?= $hostName ?>" class="wl-host-img" loading="lazy"><?php endif; ?>
    <div>
      <div class="wl-host-label">Dein Gastgeber</div>
      <?php if ($hostName): ?><h3 class="wl-host-name"><?= $hostName ?></h3><?php endif; ?>
      <?php if ($hostBio): ?><p class="wl-host-bio"><?= $hostBio ?></p><?php endif; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- FOOTER -->
<footer class="wl-footer">
  <div class="wl-container wl-footer-inner">
    <div class="wl-footer-links">
      <a href="<?= $imprintUrl ?>">Impressum</a>
      <a href="<?= $privacyUrl ?>">Datenschutz</a>
      <?php if ($customLink1Label && $customLink1Url): ?>
        <a href="<?= $customLink1Url ?>" target="_blank"><?= $customLink1Label ?></a>
      <?php endif; ?>
    </div>
    <p class="wl-footer-copy">© <?= date('Y') ?> · Alle Rechte vorbehalten</p>
  </div>
</footer>

<script>
const WL_ID = <?= $wid ?>;
function wlSubmit() {
  const email = document.getElementById('wl-email').value.trim();
  const name  = document.getElementById('wl-name').value.trim();
  const msg   = document.getElementById('wl-msg');
  const btn   = document.getElementById('wl-btn');
  if (!email || !/\S+@\S+\.\S+/.test(email)) { wlMsg('Bitte eine gültige E-Mail eingeben.', 'error'); return; }
  btn.disabled = true; btn.textContent = '⏳ Anmeldung läuft...';
  fetch('/api/v1/webinar-reg/' + WL_ID + '/submit', {
    method: 'POST', headers: {'Content-Type':'application/json'},
    body: JSON.stringify({email, name})
  }).then(r => r.json()).then(d => {
    if (d.success || d.status === 'pending' || d.status === 'already_confirmed') {
      document.getElementById('wl-form').innerHTML =
        '<div class="wl-success"><div class="wl-success-icon">📧</div><h2>Fast geschafft!</h2><p>Wir haben dir eine Bestätigungs-E-Mail gesendet. Bitte klicke auf den Link darin.</p></div>';
    } else { btn.disabled = false; btn.textContent = '<?= $btnText ?> →'; wlMsg(d.error || 'Fehler.', 'error'); }
  }).catch(() => { btn.disabled = false; btn.textContent = '<?= $btnText ?> →'; wlMsg('Verbindungsfehler.', 'error'); });
}
function wlMsg(txt, type) {
  const m = document.getElementById('wl-msg');
  m.textContent = txt; m.className = 'wl-msg wl-msg-' + type; m.style.display = 'block';
}
function wlAcceptCookies() {
  localStorage.setItem('wl_cookies', '1');
  document.getElementById('wl-cookie').style.display = 'none';
}
if (!localStorage.getItem('wl_cookies')) document.getElementById('wl-cookie').style.display = 'flex';
</script>
</body>
</html>
