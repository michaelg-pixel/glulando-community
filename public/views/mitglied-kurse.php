<?php
/**
 * glulando.de — Mitgliederbereich: Kursliste (SSR) v1.1
 * v1.1: Conversion-optimierter Community-Bonus-Block (konkrete Nutzen:
 *       Gratis-Kurse, Tools, Insider-Infos, KI-Coach; Gratis-Betonung; CTA).
 * v1.0: Initial
 * Erwartet im Scope: $user (JWT-Payload, ->sub), $courses (array)
 */
$courses = $courses ?? [];
function mb_esc(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Meine Kurse | Glulando</title>
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#4f46e5">
<style>
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box}
:root{--pc:#4f46e5;--ink:#15151a;--mute:#666;--border:#ececea;--bg:#fafaf7;--surf:#fff;--r:14px}
body{font-family:-apple-system,BlinkMacSystemFont,'Inter','Segoe UI',Roboto,sans-serif;background:var(--bg);color:var(--ink);line-height:1.6;-webkit-text-size-adjust:100%}
img{max-width:100%;display:block}a{color:inherit;text-decoration:none}
.top{position:sticky;top:0;z-index:10;background:rgba(255,255,255,.92);backdrop-filter:blur(12px);border-bottom:1px solid var(--border)}
.top-in{max-width:760px;margin:0 auto;padding:12px 16px;display:flex;align-items:center;gap:10px}
.top .logo{font-weight:900;font-size:17px;color:var(--pc)}
.top .out{margin-left:auto;font-size:13.5px;color:var(--mute)}
.wrap{max-width:760px;margin:0 auto;padding:0 16px}
h1{font-size:22px;padding:22px 0 4px}
.lead{font-size:14px;color:var(--mute);margin-bottom:18px}
.grid{display:grid;grid-template-columns:1fr;gap:14px}
@media(min-width:560px){.grid{grid-template-columns:1fr 1fr}}
.card{background:var(--surf);border:1px solid var(--border);border-radius:var(--r);overflow:hidden;display:flex;flex-direction:column;transition:border-color .15s}
.card:hover{border-color:var(--pc)}
.thumb{width:100%;aspect-ratio:16/9;object-fit:cover;background:#eef0f4}
.thumb.ph{display:grid;place-items:center;color:#94a3b8;font-size:28px}
.cbody{padding:15px 16px;display:flex;flex-direction:column;flex:1}
.ctitle{font-weight:700;font-size:16px;margin-bottom:5px}
.cmeta{font-size:12.5px;color:var(--mute);margin-bottom:12px}
.bar{height:7px;border-radius:5px;background:#eef0f4;overflow:hidden;margin-top:auto;margin-bottom:6px}
.bar>i{display:block;height:100%;background:var(--pc)}
.cpct{font-size:12px;color:var(--mute);margin-bottom:12px}
.cbtn{display:block;text-align:center;background:var(--pc);color:#fff;font-weight:700;font-size:14.5px;padding:11px;border-radius:10px}
.cbtn:hover{background:#4338ca}
.empty{background:var(--surf);border:1px dashed var(--border);border-radius:var(--r);padding:32px 20px;text-align:center;color:var(--mute)}
.bonus{background:linear-gradient(135deg,#4f46e5,#7c3aed);color:#fff;border-radius:var(--r);padding:22px;margin:24px 0;box-shadow:0 10px 30px rgba(79,70,229,.25)}
.bonus .tag{display:inline-block;background:rgba(255,255,255,.18);color:#fff;font-size:11px;font-weight:800;letter-spacing:.5px;text-transform:uppercase;padding:4px 10px;border-radius:20px;margin-bottom:10px}
.bonus h2{font-size:1.32rem;color:#fff;margin-bottom:6px;line-height:1.25}
.bonus .sub{color:rgba(255,255,255,.92);font-size:14px;margin-bottom:14px}
.bonus ul{list-style:none;margin:0 0 16px;display:grid;gap:9px}
.bonus li{display:flex;align-items:flex-start;gap:9px;font-size:14px;color:#fff;line-height:1.4}
.bonus li .ck{flex-shrink:0;font-weight:900;color:#a7f3d0}
.bonus a{display:block;text-align:center;background:#fff;color:var(--pc);font-weight:800;font-size:15.5px;padding:14px 20px;border-radius:11px}
.bonus a:hover{background:#f1f1ff}
.bonus .micro{text-align:center;font-size:12px;color:rgba(255,255,255,.8);margin-top:10px}
.foot{text-align:center;color:var(--mute);font-size:12.5px;padding:24px 0 32px}
.foot a{color:var(--pc);font-weight:700}
</style>
</head>
<body>
<header class="top">
  <div class="top-in">
    <span class="logo">glulando</span>
    <a class="out" href="/mitglied/logout">Abmelden</a>
  </div>
</header>
<main class="wrap">
  <h1>Meine Kurse</h1>
  <p class="lead">Alle Kurse, die du freigeschaltet hast.</p>

  <?php if (empty($courses)): ?>
    <div class="empty">
      <p style="font-size:34px;margin-bottom:8px">&#128218;</p>
      <p>Du hast noch keine Kurse freigeschaltet.</p>
      <p style="font-size:13px;margin-top:6px">Nach einem Kauf erscheinen sie automatisch hier.</p>
    </div>
  <?php else: ?>
    <div class="grid">
      <?php foreach ($courses as $c): ?>
        <?php $pct = (int)($c->progress_pct ?? 0); ?>
        <div class="card">
          <?php if (!empty($c->thumbnail_url)): ?>
            <img class="thumb" src="<?= mb_esc($c->thumbnail_url) ?>" alt="" loading="lazy">
          <?php else: ?>
            <div class="thumb ph">&#127891;</div>
          <?php endif; ?>
          <div class="cbody">
            <div class="ctitle"><?= mb_esc($c->title) ?></div>
            <div class="cmeta"><?= (int)($c->lesson_count ?? 0) ?> Lektionen</div>
            <div class="bar"><i style="width:<?= $pct ?>%"></i></div>
            <div class="cpct"><?= $pct ?>% abgeschlossen</div>
            <a class="cbtn" href="/mitglied/kurs/<?= rawurlencode((string)$c->slug) ?>"><?= $pct > 0 ? 'Weiterlernen' : 'Starten' ?></a>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <section class="bonus">
    <span class="tag">&#127873; Gratis-Bonus inklusive</span>
    <h2>Hol dir deinen kostenlosen Community-Zugang</h2>
    <p class="sub">Als K&auml;ufer schaltest du zus&auml;tzlich unsere KI-Community frei &mdash; randvoll mit Extras, die dich schneller ans Ziel bringen. 0 &euro;, jederzeit k&uuml;ndbar.</p>
    <ul>
      <li><span class="ck">&#10003;</span><span><strong>Gratis-Kurse &amp; Trainings</strong>, die es nur in der Community gibt</span></li>
      <li><span class="ck">&#10003;</span><span><strong>Praktische Tools &amp; Rechner</strong> zum sofort Anwenden</span></li>
      <li><span class="ck">&#10003;</span><span><strong>Insider-Infos &amp; neue Strategien</strong> noch vor allen anderen</span></li>
      <li><span class="ck">&#10003;</span><span><strong>Dein KI-Coach 24/7</strong> &mdash; beantwortet jede Frage sofort</span></li>
      <li><span class="ck">&#10003;</span><span><strong>Austausch mit Gleichgesinnten</strong>, die dasselbe Ziel haben</span></li>
    </ul>
    <a href="https://community.glulando.de/register">Jetzt kostenlos freischalten &rarr;</a>
    <p class="micro">Keine Kosten &middot; kein Risiko &middot; in 30 Sekunden dabei</p>
  </section>

  <footer class="foot">&copy; Glulando &middot; <a href="/legal/impressum">Impressum</a> &middot; <a href="/legal/datenschutz">Datenschutz</a></footer>
</main>
</body>
</html>
