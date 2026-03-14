/**
 * glulando — Legal Footer Injector v2.0
 * v2.0 — Konfigurierbar: Layout, Farben, Spalten, Social, Mobile-Accordion
 *        Liest Config aus window.__GL_FOOTER_CONFIG__ (page_data.globalStyles.footer)
 * v1.2 — sticky CTA sits ABOVE footer; footer always visible at bottom
 */
(function() {
    var FOOTER_ID = 'gl-legal-footer';
    var DEFAULT_LINKS = [
        { label: 'Impressum', url: '/legal/impressum' },
        { label: 'Datenschutz', url: '/legal/datenschutz' },
        { label: 'AGB', url: '/legal/agb' }
    ];
    var SOCIAL_ICONS = {
        instagram: { icon: 'fa-instagram', color: '#E4405F' },
        youtube: { icon: 'fa-youtube', color: '#FF0000' },
        tiktok: { icon: 'fa-tiktok', color: '#000000' },
        linkedin: { icon: 'fa-linkedin', color: '#0A66C2' },
        facebook: { icon: 'fa-facebook', color: '#1877F2' },
        twitter: { icon: 'fa-x-twitter', color: '#000000' }
    };
    var PUBLIC_ROUTES = ['/p/', '/legal/', '/login', '/register', '/signup', '/webinars/', '/vsl/', '/guest'];

    function shouldInject() {
        var p = location.pathname;
        return PUBLIC_ROUTES.some(function(r) { return p.startsWith(r) || p === r.replace(/\/$/, ''); });
    }

    function getConfig() {
        var c = window.__GL_FOOTER_CONFIG__ || {};
        return {
            layout: c.layout || 'inline',
            bgColor: c.bgColor || 'transparent',
            textColor: c.textColor || '#6B7280',
            borderTop: c.borderTop || '1px solid #E5E7EB',
            fontSize: c.fontSize || 12,
            padding: c.padding || 12,
            columns: c.columns || 1,
            showPowered: c.showPowered !== false,
            copyrightText: c.copyrightText || '',
            companyName: c.companyName || '',
            companyDesc: c.companyDesc || '',
            links: c.links || DEFAULT_LINKS,
            social: c.social || {},
            adjustCookie: c.adjustCookie !== false,
            adjustSticky: c.adjustSticky !== false,
            adjustBubble: c.adjustBubble !== false
        };
    }

    function esc(s) { var d = document.createElement('span'); d.textContent = s || ''; return d.innerHTML; }
    function isMobile() { return window.innerWidth < 640; }

    function buildSocialHtml(social, textColor) {
        var keys = Object.keys(social).filter(function(k) { return social[k]; });
        if (!keys.length) return '';
        var h = '<div style="display:flex;gap:8px;margin-top:6px">';
        keys.forEach(function(k) {
            var s = SOCIAL_ICONS[k];
            if (!s) return;
            h += '<a href="' + esc(social[k]) + '" target="_blank" rel="noopener" style="width:28px;height:28px;border-radius:6px;display:flex;align-items:center;justify-content:center;background:' + textColor + '15;color:' + textColor + ';font-size:13px;text-decoration:none;transition:opacity .15s" onmouseover="this.style.opacity=0.7" onmouseout="this.style.opacity=1">'
                + '<i class="fab ' + s.icon + '"></i></a>';
        });
        return h + '</div>';
    }

    function buildLinksHtml(links, textColor, fontSize) {
        return links.map(function(l) {
            return '<a href="' + esc(l.url) + '" data-link style="color:' + textColor + ';text-decoration:none;font-size:' + fontSize + 'px;transition:opacity .15s" onmouseover="this.style.opacity=0.6" onmouseout="this.style.opacity=1">' + esc(l.label) + '</a>';
        }).join('<span style="color:' + textColor + '33;margin:0 6px">|</span>');
    }

    function buildInlineFooter(cfg) {
        var h = '<div style="text-align:center;padding:' + cfg.padding + 'px 16px;background:' + cfg.bgColor + ';border-top:' + cfg.borderTop + '">';
        h += buildLinksHtml(cfg.links, cfg.textColor, cfg.fontSize);
        if (cfg.copyrightText) {
            var yr = cfg.copyrightText.replace('{year}', new Date().getFullYear());
            h += '<div style="margin-top:6px;font-size:' + (cfg.fontSize - 1) + 'px;color:' + cfg.textColor + '99">' + esc(yr) + '</div>';
        }
        if (cfg.showPowered) h += '<div style="margin-top:4px;font-size:10px;color:' + cfg.textColor + '66">Powered by glulando</div>';
        return h + '</div>';
    }

    function buildColumnsFooter(cfg) {
        var cols = cfg.columns || 3;
        var mobile = isMobile();
        var pad = cfg.padding;
        var h = '<div style="background:' + cfg.bgColor + ';border-top:' + cfg.borderTop + ';padding:' + pad + 'px 16px ' + Math.round(pad * 0.5) + 'px">';

        if (mobile) {
            // Mobile: stacked, accordion for links
            if (cfg.companyName) {
                h += '<div style="margin-bottom:12px"><div style="color:' + cfg.textColor + ';font-weight:600;font-size:' + (cfg.fontSize + 2) + 'px">' + esc(cfg.companyName) + '</div>';
                if (cfg.companyDesc) h += '<div style="color:' + cfg.textColor + '99;font-size:' + cfg.fontSize + 'px;margin-top:4px;line-height:1.5">' + esc(cfg.companyDesc) + '</div>';
                h += '</div>';
            }
            // Accordion links
            if (cfg.links.length) {
                h += '<details style="border-top:1px solid ' + cfg.textColor + '22;padding:8px 0"><summary style="color:' + cfg.textColor + ';font-size:' + (cfg.fontSize + 1) + 'px;font-weight:500;cursor:pointer;padding:4px 0;list-style:none;display:flex;justify-content:space-between;align-items:center">Rechtliches & Info <span style="font-size:14px">▾</span></summary>';
                h += '<div style="padding:8px 0">';
                cfg.links.forEach(function(l) {
                    h += '<a href="' + esc(l.url) + '" data-link style="display:block;color:' + cfg.textColor + ';text-decoration:none;font-size:' + cfg.fontSize + 'px;padding:5px 0">' + esc(l.label) + '</a>';
                });
                h += '</div></details>';
            }
            h += buildSocialHtml(cfg.social, cfg.textColor);
        } else {
            // Desktop: grid
            h += '<div style="display:grid;grid-template-columns:repeat(' + cols + ',1fr);gap:24px;max-width:1100px;margin:0 auto">';
            // Col 1: Company
            h += '<div>';
            if (cfg.companyName) h += '<div style="color:' + cfg.textColor + ';font-weight:600;font-size:' + (cfg.fontSize + 2) + 'px;margin-bottom:6px">' + esc(cfg.companyName) + '</div>';
            if (cfg.companyDesc) h += '<div style="color:' + cfg.textColor + '99;font-size:' + cfg.fontSize + 'px;line-height:1.6">' + esc(cfg.companyDesc) + '</div>';
            h += '</div>';
            // Col 2: Links
            h += '<div>';
            h += '<div style="color:' + cfg.textColor + ';font-weight:600;font-size:' + (cfg.fontSize + 1) + 'px;margin-bottom:6px">Rechtliches</div>';
            cfg.links.forEach(function(l) {
                h += '<a href="' + esc(l.url) + '" data-link style="display:block;color:' + cfg.textColor + '99;text-decoration:none;font-size:' + cfg.fontSize + 'px;padding:3px 0;transition:color .15s" onmouseover="this.style.color=\'' + cfg.textColor + '\'" onmouseout="this.style.color=\'' + cfg.textColor + '99\'">' + esc(l.label) + '</a>';
            });
            h += '</div>';
            // Col 3+: Social
            if (cols >= 3) {
                h += '<div>';
                h += '<div style="color:' + cfg.textColor + ';font-weight:600;font-size:' + (cfg.fontSize + 1) + 'px;margin-bottom:6px">Folge uns</div>';
                h += buildSocialHtml(cfg.social, cfg.textColor);
                h += '</div>';
            }
            h += '</div>';
        }

        // Bottom bar
        var copy = cfg.copyrightText ? cfg.copyrightText.replace('{year}', new Date().getFullYear()) : '';
        h += '<div style="border-top:1px solid ' + cfg.textColor + '22;margin-top:' + Math.round(pad * 0.6) + 'px;padding-top:8px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:4px">';
        if (copy) h += '<span style="color:' + cfg.textColor + '66;font-size:' + (cfg.fontSize - 1) + 'px">' + esc(copy) + '</span>';
        if (cfg.showPowered) h += '<span style="color:' + cfg.textColor + '44;font-size:10px">Powered by glulando</span>';
        h += '</div></div>';
        return h;
    }

    function injectFooter() {
        if (!shouldInject()) { removeFooter(); return; }
        var cfg = getConfig();
        if (cfg.layout === 'hidden') { removeFooter(); return; }

        var existing = document.getElementById(FOOTER_ID);
        if (existing) existing.remove();

        var footer = document.createElement('div');
        footer.id = FOOTER_ID;
        footer.style.cssText = 'position:relative;z-index:10;width:100%;';

        if (cfg.layout === 'columns') {
            footer.innerHTML = buildColumnsFooter(cfg);
        } else {
            footer.innerHTML = buildInlineFooter(cfg);
        }

        // Append after page content (not fixed — scrolls with page)
        var lpWrap = document.getElementById('lp-wrap');
        if (lpWrap) { lpWrap.appendChild(footer); }
        else { document.body.appendChild(footer); }

        adjustElements(cfg);
    }

    function adjustElements(cfg) {
        var footer = document.getElementById(FOOTER_ID);
        if (!footer) return;

        // Sticky CTA: ensure it sits above footer
        if (cfg.adjustSticky) {
            var cta = document.querySelector('[id^="scta_"]');
            if (cta && window.getComputedStyle(cta).position === 'fixed') {
                cta.style.bottom = '0px';
            }
        }

        // Cookie banner: keep above footer area
        if (cfg.adjustCookie) {
            var cookie = document.querySelector('[id^="gl-cookie"], .gl-cookie-banner');
            if (cookie && window.getComputedStyle(cookie).position === 'fixed') {
                cookie.style.bottom = '0px';
            }
        }

        // Agent bubble: shift up if footer is large
        if (cfg.adjustBubble) {
            var bubble = document.getElementById('gl-agent-bubble-wrap');
            if (bubble) {
                var btn = bubble.querySelector('.gl-bubble-btn');
                if (btn) btn.style.marginBottom = '8px';
            }
        }
    }

    function removeFooter() {
        var f = document.getElementById(FOOTER_ID);
        if (f) f.remove();
    }

    // Public API for config updates from page data
    window.GLFooter = {
        setConfig: function(cfg) { window.__GL_FOOTER_CONFIG__ = cfg; injectFooter(); },
        refresh: injectFooter,
        remove: removeFooter
    };

    // Auto-inject on route changes
    if (window.Router && Router.afterEach) {
        Router.afterEach(function() { setTimeout(injectFooter, 100); });
    }
    var lastPath = location.pathname;
    var obs = new MutationObserver(function() {
        if (location.pathname !== lastPath) { lastPath = location.pathname; setTimeout(injectFooter, 150); }
    });
    obs.observe(document.body, { childList: true, subtree: true });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function() { setTimeout(injectFooter, 250); });
    } else { setTimeout(injectFooter, 250); }
    window.addEventListener('popstate', function() { setTimeout(injectFooter, 150); });
    window.addEventListener('resize', function() { var f = document.getElementById(FOOTER_ID); if (f) injectFooter(); });
})();
