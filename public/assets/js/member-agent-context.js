/**
 * glulando.de — Agent Context Tracker v1.1
 * v1.1: Token-Key fix (gl_token), guard gegen leere Tokens, silent 401
 */
(function() {
  'use strict';

  let lastRoute = '';
  let videoTimer = null;

  async function pushContext(data) {
    var tk = (typeof State !== 'undefined' && State.token) || localStorage.getItem('gl_token');
    if (!tk) return; // Kein Token — nichts senden
    try {
      await fetch('/api/v1/agent/context', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Authorization': 'Bearer ' + tk
        },
        body: JSON.stringify(data)
      });
    } catch (e) {
      // Silent fail
    }
  }

  function trackRouteChange() {
    var route = window.location.pathname + window.location.hash;
    if (route === lastRoute) return;
    lastRoute = route;
    if (videoTimer) { clearInterval(videoTimer); videoTimer = null; }

    var titleEl = document.querySelector('h1, .page-title, .gl-page-header h2');
    var title = titleEl?.textContent?.trim()?.substring(0, 80) || '';

    pushContext({
      context_key: 'current_page',
      context_value: { route: route, title: title, at: new Date().toISOString() }
    });

    setTimeout(function() {
      trackVideoIfPresent();
      trackEditorIfPresent();
    }, 500);
  }

  function trackVideoIfPresent() {
    var video = document.querySelector('video, .gl-video-player video, .plyr video');
    if (!video) return;
    var lessonTitle = document.querySelector('.gl-lesson-title, .video-title')?.textContent?.trim() || '';
    var videoId = video.dataset?.videoId || video.closest('[data-video-id]')?.dataset?.videoId || '';
    videoTimer = setInterval(function() {
      if (video.paused || video.ended) return;
      pushContext({
        context_key: 'video_position',
        context_value: {
          route: lastRoute, title: lessonTitle, video_id: videoId,
          video_second: Math.round(video.currentTime),
          duration: Math.round(video.duration || 0), type: 'video'
        }
      });
    }, 30000);
  }

  function trackEditorIfPresent() {
    var editor = document.querySelector('.gl-editor, .gl-lp-builder, .gl-page-builder');
    if (!editor) return;
    var pageId = editor.dataset?.pageId || '';
    var sections = editor.querySelectorAll('.gl-section, .lp-section').length;
    var pageTitle = document.querySelector('.gl-editor-title, .lp-page-title')?.textContent?.trim() || '';
    pushContext({
      context_key: 'editor_state',
      context_value: { route: lastRoute, title: pageTitle, page_id: pageId, editor_section: sections, type: 'editor' }
    });
  }

  window.addEventListener('popstate', function() { setTimeout(trackRouteChange, 100); });
  setTimeout(trackRouteChange, 1000);
  window.GlAgentContext = { pushContext: pushContext, trackRouteChange: trackRouteChange };
})();
