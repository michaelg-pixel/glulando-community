/**
 * glulando -- Member Branding Social Icons Patch v1.0
 * 19.05.2026
 *
 * Ersetzt die textbasierten Social-Links in der Sidebar (#gl-branding-social)
 * durch SVG-Icons. Greift NICHT in member-branding.js ein -- beobachtet
 * stattdessen das vorhandene Element per MutationObserver und re-rendert
 * den Inhalt bei jeder Aenderung. Vollstaendig idempotent.
 *
 * Reihenfolge identisch zu renderSocialLinks() in member-branding.js:
 * instagram, youtube, facebook, tiktok, twitter, linkedin, website.
 */
(function () {
    'use strict';

    var TARGET_ID = 'gl-branding-social';
    var MARKER_ATTR = 'data-gl-icons-applied';

    // Lucide-style SVG-Pfade, 20x20 viewBox, stroke-currentColor.
    // Eigene minimale Pfade -- keine Brand-Assets, urheberrechtlich unbedenklich.
    var ICONS = {
        instagram: '<rect x="3" y="3" width="14" height="14" rx="4" ry="4"/>'
                 + '<circle cx="10" cy="10" r="3.2"/>'
                 + '<circle cx="14.3" cy="5.7" r="0.7" fill="currentColor" stroke="none"/>',
        youtube:   '<rect x="2" y="5" width="16" height="10" rx="2.5" ry="2.5"/>'
                 + '<polygon points="8.5,7.8 8.5,12.2 12.5,10" fill="currentColor" stroke="none"/>',
        facebook:  '<path d="M12 3h2.5v3H13c-.55 0-.8.28-.8.85V8h2.3l-.35 3H12.2v6H9.4v-6H7.5V8h1.9V6.4C9.4 4.5 10.3 3 12 3z"/>',
        tiktok:    '<path d="M13 3.2c.4 1.6 1.6 2.8 3.2 3v2.4c-1.3.1-2.5-.2-3.6-.9v4.9c0 3.2-3.5 5.1-6.1 3.4-2.6-1.7-2.5-5.4.1-7 .7-.4 1.5-.5 2.3-.4v2.4c-.3-.1-.6-.1-1 0-1.3.2-1.9 1.7-1.1 2.6.8.9 2.3.4 2.3-.9V3.2z"/>',
        twitter:   '<path d="M16.5 4h2.2l-4.8 5.5L19.5 17h-4.4l-3.4-4.5L7.8 17H5.6l5.1-5.9L4.5 4h4.5l3.1 4.1z"/>',
        linkedin:  '<rect x="3" y="3" width="14" height="14" rx="2" ry="2"/>'
                 + '<rect x="5.6" y="8.2" width="1.8" height="6" fill="currentColor" stroke="none"/>'
                 + '<circle cx="6.5" cy="6.4" r="1" fill="currentColor" stroke="none"/>'
                 + '<path d="M9.4 14.2v-6h1.7v.9c.3-.5 1-1 1.9-1 1.5 0 2.4.9 2.4 2.6v3.5h-1.8v-3.1c0-.8-.3-1.3-1.1-1.3-.7 0-1.2.5-1.2 1.3v3.1z" fill="currentColor" stroke="none"/>',
        website:   '<circle cx="10" cy="10" r="7"/>'
                 + '<ellipse cx="10" cy="10" rx="3.2" ry="7"/>'
                 + '<path d="M3 10h14"/>'
    };

    var ORDER = ['instagram','youtube','facebook','tiktok','twitter','linkedin','website'];

    function buildIconHtml(platform, url) {
        var path = ICONS[platform];
        if (!path) return '';
        var label = platform.charAt(0).toUpperCase() + platform.slice(1);
        return ''
            + '<a href="' + escAttr(url) + '" target="_blank" rel="noopener" '
            +   'title="' + label + '" aria-label="' + label + '" '
            +   'class="gl-social-icon" '
            +   'style="display:inline-flex;align-items:center;justify-content:center;'
            +          'width:30px;height:30px;margin:0 3px;border-radius:50%;'
            +          'color:rgba(255,255,255,.55);text-decoration:none;'
            +          'transition:color .15s ease, background .15s ease;">'
            +   '<svg viewBox="0 0 20 20" width="16" height="16" fill="none" '
            +        'stroke="currentColor" stroke-width="1.6" stroke-linecap="round" '
            +        'stroke-linejoin="round" aria-hidden="true">' + path + '</svg>'
            + '</a>';
    }

    function escAttr(s) {
        return String(s || '')
            .replace(/&/g, '&amp;')
            .replace(/"/g, '&quot;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;');
    }

    function ensureHoverStyle() {
        if (document.getElementById('gl-social-icons-style')) return;
        var s = document.createElement('style');
        s.id = 'gl-social-icons-style';
        s.textContent = ''
            + '.gl-social-icon:hover{color:#fff !important;background:rgba(255,255,255,.10);}'
            + '#gl-branding-social{padding:8px 12px 10px !important;text-align:center;'
            +   'display:flex;flex-wrap:wrap;justify-content:center;gap:2px;}';
        document.head.appendChild(s);
    }

    function extractLinksFromElement(el) {
        // Bestehende <a>-Tags auslesen (member-branding.js hat diese erzeugt).
        var anchors = el.querySelectorAll('a[href]');
        var map = {};
        anchors.forEach(function (a) {
            var label = (a.textContent || '').trim().toLowerCase();
            if (!label) return;
            if (ORDER.indexOf(label) === -1) return;
            map[label] = a.getAttribute('href');
        });
        return map;
    }

    function applyIcons(el) {
        if (!el) return;
        var links = extractLinksFromElement(el);
        var keys = Object.keys(links);
        if (!keys.length) return;

        // Bereits mit identischem Set umgesetzt? Dann nichts tun.
        var signature = ORDER.filter(function (k) { return links[k]; }).join('|');
        if (el.getAttribute(MARKER_ATTR) === signature) return;

        var html = ORDER
            .filter(function (k) { return links[k]; })
            .map(function (k) { return buildIconHtml(k, links[k]); })
            .join('');

        ensureHoverStyle();
        el.setAttribute(MARKER_ATTR, signature);
        el.innerHTML = html;
    }

    function tick() {
        var el = document.getElementById(TARGET_ID);
        if (el) applyIcons(el);
    }

    function init() {
        tick();
        try {
            var obs = new MutationObserver(function () { tick(); });
            obs.observe(document.body, { childList: true, subtree: true });
        } catch (e) {}
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
