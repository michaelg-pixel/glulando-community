<?php
/**
 * glulando.de — Mitgliederbereich: Kurs-Player (SSR) v2.3
 * Erwartet im Scope: $course, $modules (je ->lessons[]), $progress_pct,
 *   $coach, $start_lesson_id (?int).
 * Fortschritt-Speichern via POST /mitglied/lektion/{id}/complete (Cookie-JWT).
 *
 * v2.3 (26.06.2026): Hintergrund wieder weiss (Pastell-Gradient entfernt).
 * v2.2 (26.06.2026): + Vorausgefuelltes To-Do zur Lektion. Button "&#128203;
 *   To-Do zu dieser Lektion" legt per POST /mitglied/todos ein mit der aktiven
 *   Lektion verknuepftes To-Do an (Titel "Umsetzen: {Lektionstitel}",
 *   course_id + lesson_id) und springt nach /mitglied/todos?new={id}. Backend
 *   ist idempotent (ein To-Do je Lektion). Button folgt dem Lektionswechsel.
 *   Breadcrumb-Link + Sidebar-Karte bleiben reine Navigation zum Board.
 * v2.1: + Sprung zum To-Do-Board (Button + Breadcrumb-Dauerlink).
 * v2.0: Redesign passend zur Kurs-Uebersicht (Pastell-Gradient, Hero,
 *   Lektionsliste mit Thumbnails/Dauer/Haekchen, Coach-Sidebar rechts).
 */
function mkesc(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/** Sekunden -> "M:SS" bzw. "MM:SS". */
function mkdur(?int $sec): string {
    $sec = (int)$sec; if ($sec <= 0) return '';
    $m = intdiv($sec, 60); $s = $sec % 60;
    return $m . ':' . str_pad((string)$s, 2, '0', STR_PAD_LEFT);
}

/** Erkennt Embed-Typ und liefert HTML fuer den Player-Slot. */
function mk_player_html(?string $url): string {
    $url = trim((string)$url);
    if ($url === '') return '<div class="novid">Kein Video hinterlegt.</div>';
    $u = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
    if (preg_match('#(?:youtube\.com/watch\?v=|youtu\.be/|youtube\.com/embed/)([a-zA-Z0-9_\-]{6,})#i', $url, $m)) {
        $id = htmlspecialchars($m[1], ENT_QUOTES, 'UTF-8');
        return '<iframe src="https://www.youtube.com/embed/' . $id . '" allow="accelerometer;autoplay;clipboard-write;encrypted-media;gyroscope;picture-in-picture" allowfullscreen loading="lazy"></iframe>';
    }
    if (preg_match('#vimeo\.com/(?:video/)?([0-9]+)#i', $url, $m)) {
        $id = htmlspecialchars($m[1], ENT_QUOTES, 'UTF-8');
        return '<iframe src="https://player.vimeo.com/video/' . $id . '" allow="autoplay;fullscreen;picture-in-picture" allowfullscreen loading="lazy"></iframe>';
    }
    if (stripos($url, 'iframe') !== false || stripos($url, 'b-cdn.net') !== false || stripos($url, 'mediadelivery') !== false || stripos($url, '/embed/') !== false) {
        return '<iframe src="' . $u . '" allow="accelerometer;autoplay;encrypted-media;gyroscope;picture-in-picture" allowfullscreen loading="lazy"></iframe>';
    }
    if (preg_match('#\.(mp4|webm|mov|m4v)(\?.*)?$#i', $url)) {
        return '<video src="' . $u . '" controls playsinline preload="metadata"></video>';
    }
    return '<iframe src="' . $u . '" allowfullscreen loading="lazy"></iframe>';
}

// Startlektion bestimmen: explizit per $start_lesson_id, sonst erste freie+offene
$startId = isset($start_lesson_id) ? (int)$start_lesson_id : 0;
$startLesson = null;
if ($startId > 0) {
    foreach ($modules as $m) { foreach ($m->lessons as $l) {
        if ((int)$l->id === $startId && $l->unlocked) { $startLesson = $l; break 2; }
    } }
}
if (!$startLesson) {
    foreach ($modules as $m) { foreach ($m->lessons as $l) {
        if ($l->unlocked && !$l->completed) { $startLesson = $l; break 2; }
    } }
}
if (!$startLesson) {
    foreach ($modules as $m) { foreach ($m->lessons as $l) { if ($l->unlocked) { $startLesson = $l; break 2; } } }
}
$pct = (int)($progress_pct ?? 0);
$pc  = $coach->color ?? '#4f46e5';
$courseId = (int)($course->id ?? 0);
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= mkesc($course->title) ?> | Glulando</title>
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#ffffff">
<style>
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box}
:root{--pc:<?= mkesc($pc) ?>;--ink:#15151a;--mute:#6b7280;--border:#ececf2;--surf:#fff;--r:16px}
body{font-family:-apple-system,BlinkMacSystemFont,'Inter','Segoe UI',Roboto,sans-serif;color:var(--ink);line-height:1.55;
  background:#fff;min-height:100vh}
a{color:inherit;text-decoration:none}
.topbar{max-width:1120px;margin:0 auto;padding:14px 16px 0;display:flex;justify-content:space-between;align-items:center}
.brand{font-weight:800;color:var(--pc);font-size:18px}
.logout{font-size:13px;color:var(--mute)}.logout:hover{color:var(--ink)}
.wrap{max-width:1120px;margin:0 auto;padding:14px 16px 60px}
.crumb{font-size:13px;color:var(--mute);margin-bottom:16px;display:flex;gap:7px;align-items:center;flex-wrap:wrap}
.crumb a:hover{color:var(--pc)}.crumb .sep{opacity:.5}
.crumb .todo-link{margin-left:auto;color:var(--pc);font-weight:700}
.crumb .todo-link:hover{text-decoration:underline}
.grid{display:grid;grid-template-columns:1fr;gap:18px}
@media(min-width:920px){.grid{grid-template-columns:1fr 300px}}
.col-main{min-width:0;display:flex;flex-direction:column;gap:16px}
/* Video */
.video{position:relative;width:100%;aspect-ratio:16/9;background:#000;border-radius:var(--r);overflow:hidden}
.video iframe,.video video{position:absolute;inset:0;width:100%;height:100%;border:0;display:block}
.novid{position:absolute;inset:0;display:grid;place-items:center;color:#9aa;font-size:14px}
/* Lektion-Kopf */
.lhead{background:var(--surf);border:1px solid var(--border);border-radius:var(--r);padding:18px}
.lt{font-weight:800;font-size:20px;margin-bottom:6px}
.ld{font-size:14.5px;color:#444;white-space:pre-wrap}
.donebar{margin-top:14px;display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.btn{background:var(--pc);color:#fff;border:none;font-weight:700;font-size:14px;padding:11px 20px;border-radius:10px;cursor:pointer}
.btn:hover{filter:brightness(.94)}.btn.done{background:#16a34a}.btn:disabled{opacity:.6;cursor:default}
.btn-ghost{background:#f4f4f8;color:var(--ink);border:1px solid var(--border);font-weight:700;font-size:14px;padding:11px 18px;border-radius:10px;cursor:pointer;display:inline-flex;align-items:center;gap:7px;text-decoration:none}
.btn-ghost:hover{background:#ececf4;border-color:#dcdce6}
.btn-ghost:disabled{opacity:.6;cursor:default}
/* Lektionsliste */
.lessbox{background:var(--surf);border:1px solid var(--border);border-radius:var(--r);padding:8px}
.modh{font-weight:800;font-size:13px;color:var(--mute);text-transform:uppercase;letter-spacing:.04em;padding:12px 12px 6px}
.modh .lock{font-weight:600;text-transform:none;letter-spacing:0;margin-left:8px;color:#aaa}
.les{display:flex;align-items:center;gap:12px;padding:10px;border-radius:12px;cursor:pointer}
.les:hover{background:#f6f6fb}
.les.active{background:color-mix(in srgb,var(--pc) 10%,#fff)}
.les.locked{cursor:not-allowed;opacity:.55}
.les-th{width:84px;aspect-ratio:16/10;border-radius:8px;object-fit:cover;background:#eef;flex-shrink:0;display:grid;place-items:center;font-size:18px;color:#aab;position:relative}
.les-th .dur{position:absolute;right:3px;bottom:3px;background:rgba(0,0,0,.72);color:#fff;font-size:10px;padding:1px 5px;border-radius:5px;font-weight:600}
.les-mid{flex:1;min-width:0}
.les-title{font-size:14.5px;font-weight:600;overflow:hidden;text-overflow:ellipsis;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical}
.les.active .les-title{color:var(--pc)}
.les-ic{width:24px;height:24px;border-radius:50%;border:2px solid #d7d7e0;flex-shrink:0;display:grid;place-items:center;font-size:13px;color:transparent}
.les.ok .les-ic{background:#16a34a;border-color:#16a34a;color:#fff}
.les.locked .les-ic{border-color:#e3e3ea}
/* Sidebar */
.side{display:flex;flex-direction:column;gap:16px}
@media(min-width:920px){.side{position:sticky;top:18px;align-self:start}}
.card{background:var(--surf);border:1px solid var(--border);border-radius:var(--r);padding:18px}
.pwrap{display:flex;align-items:center;gap:12px;margin-bottom:6px}
.pbar{flex:1;height:8px;border-radius:6px;background:#eceef3;overflow:hidden}
.pbar>i{display:block;height:100%;background:var(--pc);width:<?= $pct ?>%;border-radius:6px;transition:width .4s}
.ppct{font-size:13px;color:var(--mute);font-weight:700;white-space:nowrap}
.side-todo{display:flex;align-items:center;gap:8px;font-weight:700;font-size:14px;color:var(--ink)}
.side-todo .ic{width:34px;height:34px;border-radius:9px;background:color-mix(in srgb,var(--pc) 12%,#fff);color:var(--pc);display:grid;place-items:center;font-size:17px;flex-shrink:0}
.side-todo small{display:block;font-weight:500;font-size:12px;color:var(--mute)}
.coach-top{display:flex;gap:12px;align-items:center;margin-bottom:12px}
.coach-av{width:54px;height:54px;border-radius:50%;object-fit:cover;background:#eef;flex-shrink:0}
.coach-name{font-weight:800;font-size:15px}
.coach-tag{font-size:12.5px;color:var(--mute)}
.coach-bio{font-size:13px;color:#555;line-height:1.6}
.foot{text-align:center;color:var(--mute);font-size:12px;padding:28px 0 6px}.foot a{color:var(--pc)}
</style>
</head>
<body>
<div class="topbar">
  <a class="brand" href="/mitglied/kurse">glulando</a>
  <a class="logout" href="/mitglied/logout">Abmelden</a>
</div>
<div class="wrap">
  <nav class="crumb">
    <a href="/mitglied/kurse">Meine Kurse</a>
    <span class="sep">/</span>
    <a href="/mitglied/kurs/<?= rawurlencode($course->slug) ?>"><?= mkesc($course->title) ?></a>
    <span class="sep">/</span>
    <span id="crumbLesson"><?= $startLesson ? mkesc($startLesson->title) : 'Lektion' ?></span>
    <a class="todo-link" href="/mitglied/todos">&#128203; Meine To-Dos</a>
  </nav>

  <div class="grid">
    <div class="col-main">
      <div class="video" id="videoSlot"><?= $startLesson ? mk_player_html($startLesson->video_url) : '<div class="novid">Keine freigeschaltete Lektion.</div>' ?></div>

      <div class="lhead">
        <h1 class="lt" id="lessonTitle"><?= $startLesson ? mkesc($startLesson->title) : 'Kurs' ?></h1>
        <div class="ld" id="lessonDesc"><?= $startLesson ? mkesc($startLesson->description) : '' ?></div>
        <div class="donebar">
          <?php if ($startLesson): ?>
          <button class="btn<?= $startLesson->completed ? ' done' : '' ?>" id="doneBtn" data-id="<?= (int)$startLesson->id ?>" data-done="<?= $startLesson->completed ? '1' : '0' ?>">
            <?= $startLesson->completed ? '&#10003; Abgeschlossen' : 'Als erledigt markieren' ?>
          </button>
          <button class="btn-ghost" id="todoBtn" data-lesson="<?= (int)$startLesson->id ?>" data-title="<?= mkesc($startLesson->title) ?>">&#128203; To-Do zu dieser Lektion</button>
          <?php else: ?>
          <a class="btn-ghost" href="/mitglied/todos">&#128203; Zu meinen To-Dos</a>
          <?php endif; ?>
        </div>
      </div>

      <!-- Lektionsliste -->
      <div class="lessbox">
        <?php foreach ($modules as $m): ?>
          <div class="modh"><?= mkesc($m->title) ?><?php if (!$m->unlocked): ?><span class="lock">&#128274; gesperrt</span><?php endif; ?></div>
          <?php foreach ($m->lessons as $l): ?>
            <?php
              $cls = 'les';
              if (!$l->unlocked) $cls .= ' locked';
              if ($l->completed) $cls .= ' ok';
              if ($startLesson && (int)$l->id === (int)$startLesson->id) $cls .= ' active';
              $dur = mkdur((int)($l->duration_seconds ?? 0));
            ?>
            <div class="<?= $cls ?>"
                 data-id="<?= (int)$l->id ?>"
                 data-url="<?= mkesc($l->video_url) ?>"
                 data-title="<?= mkesc($l->title) ?>"
                 data-desc="<?= mkesc($l->description) ?>"
                 data-unlocked="<?= $l->unlocked ? '1' : '0' ?>"
                 data-done="<?= $l->completed ? '1' : '0' ?>">
              <div class="les-th">
                <?php if (!empty($l->thumbnail_url)): ?>
                  <img src="<?= mkesc($l->thumbnail_url) ?>" alt="" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;border-radius:8px">
                <?php else: ?>&#9654;<?php endif; ?>
                <?php if ($dur !== ''): ?><span class="dur"><?= $dur ?></span><?php endif; ?>
              </div>
              <div class="les-mid"><div class="les-title"><?= mkesc($l->title) ?></div></div>
              <span class="les-ic"><?= $l->completed ? '&#10003;' : ($l->unlocked ? '' : '&#128274;') ?></span>
            </div>
          <?php endforeach; ?>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Sidebar -->
    <aside class="side">
      <div class="card">
        <div class="pwrap"><div class="pbar"><i id="pbar"></i></div><span class="ppct" id="ppct"><?= $pct ?>%</span></div>
        <div style="font-size:12px;color:var(--mute)">Dein Kursfortschritt</div>
      </div>
      <a class="card side-todo" href="/mitglied/todos">
        <span class="ic">&#128203;</span>
        <span>Meine To-Dos<small>Notizen &amp; Aufgaben zum Kurs</small></span>
      </a>
      <?php if (!empty($coach->visible) && !empty($coach->name)): ?>
      <div class="card">
        <div class="coach-top">
          <?php if (!empty($coach->avatar)): ?>
            <img class="coach-av" src="<?= mkesc($coach->avatar) ?>" alt="" onerror="this.style.display='none'">
          <?php endif; ?>
          <div>
            <div class="coach-name"><?= mkesc($coach->name) ?></div>
            <?php if (!empty($coach->headline)): ?><div class="coach-tag"><?= mkesc($coach->headline) ?></div><?php endif; ?>
          </div>
        </div>
        <?php if (!empty($coach->bio)): ?>
          <div class="coach-bio"><?= mkesc(mb_strimwidth((string)$coach->bio, 0, 280, '…')) ?></div>
        <?php endif; ?>
      </div>
      <?php endif; ?>
    </aside>
  </div>

  <footer class="foot">L&auml;uft auf <a href="https://glulando.de/">Glulando</a></footer>
</div>

<script>
(function(){
  var COURSE_ID=<?= $courseId ?>;
  var slot=document.getElementById('videoSlot');
  var elTitle=document.getElementById('lessonTitle');
  var elDesc=document.getElementById('lessonDesc');
  var elCrumb=document.getElementById('crumbLesson');
  var doneBtn=document.getElementById('doneBtn');
  var todoBtn=document.getElementById('todoBtn');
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
    var t=el.getAttribute('data-title')||'';
    elTitle.textContent=t;
    elDesc.textContent=el.getAttribute('data-desc')||'';
    if(elCrumb)elCrumb.textContent=t;
    if(doneBtn){
      var done=el.getAttribute('data-done')==='1';
      doneBtn.setAttribute('data-id',el.getAttribute('data-id'));
      doneBtn.setAttribute('data-done',done?'1':'0');
      doneBtn.classList.toggle('done',done);
      doneBtn.innerHTML=done?'&#10003; Abgeschlossen':'Als erledigt markieren';
    }
    // v2.2: To-Do-Button folgt der aktiven Lektion.
    if(todoBtn){
      todoBtn.setAttribute('data-lesson',el.getAttribute('data-id'));
      todoBtn.setAttribute('data-title',t);
      todoBtn.disabled=false;
      todoBtn.innerHTML='\ud83d\udccb To-Do zu dieser Lektion';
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
          var ic=active.querySelector('.les-ic');
          if(ic)ic.innerHTML=d.completed?'&#10003;':'';
        }
        if(typeof d.progress_pct==='number'){pbar.style.width=d.progress_pct+'%';ppct.textContent=d.progress_pct+'%';}
      }).catch(function(){doneBtn.disabled=false;});
    });
  }

  // v2.2: To-Do zur aktuellen Lektion anlegen (idempotent im Backend) -> Board.
  if(todoBtn){
    todoBtn.addEventListener('click',function(){
      var lessonId=parseInt(todoBtn.getAttribute('data-lesson')||'0',10);
      var lessonTitle=(todoBtn.getAttribute('data-title')||'').trim();
      if(!lessonId||!lessonTitle){location.href='/mitglied/todos';return;}
      todoBtn.disabled=true;
      todoBtn.innerHTML='\ud83d\udccb Wird angelegt\u2026';
      fetch('/mitglied/todos',{
        method:'POST',headers:{'Content-Type':'application/json'},
        body:JSON.stringify({title:'Umsetzen: '+lessonTitle,course_id:COURSE_ID,lesson_id:lessonId})
      }).then(function(r){return r.json();}).then(function(d){
        if(d&&d.ok&&d.todo&&d.todo.id){
          location.href='/mitglied/todos?new='+d.todo.id;
        }else{
          location.href='/mitglied/todos';
        }
      }).catch(function(){
        todoBtn.disabled=false;
        todoBtn.innerHTML='\ud83d\udccb To-Do zu dieser Lektion';
        location.href='/mitglied/todos';
      });
    });
  }
})();
</script>
</body>
</html>
