/**
 * member-gc-cta-display.js
 * Zeigt den zeitgesteuerten CTA-Button im Coaching-Room fuer Members.
 * Liest CTA-Config aus dem Room-Objekt und blendet nach Delay ein.
 */
(function() {

    var ctaTimer = null;
    var ctaHideTimer = null;
    var ctaEl = null;

    // ★ Hook: Room-Join Response abfangen um CTA-Config zu lesen
    var _origFetch = window.fetch;
    window.fetch = async function(...args) {
        var response = await _origFetch.apply(this, args);

        try {
            var url = typeof args[0] === 'string' ? args[0] : args[0]?.url || '';
            if (url.includes('/group-coaching/') && url.includes('/join')) {
                var clone = response.clone();
                var data = await clone.json();
                var room = data?.data?.room || data?.room;
                if (room && room.cta_enabled && room.cta_url) {
                    scheduleCtaButton(room);
                }
            }
        } catch(e) { /* silent */ }

        return response;
    };

    function scheduleCtaButton(room) {
        clearTimers();
        var delayMs = (parseInt(room.cta_delay_minutes) || 0) * 60 * 1000;

        ctaTimer = setTimeout(function() {
            showCtaButton(room);

            // Auto-Hide wenn Duration gesetzt
            var dur = parseInt(room.cta_duration_minutes) || 0;
            if (dur > 0) {
                ctaHideTimer = setTimeout(hideCtaButton, dur * 60 * 1000);
            }
        }, delayMs);
    }

    function showCtaButton(room) {
        if (ctaEl) return;

        var color = room.cta_bg_color || '#EF4444';
        var text  = room.cta_text || 'Jetzt buchen';
        var url   = room.cta_url;
        var style = room.cta_style || 'sticky_bottom';
        var txtCol = luminance(color) > 0.4 ? '#111' : '#FFF';

        ctaEl = document.createElement('div');
        ctaEl.id = 'gc-cta-overlay';
        ctaEl.setAttribute('role', 'complementary');
        ctaEl.setAttribute('aria-label', 'Angebot');

        if (style === 'sticky_bottom') {
            ctaEl.style.cssText = 'position:fixed;bottom:0;left:0;right:0;z-index:9998;'
                + 'background:rgba(0,0,0,.85);backdrop-filter:blur(12px);'
                + 'padding:12px 16px;display:flex;align-items:center;justify-content:center;gap:12px;'
                + 'animation:gcCtaSlideUp .4s ease-out;';
        } else if (style === 'overlay') {
            ctaEl.style.cssText = 'position:fixed;top:50%;left:50%;transform:translate(-50%,-50%);z-index:9999;'
                + 'background:#fff;border-radius:16px;padding:24px 32px;text-align:center;'
                + 'box-shadow:0 20px 60px rgba(0,0,0,.3);animation:gcCtaFadeIn .3s ease-out;'
                + 'max-width:90vw;';
        } else {
            // inline — wird in den Chat injiziert
            ctaEl.style.cssText = 'margin:12px auto;text-align:center;padding:16px;'
                + 'background:var(--bg-secondary,#F3F4F6);border-radius:12px;';
        }

        var btnHtml = '<a href="' + escH(url) + '" target="_blank" rel="noopener" '
            + 'style="display:inline-block;background:' + color + ';color:' + txtCol
            + ';padding:12px 28px;border-radius:10px;font-size:15px;font-weight:700;'
            + 'text-decoration:none;box-shadow:0 4px 14px ' + color + '66;'
            + 'transition:transform .15s,box-shadow .15s;letter-spacing:.3px"'
            + ' onmouseover="this.style.transform=\'scale(1.05)\'"'
            + ' onmouseout="this.style.transform=\'scale(1)\'">'
            + escH(text) + '</a>';

        if (style === 'overlay') {
            ctaEl.innerHTML = '<div style="font-size:13px;color:#666;margin-bottom:12px">'
                + '\ud83d\udca1 Exklusives Angebot f\u00fcr diese Session</div>'
                + btnHtml
                + '<div style="margin-top:10px"><button onclick="document.getElementById(\'gc-cta-overlay\').style.display=\'none\'" '
                + 'style="background:none;border:none;color:#999;font-size:12px;cursor:pointer">'
                + 'Sp\u00e4ter erinnern</button></div>';
        } else {
            ctaEl.innerHTML = btnHtml;
            if (style === 'sticky_bottom') {
                ctaEl.innerHTML += '<button onclick="document.getElementById(\'gc-cta-overlay\').style.display=\'none\'" '
                    + 'style="background:none;border:none;color:#999;font-size:18px;cursor:pointer;padding:4px 8px">'
                    + '\u2715</button>';
            }
        }

        // Animation-Styles
        if (!document.getElementById('gc-cta-styles')) {
            var css = document.createElement('style');
            css.id = 'gc-cta-styles';
            css.textContent = '@keyframes gcCtaSlideUp{from{transform:translateY(100%);opacity:0}to{transform:translateY(0);opacity:1}}'
                + '@keyframes gcCtaFadeIn{from{opacity:0;transform:translate(-50%,-50%) scale(.9)}to{opacity:1;transform:translate(-50%,-50%) scale(1)}}';
            document.head.appendChild(css);
        }

        if (style === 'inline') {
            var chatArea = document.querySelector('.gc-messages,.coaching-messages,[data-gc-chat]');
            if (chatArea) { chatArea.appendChild(ctaEl); chatArea.scrollTop = chatArea.scrollHeight; }
            else document.body.appendChild(ctaEl);
        } else {
            document.body.appendChild(ctaEl);
        }
    }

    function hideCtaButton() {
        if (ctaEl) {
            ctaEl.style.transition = 'opacity .3s';
            ctaEl.style.opacity = '0';
            setTimeout(function() { if (ctaEl) { ctaEl.remove(); ctaEl = null; } }, 300);
        }
    }

    function clearTimers() {
        if (ctaTimer) { clearTimeout(ctaTimer); ctaTimer = null; }
        if (ctaHideTimer) { clearTimeout(ctaHideTimer); ctaHideTimer = null; }
        if (ctaEl) { ctaEl.remove(); ctaEl = null; }
    }

    function luminance(hex) {
        if (!hex || hex.length < 7) return 0;
        var r = parseInt(hex.slice(1,3),16)/255;
        var g = parseInt(hex.slice(3,5),16)/255;
        var b = parseInt(hex.slice(5,7),16)/255;
        r = r <= 0.03928 ? r/12.92 : Math.pow((r+0.055)/1.055,2.4);
        g = g <= 0.03928 ? g/12.92 : Math.pow((g+0.055)/1.055,2.4);
        b = b <= 0.03928 ? b/12.92 : Math.pow((b+0.055)/1.055,2.4);
        return 0.2126*r + 0.7152*g + 0.0722*b;
    }

    function escH(s) { return s ? s.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;') : ''; }

    // Cleanup bei Route-Wechsel
    if (typeof Router !== 'undefined' && Router.afterEach) {
        Router.afterEach(function(to) {
            if (!to || !to.includes('group-coaching')) clearTimers();
        });
    }

})();
