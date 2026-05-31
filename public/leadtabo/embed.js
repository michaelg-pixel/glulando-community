/**
 * Leadtabo — Embed-Widget
 * Path: public/leadtabo/embed.js
 *
 * Einbindung auf der Kundenwebsite:
 *   <script src="https://glulando.de/leadtabo/embed.js" data-leadtabo="SLUG" defer></script>
 *
 * Injiziert eine Chat-Bubble unten rechts, die ein iframe mit
 * qualify.php öffnet. Keine Abhängigkeiten, kein Framework.
 *
 * Version: 1.0
 */
(function () {
  'use strict';

  // Mehrfach-Init verhindern
  if (window.__leadtaboLoaded) return;
  window.__leadtaboLoaded = true;

  // Slug aus dem <script>-Tag lesen
  var self = document.currentScript;
  if (!self) {
    var scripts = document.getElementsByTagName('script');
    for (var i = 0; i < scripts.length; i++) {
      if (scripts[i].src && scripts[i].src.indexOf('leadtabo/embed.js') !== -1) {
        self = scripts[i];
        break;
      }
    }
  }
  var slug = (self && self.getAttribute('data-leadtabo')) || '';
  slug = slug.replace(/[^a-z0-9\-]/gi, '').toLowerCase();
  if (!slug) {
    console.warn('[Leadtabo] data-leadtabo (Slug) fehlt.');
    return;
  }

  var BASE = 'https://glulando.de/leadtabo';
  var accent = (self && self.getAttribute('data-color')) || '#00d4a8';
  if (!/^#[0-9a-f]{6}$/i.test(accent)) accent = '#00d4a8';

  var open = false;

  // ── Bubble-Button ───────────────────────────────────────────────
  var btn = document.createElement('button');
  btn.setAttribute('aria-label', 'Chat öffnen');
  btn.style.cssText =
    'position:fixed;bottom:20px;right:20px;width:60px;height:60px;border-radius:50%;' +
    'background:' + accent + ';border:none;cursor:pointer;z-index:2147483000;' +
    'box-shadow:0 6px 24px rgba(0,0,0,.28);display:flex;align-items:center;' +
    'justify-content:center;transition:transform .15s;padding:0';
  btn.innerHTML =
    '<svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="#fff" ' +
    'stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' +
    '<path d="M21 11.5a8.38 8.38 0 0 1-8.5 8.5 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 ' +
    '8.38 0 0 1-.9-3.8 8.38 8.38 0 0 1 8.5-8.5 8.38 8.38 0 0 1 8.5 8.5z"/></svg>';
  btn.onmouseenter = function () { btn.style.transform = 'scale(1.06)'; };
  btn.onmouseleave = function () { btn.style.transform = 'scale(1)'; };

  // ── iframe-Container ────────────────────────────────────────────
  var box = document.createElement('div');
  box.style.cssText =
    'position:fixed;bottom:92px;right:20px;width:380px;max-width:calc(100vw - 40px);' +
    'height:560px;max-height:calc(100vh - 120px);z-index:2147483000;border-radius:16px;' +
    'overflow:hidden;box-shadow:0 12px 48px rgba(0,0,0,.32);display:none;background:#fff';

  var frame = document.createElement('iframe');
  frame.style.cssText = 'width:100%;height:100%;border:none;display:block';
  frame.setAttribute('title', 'Chat-Assistent');
  frame.setAttribute('loading', 'lazy');
  // src erst beim ersten Öffnen setzen (spart Last)
  box.appendChild(frame);

  function toggle() {
    open = !open;
    if (open && !frame.src) {
      frame.src = BASE + '/qualify.php?s=' + encodeURIComponent(slug);
    }
    box.style.display = open ? 'block' : 'none';
    // Icon wechseln: Chat ↔ X
    btn.innerHTML = open
      ? '<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="#fff" ' +
        'stroke-width="2.5" stroke-linecap="round"><path d="M18 6 6 18M6 6l12 12"/></svg>'
      : '<svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="#fff" ' +
        'stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' +
        '<path d="M21 11.5a8.38 8.38 0 0 1-8.5 8.5 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 ' +
        '8.38 0 0 1-.9-3.8 8.38 8.38 0 0 1 8.5-8.5 8.38 8.38 0 0 1 8.5 8.5z"/></svg>';
  }
  btn.addEventListener('click', toggle);

  function mount() {
    document.body.appendChild(btn);
    document.body.appendChild(box);
  }
  if (document.body) {
    mount();
  } else {
    document.addEventListener('DOMContentLoaded', mount);
  }
})();
