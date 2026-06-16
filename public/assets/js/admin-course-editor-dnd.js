/**
 * admin-course-editor-dnd.js — Drag&Drop für Module + Lektionen v1.0
 * Additiv: greift NICHT in admin-course-editor.js ein. Beobachtet #mod-list
 * auf der Route /admin/courses/{id}/edit, injiziert Drag-Griffe und persistiert
 * neue Reihenfolge:
 *   - Module:   PATCH /admin/courses/modules/{id}  {sort_order}
 *   - Lektionen: PATCH /admin/courses/lessons/{id} {sort_order[, module_id]}
 * Lektionen sind innerhalb ihres Moduls UND zwischen Modulen verschiebbar.
 * Desktop: HTML5-DnD am Griff. Mobil: Pointer-Events am Griff.
 *
 * IDs werden aus den vorhandenen Buttons gelesen:
 *   Modul-Karte:  .mod-edit[data-id]
 *   Lektion-Zeile: enthält .les-edit[data-id][data-module]
 * Mappt jede Modul-Karte (.card.mb-3) und jede Lektion-Zeile auf data-Attribute.
 */
(function () {
  'use strict';

  var GRIP = '<svg width="15" height="15" viewBox="0 0 16 16" fill="none" aria-hidden="true">'
    + '<circle cx="5" cy="3" r="1.4" fill="currentColor"/><circle cx="11" cy="3" r="1.4" fill="currentColor"/>'
    + '<circle cx="5" cy="8" r="1.4" fill="currentColor"/><circle cx="11" cy="8" r="1.4" fill="currentColor"/>'
    + '<circle cx="5" cy="13" r="1.4" fill="currentColor"/><circle cx="11" cy="13" r="1.4" fill="currentColor"/></svg>';

  function injectStyle() {
    if (document.getElementById('gl-ce-dnd-css')) return;
    var s = document.createElement('style');
    s.id = 'gl-ce-dnd-css';
    s.textContent =
      '.gl-ce-grip{flex-shrink:0;display:inline-flex;align-items:center;justify-content:center;'
      + 'cursor:grab;color:var(--text-muted,#94a3b8);border-radius:6px;touch-action:none;'
      + '-webkit-user-select:none;user-select:none;}'
      + '.gl-ce-grip:hover{background:var(--bg-hover,#f1f5f9);color:var(--primary,#6366F1);}'
      + '.gl-ce-grip:active{cursor:grabbing;}'
      + '.gl-ce-mod-grip{width:30px;height:30px;margin-right:2px;}'
      + '.gl-ce-les-grip{width:26px;height:30px;}'
      + '.gl-ce-dragging{opacity:.4;}'
      + '.gl-ce-over{outline:2px dashed var(--primary,#6366F1);outline-offset:1px;border-radius:8px;}'
      + '.gl-ce-ghost{position:fixed;left:0;top:0;z-index:99999;pointer-events:none;opacity:.92;'
      + 'box-shadow:0 8px 24px rgba(0,0,0,.22);border-radius:10px;will-change:transform;background:var(--bg,#fff);}';
    document.head.appendChild(s);
  }

  // ─── Selektoren / Helpers ───────────────────────────────────────
  function getList() { return document.getElementById('mod-list'); }

  // Modul-Karten: die äußeren .card.mb-3 die einen .mod-edit-Button enthalten
  function getModuleCards(list) {
    return Array.prototype.slice.call(list.querySelectorAll(':scope > .card.mb-3'))
      .filter(function (c) { return c.querySelector('.mod-edit'); });
  }
  function moduleIdOf(card) {
    var b = card.querySelector('.mod-edit');
    return b ? b.getAttribute('data-id') : null;
  }
  // Lektion-Container innerhalb einer Modul-Karte (das flex-column-DIV mit den Zeilen)
  function lessonContainerOf(card) {
    var edit = card.querySelector('.les-edit');
    return edit ? edit.closest('div[style*="flex-direction:column"]') : null;
  }
  function getLessonRows(container) {
    if (!container) return [];
    return Array.prototype.slice.call(container.children)
      .filter(function (r) { return r.querySelector && r.querySelector('.les-edit'); });
  }
  function lessonIdOf(row) {
    var b = row.querySelector('.les-edit');
    return b ? b.getAttribute('data-id') : null;
  }

  // ─── Persistenz ─────────────────────────────────────────────────
  function persistModules(list) {
    var cards = getModuleCards(list);
    var jobs = [];
    cards.forEach(function (card, idx) {
      var prev = parseInt(card.getAttribute('data-sort') || '-1', 10);
      if (prev !== idx) {
        card.setAttribute('data-sort', String(idx));
        var id = moduleIdOf(card);
        if (id) jobs.push({ id: id, sort: idx });
      }
    });
    runJobs(jobs.map(function (j) {
      return function () { return API.patch('/admin/courses/modules/' + j.id, { sort_order: j.sort }); };
    }));
  }

  // Persistiert alle Lektionen in allen Modulen: neue sort_order + ggf. module_id.
  function persistLessons(list) {
    var cards = getModuleCards(list);
    var jobs = [];
    cards.forEach(function (card) {
      var modId = moduleIdOf(card);
      var cont = lessonContainerOf(card);
      var rows = getLessonRows(cont);
      rows.forEach(function (row, idx) {
        var prevSort = parseInt(row.getAttribute('data-sort') || '-1', 10);
        var prevMod = row.getAttribute('data-module') || '';
        if (prevSort !== idx || prevMod !== modId) {
          row.setAttribute('data-sort', String(idx));
          row.setAttribute('data-module', modId);
          var lid = lessonIdOf(row);
          if (lid) {
            var payload = { sort_order: idx };
            if (prevMod !== modId) payload.module_id = parseInt(modId, 10);
            // data-module am Edit-Button mitziehen, damit Folge-Edits stimmen
            var eb = row.querySelector('.les-edit');
            if (eb) eb.setAttribute('data-module', modId);
            jobs.push({ id: lid, payload: payload });
          }
        }
      });
    });
    runJobs(jobs.map(function (j) {
      return function () { return API.patch('/admin/courses/lessons/' + j.id, j.payload); };
    }));
  }

  function runJobs(thunks) {
    if (!thunks.length) return;
    Promise.all(thunks.map(function (fn) { return fn().catch(function () { return null; }); }))
      .then(function (res) {
        var failed = res.some(function (r) { return r === null; });
        if (window.Toast) {
          if (failed) Toast.error('Reihenfolge nicht vollständig gespeichert');
          else Toast.success('Reihenfolge gespeichert');
        }
      });
  }

  // ─── Desktop HTML5-DnD: Module ──────────────────────────────────
  function wireModuleDesktop(list, card, grip) {
    grip.setAttribute('draggable', 'true');
    grip.addEventListener('dragstart', function (e) {
      list._modDrag = card;
      card.classList.add('gl-ce-dragging');
      try { e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', moduleIdOf(card) || ''); } catch (_) {}
    });
    grip.addEventListener('dragend', function () {
      card.classList.remove('gl-ce-dragging');
      getModuleCards(list).forEach(function (c) { c.classList.remove('gl-ce-over'); });
      list._modDrag = null;
      persistModules(list);
    });
    card.addEventListener('dragover', function (e) {
      if (!list._modDrag || list._modDrag === card) return;
      e.preventDefault();
      var rect = card.getBoundingClientRect();
      var after = (e.clientY - rect.top) > rect.height / 2;
      card.classList.add('gl-ce-over');
      if (after) card.parentNode.insertBefore(list._modDrag, card.nextSibling);
      else card.parentNode.insertBefore(list._modDrag, card);
    });
    card.addEventListener('dragleave', function () { card.classList.remove('gl-ce-over'); });
  }

  // ─── Desktop HTML5-DnD: Lektionen (innerhalb + zwischen Modulen) ─
  function wireLessonDesktop(list, row, grip) {
    grip.setAttribute('draggable', 'true');
    grip.addEventListener('dragstart', function (e) {
      e.stopPropagation();
      list._lesDrag = row;
      row.classList.add('gl-ce-dragging');
      try { e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', lessonIdOf(row) || ''); } catch (_) {}
    });
    grip.addEventListener('dragend', function () {
      row.classList.remove('gl-ce-dragging');
      list.querySelectorAll('.gl-ce-over').forEach(function (c) { c.classList.remove('gl-ce-over'); });
      list._lesDrag = null;
      persistLessons(list);
    });
    row.addEventListener('dragover', function (e) {
      if (!list._lesDrag || list._lesDrag === row) return;
      e.preventDefault();
      e.stopPropagation();
      var rect = row.getBoundingClientRect();
      var after = (e.clientY - rect.top) > rect.height / 2;
      row.classList.add('gl-ce-over');
      if (after) row.parentNode.insertBefore(list._lesDrag, row.nextSibling);
      else row.parentNode.insertBefore(list._lesDrag, row);
    });
    row.addEventListener('dragleave', function () { row.classList.remove('gl-ce-over'); });
  }

  // Erlaubt Drop in leere/andere Lektion-Container (zwischen Modulen)
  function wireContainerDesktop(list, container) {
    container.addEventListener('dragover', function (e) {
      if (!list._lesDrag) return;
      // Nur wenn nicht über einer Zeile (sonst regelt die Zeile selbst)
      if (e.target.closest && e.target.closest('[data-gl-les]')) return;
      e.preventDefault();
      container.appendChild(list._lesDrag);
    });
  }

  // ─── Mobil/Touch: generischer Pointer-Drag ──────────────────────
  // mode: 'module' nutzt getModuleCards(list); 'lesson' nutzt alle Lektion-Zeilen
  function wireTouch(list, el, grip, mode) {
    grip.addEventListener('pointerdown', function (e) {
      if (e.pointerType === 'mouse') return; // Maus → HTML5-DnD
      e.preventDefault();
      e.stopPropagation();
      var ghost = el.cloneNode(true);
      ghost.classList.add('gl-ce-ghost');
      ghost.style.width = el.offsetWidth + 'px';
      var cr = el.getBoundingClientRect();
      ghost.style.transform = 'translate(' + cr.left + 'px,' + cr.top + 'px)';
      document.body.appendChild(ghost);
      el.classList.add('gl-ce-dragging');
      var offsetY = e.clientY - cr.top;

      function targets() {
        if (mode === 'module') return getModuleCards(list);
        // alle Lektion-Zeilen über alle Module
        var rows = [];
        getModuleCards(list).forEach(function (card) {
          rows = rows.concat(getLessonRows(lessonContainerOf(card)));
        });
        return rows;
      }

      function move(ev) {
        var y = ev.clientY;
        ghost.style.transform = 'translate(' + cr.left + 'px,' + (y - offsetY) + 'px)';
        var list2 = targets();
        for (var i = 0; i < list2.length; i++) {
          var c = list2[i];
          if (c === el) continue;
          var r = c.getBoundingClientRect();
          if (y > r.top && y < r.bottom) {
            var after = (y - r.top) > r.height / 2;
            if (after) c.parentNode.insertBefore(el, c.nextSibling);
            else c.parentNode.insertBefore(el, c);
            break;
          }
        }
      }
      function up() {
        window.removeEventListener('pointermove', move);
        window.removeEventListener('pointerup', up);
        window.removeEventListener('pointercancel', up);
        ghost.remove();
        el.classList.remove('gl-ce-dragging');
        if (mode === 'module') persistModules(list);
        else persistLessons(list);
      }
      window.addEventListener('pointermove', move);
      window.addEventListener('pointerup', up);
      window.addEventListener('pointercancel', up);
    });
  }

  // ─── Anreichern ─────────────────────────────────────────────────
  function enhance(list) {
    var cards = getModuleCards(list);
    if (!cards.length) return;

    cards.forEach(function (card, mIdx) {
      // Modul-Griff
      if (!card.querySelector('.gl-ce-mod-grip')) {
        card.setAttribute('data-sort', String(mIdx));
        // Modul-Header: das DIV mit dem 📚-Titel (flex:1 ...)
        var titleBox = card.querySelector('.mod-edit') &&
          card.querySelector('.mod-edit').closest('div[style*="justify-content:space-between"]');
        var anchor = titleBox ? titleBox.firstElementChild : null;
        if (anchor && anchor.parentNode) {
          var mg = document.createElement('span');
          mg.className = 'gl-ce-grip gl-ce-mod-grip';
          mg.title = 'Modul ziehen';
          mg.innerHTML = GRIP;
          // vor dem Titel-Block einfügen, als flex-Item
          anchor.parentNode.style.display = anchor.parentNode.style.display || 'flex';
          anchor.parentNode.style.alignItems = 'flex-start';
          anchor.parentNode.style.gap = anchor.parentNode.style.gap || '6px';
          anchor.parentNode.insertBefore(mg, anchor);
          wireModuleDesktop(list, card, mg);
          wireTouch(list, card, mg, 'module');
        }
      }

      // Lektion-Griffe
      var cont = lessonContainerOf(card);
      if (cont) {
        if (!cont._glWired) { wireContainerDesktop(list, cont); cont._glWired = true; }
        var modId = moduleIdOf(card);
        getLessonRows(cont).forEach(function (row, lIdx) {
          if (row.querySelector('.gl-ce-les-grip')) return;
          row.setAttribute('data-gl-les', '1');
          row.setAttribute('data-sort', String(lIdx));
          row.setAttribute('data-module', modId);
          var lg = document.createElement('span');
          lg.className = 'gl-ce-grip gl-ce-les-grip';
          lg.title = 'Lektion ziehen';
          lg.innerHTML = GRIP;
          // ganz vorne in die Zeile (vor der Nummer)
          row.insertBefore(lg, row.firstChild);
          wireLessonDesktop(list, row, lg);
          wireTouch(list, row, lg, 'lesson');
        });
      }
    });
  }

  function watch() {
    var list = getList();
    if (!list || list._glDndObs) return;
    injectStyle();
    enhance(list);
    var obs = new MutationObserver(function () { enhance(list); });
    obs.observe(list, { childList: true, subtree: true });
    list._glDndObs = obs;
  }

  function onRoute() {
    if (!/\/admin\/courses\/\d+\/edit/.test(location.pathname)) return;
    var tries = 0;
    var t = setInterval(function () {
      tries++;
      var list = getList();
      if (list) watch();
      if ((list && list.querySelector('.mod-edit')) || tries > 40) clearInterval(t);
    }, 150);
  }

  var _boot = setInterval(function () {
    if (typeof Router === 'undefined') return;
    clearInterval(_boot);
    var _orig = Router.resolve.bind(Router);
    Router.resolve = async function () {
      await _orig.apply(Router, arguments);
      setTimeout(onRoute, 200);
    };
    setTimeout(onRoute, 300);
  }, 80);
})();
