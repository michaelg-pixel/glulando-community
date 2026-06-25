<?php
/**
 * glulando.de — Mitgliederbereich: Kurs-Uebersicht (SSR) v1.1
 * v1.1: + "Meine To-Dos"-Link in Topbar.
 * Erwartet im Scope: $course, $modules (je ->lessons[], ->lesson_total,
 *   ->lesson_done, ->duration_min, ->progress_pct, ->unlocked), $coach,
 *   $progress_pct, $total_lessons, $done_lessons, $next_lesson.
 *
 * Design orientiert am Community-Kursdesign: Pastell-Gradient-Hintergrund,
 * Hero mit Fortschritt, Fortsetzen-Karte, Modulkarten mit SVG-Fortschritts-
 * ringen, rechte Coach-/Support-Sidebar.
 */
function uesc(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/** SVG-Fortschrittsring (Prozent), Durchmesser ~46px. */
function ring(int $pct, string $color = '#4f46e5'): string {
    $pct = max(0, min(100, $pct));
    $r = 18; $c = 2 * M_PI * $r;
    $off = $c * (1 - $pct / 100);
    $cc = uesc($color);
    return '<svg width="46" height="46" viewBox="0 0 46 46" style="flex-shrink:0">'
         . '<circle cx="23" cy="23" r="' . $r . '" fill="none" stroke="#eceef3" stroke-width="4"/>'
         . '<circle cx="23" cy="23" r="' . $r . '" fill="none" stroke="' . $cc . '" stroke-width="4"'
         . ' stroke-linecap="round" stroke-dasharray="' . round($c, 2) . '"'
         . ' stroke-dashoffset="' . round($off, 2) . '" transform="rotate(-90 23 23)"/>'
         . '<text x="23" y="27" text-anchor="middle" font-size="11" font-weight="700" fill="#15151a">' . $pct . '%</text>'
         . '</svg>';
}

$pc        = $coach->color ?? '#4f46e5';
$slug      = uesc($course->slug);
$nextUrl   = $next_lesson
    ? '/mitglied/kurs/' . rawurlencode($course->slug) . '/lernen/' . (int)$next_lesson->id
    : '/mitglied/kurs/' . rawurlencode($course->slug) . '/lernen';
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= uesc($course->title) ?> | Glulando</title>
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="<?= uesc($pc) ?>">
<style>
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box}
:root{--pc:<?= uesc($pc) ?>;--ink:#15151a;--mute:#6b7280;--border:#ececf2;--surf:#fff;--r:16px}
body{font-family:-apple-system,BlinkMacSystemFont,'Inter','Segoe UI',Roboto,sans-serif;color:var(--ink);line-height:1.55;
  background:linear-gradient(135deg,#eef2ff 0%,#fdf2f8 45%,#fff7ed 100%);min-height:100vh}
a{color:inherit;text-decoration:none}
.wrap{max-width:1120px;margin:0 auto;padding:20px 16px 60px}
.crumb{font-size:13px;color:var(--mute);margin-bottom:18px;display:flex;gap:7px;align-items:center;flex-wrap:wrap}
.crumb a:hover{color:var(--pc)}
.crumb .sep{opacity:.5}
.grid{display:grid;grid-template-columns:1fr;gap:18px}
@media(min-width:920px){.grid{grid-template-columns:1fr 300px}}
.col-main{min-width:0;display:flex;flex-direction:column;gap:16px}
/* Hero */
.hero{background:var(--surf);border:1px solid var(--border);border-radius:var(--r);padding:22px;display:flex;gap:20px;align-items:center;flex-wrap:wrap}
.hero-txt{flex:1;min-width:220px}
.hero h1{font-size:23px;font-weight:800;margin-bottom:6px}
.hero .sub{font-size:14px;color:var(--mute);margin-bottom:14px}
.hero .desc{font-size:14px;color:#444;margin-bottom:16px}
.hero-img{width:200px;max-width:38vw;aspect-ratio:16/10;border-radius:12px;object-fit:cover;background:#f1f1f6;flex-shrink:0}
.pbar{height:8px;border-radius:6px;background:#eceef3;overflow:hidden;max-width:420px}
.pbar>i{display:block;height:100%;background:var(--pc);width:<?= (int)$progress_pct ?>%;border-radius:6px;transition:width .4s}
.pmeta{font-size:12px;color:var(--mute);margin-top:7px}
/* Fortsetzen */
.cont{background:var(--surf);border:1px solid var(--border);border-radius:var(--r);padding:14px;display:flex;gap:14px;align-items:center;flex-wrap:wrap}
.cont-thumb{width:120px;aspect-ratio:16/10;border-radius:10px;object-fit:cover;background:#eef;flex-shrink:0;display:grid;place-items:center;font-size:26px;color:#aab}
.cont-mid{flex:1;min-width:160px}
.cont-kicker{font-size:11px;letter-spacing:.06em;text-transform:uppercase;color:var(--mute);font-weight:700}
.cont-title{font-size:16px;font-weight:700;margin:2px 0}
.cont-sub{font-size:13px;color:var(--mute)}
.btn{background:var(--pc);color:#fff;border:none;font-weight:700;font-size:14px;padding:11px 20px;border-radius:10px;cursor:pointer;white-space:nowrap;display:inline-flex;align-items:center;gap:6px}
.btn:hover{filter:brightness(.94)}
/* Module */
.sec-h{font-size:15px;font-weight:800;margin:6px 2px 2px}
.mod{background:var(--surf);border:1px solid var(--border);border-radius:var(--r);padding:14px;display:flex;gap:14px;align-items:center;flex-wrap:wrap;transition:box-shadow .15s,transform .15s}
.mod.un:hover{box-shadow:0 6px 22px rgba(20,20,40,.07);transform:translateY(-1px)}
.mod.locked{opacity:.6}
.mod-thumb{width:108px;aspect-ratio:16/10;border-radius:10px;object-fit:cover;background:#eef;flex-shrink:0;display:grid;place-items:center;font-size:22px;color:#aab}
.mod-mid{flex:1;min-width:180px}
.mod-title{font-weight:700;font-size:15.5px;margin-bottom:3px}
.mod-title a{color:var(--pc)}
.mod-desc{font-size:13.5px;color:#555;margin-bottom:7px;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.mod-meta{font-size:12px;color:var(--mute);display:flex;gap:6px;align-items:center;flex-wrap:wrap}
.lockpill{font-size:11px;background:#f1f1f6;color:#888;border-radius:20px;padding:2px 9px}
/* Sidebar */
.side{display:flex;flex-direction:column;gap:16px}
@media(min-width:920px){.side{position:sticky;top:18px;align-self:start}}
.card{background:var(--surf);border:1px solid var(--border);border-radius:var(--r);padding:18px}
.coach-top{display:flex;gap:12px;align-items:center;margin-bottom:12px}
.coach-av{width:54px;height:54px;border-radius:50%;object-fit:cover;background:#eef;flex-shrink:0}
.coach-name{font-weight:800;font-size:15px}
.coach-tag{font-size:12.5px;color:var(--mute)}
.coach-bio{font-size:13px;color:#555;line-height:1.6}
.sup-h{font-weight:800;font-size:15px;margin-bottom:4px}
.sup-sh{font-size:12px;color:var(--mute);margin-bottom:10px}
.sup-b{font-size:13px;color:#555;line-height:1.6;margin-bottom:10px}
.sup-b:last-child{margin-bottom:0}
.foot{text-align:center;color:var(--mute);font-size:12px;padding:28px 0 6px}
.foot a{color:var(--pc)}
.topbar{max-width:1120px;margin:0 auto;padding:14px 16px 0;display:flex;justify-content:space-between;align-items:center}
.brand{font-weight:800;color:var(--pc);font-size:18px}
.logout{font-size:13px;color:var(--mute)}
.logout:hover{color:var(--ink)}
</style>
</head>
<body>
<div class="topbar">
  <a class="brand" href="/mitglied/kurse">glulando</a>
  <span style="margin-left:auto;display:flex;gap:16px;align-items:center">
    <a href="/mitglied/todos" style="font-size:13px;color:var(--mute)">Meine To-Dos</a>
    <a class="logout" href="/mitglied/logout">Abmelden</a>
  </span>
</div>
<div class="wrap">
  <nav class="crumb">
    <a href="/mitglied/kurse">Meine Kurse</a>
    <span class="sep">/</span>
    <span><?= uesc($course->title) ?></span>
  </nav>

  <div class="grid">
    <div class="col-main">
      <!-- Hero -->
      <section class="hero">
        <div class="hero-txt">
          <h1><?= uesc($course->title) ?></h1>
          <div class="sub"><?= (int)$done_lessons ?> von <?= (int)$total_lessons ?> Lektionen abgeschlossen</div>
          <?php if (!empty($course->description)): ?>
            <div class="desc"><?= uesc(mb_strimwidth((string)$course->description, 0, 180, '…')) ?></div>
          <?php endif; ?>
          <div class="pbar"><i></i></div>
          <div class="pmeta"><?= (int)$progress_pct ?>% geschafft</div>
        </div>
        <?php if (!empty($course->thumbnail_url)): ?>
          <img class="hero-img" src="<?= uesc($course->thumbnail_url) ?>" alt="" onerror="this.style.display='none'">
        <?php endif; ?>
      </section>

      <!-- Fortsetzen -->
      <?php if ($next_lesson): ?>
      <a class="cont" href="<?= uesc($nextUrl) ?>">
        <?php if (!empty($next_lesson->thumbnail_url)): ?>
          <img class="cont-thumb" src="<?= uesc($next_lesson->thumbnail_url) ?>" alt="" style="object-fit:cover">
        <?php else: ?>
          <div class="cont-thumb">&#9654;</div>
        <?php endif; ?>
        <div class="cont-mid">
          <div class="cont-kicker"><?= (int)$progress_pct > 0 ? 'Jetzt weiterlernen' : 'Jetzt starten' ?></div>
          <div class="cont-title"><?= uesc($next_lesson->title) ?></div>
          <div class="cont-sub"><?= uesc($next_lesson->module_title ?? '') ?></div>
        </div>
        <span class="btn"><?= (int)$progress_pct > 0 ? 'Fortsetzen' : 'Starten' ?> &rsaquo;</span>
      </a>
      <?php endif; ?>

      <!-- Module -->
      <div class="sec-h">Module</div>
      <?php foreach ($modules as $m): ?>
        <?php
          $unlocked = !empty($m->unlocked);
          $modUrl = '/mitglied/kurs/' . rawurlencode($course->slug) . '/lernen';
          // erste Lektion des Moduls als Sprungziel
          if ($unlocked && !empty($m->lessons)) {
              $first = $m->lessons[0];
              $modUrl .= '/' . (int)$first->id;
          }
        ?>
        <?php if ($unlocked): ?>
        <a class="mod un" href="<?= uesc($modUrl) ?>">
        <?php else: ?>
        <div class="mod locked">
        <?php endif; ?>
          <?php if (!empty($m->lessons[0]->thumbnail_url ?? '')): ?>
            <img class="mod-thumb" src="<?= uesc($m->lessons[0]->thumbnail_url) ?>" alt="" style="object-fit:cover">
          <?php else: ?>
            <div class="mod-thumb">&#128230;</div>
          <?php endif; ?>
          <div class="mod-mid">
            <div class="mod-title"><?= uesc($m->title) ?></div>
            <?php if (!empty($m->description)): ?>
              <div class="mod-desc"><?= uesc($m->description) ?></div>
            <?php endif; ?>
            <div class="mod-meta">
              <span><?= (int)$m->lesson_total ?> Lektion<?= (int)$m->lesson_total === 1 ? '' : 'en' ?></span>
              <?php if ((int)$m->duration_min > 0): ?><span>·</span><span><?= (int)$m->duration_min ?> Min</span><?php endif; ?>
              <?php if (!$unlocked): ?><span class="lockpill">🔒 gesperrt</span><?php endif; ?>
            </div>
          </div>
          <?= ring((int)$m->progress_pct, $pc) ?>
        <?php if ($unlocked): ?></a><?php else: ?></div><?php endif; ?>
      <?php endforeach; ?>
    </div>

    <!-- Sidebar -->
    <aside class="side">
      <?php if (!empty($coach->visible) && !empty($coach->name)): ?>
      <div class="card">
        <div class="coach-top">
          <?php if (!empty($coach->avatar)): ?>
            <img class="coach-av" src="<?= uesc($coach->avatar) ?>" alt="" onerror="this.style.display='none'">
          <?php endif; ?>
          <div>
            <div class="coach-name"><?= uesc($coach->name) ?></div>
            <?php if (!empty($coach->headline)): ?><div class="coach-tag"><?= uesc($coach->headline) ?></div><?php endif; ?>
          </div>
        </div>
        <?php if (!empty($coach->bio)): ?>
          <div class="coach-bio"><?= uesc(mb_strimwidth((string)$coach->bio, 0, 320, '…')) ?></div>
        <?php endif; ?>
      </div>
      <?php endif; ?>

      <div class="card">
        <div class="sup-h">Sprechstunden &amp; Support</div>
        <div class="sup-sh">Wir helfen dir weiter</div>
        <div class="sup-b">Fragen zum Kurs? In unserer kostenlosen KI-Community bekommst du jederzeit Antworten — rund um die Uhr durch deinen KI-Coach und im Austausch mit anderen.</div>
        <a class="btn" href="https://community.glulando.de" style="width:100%;justify-content:center">Zur Community</a>
      </div>
    </aside>
  </div>

  <footer class="foot">L&auml;uft auf <a href="https://glulando.de/">Glulando</a></footer>
</div>
</body>
</html>
