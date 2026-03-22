/**
 * glulando — Widget Drag Reorder v1.0
 * Desktop: Drag & Drop zum Umsortieren der Widgets
 * Mobile: Long-Press + Drag (Touch)
 * Speichert neue Reihenfolge in localStorage
 */
(function(){
  if(typeof HomeWidgets==='undefined') return;

  var isTouch = 'ontouchstart' in window || navigator.maxTouchPoints > 0;

  // === DESKTOP: Drag & Drop Reorder ===
  var _origBind = HomeWidgets.bindEvents.bind(HomeWidgets);
  HomeWidgets.bindEvents = function(){
    _origBind();
    var grid = document.getElementById('bw-grid');
    if(!grid) return;

    var dragKey = null;

    grid.addEventListener('dragstart', function(e){
      var box = e.target.closest('.bw-box');
      if(!box) return;
      dragKey = box.dataset.type;
      box.classList.add('bw-dragging');
      e.dataTransfer.effectAllowed = 'move';
      e.dataTransfer.setData('text/plain', dragKey);
    });

    grid.addEventListener('dragover', function(e){
      e.preventDefault();
      if(!dragKey) return;
      var box = e.target.closest('.bw-box');
      if(!box || box.dataset.type === dragKey) return;
      // Visuelles Feedback
      grid.querySelectorAll('.bw-box').forEach(function(b){
        b.classList.remove('bw-drop-target');
      });
      box.classList.add('bw-drop-target');
    });

    grid.addEventListener('dragleave', function(e){
      var box = e.target.closest('.bw-box');
      if(box) box.classList.remove('bw-drop-target');
    });

    grid.addEventListener('drop', function(e){
      e.preventDefault();
      grid.querySelectorAll('.bw-box').forEach(function(b){
        b.classList.remove('bw-drop-target','bw-dragging');
      });
      var box = e.target.closest('.bw-box');
      if(!box || !dragKey) return;
      var targetKey = box.dataset.type;
      if(targetKey === dragKey) return;

      // Positionen tauschen
      var placed = HomeWidgets.getPlaced();
      var fromIdx = placed.indexOf(dragKey);
      var toIdx = placed.indexOf(targetKey);
      if(fromIdx === -1 || toIdx === -1) return;
      placed.splice(fromIdx, 1);
      placed.splice(toIdx, 0, dragKey);
      HomeWidgets.setPlaced(placed);
      HomeWidgets.renderGrid();
      dragKey = null;
    });

    grid.addEventListener('dragend', function(){
      grid.querySelectorAll('.bw-box').forEach(function(b){
        b.classList.remove('bw-dragging','bw-drop-target');
      });
      dragKey = null;
    });
  };

  // === MOBILE: Touch Reorder (Long-Press) ===
  if(!isTouch) return;

  var touchState = {active:false, key:null, el:null, ghost:null, startX:0, timer:null};

  function getBoxAtPoint(x, y){
    var els = document.elementsFromPoint(x, y);
    for(var i=0; i<els.length; i++){
      if(els[i].classList.contains('bw-box') && els[i].dataset.type !== touchState.key){
        return els[i];
      }
    }
    return null;
  }

  function createGhost(el){
    var rect = el.getBoundingClientRect();
    var ghost = el.cloneNode(true);
    ghost.id = 'bw-ghost';
    ghost.style.cssText = 'position:fixed;z-index:9999;width:'+rect.width+'px;pointer-events:none;opacity:0.85;transform:scale(1.08);transition:none;box-shadow:0 8px 32px rgba(100,150,255,0.3);';
    document.body.appendChild(ghost);
    return ghost;
  }

  function cleanup(){
    clearTimeout(touchState.timer);
    if(touchState.ghost) touchState.ghost.remove();
    if(touchState.el) touchState.el.style.opacity = '';
    document.querySelectorAll('.bw-box').forEach(function(b){
      b.classList.remove('bw-drop-target');
    });
    touchState = {active:false, key:null, el:null, ghost:null, startX:0, timer:null};
  }

  document.addEventListener('touchstart', function(e){
    var box = e.target.closest('.bw-box');
    if(!box || e.target.closest('.bw-box-remove')) return;

    touchState.startX = e.touches[0].clientX;
    var startY = e.touches[0].clientY;

    touchState.timer = setTimeout(function(){
      // Long-press aktiviert Reorder
      touchState.active = true;
      touchState.key = box.dataset.type;
      touchState.el = box;
      box.style.opacity = '0.3';
      touchState.ghost = createGhost(box);
      touchState.ghost.style.left = (touchState.startX - 60) + 'px';
      touchState.ghost.style.top = (startY - 50) + 'px';
      // Haptic feedback
      if(navigator.vibrate) navigator.vibrate(30);
    }, 500);
  }, {passive:true});

  document.addEventListener('touchmove', function(e){
    // Abbrechen wenn normaler Scroll (kein Long-Press)
    if(!touchState.active && touchState.timer){
      var dx = Math.abs(e.touches[0].clientX - touchState.startX);
      if(dx > 10){ clearTimeout(touchState.timer); touchState.timer = null; }
      return;
    }
    if(!touchState.active) return;

    var x = e.touches[0].clientX;
    var y = e.touches[0].clientY;
    if(touchState.ghost){
      touchState.ghost.style.left = (x - 60) + 'px';
      touchState.ghost.style.top = (y - 50) + 'px';
    }

    // Drop-Target highlighten
    document.querySelectorAll('.bw-box').forEach(function(b){
      b.classList.remove('bw-drop-target');
    });
    var target = getBoxAtPoint(x, y);
    if(target) target.classList.add('bw-drop-target');
  }, {passive:true});

  document.addEventListener('touchend', function(){
    if(!touchState.active){ cleanup(); return; }

    // Finde Drop-Target
    var target = document.querySelector('.bw-drop-target');
    if(target && touchState.key){
      var targetKey = target.dataset.type;
      var placed = HomeWidgets.getPlaced();
      var fromIdx = placed.indexOf(touchState.key);
      var toIdx = placed.indexOf(targetKey);
      if(fromIdx !== -1 && toIdx !== -1){
        placed.splice(fromIdx, 1);
        placed.splice(toIdx, 0, touchState.key);
        HomeWidgets.setPlaced(placed);
        HomeWidgets.renderGrid();
      }
    }
    cleanup();
  });

  // CSS fuer Drag-Feedback
  var css = document.createElement('style');
  css.id = 'bw-reorder-css';
  css.textContent = [
    '.bw-drop-target{',
    '  border-color:rgba(100,150,255,0.6)!important;',
    '  box-shadow:0 0 20px rgba(100,150,255,0.25)!important;',
    '  transform:scale(1.05)!important;',
    '  transition:all .15s ease!important;',
    '}',
    'body:not(.dark) .bw-drop-target{',
    '  border-color:#3b82f6!important;',
    '  box-shadow:0 0 16px rgba(59,130,246,0.2)!important;',
    '}',
    '.bw-dragging{opacity:0.3!important}',
    '#bw-ghost{border-radius:14px;}'
  ].join('\n');
  document.head.appendChild(css);

})();
