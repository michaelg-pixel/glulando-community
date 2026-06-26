<?php
/**
 * glulando.de — Mitgliederbereich: Kursliste (SSR) v2.3
 * v2.3: Hintergrund wieder weiss (Pastell-Gradient entfernt). Karten heben
 *       sich weiterhin ueber Rand (--border) ab.
 * v2.2: 3D-Produktcover werden in Fortsetzen-Hero (.cont-thumb) und Kursliste
 *       (.kt) nicht mehr beschnitten. object-fit:contain statt cover (+ Padding/
 *       Hintergrund), analog zu "Weitere Kurse" (.mt). Verhindert abgeschnittene
 *       Buchruecken/Schatten beim 3D-Cover.
 * v2.1: "Weitere Kurse" unterscheidet jetzt GRATIS- und Kauf-Kurse. Gratis
 *       (is_free): "Gratis"-Preis + "Kostenlos freischalten"-Button als
 *       POST-Form auf /mitglied/kurs/{slug}/freischalten. Kauf-Kurse wie
 *       bisher (Preis + "Mehr erfahren" -> /info).
 * v2.0: Redesign passend zu Uebersicht/Player (Pastell-Gradient). Fortsetzen-
 *       Hero ($continue), "Alle Kurse" mit Fortschrittsringen + Grid/Listen-
 *       Toggle, To-Do-Board-Link in Topbar. "Weitere Kurse" + Community-Bonus
 *       beibehalten.
 * Erwartet im Scope: $user, $courses, $moreCourses, $continue, $coach
 */
$courses = $courses ?? [];
$moreCourses = $moreCourses ?? [];
$continue = $continue ?? null;
$pc = (isset($coach) && !empty($coach->color)) ? $coach->color : '#4f46e5';
function mb_esc(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/** SVG-Fortschrittsring. */
function kring(int $pct, string $color): string {
    $pct = max(0, min(100, $pct));
    $r = 17; $c = 2 * M_PI * $r;
    $off = $c * (1 - $pct / 100);
    $cc = mb_esc($color);
    return '<svg width="44" height="44" viewBox="0 0 44 44" style="flex-shrink:0">'
         . '<circle cx="22" cy="22" r="' . $r . '" fill="none" stroke="#eceef3" stroke-width="4"/>'
         . '<circle cx="22" cy="22" r="' . $r . '" fill="none" stroke="' . $cc . '" stroke-width="4"'
         . ' stroke-linecap="round" stroke-dasharray="' . round($c, 2) . '"'
         . ' stroke-dashoffset="' . round($off, 2) . '" transform="rotate(-90 22 22)"/>'
         . '<text x="22" y="26" text-anchor="middle" font-size="11" font-weight="700" fill="#15151a">' . $pct . '%</text>'
         . '</svg>';
}
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Meine Kurse | Glulando</title>
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#ffffff">
<style>
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box}
:root{--pc:<?= mb_esc($pc) ?>;--ink:#15151a;--mute:#6b7280;--border:#ececf2;--surf:#fff;--r:16px}
body{font-family:-apple-system,BlinkMacSystemFont,'Inter','Segoe UI',Roboto,sans-serif;color:var(--ink);line-height:1.55;
  background:#fff;min-height:100vh}
img{max-width:100%;display:block}a{color:inherit;text-decoration:none}
.topbar{max-width:980px;margin:0 auto;padding:14px 16px 0;display:flex;align-items:center;gap:16px}
.brand{font-weight:800;color:var(--pc);font-size:18px}
.nav{margin-left:auto;display:flex;align-items:center;gap:16px}
.nav a{font-size:13.5px;color:var(--mute)}
.nav a:hover{color:var(--ink)}
.nav a.active{color:var(--pc);font-weight:700}
.wrap{max-width:980px;margin:0 auto;padding:18px 16px 60px}
h1{font-size:22px;font-weight:800;padding:8px 0 2px}
.lead{font-size:14px;color:var(--mute);margin-bottom:18px}
/* Fortsetzen-Hero */
.sec-k{font-size:13px;font-weight:800;text-transform:uppercase;letter-spacing:.05em;color:var(--mute);margin:6px 2px 8px}
.cont{background:var(--surf);border:1px solid var(--border);border-radius:var(--r);padding:14px;display:flex;gap:16px;align-items:center;flex-wrap:wrap;margin-bottom:24px}
.cont:hover{box-shadow:0 6px 22px rgba(20,20,40,.07)}
.cont-thumb{width:180px;max-width:42vw;aspect-ratio:16/10;border-radius:12px;object-fit:contain;background:#eef0f4;padding:6px;flex-shrink:0;display:grid;place-items:center;font-size:30px;color:#aab}
.cont-mid{flex:1;min-width:180px}
.cont-kicker{font-size:11px;letter-spacing:.05em;text-transform:uppercase;color:var(--mute);font-weight:700}
.cont-title{font-size:17px;font-weight:800;color:var(--pc);margin:2px 0 3px}
.cont-sub{font-size:13.5px;color:var(--mute)}
.cont .play{width:44px;height:44px;border-radius:50%;background:var(--pc);color:#fff;display:grid;place-items:center;font-size:17px;flex-shrink:0}
/* Toolbar */
.bar2{display:flex;align-items:center;justify-content:space-between;margin:0 2px 14px}
.bar2 .t{font-size:18px;font-weight:800}
.toggle{display:flex;gap:4px;background:#fff;border:1px solid var(--border);border-radius:10px;padding:3px}
.toggle button{border:none;background:none;width:34px;height:30px;border-radius:7px;cursor:pointer;color:#9a9aa8;display:grid;place-items:center;font-size:15px}
.toggle button.on{background:var(--pc);color:#fff}
/* Kurse */
.list{display:grid;grid-template-columns:1fr;gap:14px}
.list.grid{grid-template-columns:1fr}
@media(min-width:620px){.list.grid{grid-template-columns:1fr 1fr}}
.kcard{background:var(--surf);border:1px solid var(--border);border-radius:var(--r);overflow:hidden;display:flex;align-items:center;gap:14px;padding:14px;transition:box-shadow .15s,transform .15s}
.kcard:hover{box-shadow:0 6px 22px rgba(20,20,40,.07);transform:translateY(-1px)}
.kcard .kt{width:108px;aspect-ratio:16/10;border-radius:10px;object-fit:contain;background:#eef0f4;padding:4px;flex-shrink:0;display:grid;place-items:center;font-size:24px;color:#aab}
.kcard .km{flex:1;min-width:0}
.kcard .ktitle{font-weight:700;font-size:15.5px;margin-bottom:3px}
.kcard .kdesc{font-size:13px;color:#555;margin-bottom:5px;display:-webkit-box;-webkit-line-clamp:1;-webkit-box-orient:vertical;overflow:hidden}
.kcard .kmeta{font-size:12px;color:var(--mute)}
/* Grid-Variante: vertikale Karte */
.list.grid .kcard{flex-direction:column;align-items:stretch;padding:0}
.list.grid .kcard .kt{width:100%;border-radius:0;aspect-ratio:16/9}
.list.grid .kcard .kbody{padding:14px;display:flex;gap:12px;align-items:center}
.list.grid .kcard .km{order:1}
.list.grid .kcard .kring{order:2}
.list:not(.grid) .kcard .kbody{display:contents}
.empty{background:var(--surf);border:1px dashed var(--border);border-radius:var(--r);padding:32px 20px;text-align:center;color:var(--mute)}
/* Weitere Kurse */
.sec-h{font-size:18px;font-weight:800;margin:30px 0 4px}
.sec-sub{font-size:13.5px;color:var(--mute);margin-bottom:16px}
.more{display:grid;grid-template-columns:1fr;gap:14px}
@media(min-width:560px){.more{grid-template-columns:1fr 1fr}}
.mcard{background:var(--surf);border:1px solid var(--border);border-radius:var(--r);overflow:hidden;display:flex;flex-direction:column}
.mcard .mt{width:100%;aspect-ratio:4/3;object-fit:contain;background:#eef0f4;padding:8px}
.mcard .mt.ph{display:grid;place-items:center;color:#94a3b8;font-size:28px;padding:0}
.mcard .mbody{padding:15px 16px;display:flex;flex-direction:column;flex:1}
.mcard .mtitle{font-weight:700;font-size:16px;margin-bottom:4px}
.mcard .mmeta{font-size:12.5px;color:var(--mute);margin-bottom:10px}
.price-row{margin-top:auto;display:flex;align-items:baseline;gap:6px;margin-bottom:10px}
.price-row .p{font-size:19px;font-weight:900}
.price-row .p.free{color:#16a34a}
.price-row .pn{font-size:12px;color:var(--mute)}
.mbtn{display:block;width:100%;text-align:center;background:#fff;color:var(--pc);border:1.5px solid var(--pc);font-weight:700;font-size:14.5px;padding:11px;border-radius:10px;cursor:pointer}
.mbtn:hover{background:#f1f1ff}
.mbtn.free{background:linear-gradient(135deg,#16a34a,#15803d);color:#fff;border-color:transparent}
.mbtn.free:hover{filter:brightness(1.05)}
.mform{margin-top:auto}
/* Bonus */
.bonus{background:linear-gradient(135deg,#4f46e5,#7c3aed);color:#fff;border-radius:var(--r);padding:22px;margin:28px 0;box-shadow:0 10px 30px rgba(79,70,229,.25)}
.bonus .tag{display:inline-block;background:rgba(255,255,255,.18);color:#fff;font-size:11px;font-weight:800;letter-spacing:.5px;text-transform:uppercase;padding:4px 10px;border-radius:20px;margin-bottom:10px}
.bonus h2{font-size:1.32rem;color:#fff;margin-bottom:6px;line-height:1.25}
.bonus .sub{color:rgba(255,255,255,.92);font-size:14px;margin-bottom:14px}
.bonus ul{list-style:none;margin:0 0 16px;display:grid;gap:9px}
.bonus li{display:flex;align-items:flex-start;gap:9px;font-size:14px;color:#fff;line-height:1.4}
.bonus li .ck{flex-shrink:0;font-weight:900;color:#a7f3d0}
.bonus a{display:block;text-align:center;background:#fff;color:var(--pc);font-weight:800;font-size:15.5px;padding:14px 20px;border-radius:11px}
.bonus a:hover{background:#f1f1ff}
.bonus .micro{text-align:center;font-size:12px;color:rgba(255,255,255,.8);margin-top:10px}
.foot{text-align:center;color:var(--mute);font-size:12.5px;padding:24px 0 8px}
.foot a{color:var(--pc);font-weight:700}
</style>
</head>
<body>
<div class="topbar">
  <span class="brand">glulando</span>
  <nav class="nav">
    <a href="/mitglied/kurse" class="active">Kurse</a>
    <a href="/mitglied/todos">Meine To-Dos</a>
    <a href="/mitglied/logout">Abmelden</a>
  </nav>
</div>
<main class="wrap">
  <h1>Meine Kurse</h1>
  <p class="lead">Alle Kurse, die du freigeschaltet hast.</p>

  <?php if ($continue): ?>
    <div class="sec-k">Fortsetzen</div>
    <a class="cont" href="<?= mb_esc($continue->next_url) ?>">
      <?php if (!empty($continue->course->thumbnail_url)): ?>
        <img class="cont-thumb" src="<?= mb_esc($continue->course->thumbnail_url) ?>" alt="">
      <?php else: ?>
        <div class="cont-thumb">&#9654;</div>
      <?php endif; ?>
      <div class="cont-mid">
        <div class="cont-kicker"><?= mb_esc($continue->course->title) ?></div>
        <div class="cont-title"><?= $continue->lesson ? mb_esc($continue->lesson->title) : 'Jetzt starten' ?></div>
        <div class="cont-sub"><?= (int)($continue->course->progress_pct ?? 0) > 0 ? 'Weiterschauen, wo du aufgeh&ouml;rt hast' : 'Leg direkt los' ?></div>
      </div>
      <span class="play">&#9654;</span>
    </a>
  <?php endif; ?>

  <?php if (empty($courses)): ?>
    <div class="empty">
      <p style="font-size:34px;margin-bottom:8px">&#128218;</p>
      <p>Du hast noch keine Kurse freigeschaltet.</p>
      <p style="font-size:13px;margin-top:6px">Nach einem Kauf erscheinen sie automatisch hier.</p>
    </div>
  <?php else: ?>
    <div class="bar2">
      <span class="t">Alle Kurse</span>
      <div class="toggle" id="viewToggle">
        <button data-view="grid" title="Kacheln">&#9783;</button>
        <button data-view="list" class="on" title="Liste">&#9776;</button>
      </div>
    </div>
    <div class="list" id="courseList">
      <?php foreach ($courses as $c): ?>
        <?php $cp = (int)($c->progress_pct ?? 0); ?>
        <a class="kcard" href="/mitglied/kurs/<?= rawurlencode((string)$c->slug) ?>">
          <?php if (!empty($c->thumbnail_url)): ?>
            <img class="kt" src="<?= mb_esc($c->thumbnail_url) ?>" alt="" loading="lazy">
          <?php else: ?>
            <div class="kt">&#127891;</div>
          <?php endif; ?>
          <div class="kbody">
            <div class="km">
              <div class="ktitle"><?= mb_esc($c->title) ?></div>
              <?php if (!empty($c->description)): ?>
                <div class="kdesc"><?= mb_esc($c->description) ?></div>
              <?php endif; ?>
              <div class="kmeta"><?= (int)($c->lesson_count ?? 0) ?> Lektionen&nbsp;&middot;&nbsp;<?= $cp ?>% abgeschlossen</div>
            </div>
            <span class="kring"><?= kring($cp, $pc) ?></span>
          </div>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php if (!empty($moreCourses)): ?>
    <h2 class="sec-h">Weitere Kurse f&uuml;r dich</h2>
    <p class="sec-sub">Bau auf deinem Wissen auf &mdash; diese Kurse passen perfekt dazu.</p>
    <div class="more">
      <?php foreach ($moreCourses as $m): ?>
        <?php
          $isFree = !empty($m->is_free);
          $priceFmt = number_format((float)($m->price ?? 0), 2, ',', '.');
        ?>
        <div class="mcard">
          <?php if (!empty($m->thumbnail_url)): ?>
            <img class="mt" src="<?= mb_esc($m->thumbnail_url) ?>" alt="" loading="lazy">
          <?php else: ?>
            <div class="mt ph">&#127891;</div>
          <?php endif; ?>
          <div class="mbody">
            <div class="mtitle"><?= mb_esc($m->title) ?></div>
            <div class="mmeta"><?= (int)($m->lesson_count ?? 0) ?> Lektionen</div>
            <?php if ($isFree): ?>
              <div class="price-row">
                <span class="p free">Gratis</span>
                <span class="pn">kostenlos freischalten</span>
              </div>
              <form class="mform" method="post" action="/mitglied/kurs/<?= rawurlencode((string)$m->slug) ?>/freischalten">
                <button type="submit" class="mbtn free">Kostenlos freischalten &rarr;</button>
              </form>
            <?php else: ?>
              <div class="price-row">
                <span class="p"><?= $priceFmt ?>&nbsp;&euro;</span>
                <span class="pn">einmalig</span>
              </div>
              <a class="mbtn" href="/mitglied/kurs/<?= rawurlencode((string)$m->slug) ?>/info">Mehr erfahren</a>
            <?php endif; ?>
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

<script>
(function(){
  var toggle=document.getElementById('viewToggle');
  var list=document.getElementById('courseList');
  if(!toggle||!list)return;
  toggle.querySelectorAll('button').forEach(function(btn){
    btn.addEventListener('click',function(){
      var v=btn.getAttribute('data-view');
      toggle.querySelectorAll('button').forEach(function(b){b.classList.remove('on');});
      btn.classList.add('on');
      if(v==='grid')list.classList.add('grid');else list.classList.remove('grid');
    });
  });
})();
</script>
</body>
</html>
