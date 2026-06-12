<?php
/**
 * glulando — Standalone Verify Email Page v1.1
 * Keine SPA, kein 500-Script-Overhead. Laedt in Millisekunden.
 * Ruft direkt /api/v1/auth/verify-email und leitet bei Erfolg weiter.
 *
 * v1.1 12.06.2026: + redirect_to-Auswertung. Wenn der verifizierte Member
 *       eine WP-Plugin-Lizenz mit verknuepftem Kurs hat, liefert das Backend
 *       redirect_to = /courses/{slug}/learn -> direkter Sprung in den
 *       Video-Player statt aufs Dashboard. Nur In-App-Pfade (mit "/" Prefix,
 *       ohne "//") werden akzeptiert -> kein Open-Redirect.
 * v1.0: Initial.
 */

// Branding aus aktuellem Tenant
$brandColor = '#6366f1';
$brandName = 'Community';
$logoUrl = '';
try {
    $db = \Glulando\Core\Database::getInstance();
    $wid = $GLOBALS['webapp_id'] ?? 0;
    if ($wid) {
        $b = $db->queryOne("SELECT name, logo_url, primary_color FROM webapps WHERE id = ?", [$wid]);
        if ($b) {
            $brandName = $b->name ?: $brandName;
            $logoUrl = $b->logo_url ?: '';
            $brandColor = $b->primary_color ?: $brandColor;
        }
    }
} catch (\Throwable $e) {}

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>E-Mail bestätigen — <?= htmlspecialchars($brandName) ?></title>
<link rel="icon" type="image/svg+xml" href="/assets/favicon.svg">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
body{font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;background:linear-gradient(135deg,#0f172a 0%,#1e293b 100%);min-height:100vh;display:flex;align-items:center;justify-content:center;padding:20px;color:#1e293b}
.card{max-width:440px;width:100%;background:#fff;border-radius:20px;box-shadow:0 25px 60px rgba(0,0,0,.3);overflow:hidden;animation:slide .4s cubic-bezier(.16,1,.3,1)}
@keyframes slide{from{transform:translateY(20px);opacity:0}to{transform:none;opacity:1}}
.hdr{background:linear-gradient(135deg,<?= $brandColor ?>,<?= $brandColor ?>cc);padding:32px 24px;text-align:center;color:#fff}
.hdr-logo{width:56px;height:56px;border-radius:14px;object-fit:cover;margin:0 auto 12px;display:block;border:2px solid rgba(255,255,255,.3)}
.hdr-ico{font-size:48px;margin-bottom:12px;line-height:1}
.hdr h1{font-size:22px;font-weight:700;margin:0}
.body{padding:32px 24px;text-align:center}
.spinner{width:42px;height:42px;border:3px solid #e2e8f0;border-top-color:<?= $brandColor ?>;border-radius:50%;animation:spin .8s linear infinite;margin:0 auto 16px}
@keyframes spin{to{transform:rotate(360deg)}}
.body p{color:#64748b;font-size:14px;line-height:1.6;margin-bottom:12px}
.body h2{font-size:20px;margin-bottom:8px;color:#1e293b}
.credits{background:#f0fdf4;border:1.5px solid #bbf7d0;border-radius:12px;padding:14px;font-size:13px;color:#166534;margin-top:16px}
.coursebox{background:#eef2ff;border:1.5px solid #c7d2fe;border-radius:12px;padding:14px;font-size:13px;color:#3730a3;margin-top:16px}
.err{background:#fef2f2;border:1.5px solid #fecaca;border-radius:12px;padding:14px;font-size:13px;color:#991b1b;margin:16px 0}
.btn{display:inline-block;background:<?= $brandColor ?>;color:#fff;border:none;border-radius:12px;padding:12px 24px;font-size:14px;font-weight:600;cursor:pointer;margin-top:8px;text-decoration:none;transition:transform .2s}
.btn:hover{transform:translateY(-1px)}
.btn:disabled{opacity:.5;cursor:not-allowed}
.link{display:block;margin-top:14px;color:<?= $brandColor ?>;font-size:13px;text-decoration:none}
.ftr{text-align:center;padding:16px 24px;font-size:12px;color:#94a3b8;border-top:1px solid #f1f5f9}
</style>
</head>
<body>
<div class="card">
  <div class="hdr" id="hdr">
    <?php if ($logoUrl): ?>
      <img class="hdr-logo" src="<?= htmlspecialchars($logoUrl) ?>" alt="">
    <?php else: ?>
      <div class="hdr-ico">&#9993;&#65039;</div>
    <?php endif; ?>
    <h1 id="hdr-title">E-Mail wird bestätigt</h1>
  </div>
  <div class="body" id="body">
    <div class="spinner"></div>
    <p>Einen Moment, dein Konto wird aktiviert&hellip;</p>
  </div>
  <div class="ftr">&#128274; <?= htmlspecialchars($brandName) ?></div>
</div>

<script>
(function(){
  var p = new URLSearchParams(location.search);
  var token = p.get('token') || '';
  var email = p.get('email') || '';
  var body = document.getElementById('body');
  var hdr = document.getElementById('hdr');
  var hdrTitle = document.getElementById('hdr-title');

  if (!token || token.length < 32) {
    showError('Ungültiger Link', 'Kein Bestätigungstoken gefunden. Bitte klicke den Link in deiner E-Mail erneut.');
    return;
  }

  // v1.1: Nur sichere In-App-Pfade erlauben (kein Open-Redirect).
  function safeTarget(t) {
    if (!t || typeof t !== 'string') return '/dashboard';
    // Muss mit genau einem "/" beginnen (kein "//host", kein "http").
    if (t.charAt(0) !== '/' || t.charAt(1) === '/') return '/dashboard';
    if (t.indexOf('\\') !== -1) return '/dashboard';
    return t;
  }

  fetch('/api/v1/auth/verify-email', {
    method: 'POST',
    headers: {'Content-Type':'application/json'},
    credentials: 'include',
    body: JSON.stringify({token: token})
  })
  .then(function(r){ return r.json().then(function(d){ return {ok: r.ok, status: r.status, data: d}; }); })
  .then(function(res){
    if (res.ok && res.data && res.data.data && res.data.data.verified) {
      var d = res.data.data;
      // Token speichern fuer SPA auto-login
      if (d.access_token) {
        try { localStorage.setItem('gl_token', d.access_token); } catch(e){}
      }
      if (d.refresh_token) {
        try { localStorage.setItem('gl_refresh', d.refresh_token); } catch(e){}
      }
      try { localStorage.setItem('gl_reg_gate_done', '1'); } catch(e){}

      var target = safeTarget(d.redirect_to);
      var goesToCourse = target.indexOf('/courses/') === 0;

      hdr.innerHTML = '<div class="hdr-ico">&#127881;</div><h1>Konto aktiviert!</h1>';
      var inner = '<h2>Willkommen bei <?= htmlspecialchars(addslashes($brandName)) ?>!</h2>';
      if (goesToCourse) {
        inner += '<p>Dein Kurs wird gestartet&hellip;</p>' +
          '<div class="coursebox">&#127909; Dein Video-Kurs ist freigeschaltet &mdash; der Player &ouml;ffnet sich gleich.</div>';
      } else {
        inner += '<p>Du wirst gleich weitergeleitet&hellip;</p>' +
          '<div class="credits">&#127873; Du hast 10 Willkommens-Credits erhalten!</div>';
      }
      body.innerHTML = inner;

      setTimeout(function(){ location.href = target; }, 1500);
    } else {
      var msg = (res.data && res.data.message) || 'Der Bestätigungslink ist ungültig oder abgelaufen.';
      showError('Bestätigung fehlgeschlagen', msg);
    }
  })
  .catch(function(){
    showError('Netzwerkfehler', 'Bitte versuche es erneut.');
  });

  function showError(title, msg) {
    hdr.innerHTML = '<div class="hdr-ico">&#9888;&#65039;</div><h1>' + escapeHtml(title) + '</h1>';
    var html = '<div class="err">' + escapeHtml(msg) + '</div>';
    if (email) {
      html += '<button class="btn" id="resend">Bestätigungs-Mail erneut senden</button>' +
        '<a href="/login" class="link">Zum Login</a>';
    } else {
      html += '<a href="/login" class="link">Zum Login</a>';
    }
    body.innerHTML = html;

    var btn = document.getElementById('resend');
    if (btn) {
      btn.addEventListener('click', function(){
        btn.disabled = true;
        btn.textContent = 'Wird gesendet\u2026';
        fetch('/api/v1/auth/resend-verification', {
          method: 'POST',
          headers: {'Content-Type':'application/json'},
          body: JSON.stringify({email: email})
        }).then(function(){
          btn.textContent = '\u2705 Gesendet! Prüfe dein Postfach.';
          btn.style.background = '#22c55e';
        }).catch(function(){
          btn.textContent = 'Fehler — erneut versuchen';
          btn.disabled = false;
        });
      });
    }
  }

  function escapeHtml(s) {
    var d = document.createElement('div');
    d.textContent = s || '';
    return d.innerHTML;
  }
})();
</script>
</body>
</html>
