/**
 * agent-document-download.js v2.0
 * v2.0: 3D-Book-Box Design, bessere Content-Erkennung
 * v1.1: Auth-Token im fetch Header, Bug 6 fix — sicheres comment-ID parsing
 */
(function () {
  'use strict';
  if (typeof Router === 'undefined') return;

  var sty = document.createElement('style');
  sty.textContent = `
.agent-dl-wrap {
  display: flex;
  justify-content: flex-start;
  padding: 10px 0 4px;
}
.agent-dl-box {
  position: relative;
  display: flex;
  align-items: center;
  gap: 12px;
  background: linear-gradient(135deg, #1a1a2e 0%, #16213e 50%, #0f3460 100%);
  border-radius: 12px;
  padding: 12px 16px 12px 52px;
  min-width: 220px;
  max-width: 280px;
  cursor: pointer;
  transition: transform .2s, box-shadow .2s;
  box-shadow: 4px 6px 0 #0a1628, 0 2px 12px rgba(0,0,0,.4);
  text-decoration: none;
  user-select: none;
  -webkit-tap-highlight-color: transparent;
}
.agent-dl-box:hover, .agent-dl-box:active {
  transform: translateY(-2px);
  box-shadow: 4px 8px 0 #0a1628, 0 4px 20px rgba(0,0,0,.5);
}
.agent-dl-book {
  position: absolute;
  left: 10px;
  width: 34px;
  height: 46px;
  background: linear-gradient(180deg, #e2c97e 0%, #c9a84c 100%);
  border-radius: 2px 6px 6px 2px;
  box-shadow: -4px 0 0 #8b6914, inset -3px 0 6px rgba(0,0,0,.3);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 18px;
  flex-shrink: 0;
}
.agent-dl-book::before {
  content: '';
  position: absolute;
  left: 0;
  top: 4px;
  bottom: 4px;
  width: 4px;
  background: #8b6914;
  border-radius: 1px 0 0 1px;
}
.agent-dl-info {
  display: flex;
  flex-direction: column;
  gap: 2px;
  overflow: hidden;
}
.agent-dl-label {
  font-size: 11px;
  font-weight: 600;
  color: #90b4d4;
  text-transform: uppercase;
  letter-spacing: .5px;
}
.agent-dl-title {
  font-size: 13px;
  font-weight: 600;
  color: #e8f4ff;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}
.agent-dl-sub {
  font-size: 11px;
  color: #6b9ec4;
  display: flex;
  align-items: center;
  gap: 4px;
}
.agent-dl-box.loading .agent-dl-book { animation: dl-pulse .8s infinite alternate; }
@keyframes dl-pulse { from { opacity: .6; } to { opacity: 1; } }
@media (prefers-color-scheme: light) {
  .agent-dl-box { background: linear-gradient(135deg,#2563eb,#1e40af); box-shadow: 4px 6px 0 #1e3a8a,0 2px 12px rgba(0,0,0,.2); }
  .agent-dl-label { color: #bfdbfe; }
  .agent-dl-title { color: #fff; }
  .agent-dl-sub { color: #93c5fd; }
}`;
  document.head.appendChild(sty);

  function getAuthToken() {
    try { return localStorage.getItem('gl_token') || localStorage.getItem('access_token') || sessionStorage.getItem('access_token') || ''; } catch (e) { return ''; }
  }

  function isTaskContent(text) {
    if (!text || text.length < 80) return false;
    var m = (text.match(/^[✅📌➡️🔢🏃🥗💡⚠️🎯🔑📋🏆🔄💪🧠]|^\d+\.\s|\*\*/gm) || []).length;
    return m >= 2;
  }

  function extractCommentId(el) {
    var id = el.dataset.commentId || el.dataset.id || '';
    return /^\d+$/.test(id) ? id : null;
  }

  function createDownloadBox(commentId) {
    var wrap = document.createElement('div');
    wrap.className = 'agent-dl-wrap';

    var box = document.createElement('div');
    box.className = 'agent-dl-box';
    box.setAttribute('role', 'button');
    box.setAttribute('aria-label', 'Dokument herunterladen');
    box.innerHTML =
      '<div class="agent-dl-book">📄</div>' +
      '<div class="agent-dl-info">' +
        '<span class="agent-dl-label">Dein Dokument</span>' +
        '<span class="agent-dl-title">Aktionsplan herunterladen</span>' +
        '<span class="agent-dl-sub">↓ Als PDF speichern</span>' +
      '</div>';

    box.addEventListener('click', function (e) {
      e.stopPropagation();
      if (box.classList.contains('loading')) return;
      box.classList.add('loading');
      box.querySelector('.agent-dl-sub').textContent = '⏳ Lädt...';

      var headers = { 'X-Requested-With': 'XMLHttpRequest' };
      var token = getAuthToken();
      if (token) headers['Authorization'] = 'Bearer ' + token;

      fetch('/api/agent-documents/comment/' + commentId, { headers: headers })
        .then(function (r) { return r.json(); })
        .then(function (data) {
          box.classList.remove('loading');
          if (data.success && data.data && data.data.exists) {
            window.open(data.data.download_url, '_blank', 'noopener');
            box.querySelector('.agent-dl-sub').textContent = '✅ Geöffnet!';
            setTimeout(function () { box.querySelector('.agent-dl-sub').textContent = '↓ Als PDF speichern'; }, 3000);
          } else {
            box.querySelector('.agent-dl-sub').textContent = '↓ Als PDF speichern';
          }
        })
        .catch(function () { box.classList.remove('loading'); box.querySelector('.agent-dl-sub').textContent = '↓ Als PDF speichern'; });
    });

    wrap.appendChild(box);
    return wrap;
  }

  function scanComments(root) {
    var scope = root || document;
    var candidates = scope.querySelectorAll(
      '[data-comment-id]:not([data-dl-checked]),[data-id]:not([data-dl-checked]).wa-comment,[data-id]:not([data-dl-checked]).comment-item'
    );
    candidates.forEach(function (el) {
      el.setAttribute('data-dl-checked', '1');
      var textEl = el.querySelector('.wa-comment-text,.comment-body,.comment-content,.wa-msg-body');
      var text = textEl ? (textEl.textContent || '') : '';
      if (!isTaskContent(text)) return;
      var commentId = extractCommentId(el);
      if (!commentId || el.querySelector('.agent-dl-wrap')) return;
      var insertAfter = textEl || el.lastElementChild;
      if (insertAfter && insertAfter.parentNode) {
        insertAfter.parentNode.insertBefore(createDownloadBox(commentId), insertAfter.nextSibling);
      } else {
        el.appendChild(createDownloadBox(commentId));
      }
    });
  }

  var _observedFeed = null;
  function startObserver() {
    var feed = document.getElementById('wa-items') || document.getElementById('feed-container') || document.querySelector('.wa-feed,.community-feed');
    if (!feed || feed === _observedFeed) return;
    _observedFeed = feed;
    new MutationObserver(function (mutations) {
      mutations.forEach(function (m) {
        m.addedNodes.forEach(function (n) { if (n.nodeType === 1) setTimeout(function () { scanComments(n); }, 150); });
      });
    }).observe(feed, { childList: true, subtree: true });
    setTimeout(function () { scanComments(feed); }, 400);
  }

  setInterval(function () {
    var p = location.pathname || '';
    if (p.indexOf('/dashboard') !== -1 || p.indexOf('/spaces') !== -1 || p === '/') { startObserver(); }
  }, 1000);
})();
