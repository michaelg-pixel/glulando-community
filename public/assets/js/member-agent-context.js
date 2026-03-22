/**
 * glulando.de — Agent Context Tracker v1.0
 * Trackt Feature-Kontexte bei SPA-Route-Wechseln.
 * Sendet Video-Position, Editor-State, aktuelle Seite an Backend.
 * Bubble weiss immer wo der User gerade ist.
 */
(function() {
  'use strict';

  let lastRoute = '';
  let videoTimer = null;

  /**
   * Kontext an Backend senden.
   */
  async function pushContext(data) {
    try {
      await fetch('/api/v1/agent/context', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
          'Authorization': 'Bearer ' + (localStorage.getItem('token') || '')
        },
        body: JSON.stringify(data)
      });
    } catch (e) {
      // Silent fail — Kontext ist nicht kritisch
    }
  }

  /**
   * Route-Wechsel tracken.
   */
  function trackRouteChange() {
    const route = window.location.pathname + window.location.hash;
    if (route === lastRoute) return;
    lastRoute = route;

    // Video-Timer stoppen bei Route-Wechsel
    if (videoTimer) { clearInterval(videoTimer); videoTimer = null; }

    // Seitentitel ermitteln
    const titleEl = document.querySelector('h1, .page-title, .gl-page-header h2');
    const title = titleEl?.textContent?.trim()?.substring(0, 80) || '';

    pushContext({
      context_key: 'current_page',
      context_value: { route, title, at: new Date().toISOString() }
    });

    // Spezial-Tracker starten
    setTimeout(() => {
      trackVideoIfPresent();
      trackEditorIfPresent();
    }, 500);
  }

  /**
   * Video-Position tracken (alle 30 Sek).
   */
  function trackVideoIfPresent() {
    const video = document.querySelector('video, .gl-video-player video, .plyr video');
    if (!video) return;

    // Lesson-Titel
    const lessonTitle = document.querySelector('.gl-lesson-title, .video-title')?.textContent?.trim() || '';
    const videoId = video.dataset?.videoId || video.closest('[data-video-id]')?.dataset?.videoId || '';

    videoTimer = setInterval(() => {
      if (video.paused || video.ended) return;
      pushContext({
        context_key: 'video_position',
        context_value: {
          route: lastRoute,
          title: lessonTitle,
          video_id: videoId,
          video_second: Math.round(video.currentTime),
          duration: Math.round(video.duration || 0),
          type: 'video'
        }
      });
    }, 30000); // Alle 30 Sek
  }

  /**
   * Editor-State tracken.
   */
  function trackEditorIfPresent() {
    const editor = document.querySelector('.gl-editor, .gl-lp-builder, .gl-page-builder');
    if (!editor) return;

    const pageId = editor.dataset?.pageId || '';
    const sections = editor.querySelectorAll('.gl-section, .lp-section').length;
    const pageTitle = document.querySelector('.gl-editor-title, .lp-page-title')?.textContent?.trim() || '';

    pushContext({
      context_key: 'editor_state',
      context_value: {
        route: lastRoute,
        title: pageTitle,
        page_id: pageId,
        editor_section: sections,
        type: 'editor'
      }
    });
  }

  // Router-Events abfangen
  if (typeof Router !== 'undefined' && Router.afterEach) {
    Router.afterEach(() => setTimeout(trackRouteChange, 100));
  }

  // Fallback: hashchange + popstate
  window.addEventListener('hashchange', () => setTimeout(trackRouteChange, 100));
  window.addEventListener('popstate', () => setTimeout(trackRouteChange, 100));

  // Initial
  setTimeout(trackRouteChange, 1000);

  window.GlAgentContext = { pushContext, trackRouteChange };
  console.log('[Context] Agent Context Tracker geladen');
})();
