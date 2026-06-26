<?php
/**
 * glulando.de — Mitgliederbereich: To-Do-Board (SSR) v1.2
 * Erwartet im Scope: $cols (['offen'=>[],'in_arbeit'=>[],'erledigt'=>[]]), $coach.
 * CRUD via /mitglied/todos (POST) + /mitglied/todos/{id} (PATCH/DELETE).
 *
 * v1.2 (26.06.2026): + ?new={id}-Highlight. Kommt der Nutzer aus einer Lektion
 *      ("To-Do zu dieser Lektion"), wird das frische To-Do hervorgehoben, die
 *      Notiz aufgeklappt + fokussiert und hingescrollt. URL wird bereinigt.
 * v1.1 (26.06.2026): + Notizen pro To-Do (member_todos.note). Aufklappbares
 *      Textarea pro Karte mit Auto-Save (PATCH {note} on blur). + "Zur Lektion"-
 *      Link nutzt course_slug + lesson_id (Bruecke Lektion <-> To-Do).
 * v1.0: Kanban mit 3 Spalten. Desktop: HTML5-Drag&Drop. Mobile: Pfeil-Buttons
 *      (links/rechts) zum Verschieben — DnD auf Touch ist unzuverlaessig.
 */
function tesc(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

$pc = $coach->color ?? '#4f46e5';
$colMeta = [
    'offen'     => 'Offen',
    'in_arbeit' => 'In Arbeit',
    'erledigt'  => 'Erledigt',
];

/** Rendert eine Karte. */
function todoCard(object $t): string {
    $title = tesc($t->title);
    $note  = (string)($t->note ?? '');
    $hasNote = trim($note) !== '';
    $link = '';
    if (!empty($t->course_slug) && !empty($t->course_title)) {
        // v1.1: Zur Lektion springen (course_slug + optional lesson_id).
        $href = '/mitglied/kurs/' . rawurlencode($t->course_slug);
        if (!empty($t->lesson_id)) $href .= '/lernen/' . (int)$t->lesson_id;
        $arrow = !empty($t->lesson_id) ? '&#8599; Zur Lektion' : '&#8617; ' . tesc($t->course_title);
        $link = '<a class="tc-link" href="' . tesc($href) . '">' . $arrow . '</a>';
    }
    // Notiz-Block: Toggle + Textarea (vorbefuellt). Offen, wenn bereits Notiz da.
    $noteBlock =
        '<div class="tc-note' . ($hasNote ? ' open' : '') . '">'
      . '<button class="tc-note-toggle" type="button">&#128221; ' . ($hasNote ? 'Notiz' : 'Notiz hinzuf&uuml;gen') . '</button>'
      . '<textarea class="tc-note-area" placeholder="Deine Notizen&hellip;" maxlength="5000">' . tesc($note) . '</textarea>'
      . '</div>';

    return '<div class="tcard" draggable="true" data-id="' . (int)$t->id . '" data-status="' . tesc($t->status) . '">'
         . '<div class="tc-title">' . $title . '</div>'
         . ($link ? '<div class="tc-meta">' . $link . '</div>' : '')
         . $noteBlock
         . '<div class="tc-actions">'
         . '<button class="tc-mv" data-dir="prev" title="Nach links">&#8592;</button>'
         . '<button class="tc-mv" data-dir="next" title="Nach rechts">&#8594;</button>'
         . '<button class="tc-edit" title="Bearbeiten">&#9998;</button>'
         . '<button class="tc-del" title="L&ouml;schen">&#128465;</button>'
         . '</div></div>';
}
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Meine To-Dos | Glulando</title>
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="<?= tesc($pc) ?>">
<style>
*,*::before,*::after{margin:0;padding:0;box-sizing:border-box}
:root{--pc:<?= tesc($pc) ?>;--ink:#15151a;--mute:#6b7280;--border:#ececf2;--surf:#fff;--r:16px}
body{font-family:-apple-system,BlinkMacSystemFont,'Inter','Segoe UI',Roboto,sans-serif;color:var(--ink);line-height:1.55;
  background:linear-gradient(135deg,#eef2ff 0%,#fdf2f8 45%,#fff7ed 100%);min-height:100vh}
a{color:inherit;text-decoration:none}
.topbar{max-width:1120px;margin:0 auto;padding:14px 16px 0;display:flex;justify-content:space-between;align-items:center}
.brand{font-weight:800;color:var(--pc);font-size:18px}
.logout{font-size:13px;color:var(--mute)}.logout:hover{color:var(--ink)}
.wrap{max-width:1120px;margin:0 auto;padding:18px 16px 60px}
.crumb{font-size:13px;color:var(--mute);margin-bottom:14px}
.crumb a:hover{color:var(--pc)}
.head{display:flex;gap:12px;align-items:center;margin-bottom:6px}
.head-ic{width:40px;height:40px;border-radius:11px;background:var(--pc);color:#fff;display:grid;place-items:center;font-size:20px;flex-shrink:0}
.head h1{font-size:21px;font-weight:800}
.head-sub{font-size:13px;color:var(--mute);margin:2px 0 16px}
/* Add */
.addbar{display:flex;gap:8px;margin-bottom:20px}
.addbar input{flex:1;padding:12px 14px;border:1px solid var(--border);border-radius:12px;font-size:15px;background:var(--surf);outline:none}
.addbar input:focus{border-color:var(--pc)}
.addbar button{background:var(--pc);color:#fff;border:none;font-weight:700;font-size:14px;padding:0 20px;border-radius:12px;cursor:pointer;white-space:nowrap}
.addbar button:hover{filter:brightness(.94)}
/* Board */
.board{display:grid;grid-template-columns:1fr;gap:14px}
@media(min-width:760px){.board{grid-template-columns:repeat(3,1fr)}}
.col{background:rgba(255,255,255,.55);border:1px solid var(--border);border-radius:var(--r);padding:12px;min-height:120px}
.col.drop{outline:2px dashed var(--pc);outline-offset:-4px}
.col-h{display:flex;justify-content:space-between;align-items:center;font-weight:800;font-size:14px;padding:2px 4px 12px}
.col-h .cnt{font-size:12px;color:var(--mute);background:#fff;border-radius:20px;padding:1px 9px;font-weight:700}
.col-body{display:flex;flex-direction:column;gap:10px;min-height:50px}
.empty{font-size:13px;color:#b3b3bd;text-align:center;padding:18px 0}
/* Card */
.tcard{background:var(--surf);border:1px solid var(--border);border-radius:12px;padding:12px;cursor:grab;box-shadow:0 1px 3px rgba(20,20,40,.04);transition:box-shadow .3s,border-color .3s}
.tcard:active{cursor:grabbing}
.tcard.drag{opacity:.45}
.tcard.justnew{border-color:var(--pc);box-shadow:0 0 0 3px color-mix(in srgb,var(--pc) 22%,#fff)}
.tc-title{font-size:14.5px;font-weight:600;word-break:break-word;margin-bottom:6px}
.tc-meta{margin-bottom:6px}
.tc-link{font-size:12.5px;color:var(--pc);font-weight:600}
.tc-link:hover{text-decoration:underline}
/* Notiz */
.tc-note{margin:0 0 8px}
.tc-note-toggle{border:none;background:transparent;color:var(--mute);font-size:12.5px;font-weight:600;cursor:pointer;padding:2px 0;display:inline-flex;align-items:center;gap:4px}
.tc-note-toggle:hover{color:var(--pc)}
.tc-note-area{display:none;width:100%;margin-top:6px;border:1px solid var(--border);border-radius:9px;padding:9px 10px;font:inherit;font-size:13px;line-height:1.5;color:var(--ink);background:#fafafe;outline:none;resize:vertical;min-height:62px}
.tc-note-area:focus{border-color:var(--pc);background:#fff}
.tc-note.open .tc-note-area{display:block}
.tc-note.saving .tc-note-toggle::after{content:" \2026";color:var(--pc)}
.tc-note.saved .tc-note-toggle::after{content:" \2713";color:#16a34a}
.tc-actions{display:flex;gap:4px;align-items:center}
.tc-actions button{border:none;background:#f4f4f8;color:#777;width:30px;height:28px;border-radius:8px;cursor:pointer;font-size:14px;display:grid;place-items:center}
.tc-actions button:hover{background:#e9e9f1;color:var(--ink)}
.tc-mv[data-dir="prev"]{margin-right:0}
.tc-del{margin-left:auto}
.foot{text-align:center;color:var(--mute);font-size:12px;padding:28px 0 6px}.foot a{color:var(--pc)}
</style>
</head>
<body>
<div class="topbar">
  <a class="brand" href="/mitglied/kurse">glulando</a>
  <a class="logout" href="/mitglied/logout">Abmelden</a>
</div>
<div class="wrap">
  <nav class="crumb"><a href="/mitglied/kurse">Meine Kurse</a> / Meine To-Dos</nav>

  <div class="head">
    <div class="head-ic">&#9745;</div>
    <h1>Meine To-Dos</h1>
  </div>
  <div class="head-sub">Zieh die Karten von links nach rechts. Jede Karte kann eine Notiz haben &mdash; tippe auf &#128221; Notiz.</div>

  <div class="addbar">
    <input type="text" id="newTodo" placeholder="Neues To-Do…" maxlength="300" autocomplete="off">
    <button id="addBtn">Hinzuf&uuml;gen</button>
  </div>

  <div class="board" id="board">
    <?php foreach ($colMeta as $key => $label): ?>
      <?php $items = $cols[$key] ?? []; ?>
      <div class="col" data-status="<?= tesc($key) ?>">
        <div class="col-h"><span><?= tesc($label) ?></span><span class="cnt" data-cnt="<?= tesc($key) ?>"><?= count($items) ?></span></div>
        <div class="col-body" data-body="<?= tesc($key) ?>">
          <?php if (empty($items)): ?>
            <div class="empty">Hierher ziehen</div>
          <?php else: ?>
            <?php foreach ($items as $t): ?><?= todoCard($t) ?><?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <footer class="foot">L&auml;uft auf <a href="https://glulando.de/">Glulando</a></footer>
</div>

<script>
(function(){
  var ORDER=['offen','in_arbeit','erledigt'];
  var board=document.getElementById('board');
  var input=document.getElementById('newTodo');
  var addBtn=document.getElementById('addBtn');

  function body(status){return board.querySelector('[data-body="'+status+'"]');}
  function refreshCounts(){
    ORDER.forEach(function(s){
      var b=body(s);
      var n=b.querySelectorAll('.tcard').length;
      var cnt=board.querySelector('[data-cnt="'+s+'"]');
      if(cnt)cnt.textContent=n;
      var empty=b.querySelector('.empty');
      if(n===0&&!empty){var e=document.createElement('div');e.className='empty';e.textContent='Hierher ziehen';b.appendChild(e);}
      if(n>0&&empty)empty.remove();
    });
  }
  function api(url,method,data){
    return fetch(url,{method:method,headers:{'Content-Type':'application/json'},body:data?JSON.stringify(data):undefined})
      .then(function(r){return r.json().catch(function(){return{ok:false};});});
  }
  function patchStatus(id,status){
    var b=body(status);
    var order=b.querySelectorAll('.tcard').length;
    api('/mitglied/todos/'+id,'PATCH',{status:status,sort_order:order});
  }

  // Karte-Element bauen
  function buildCard(t){
    var d=document.createElement('div');
    d.className='tcard';d.draggable=true;d.setAttribute('data-id',t.id);d.setAttribute('data-status',t.status||'offen');
    var meta='';
    if(t.course_slug&&t.course_title){
      var href='/mitglied/kurs/'+encodeURIComponent(t.course_slug);
      if(t.lesson_id)href+='/lernen/'+t.lesson_id;
      var label=t.lesson_id?'\u2197 Zur Lektion':'\u21a9 '+escapeHtml(t.course_title);
      meta='<div class="tc-meta"><a class="tc-link" href="'+href+'">'+label+'</a></div>';
    }
    var note=t.note||'';
    var noteOpen=note.trim()!==''?' open':'';
    var noteLabel=note.trim()!==''?'Notiz':'Notiz hinzuf\u00fcgen';
    var noteBlock='<div class="tc-note'+noteOpen+'">'+
      '<button class="tc-note-toggle" type="button">\ud83d\udcdd '+noteLabel+'</button>'+
      '<textarea class="tc-note-area" placeholder="Deine Notizen\u2026" maxlength="5000">'+escapeHtml(note)+'</textarea>'+
      '</div>';
    d.innerHTML='<div class="tc-title">'+escapeHtml(t.title)+'</div>'+meta+noteBlock+
      '<div class="tc-actions">'+
      '<button class="tc-mv" data-dir="prev" title="Nach links">\u2190</button>'+
      '<button class="tc-mv" data-dir="next" title="Nach rechts">\u2192</button>'+
      '<button class="tc-edit" title="Bearbeiten">\u270e</button>'+
      '<button class="tc-del" title="L\u00f6schen">\ud83d\uddd1</button>'+
      '</div>';
    wireCard(d);
    return d;
  }
  function escapeHtml(s){var d=document.createElement('div');d.textContent=s||'';return d.innerHTML;}

  // Drag & Drop (Desktop)
  var dragEl=null;
  function wireCard(card){
    card.addEventListener('dragstart',function(){dragEl=card;card.classList.add('drag');});
    card.addEventListener('dragend',function(){card.classList.remove('drag');dragEl=null;});

    card.querySelector('.tc-del').addEventListener('click',function(){
      var id=card.getAttribute('data-id');
      if(!confirm('To-Do l\u00f6schen?'))return;
      api('/mitglied/todos/'+id,'DELETE').then(function(){card.remove();refreshCounts();});
    });
    card.querySelector('.tc-edit').addEventListener('click',function(){
      var id=card.getAttribute('data-id');
      var cur=card.querySelector('.tc-title').textContent;
      var nv=prompt('To-Do bearbeiten:',cur);
      if(nv===null)return;nv=nv.trim();if(!nv)return;
      api('/mitglied/todos/'+id,'PATCH',{title:nv}).then(function(d){
        if(d&&d.ok)card.querySelector('.tc-title').textContent=nv;
      });
    });
    card.querySelectorAll('.tc-mv').forEach(function(btn){
      btn.addEventListener('click',function(){
        var dir=btn.getAttribute('data-dir');
        var cur=card.getAttribute('data-status');
        var idx=ORDER.indexOf(cur);
        var ni=dir==='next'?idx+1:idx-1;
        if(ni<0||ni>=ORDER.length)return;
        var ns=ORDER[ni];
        card.setAttribute('data-status',ns);
        body(ns).appendChild(card);
        refreshCounts();
        patchStatus(card.getAttribute('data-id'),ns);
      });
    });

    // v1.1: Notiz — Toggle + Auto-Save on blur.
    var noteWrap=card.querySelector('.tc-note');
    if(noteWrap){
      var toggle=noteWrap.querySelector('.tc-note-toggle');
      var area=noteWrap.querySelector('.tc-note-area');
      var lastSaved=area.value;
      // Draggable abschalten, solange im Textarea getippt wird (sonst klaut DnD den Fokus).
      area.addEventListener('mousedown',function(e){e.stopPropagation();card.draggable=false;});
      area.addEventListener('focus',function(){card.draggable=false;});
      area.addEventListener('blur',function(){
        card.draggable=true;
        var val=area.value;
        if(val===lastSaved)return;
        var id=card.getAttribute('data-id');
        noteWrap.classList.remove('saved');noteWrap.classList.add('saving');
        api('/mitglied/todos/'+id,'PATCH',{note:val}).then(function(d){
          noteWrap.classList.remove('saving');
          if(d&&d.ok){
            lastSaved=val;
            noteWrap.classList.add('saved');
            setTimeout(function(){noteWrap.classList.remove('saved');},1500);
          }
        }).catch(function(){noteWrap.classList.remove('saving');});
      });
      toggle.addEventListener('click',function(){
        var willOpen=!noteWrap.classList.contains('open');
        noteWrap.classList.toggle('open');
        if(willOpen)setTimeout(function(){area.focus();},30);
      });
    }
  }

  ORDER.forEach(function(s){
    var col=board.querySelector('.col[data-status="'+s+'"]');
    var b=body(s);
    col.addEventListener('dragover',function(e){e.preventDefault();col.classList.add('drop');});
    col.addEventListener('dragleave',function(){col.classList.remove('drop');});
    col.addEventListener('drop',function(e){
      e.preventDefault();col.classList.remove('drop');
      if(!dragEl)return;
      var ns=s;
      dragEl.setAttribute('data-status',ns);
      b.appendChild(dragEl);
      refreshCounts();
      patchStatus(dragEl.getAttribute('data-id'),ns);
    });
  });

  // bestehende Karten verdrahten
  board.querySelectorAll('.tcard').forEach(wireCard);

  // Hinzufügen
  function add(){
    var v=(input.value||'').trim();
    if(!v)return;
    addBtn.disabled=true;
    api('/mitglied/todos','POST',{title:v}).then(function(d){
      addBtn.disabled=false;
      if(d&&d.ok&&d.todo){
        input.value='';
        body('offen').appendChild(buildCard(d.todo));
        refreshCounts();
      }
    }).catch(function(){addBtn.disabled=false;});
  }
  addBtn.addEventListener('click',add);
  input.addEventListener('keydown',function(e){if(e.key==='Enter')add();});

  // v1.2: ?new={id} — frisch aus einer Lektion angelegtes To-Do hervorheben,
  // Notiz aufklappen + fokussieren, hinscrollen. Danach URL bereinigen.
  (function(){
    var m=(location.search||'').match(/[?&]new=(\d+)/);
    if(!m)return;
    var id=m[1];
    var card=board.querySelector('.tcard[data-id="'+id+'"]');
    // URL ohne ?new bereinigen (kein erneutes Highlight bei Reload).
    if(history.replaceState){history.replaceState(null,'',location.pathname);}
    if(!card)return;
    card.classList.add('justnew');
    card.scrollIntoView({behavior:'smooth',block:'center'});
    var noteWrap=card.querySelector('.tc-note');
    var area=card.querySelector('.tc-note-area');
    if(noteWrap)noteWrap.classList.add('open');
    if(area)setTimeout(function(){area.focus();},350);
    setTimeout(function(){card.classList.remove('justnew');},2600);
  })();
})();
</script>
</body>
</html>
