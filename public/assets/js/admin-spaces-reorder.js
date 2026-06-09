/**
 * admin-spaces-reorder.js — Drag&Drop-Sortierung fuer Admin Community Spaces v1.0
 * Additiv: greift NICHT in admin-spaces.js ein. Beobachtet #spaces-list,
 * injiziert einen Drag-Griff (gl-sp-grip) pro .space-card und persistiert
 * geaenderte sort_order via PATCH /admin/spaces/{id}.
 * Desktop: HTML5-DnD am Griff. Mobil: Pointer-Events am Griff (kein Scroll-Konflikt).
 */
(function(){
  'use strict';
  var GRIP = '<svg width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true">'
    + '<circle cx="5" cy="3" r="1.4" fill="currentColor"/><circle cx="11" cy="3" r="1.4" fill="currentColor"/>'
    + '<circle cx="5" cy="8" r="1.4" fill="currentColor"/><circle cx="11" cy="8" r="1.4" fill="currentColor"/>'
    + '<circle cx="5" cy="13" r="1.4" fill="currentColor"/><circle cx="11" cy="13" r="1.4" fill="currentColor"/></svg>';

  function injectStyle(){
    if(document.getElementById('gl-sp-reorder-css')) return;
    var s = document.createElement('style');
    s.id = 'gl-sp-reorder-css';
    s.textContent =
      '.gl-sp-grip{flex-shrink:0;width:34px;height:44px;display:flex;align-items:center;justify-content:center;'
      + 'cursor:grab;color:var(--text-muted,#94a3b8);border-radius:8px;touch-action:none;-webkit-user-select:none;user-select:none;}'
      + '.gl-sp-grip:hover{background:var(--bg-hover,#f1f5f9);color:var(--primary,#6366F1);}'
      + '.gl-sp-grip:active{cursor:grabbing;}'
      + '.space-card.gl-sp-dragging{opacity:.45;}'
      + '.space-card.gl-sp-over{outline:2px dashed var(--primary,#6366F1);outline-offset:2px;}'
      + '.gl-sp-ghost{position:fixed;left:0;top:0;z-index:9999;pointer-events:none;opacity:.9;'
      + 'box-shadow:0 8px 24px rgba(0,0,0,.2);border-radius:14px;will-change:transform;}';
    document.head.appendChild(s);
  }

  function getCards(list){ return Array.prototype.slice.call(list.querySelectorAll('.space-card')); }

  // Persistiert: nur Karten, deren Index sich geaendert hat, einzeln patchen.
  function persistOrder(list){
    var cards = getCards(list);
    var jobs = [];
    cards.forEach(function(card, idx){
      var prev = parseInt(card.getAttribute('data-sort')||'-1', 10);
      if(prev !== idx){
        card.setAttribute('data-sort', String(idx));
        jobs.push({id: card.dataset.id, sort: idx});
      }
    });
    if(!jobs.length) return;
    Promise.all(jobs.map(function(j){
      return API.patch('/admin/spaces/'+j.id, {sort_order: j.sort}).catch(function(){ return null; });
    })).then(function(res){
      var failed = res.some(function(r){ return r===null; });
      if(failed){ if(window.Toast) Toast.error('Reihenfolge konnte nicht vollst. gespeichert werden'); }
      else { if(window.Toast) Toast.success('Reihenfolge gespeichert'); }
    });
  }

  // ---- Desktop HTML5-DnD ----
  function wireDesktop(list, card, grip){
    grip.setAttribute('draggable', 'true');
    grip.addEventListener('dragstart', function(e){
      list._dragEl = card;
      card.classList.add('gl-sp-dragging');
      try{ e.dataTransfer.effectAllowed='move'; e.dataTransfer.setData('text/plain', card.dataset.id||''); }catch(_){ }
    });
    grip.addEventListener('dragend', function(){
      card.classList.remove('gl-sp-dragging');
      getCards(list).forEach(function(c){ c.classList.remove('gl-sp-over'); });
      list._dragEl = null;
      persistOrder(list);
    });
    card.addEventListener('dragover', function(e){
      if(!list._dragEl || list._dragEl===card) return;
      e.preventDefault();
      var rect = card.getBoundingClientRect();
      var after = (e.clientY - rect.top) > rect.height/2;
      card.classList.add('gl-sp-over');
      if(after) card.parentNode.insertBefore(list._dragEl, card.nextSibling);
      else card.parentNode.insertBefore(list._dragEl, card);
    });
    card.addEventListener('dragleave', function(){ card.classList.remove('gl-sp-over'); });
  }

  // ---- Mobil/Touch via Pointer-Events ----
  function wireTouch(list, card, grip){
    grip.addEventListener('pointerdown', function(e){
      if(e.pointerType === 'mouse') return; // Maus nutzt HTML5-DnD
      e.preventDefault();
      var startY = e.clientY;
      var ghost = card.cloneNode(true);
      ghost.classList.add('gl-sp-ghost');
      ghost.style.width = card.offsetWidth + 'px';
      var cr = card.getBoundingClientRect();
      ghost.style.transform = 'translate(' + cr.left + 'px,' + cr.top + 'px)';
      document.body.appendChild(ghost);
      card.classList.add('gl-sp-dragging');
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
        card.classList.remove('gl-sp-dragging');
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
    cards.forEach(function(card, idx){
      if(card.querySelector('.gl-sp-grip')) return; // schon verdrahtet
      card.setAttribute('data-sort', String(idx));
      var body = card.querySelector('.card-body');
      if(!body) return;
      var grip = document.createElement('div');
      grip.className = 'gl-sp-grip';
      grip.title = 'Zum Sortieren ziehen';
      grip.innerHTML = GRIP;
      body.insertBefore(grip, body.firstChild);
      wireDesktop(list, card, grip);
      wireTouch(list, card, grip);
    });
  }

  function watch(){
    var list = document.getElementById('spaces-list');
    if(!list){ return; }
    if(list._glReorderObs) return; // schon beobachtet
    injectStyle();
    enhance(list);
    var obs = new MutationObserver(function(){ enhance(list); });
    obs.observe(list, {childList:true});
    list._glReorderObs = obs;
  }

  // Auf Route /admin/spaces reagieren. Projekt nutzt pathname-Routing via Router.resolve.
  function onRoute(){
    if(location.pathname.indexOf('/admin/spaces') === -1) return;
    var tries = 0;
    var t = setInterval(function(){
      tries++;
      var list = document.getElementById('spaces-list');
      if(list){ watch(); }
      if((list && list.querySelector('.space-card')) || tries > 40){ clearInterval(t); }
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
