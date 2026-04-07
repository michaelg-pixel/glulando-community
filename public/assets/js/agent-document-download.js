/**
 * agent-document-download.js v1.1
 * v1.1: Bug 5 fix — Auth-Token im fetch Header, Bug 6 fix — sicheres comment-ID parsing
 * v1.0: Download-Button für Agent-Task-Kommentare im Feed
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

  // ─── Auth-Token aus Storage lesen (Bug 5 fix) ─────────────────────────────
  function getAuthToken() {
    try {
      return localStorage.getItem('access_token')
        || localStorage.getItem('token')
        || sessionStorage.getItem('access_token')
        || '';
    } catch (e) { return ''; }
  }

  // ─── Erkennung: Task-Struktur im Text? ───────────────────────────────────
  function isTaskContent(text) {
    if (!text || text.length < 80) return false;
    var matches = (text.match(/^[✅📌📍➡️🔢🏃🥗💡⚠️🎯🔑📋🏆🔄💪🧠]|^\d+\.\s|\*\*/gm) || []).length;
    return matches >= 2;
  }

  // ─── Comment-ID sicher aus Element lesen (Bug 6 fix) ─────────────────────
  function extractCommentId(el) {
    // Nur explizite data-comment-id oder data-id Attribute verwenden
    var id = el.dataset.commentId || el.dataset.id || '';
    // Validierung: muss reine Zahl sein
    if (/^\d+$/.test(id)) return id;
    return null;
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

      var headers = { 'X-Requested-With': 'XMLHttpRequest' };
      var token = getAuthToken();
      if (token) headers['Authorization'] = 'Bearer ' + token;

      fetch('/api/agent-documents/comment/' + commentId, { headers: headers })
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

  // ─── Kommentare im DOM scannen ────────────────────────────────────────────
  function scanComments(root) {
    var scope = root || document;
    var candidates = scope.querySelectorAll(
      '[data-comment-id]:not([data-dl-checked]),' +
      '[data-id]:not([data-dl-checked]).wa-comment,' +
      '[data-id]:not([data-dl-checked]).comment-item'
    );

    candidates.forEach(function (el) {
      el.setAttribute('data-dl-checked', '1');

      var textEl = el.querySelector('.wa-comment-text,.comment-body,.comment-content,.wa-msg-body');
      var text = textEl ? (textEl.textContent || '') : '';
      if (!isTaskContent(text)) return;

      // Bug 6 fix: nur explizite data-comment-id / data-id
      var commentId = extractCommentId(el);
      if (!commentId) return;
      if (el.querySelector('.agent-dl-btn')) return;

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

  // ─── MutationObserver ─────────────────────────────────────────────────────
  var _observedFeed = null;

  function startObserver() {
    var feed = document.getElementById('wa-items')
      || document.getElementById('feed-container')
      || document.querySelector('.wa-feed,.community-feed');
    if (!feed || feed === _observedFeed) return;
    _observedFeed = feed;

    new MutationObserver(function (mutations) {
      mutations.forEach(function (m) {
        m.addedNodes.forEach(function (n) {
          if (n.nodeType === 1) setTimeout(function () { scanComments(n); }, 150);
        });
      });
    }).observe(feed, { childList: true, subtree: true });

    setTimeout(function () { scanComments(feed); }, 400);
  }

  // ─── Init ─────────────────────────────────────────────────────────────────
  setInterval(function () {
    var p = location.pathname || '';
    if (p.indexOf('/dashboard') !== -1 || p.indexOf('/spaces') !== -1 || p === '/') {
      startObserver();
    }
  }, 1000);

})();
