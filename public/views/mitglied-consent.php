<?php
/**
 * glulando.de — Mitgliederbereich: Consent-Gate (SSR) v1.0
 * v1.0 21.07.2026: Einmaliges Einwilligungs-Gate fuer /mitglied-Kaeufer
 *       (audience='mitglied'). Diese Kaeufer durchlaufen KEIN /join-Consent-
 *       Gate (nur Community-Kaeufer tun das via logJoinConsents), bekommen
 *       aber Zugangsdaten. Hier werden die 3 Pflicht-Einwilligungen (AGB,
 *       Datenschutz, EU-AI-Act KI-Hinweis) EINMALIG beim ersten Login
 *       eingeholt und rechtssicher (Timestamp + IP + UA) ins consent_log
 *       geschrieben. POST -> /mitglied/consent.
 *
 * Erwartet im Scope: $error (string, Entity-sicher), $name (string)
 */
$err  = isset($error) ? (string)$error : '';
$who  = isset($name) && $name !== '' ? (string)$name : '';
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Einwilligungen &mdash; Mein Bereich | Glulando</title>
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#4f46e5">
<style>
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box}
:root{--pc:#4f46e5;--ink:#15151a;--mute:#666;--border:#ececea;--bg:#fafaf7;--surf:#fff;--r:14px}
body{font-family:-apple-system,BlinkMacSystemFont,'Inter','Segoe UI',Roboto,sans-serif;background:var(--bg);color:var(--ink);line-height:1.6;-webkit-text-size-adjust:100%;min-height:100vh;display:flex;flex-direction:column}
a{color:var(--pc);text-decoration:underline}
.top{border-bottom:1px solid var(--border);background:var(--surf)}
.top-in{max-width:680px;margin:0 auto;padding:14px 16px;display:flex;align-items:center;gap:10px}
.top .logo{font-weight:900;font-size:18px;color:var(--pc)}
.main{flex:1;display:flex;align-items:center;justify-content:center;padding:24px 16px}
.card{background:var(--surf);border:1px solid var(--border);border-radius:var(--r);padding:26px 22px;width:100%;max-width:440px;box-shadow:0 10px 40px rgba(0,0,0,.05)}
h1{font-size:21px;margin-bottom:6px}
.sub{font-size:14px;color:var(--mute);margin-bottom:20px}
.err{background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;font-size:13.5px;padding:11px 14px;border-radius:9px;margin-bottom:16px}
.chk{display:flex;gap:11px;align-items:flex-start;padding:13px 14px;border:1px solid var(--border);border-radius:11px;margin-bottom:12px;background:#fff;cursor:pointer}
.chk input{margin-top:3px;width:19px;height:19px;flex:0 0 auto;accent-color:var(--pc)}
.chk span{font-size:14px;color:#334155}
.chk .t{font-weight:600;color:var(--ink);display:block;margin-bottom:1px}
.btn{width:100%;background:var(--pc);color:#fff;font-weight:700;font-size:16px;padding:14px;border:none;border-radius:10px;cursor:pointer;margin-top:8px}
.btn:hover{background:#4338ca}
.hint{font-size:12px;color:var(--mute);text-align:center;margin-top:16px;line-height:1.5}
.foot{text-align:center;color:var(--mute);font-size:12.5px;padding:20px 16px}
.foot a{color:var(--pc);font-weight:700}
</style>
</head>
<body>
<header class="top"><div class="top-in"><span class="logo">glulando</span></div></header>
<main class="main">
  <div class="card">
    <h1>Nur noch ein Schritt<?= $who !== '' ? ', ' . htmlspecialchars($who, ENT_QUOTES, 'UTF-8') : '' ?></h1>
    <p class="sub">Bitte best&auml;tige die folgenden Punkte, um deinen Bereich zu &ouml;ffnen.</p>
    <?php if ($err !== ''): ?><div class="err"><?= $err ?></div><?php endif; ?>
    <form method="POST" action="/mitglied/consent">
      <label class="chk">
        <input type="checkbox" name="agb" value="1" required>
        <span><span class="t">AGB</span>Ich akzeptiere die <a href="/legal/agb" target="_blank" rel="noopener">Allgemeinen Gesch&auml;ftsbedingungen</a>.</span>
      </label>
      <label class="chk">
        <input type="checkbox" name="datenschutz" value="1" required>
        <span><span class="t">Datenschutz</span>Ich habe die <a href="/legal/datenschutz" target="_blank" rel="noopener">Datenschutzerkl&auml;rung</a> gelesen und stimme ihr zu.</span>
      </label>
      <label class="chk">
        <input type="checkbox" name="ai" value="1" required>
        <span><span class="t">&#129302; Hinweis zu KI-Inhalten</span>Mir ist bekannt, dass Inhalte in diesem Bereich ganz oder teilweise mit K&uuml;nstlicher Intelligenz erstellt sein k&ouml;nnen.</span>
      </label>
      <button class="btn" type="submit">Best&auml;tigen &amp; fortfahren</button>
    </form>
    <p class="hint">Diese Best&auml;tigung ist nur einmalig n&ouml;tig.</p>
  </div>
</main>
<footer class="foot">&copy; Glulando &middot; <a href="/legal/impressum">Impressum</a> &middot; <a href="/legal/datenschutz">Datenschutz</a></footer>
</body>
</html>
