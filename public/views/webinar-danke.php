<?php
/**
 * glulando.de — Webinar Danke View v1.2
 * Erwartet: $webinarVar (object), $cfgVar (array)
 * v1.2 01.09.2026: Pixel wieder entfernt. webinar-embed.js leitet nach der
 *      Anmeldung direkt in den Webinarraum weiter (room_url), diese Seite
 *      wird im Funnel nie erreicht — ein Conversion-Pixel haette hier nie
 *      ausgeloest. Er sitzt jetzt in webinarraum.php.
 * v1.1 01.09.2026: (verworfen) OpenAI-Pixel auf dieser Seite.
 */
if (!isset($webinarVar)) { http_response_code(500); echo 'Render-Fehler'; return; }
$w = $webinarVar;
$cfg = $cfgVar ?? [];
$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$title = $e($w->title ?? 'Webinar');
$headline = $e($cfg['headline'] ?? 'Geschafft! Dein Platz ist reserviert.');
$sub = $e($cfg['subtext'] ?? 'Du erhältst gleich eine E-Mail mit allen Details und deinem persönlichen Zugangslink.');
$note = $e($cfg['note'] ?? 'Tipp: Trage dir den Termin gleich in den Kalender ein, damit du nichts verpasst.');
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Danke – <?= $title ?></title>
<style>
  *{box-sizing:border-box}
  body{margin:0;min-height:100dvh;display:flex;align-items:center;justify-content:center;padding:20px;
    font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;
    background:linear-gradient(160deg,#0b1020,#1a1140);color:#e6ebf5}
  .card{max-width:460px;width:100%;background:#141b2e;border:1px solid #28324d;border-radius:18px;
    padding:36px 28px;text-align:center;box-shadow:0 20px 60px rgba(0,0,0,.5)}
  .ico{font-size:56px;margin-bottom:10px}
  h1{font-size:22px;margin:0 0 10px;color:#fff;line-height:1.3}
  p{color:#8b98b8;font-size:14px;line-height:1.6;margin:0 0 16px}
  .note{background:#1c2541;border-radius:12px;padding:14px;font-size:13px;color:#a5b4fc;margin-top:8px}
</style>
</head>
<body>
<div class="card">
  <div class="ico">🎉</div>
  <h1><?= $headline ?></h1>
  <p><?= $sub ?></p>
  <?php if ($note): ?><div class="note">💡 <?= $note ?></div><?php endif; ?>
</div>
</body>
</html>
