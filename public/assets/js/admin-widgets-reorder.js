/**
 * admin-widgets-reorder.js — Drag&Drop-Sortierung fuer Admin Community Widgets v1.0
 * Additiv: greift NICHT in admin-widgets.js ein. Beobachtet #aw-list,
 * injiziert einen Drag-Griff (gl-aw-grip) pro .aw-card und persistiert
 * die neue Reihenfolge via PATCH /admin/community/widgets/{id} {position}.
 * Pfeile (aw-up/aw-down) bleiben funktionsfaehig.
 * Desktop: HTML5-DnD am Griff. Mobil: Pointer-Events am Griff (kein Scroll-Konflikt).
 * Hinweis: position ist 1-basiert (analog admin-widgets.js swapPosition).
 */
(function(){
  'use strict';
  var GRIP = '<svg width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true">'
    + '<circle cx="5" cy="3" r="1.4" fill="currentColor"/><circle cx="11" cy="3" r="1.4" fill="currentColor"/>'
    + '<circle cx="5" cy="8" r="1.4" fill="currentColor"/><circle cx="11" cy="8" r="1.4" fill="currentColor"/>'
    + '<circle cx="5" cy="13" r="1.4" fill="currentColor"/><circle cx="11" cy="13" r="1.4" fill="currentColor"/></svg>';

  function injectStyle(){
    if(document.getElementById('gl-aw-reorder-css')) return;
    var s = document.createElement('style');
    s.id = 'gl-aw-reorder-css';
    s.textContent =
      '.gl-aw-grip{flex-shrink:0;width:30px;height:40px;display:flex;align-items:center;justify-content:center;'
      + 'cursor:grab;color:var(--text-muted,#94a3b8);border-radius:8px;touch-action:none;-webkit-user-select:none;user-select:none;}'
      + '.gl-aw-grip:hover{background:var(--bg-hover,#f1f5f9);color:var(--primary,#6366F1);}'
      + '.gl-aw-grip:active{cursor:grabbing;}'
      + '.aw-card.gl-aw-dragging{opacity:.45;}'
      + '.aw-card.gl-aw-over{outline:2px dashed var(--primary,#6366F1);outline-offset:2px;}'
      + '.gl-aw-ghost{position:fixed;left:0;top:0;z-index:9999;pointer-events:none;opacity:.9;'
      + 'box-shadow:0 8px 24px rgba(0,0,0,.2);border-radius:12px;will-change:transform;}';
    document.head.appendChild(s);
  }

  function getCards(list){ return Array.prototype.slice.call(list.querySelectorAll('.aw-card')); }

  // Persistiert: nur Karten, deren 1-basierte Position sich geaendert hat, einzeln patchen.
  function persistOrder(list){
    var cards = getCards(list);
    var jobs = [];
    cards.forEach(function(card, idx){
      var newPos = idx + 1; // 1-basiert wie admin-widgets.js
      var prev = parseInt(card.getAttribute('data-pos')||'-1', 10);
      if(prev !== newPos){
        card.setAttribute('data-pos', String(newPos));
        jobs.push({id: card.dataset.id, pos: newPos});
      }
    });
    if(!jobs.length) return;
    Promise.all(jobs.map(function(j){
      return API.patch('/admin/community/widgets/'+j.id, {position: j.pos}).catch(function(){ return null; });
    })).then(function(res){
      var failed = res.some(function(r){ return r===null; });
      if(window.Toast){
        if(failed) Toast.error('Reihenfolge konnte nicht vollst. gespeichert werden');
        else Toast.success('Reihenfolge gespeichert');
      }
    });
  }

  // ---- Desktop HTML5-DnD ----
  function wireDesktop(list, card, grip){
    grip.setAttribute('draggable', 'true');
    grip.addEventListener('dragstart', function(e){
      list._awDragEl = card;
      card.classList.add('gl-aw-dragging');
      try{ e.dataTransfer.effectAllowed='move'; e.dataTransfer.setData('text/plain', card.dataset.id||''); }catch(_){ }
    });
    grip.addEventListener('dragend', function(){
      card.classList.remove('gl-aw-dragging');
      getCards(list).forEach(function(c){ c.classList.remove('gl-aw-over'); });
      list._awDragEl = null;
      persistOrder(list);
    });
    card.addEventListener('dragover', function(e){
      if(!list._awDragEl || list._awDragEl===card) return;
      e.preventDefault();
      var rect = card.getBoundingClientRect();
      var after = (e.clientY - rect.top) > rect.height/2;
      card.classList.add('gl-aw-over');
      if(after) card.parentNode.insertBefore(list._awDragEl, card.nextSibling);
      else card.parentNode.insertBefore(list._awDragEl, card);
    });
    card.addEventListener('dragleave', function(){ card.classList.remove('gl-aw-over'); });
  }

  // ---- Mobil/Touch via Pointer-Events ----
  function wireTouch(list, card, grip){
    grip.addEventListener('pointerdown', function(e){
      if(e.pointerType === 'mouse') return; // Maus nutzt HTML5-DnD
      e.preventDefault();
      var startY = e.clientY;
      var ghost = card.cloneNode(true);
      ghost.classList.add('gl-aw-ghost');
      ghost.style.width = card.offsetWidth + 'px';
      var cr = card.getBoundingClientRect();
      ghost.style.transform = 'translate(' + cr.left + 'px,' + cr.top + 'px)';
      document.body.appendChild(ghost);
      card.classList.add('gl-aw-dragging');
      var offsetY = startY - cr.top;

      function move(ev){
        var y = ev.clientY;
        ghost.style.transform = 'translate(' + cr.left + 'px,' + (y - offsetY) + 'px)';
        var cards = getCards(list);
        for(var i=0;i<cards.length;i++){
          var c = cards[i];
          if(c===card) continue;
          var r = c.getBoundingClientRect();
          if(y > r.top && y < r.bottom){
            var after = (y - r.top) > r.height/2;
            if(after) c.parentNode.insertBefore(card, c.nextSibling);
            else c.parentNode.insertBefore(card, c);
            break;
          }
        }
      }
      function up(){
        window.removeEventListener('pointermove', move);
        window.removeEventListener('pointerup', up);
        window.removeEventListener('pointercancel', up);
        ghost.remove();
        card.classList.remove('gl-aw-dragging');
        persistOrder(list);
      }
      window.addEventListener('pointermove', move);
      window.addEventListener('pointerup', up);
      window.addEventListener('pointercancel', up);
    });
  }

  function enhance(list){
    var cards = getCards(list);
    if(!cards.length) return;
    cards.forEach(function(card){
      if(card.querySelector('.gl-aw-grip')) return; // schon verdrahtet
      // data-pos aus dem bestehenden Attribut uebernehmen (admin-widgets.js setzt es)
      if(!card.hasAttribute('data-pos')) card.setAttribute('data-pos', '0');
      var grip = document.createElement('div');
      grip.className = 'gl-aw-grip';
      grip.title = 'Zum Sortieren ziehen';
      grip.innerHTML = GRIP;
      // Griff als erstes Kind der Karte (links, vor dem Icon)
      card.insertBefore(grip, card.firstChild);
      wireDesktop(list, card, grip);
      wireTouch(list, card, grip);
    });
  }

  function watch(){
    var list = document.getElementById('aw-list');
    if(!list){ return; }
    if(list._glReorderObs) return; // schon beobachtet
    injectStyle();
    enhance(list);
    var obs = new MutationObserver(function(){ enhance(list); });
    obs.observe(list, {childList:true});
    list._glReorderObs = obs;
  }

  // Auf Route /admin/widgets reagieren. Projekt nutzt pathname-Routing via Router.resolve.
  function onRoute(){
    if(location.pathname.indexOf('/admin/widgets') === -1) return;
    var tries = 0;
    var t = setInterval(function(){
      tries++;
      var list = document.getElementById('aw-list');
      if(list){ watch(); }
      if((list && list.querySelector('.aw-card')) || tries > 40){ clearInterval(t); }
    }, 150);
  }

  // In Router.resolve einhaken (gleiches Muster wie admin-spaces-quick-access.js)
  var _boot = setInterval(function(){
    if(typeof Router === 'undefined') return;
    clearInterval(_boot);
    var _orig = Router.resolve.bind(Router);
    Router.resolve = async function(){
      await _orig.apply(Router, arguments);
      setTimeout(onRoute, 200);
    };
    setTimeout(onRoute, 300);
  }, 80);
})();
