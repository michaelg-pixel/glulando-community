<?php
/**
 * glulando.de — Mitgliederbereich: Kurs-Verkaufsseite (SSR) v1.1
 * Mini-Salespage fuer noch nicht gekaufte Kurse (Upsell aus der Kursliste).
 * Erwartet im Scope: $user, $course (->title, ->slug, ->description,
 *   ->sales_headline, ->thumbnail_url, ->price), $lesson_count (int),
 *   $bullets (string[]), $checkout_url (string, DS24).
 *
 * v1.1: Preis zeigt jetzt immer "zzgl. MwSt." an (B2B-Netto-Ausweisung).
 */
$bullets = $bullets ?? [];
$lesson_count = (int)($lesson_count ?? 0);
function mb_esc(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
$headline = trim((string)($course->sales_headline ?? '')) !== ''
    ? (string)$course->sales_headline
    : (string)$course->title;
$priceFmt = number_format((float)($course->price ?? 0), 2, ',', '.');
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= mb_esc($course->title) ?> | Glulando</title>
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
.back{display:inline-block;margin:16px 0 4px;font-size:13.5px;color:var(--mute)}
.hero{background:var(--surf);border:1px solid var(--border);border-radius:var(--r);overflow:hidden;margin:8px 0 18px}
.hero img{width:100%;aspect-ratio:16/9;object-fit:cover;background:#eef0f4}
.hero .ph{width:100%;aspect-ratio:16/9;display:grid;place-items:center;color:#94a3b8;font-size:40px;background:#eef0f4}
.hbody{padding:20px}
h1{font-size:22px;line-height:1.25;margin-bottom:8px}
.meta{font-size:13px;color:var(--mute);margin-bottom:14px}
.desc{font-size:14.5px;color:#333;margin-bottom:4px}
.bl{list-style:none;display:grid;gap:10px;margin:18px 0}
.bl li{display:flex;align-items:flex-start;gap:10px;font-size:14.5px;line-height:1.45}
.bl li .ck{flex-shrink:0;font-weight:900;color:#16a34a}
.buybox{background:linear-gradient(135deg,#4f46e5,#7c3aed);color:#fff;border-radius:var(--r);padding:22px;margin:20px 0;box-shadow:0 10px 30px rgba(79,70,229,.25)}
.buybox .price{font-size:30px;font-weight:900;line-height:1}
.buybox .vat{font-size:13px;color:rgba(255,255,255,.85);margin-top:4px}
.buybox .pnote{font-size:13px;color:rgba(255,255,255,.85);margin:6px 0 16px}
.buybox a{display:block;text-align:center;background:#fff;color:var(--pc);font-weight:800;font-size:16px;padding:15px 20px;border-radius:11px}
.buybox a:hover{background:#f1f1ff}
.buybox .micro{text-align:center;font-size:12px;color:rgba(255,255,255,.8);margin-top:10px}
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
  <a class="back" href="/mitglied/kurse">&larr; Zu meinen Kursen</a>

  <div class="hero">
    <?php if (!empty($course->thumbnail_url)): ?>
      <img src="<?= mb_esc($course->thumbnail_url) ?>" alt="">
    <?php else: ?>
      <div class="ph">&#127891;</div>
    <?php endif; ?>
    <div class="hbody">
      <h1><?= mb_esc($headline) ?></h1>
      <?php if ($lesson_count > 0): ?>
        <div class="meta"><?= $lesson_count ?> Lektion<?= $lesson_count === 1 ? '' : 'en' ?> &middot; Sofort-Zugang nach dem Kauf</div>
      <?php endif; ?>
      <?php if (!empty($course->description)): ?>
        <p class="desc"><?= nl2br(mb_esc($course->description)) ?></p>
      <?php endif; ?>

      <?php if (!empty($bullets)): ?>
        <ul class="bl">
          <?php foreach ($bullets as $b): ?>
            <li><span class="ck">&#10003;</span><span><?= mb_esc($b) ?></span></li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  </div>

  <section class="buybox">
    <div class="price"><?= $priceFmt ?>&nbsp;&euro;</div>
    <div class="vat">zzgl. MwSt.</div>
    <div class="pnote">Einmalig &middot; lebenslanger Zugang</div>
    <a href="<?= mb_esc($checkout_url) ?>">Jetzt freischalten &rarr;</a>
    <p class="micro">Sichere Zahlung &uuml;ber Digistore24 &middot; sofort verf&uuml;gbar</p>
  </section>

  <footer class="foot">&copy; Glulando &middot; <a href="/legal/impressum">Impressum</a> &middot; <a href="/legal/datenschutz">Datenschutz</a></footer>
</main>
</body>
</html>
