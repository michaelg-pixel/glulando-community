<?php
/**
 * glulando.de — Mitgliederbereich: Passwort vergessen (SSR) v1.0
 * Erwartet im Scope: $error (string), $sent (bool), $sentMsg (string, optional)
 * POST -> /mitglied/passwort-vergessen
 */
$err     = isset($error) ? (string)$error : '';
$sent    = !empty($sent);
$sentMsg = isset($sentMsg) ? (string)$sentMsg : '';
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Passwort vergessen &mdash; Mein Bereich | Glulando</title>
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#4f46e5">
<style>
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box}
:root{--pc:#4f46e5;--ink:#15151a;--mute:#666;--border:#ececea;--bg:#fafaf7;--surf:#fff;--r:14px}
body{font-family:-apple-system,BlinkMacSystemFont,'Inter','Segoe UI',Roboto,sans-serif;background:var(--bg);color:var(--ink);line-height:1.6;-webkit-text-size-adjust:100%;min-height:100vh;display:flex;flex-direction:column}
a{color:inherit;text-decoration:none}
.top{border-bottom:1px solid var(--border);background:var(--surf)}
.top-in{max-width:680px;margin:0 auto;padding:14px 16px;display:flex;align-items:center;gap:10px}
.top .logo{font-weight:900;font-size:18px;color:var(--pc)}
.main{flex:1;display:flex;align-items:center;justify-content:center;padding:24px 16px}
.card{background:var(--surf);border:1px solid var(--border);border-radius:var(--r);padding:28px 22px;width:100%;max-width:400px;box-shadow:0 10px 40px rgba(0,0,0,.05)}
h1{font-size:22px;margin-bottom:4px}
.sub{font-size:14px;color:var(--mute);margin-bottom:22px}
label{display:block;font-size:13px;font-weight:600;color:#334155;margin-bottom:6px}
input{width:100%;font-size:16px;padding:12px 14px;border:1px solid var(--border);border-radius:10px;margin-bottom:16px;background:#fff;color:var(--ink)}
input:focus{outline:none;border-color:var(--pc)}
.btn{width:100%;background:var(--pc);color:#fff;font-weight:700;font-size:16px;padding:14px;border:none;border-radius:10px;cursor:pointer}
.btn:hover{background:#4338ca}
.err{background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;font-size:13.5px;padding:11px 14px;border-radius:9px;margin-bottom:16px}
.ok{background:#f0fdf4;border:1px solid #bbf7d0;color:#15803d;font-size:13.5px;padding:13px 14px;border-radius:9px;margin-bottom:8px;line-height:1.5}
.hint{font-size:12.5px;color:var(--mute);text-align:center;margin-top:18px;line-height:1.5}
.hint a{color:var(--pc);font-weight:700}
.foot{text-align:center;color:var(--mute);font-size:12.5px;padding:20px 16px}
.foot a{color:var(--pc);font-weight:700}
</style>
</head>
<body>
<header class="top"><div class="top-in"><span class="logo">glulando</span></div></header>
<main class="main">
  <div class="card">
    <?php if ($sent): ?>
      <h1>E-Mail unterwegs</h1>
      <p class="sub">Pr&uuml;fe jetzt dein Postfach.</p>
      <div class="ok"><?= $sentMsg !== '' ? $sentMsg : 'Falls ein Konto existiert, haben wir dir einen Link geschickt.' ?></div>
      <p class="hint"><a href="/mitglied">&larr; Zur&uuml;ck zum Login</a></p>
    <?php else: ?>
      <h1>Passwort vergessen?</h1>
      <p class="sub">Gib deine E-Mail ein. Wir senden dir einen Link zum Zur&uuml;cksetzen.</p>
      <?php if ($err !== ''): ?><div class="err"><?= $err ?></div><?php endif; ?>
      <form method="POST" action="/mitglied/passwort-vergessen">
        <label for="email">E-Mail</label>
        <input type="email" id="email" name="email" autocomplete="email" required inputmode="email" placeholder="deine@email.de">
        <button class="btn" type="submit">Link anfordern</button>
      </form>
      <p class="hint"><a href="/mitglied">&larr; Zur&uuml;ck zum Login</a></p>
    <?php endif; ?>
  </div>
</main>
<footer class="foot">&copy; Glulando &middot; <a href="/legal/impressum">Impressum</a> &middot; <a href="/legal/datenschutz">Datenschutz</a></footer>
</body>
</html>
