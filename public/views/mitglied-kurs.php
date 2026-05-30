<?php
/**
 * glulando.de — Mitgliederbereich: Kurs-Player (SSR) v1.0
 * Erwartet im Scope: $course, $modules (je ->lessons[]), $progress_pct
 * Fortschritt-Speichern via POST /mitglied/lektion/{id}/complete (Cookie-JWT).
 */
function mkesc(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/** Erkennt Embed-Typ und liefert HTML fuer den Player-Slot. */
function mk_player_html(?string $url): string {
    $url = trim((string)$url);
    if ($url === '') return '<div class="novid">Kein Video hinterlegt.</div>';
    $u = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
    // YouTube
    if (preg_match('#(?:youtube\.com/watch\?v=|youtu\.be/|youtube\.com/embed/)([a-zA-Z0-9_\-]{6,})#i', $url, $m)) {
        $id = htmlspecialchars($m[1], ENT_QUOTES, 'UTF-8');
        return '<iframe src="https://www.youtube.com/embed/' . $id . '" allow="accelerometer;autoplay;clipboard-write;encrypted-media;gyroscope;picture-in-picture" allowfullscreen loading="lazy"></iframe>';
    }
    // Vimeo
    if (preg_match('#vimeo\.com/(?:video/)?([0-9]+)#i', $url, $m)) {
        $id = htmlspecialchars($m[1], ENT_QUOTES, 'UTF-8');
        return '<iframe src="https://player.vimeo.com/video/' . $id . '" allow="autoplay;fullscreen;picture-in-picture" allowfullscreen loading="lazy"></iframe>';
    }
    // Bunny / iframe.mediadelivery / generischer Embed
    if (stripos($url, 'iframe') !== false || stripos($url, 'b-cdn.net') !== false || stripos($url, 'mediadelivery') !== false || stripos($url, '/embed/') !== false) {
        return '<iframe src="' . $u . '" allow="accelerometer;autoplay;encrypted-media;gyroscope;picture-in-picture" allowfullscreen loading="lazy"></iframe>';
    }
    // Direkte Videodatei
    if (preg_match('#\.(mp4|webm|mov|m4v)(\?.*)?$#i', $url)) {
        return '<video src="' . $u . '" controls playsinline preload="metadata"></video>';
    }
    // Fallback: iframe
    return '<iframe src="' . $u . '" allowfullscreen loading="lazy"></iframe>';
}

// Erste freigeschaltete, nicht abgeschlossene Lektion als Startlektion
$startLesson = null;
foreach ($modules as $m) {
    foreach ($m->lessons as $l) {
        if ($l->unlocked && !$l->completed) { $startLesson = $l; break 2; }
    }
}
if (!$startLesson) {
    foreach ($modules as $m) { foreach ($m->lessons as $l) { if ($l->unlocked) { $startLesson = $l; break 2; } } }
}
$pct = (int)($progress_pct ?? 0);
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= mkesc($course->title) ?> | Glulando</title>
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#4f46e5">
<style>
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box}
:root{--pc:#4f46e5;--ink:#15151a;--mute:#666;--border:#ececea;--bg:#fafaf7;--surf:#fff;--r:12px}
body{font-family:-apple-system,BlinkMacSystemFont,'Inter','Segoe UI',Roboto,sans-serif;background:var(--bg);color:var(--ink);line-height:1.6}
a{color:inherit;text-decoration:none}
.top{position:sticky;top:0;z-index:20;background:rgba(255,255,255,.95);backdrop-filter:blur(12px);border-bottom:1px solid var(--border)}
.top-in{max-width:1100px;margin:0 auto;padding:11px 16px;display:flex;align-items:center;gap:12px}
.back{font-size:14px;color:var(--mute);white-space:nowrap}
.ctitle{font-weight:800;font-size:15px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.pwrap{margin-left:auto;display:flex;align-items:center;gap:8px;min-width:120px}
.pbar{width:90px;height:7px;border-radius:5px;background:#eef0f4;overflow:hidden}
.pbar>i{display:block;height:100%;background:var(--pc);width:<?= $pct ?>%}
.ppct{font-size:12px;color:var(--mute);white-space:nowrap}
.layout{max-width:1100px;margin:0 auto;padding:16px;display:grid;grid-template-columns:1fr;gap:16px}
@media(min-width:860px){.layout{grid-template-columns:1fr 320px}}
.stage{min-width:0}
.video{position:relative;width:100%;aspect-ratio:16/9;background:#000;border-radius:var(--r);overflow:hidden}
.video iframe,.video video{position:absolute;inset:0;width:100%;height:100%;border:0;display:block}
.novid{position:absolute;inset:0;display:grid;place-items:center;color:#9aa;font-size:14px}
.lt{font-weight:800;font-size:19px;margin:16px 0 6px}
.ld{font-size:15px;color:#444;white-space:pre-wrap}
.donebar{margin-top:16px;display:flex;align-items:center;gap:12px;flex-wrap:wrap}
.btn{background:var(--pc);color:#fff;border:none;font-weight:700;font-size:15px;padding:12px 20px;border-radius:10px;cursor:pointer}
.btn:hover{background:#4338ca}
.btn.done{background:#16a34a}
.btn:disabled{opacity:.6;cursor:default}
.side{background:var(--surf);border:1px solid var(--border);border-radius:var(--r);padding:8px;align-self:start}
@media(min-width:860px){.side{position:sticky;top:70px;max-height:calc(100vh - 90px);overflow:auto}}
.mod{margin-bottom:6px}
.mod>summary{font-weight:700;font-size:14.5px;padding:11px 12px;cursor:pointer;border-radius:9px;list-style:none;display:flex;align-items:center;gap:8px}
.mod>summary::-webkit-details-marker{display:none}
.mod>summary:hover{background:#f6f6f4}
.mod .lock{font-size:12px;color:var(--mute);font-weight:500;margin-left:auto}
.les{display:flex;align-items:center;gap:9px;padding:10px 12px;border-radius:9px;cursor:pointer;font-size:14px;color:#333}
.les:hover{background:#f6f6f4}
.les.active{background:color-mix(in srgb,var(--pc) 12%,#fff);color:var(--pc);font-weight:600}
.les.locked{color:#b0b0b0;cursor:not-allowed}
.les .ic{width:20px;height:20px;border-radius:50%;border:2px solid #d4d4d4;flex-shrink:0;display:grid;place-items:center;font-size:12px}
.les.ok .ic{background:#16a34a;border-color:#16a34a;color:#fff}
.les.locked .ic{border-color:#e0e0e0}
.foot{text-align:center;color:var(--mute);font-size:12px;padding:18px 0 30px}
.foot a{color:var(--pc)}
</style>
</head>
<body>
<header class="top">
  <div class="top-in">
    <a class="back" href="/mitglied/kurse">&larr; Kurse</a>
    <span class="ctitle"><?= mkesc($course->title) ?></span>
    <div class="pwrap"><div class="pbar"><i id="pbar"></i></div><span class="ppct" id="ppct"><?= $pct ?>%</span></div>
  </div>
</header>

<main class="layout">
  <section class="stage">
    <div class="video" id="videoSlot"><?= $startLesson ? mk_player_html($startLesson->video_url) : '<div class="novid">Keine freigeschaltete Lektion.</div>' ?></div>
    <h1 class="lt" id="lessonTitle"><?= $startLesson ? mkesc($startLesson->title) : 'Kurs' ?></h1>
    <div class="ld" id="lessonDesc"><?= $startLesson ? mkesc($startLesson->description) : '' ?></div>
    <?php if ($startLesson): ?>
    <div class="donebar">
      <button class="btn<?= $startLesson->completed ? ' done' : '' ?>" id="doneBtn" data-id="<?= (int)$startLesson->id ?>" data-done="<?= $startLesson->completed ? '1' : '0' ?>">
        <?= $startLesson->completed ? '&#10003; Abgeschlossen' : 'Als erledigt markieren' ?>
      </button>
    </div>
    <?php endif; ?>
  </section>

  <aside class="side">
    <?php foreach ($modules as $mi => $m): ?>
      <details class="mod" <?= $mi === 0 ? 'open' : '' ?>>
        <summary><?= mkesc($m->title) ?><?php if (!$m->unlocked): ?><span class="lock">&#128274; gesperrt</span><?php endif; ?></summary>
        <?php foreach ($m->lessons as $l): ?>
          <?php
            $cls = 'les';
            if (!$l->unlocked) $cls .= ' locked';
            if ($l->completed) $cls .= ' ok';
            if ($startLesson && (int)$l->id === (int)$startLesson->id) $cls .= ' active';
          ?>
          <div class="<?= $cls ?>"
               data-id="<?= (int)$l->id ?>"
               data-url="<?= mkesc($l->video_url) ?>"
               data-title="<?= mkesc($l->title) ?>"
               data-desc="<?= mkesc($l->description) ?>"
               data-unlocked="<?= $l->unlocked ? '1' : '0' ?>"
               data-done="<?= $l->completed ? '1' : '0' ?>">
            <span class="ic"><?= $l->completed ? '&#10003;' : ($l->unlocked ? '' : '&#128274;') ?></span>
            <span><?= mkesc($l->title) ?></span>
          </div>
        <?php endforeach; ?>
      </details>
    <?php endforeach; ?>
  </aside>
</main>
<footer class="foot">L&auml;uft auf <a href="https://glulando.de/">Glulando</a></footer>

<script>
(function(){
  var slot=document.getElementById('videoSlot');
  var elTitle=document.getElementById('lessonTitle');
  var elDesc=document.getElementById('lessonDesc');
  var doneBtn=document.getElementById('doneBtn');
  var pbar=document.getElementById('pbar');
  var ppct=document.getElementById('ppct');

  function buildPlayer(url){
    url=(url||'').trim();
    if(!url){slot.innerHTML='<div class="novid">Kein Video hinterlegt.</div>';return;}
    var yt=url.match(/(?:youtube\.com\/watch\?v=|youtu\.be\/|youtube\.com\/embed\/)([a-zA-Z0-9_\-]{6,})/i);
    var vm=url.match(/vimeo\.com\/(?:video\/)?([0-9]+)/i);
    var html;
    if(yt){html='<iframe src="https://www.youtube.com/embed/'+yt[1]+'" allow="accelerometer;autoplay;clipboard-write;encrypted-media;gyroscope;picture-in-picture" allowfullscreen></iframe>';}
    else if(vm){html='<iframe src="https://player.vimeo.com/video/'+vm[1]+'" allow="autoplay;fullscreen;picture-in-picture" allowfullscreen></iframe>';}
    else if(/iframe|b-cdn\.net|mediadelivery|\/embed\//i.test(url)){html='<iframe src="'+url+'" allow="accelerometer;autoplay;encrypted-media;gyroscope;picture-in-picture" allowfullscreen></iframe>';}
    else if(/\.(mp4|webm|mov|m4v)(\?.*)?$/i.test(url)){html='<video src="'+url+'" controls playsinline preload="metadata"></video>';}
    else{html='<iframe src="'+url+'" allowfullscreen></iframe>';}
    slot.innerHTML=html;
  }

  function selectLesson(el){
    if(el.getAttribute('data-unlocked')!=='1')return;
    document.querySelectorAll('.les.active').forEach(function(n){n.classList.remove('active');});
    el.classList.add('active');
    buildPlayer(el.getAttribute('data-url'));
    elTitle.textContent=el.getAttribute('data-title')||'';
    elDesc.textContent=el.getAttribute('data-desc')||'';
    if(doneBtn){
      var done=el.getAttribute('data-done')==='1';
      doneBtn.setAttribute('data-id',el.getAttribute('data-id'));
      doneBtn.setAttribute('data-done',done?'1':'0');
      doneBtn.classList.toggle('done',done);
      doneBtn.innerHTML=done?'&#10003; Abgeschlossen':'Als erledigt markieren';
    }
    window.scrollTo({top:0,behavior:'smooth'});
  }

  document.querySelectorAll('.les').forEach(function(el){
    el.addEventListener('click',function(){selectLesson(el);});
  });

  if(doneBtn){
    doneBtn.addEventListener('click',function(){
      var id=doneBtn.getAttribute('data-id');
      var nowDone=doneBtn.getAttribute('data-done')!=='1';
      doneBtn.disabled=true;
      fetch('/mitglied/lektion/'+id+'/complete',{
        method:'POST',headers:{'Content-Type':'application/json'},
        body:JSON.stringify({completed:nowDone?1:0})
      }).then(function(r){return r.json();}).then(function(d){
        doneBtn.disabled=false;
        if(!d||!d.ok)return;
        doneBtn.setAttribute('data-done',d.completed?'1':'0');
        doneBtn.classList.toggle('done',d.completed);
        doneBtn.innerHTML=d.completed?'&#10003; Abgeschlossen':'Als erledigt markieren';
        var active=document.querySelector('.les.active');
        if(active){
          active.setAttribute('data-done',d.completed?'1':'0');
          active.classList.toggle('ok',d.completed);
          var ic=active.querySelector('.ic');
          if(ic)ic.innerHTML=d.completed?'&#10003;':'';
        }
        if(typeof d.progress_pct==='number'){pbar.style.width=d.progress_pct+'%';ppct.textContent=d.progress_pct+'%';}
      }).catch(function(){doneBtn.disabled=false;});
    });
  }
})();
</script>
</body>
</html>
