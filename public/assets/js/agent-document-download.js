/**
 * agent-document-download.js v1.0
 * Erkennt Agent-Task-Kommentare im Feed und zeigt Download-Button.
 * Beim Klick wird das Dokument als gedruckte HTML-Seite geöffnet (→ PDF).
 */
(function () {
  'use strict';
  if (typeof Router === 'undefined') return;

  // ─── Styles ───────────────────────────────────────────────────────────────
  var sty = document.createElement('style');
  sty.textContent =
    '.agent-dl-btn{display:inline-flex;align-items:center;gap:5px;' +
    'margin-top:8px;padding:6px 12px;border-radius:20px;' +
    'background:rgba(37,211,102,0.12);border:1px solid rgba(37,211,102,0.35);' +
    'color:#128c5e;font-size:12px;font-weight:600;cursor:pointer;' +
    'transition:all .2s;white-space:nowrap;-webkit-tap-highlight-color:transparent}' +
    '.agent-dl-btn:hover,.agent-dl-btn:active{background:rgba(37,211,102,0.22)}' +
    '.agent-dl-btn.loading{opacity:.6;pointer-events:none}' +
    '[data-theme="dark"] .agent-dl-btn{color:#4cdf8a;' +
    'background:rgba(37,211,102,0.08);border-color:rgba(37,211,102,0.25)}';
  document.head.appendChild(sty);

  // ─── Erkennung: Hat dieser Kommentar-Text Task-Struktur? ─────────────────
  function isTaskContent(text) {
    if (!text || text.length < 80) return false;
    // Mindestens 2 strukturierte Zeilen (✅, 📌, nummeriert, **)
    var matches = (text.match(/^[✅📌📍➡️🔢🏃🥗💡⚠️🎯🔑📋🏆🔄💪🧠]|^\d+\.\s|\*\*/gm) || []).length;
    return matches >= 2;
  }

  // ─── Download-Button erstellen ────────────────────────────────────────────
  function createDownloadBtn(commentId) {
    var btn = document.createElement('button');
    btn.className = 'agent-dl-btn';
    btn.innerHTML = '📥 Herunterladen';
    btn.title = 'Als PDF speichern';
    btn.setAttribute('aria-label', 'Dokument herunterladen');

    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      btn.classList.add('loading');
      btn.innerHTML = '⏳ Lädt...';

      fetch('/api/agent-documents/comment/' + commentId, {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
      })
        .then(function (r) { return r.json(); })
        .then(function (data) {
          if (data.success && data.data && data.data.exists) {
            window.open(data.data.download_url, '_blank', 'noopener');
            btn.innerHTML = '✅ Geöffnet';
            setTimeout(function () {
              btn.innerHTML = '📥 Herunterladen';
              btn.classList.remove('loading');
            }, 2500);
          } else {
            btn.innerHTML = '📥 Herunterladen';
            btn.classList.remove('loading');
          }
        })
        .catch(function () {
          btn.innerHTML = '📥 Herunterladen';
          btn.classList.remove('loading');
        });
    });
    return btn;
  }

  // ─── Kommentare im DOM scannen und Button injizieren ─────────────────────
  function scanComments(root) {
    var scope = root || document;

    // Kommentar-Elemente suchen — verschiedene mögliche Selektoren
    var candidates = scope.querySelectorAll(
      '[data-comment-id]:not([data-dl-checked]),' +
      '.wa-comment:not([data-dl-checked]),' +
      '.comment-item:not([data-dl-checked])'
    );

    candidates.forEach(function (el) {
      el.setAttribute('data-dl-checked', '1');

      var textEl = el.querySelector('.wa-comment-text, .comment-body, .comment-content, .wa-msg-body');
      var text = textEl ? (textEl.textContent || '') : '';

      if (!isTaskContent(text)) return;

      // Comment-ID aus data-Attributen extrahieren
      var commentId = el.dataset.commentId
        || el.dataset.id
        || (el.id || '').replace(/\D/g, '');

      if (!commentId) return;
      if (el.querySelector('.agent-dl-btn')) return;

      // Button-Container einfügen
      var container = document.createElement('div');
      container.style.cssText = 'display:flex;justify-content:flex-end;padding:2px 0 4px';
      container.appendChild(createDownloadBtn(commentId));

      var insertAfter = textEl || el.lastElementChild;
      if (insertAfter && insertAfter.parentNode) {
        insertAfter.parentNode.insertBefore(container, insertAfter.nextSibling);
      } else {
        el.appendChild(container);
      }
    });
  }

  // ─── MutationObserver auf den Feed ───────────────────────────────────────
  var _observer = null;

  function startObserver() {
    var feed = document.getElementById('wa-items')
      || document.getElementById('feed-container')
      || document.querySelector('.wa-feed, .community-feed, main');
    if (!feed || feed === _observer) return;
    _observer = feed;

    var obs = new MutationObserver(function (mutations) {
      mutations.forEach(function (m) {
        m.addedNodes.forEach(function (n) {
          if (n.nodeType === 1) {
            setTimeout(function () { scanComments(n); }, 150);
          }
        });
      });
    });
    obs.observe(feed, { childList: true, subtree: true });

    // Initiales Scan
    setTimeout(function () { scanComments(feed); }, 400);
  }

  // ─── Init: Route-basierter Start + Polling ────────────────────────────────
  setInterval(function () {
    var path = location.pathname || '';
    if (path.indexOf('/dashboard') !== -1 || path.indexOf('/spaces') !== -1 || path === '/') {
      startObserver();
      scanComments();
    }
  }, 800);

})();
