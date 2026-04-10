/**
 * glulando.de — Webinar Preview Renderers v1.1
 * v1.1: Post-process iframe DOM statt rEl-Hook (rEl ist lokal/nicht patchbar)
 * Rendert webinar_embed + webinar_optin in der LP-Vorschau + oeffentlichen Seite
 */
(function() {
if (typeof LPBuilder === 'undefined') return;

function esc(s) { return (s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }

// ── Patch openPreview: nach dem Rendern Platzhalter ersetzen ──
var _origOpen = LPBuilder.openPreview;
LPBuilder.openPreview = function() {
    _origOpen.call(LPBuilder);
    // Wait for iframe to be written, then replace placeholders + inject JS
    setTimeout(postProcessPreview, 300);
};

function postProcessPreview() {
    var frame = document.getElementById('builder-preview-frame');
    if (!frame) return;
    var doc = frame.contentDocument || frame.contentWindow.document;
    if (!doc || !doc.body) return;

    var data = LPBuilder.getData();
    if (!data || !data.sections) return;

    // Collect all webinar elements from page data
    var webinarEls = [];
    (data.sections || []).forEach(function(sec) {
        (sec.columns || []).forEach(function(col) {
            (col.elements || []).forEach(function(el) {
                if (el.type === 'webinar_embed' || el.type === 'webinar_optin') {
                    webinarEls.push(el);
                }
            });
        });
    });

    if (!webinarEls.length) return;

    // Find placeholder divs in iframe and replace them
    var placeholders = doc.querySelectorAll('.ew');
    var wpIdx = 0;
    placeholders.forEach(function(ph) {
        var inner = ph.innerHTML.trim();
        // Match the default placeholder pattern: [webinar_embed] or [webinar_optin]
        if (inner.indexOf('[webinar_embed]') >= 0) {
            var el = webinarEls.find(function(e) { return e.type === 'webinar_embed'; });
            if (el) { ph.innerHTML = renderWebinarPlayer(el.content || {}, el.styles || {}); }
        } else if (inner.indexOf('[webinar_optin]') >= 0) {
            var el = webinarEls.find(function(e) { return e.type === 'webinar_optin'; });
            if (el) { ph.innerHTML = renderWebinarOptin(el.content || {}, el.styles || {}); }
        }
    });

    // Inject webinar JS functions into iframe
    injectWebinarScripts(doc);
}

// ═══════════════════════════════════════════
// WEBINAR EMBED — Player + Chat + CTA
// ═══════════════════════════════════════════
function renderWebinarPlayer(c, s) {
    if (!c.webinar_id) return '<div style="padding:40px;text-align:center;color:#8b5cf6;font-size:14px">Kein Webinar ausgew&auml;hlt</div>';

    var uid = 'we_' + Math.random().toString(36).substr(2, 6);
    var rad = s.borderRadius || '12px';
    var aspect = c.aspect === '4:3' ? '75%' : '56.25%';
    var thumb = c.webinar_thumb
        ? '<img src="' + esc(c.webinar_thumb) + '" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover">'
        : '<div style="position:absolute;inset:0;background:linear-gradient(135deg,#1e1b4b,#312e81)"></div>';

    var html = '<div style="border-radius:' + rad + ';overflow:hidden;border:1px solid #1e1b4b;background:#0f0f23">';

    // Player + optional Chat side by side
    if (c.show_chat) {
        html += '<div style="display:grid;grid-template-columns:1fr 280px;gap:0">'
            + '<div style="position:relative;padding-bottom:' + aspect + ';background:#000">'
            + '<div id="' + uid + '-player" style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;color:#fff;cursor:pointer" onclick="glWPlay(\'' + uid + '\',' + c.webinar_id + ')">'
            + thumb
            + '<div style="position:relative;z-index:2;width:72px;height:72px;border-radius:50%;background:rgba(255,255,255,.15);backdrop-filter:blur(8px);display:flex;align-items:center;justify-content:center">'
            + '<span style="font-size:32px;margin-left:4px">\u25B6</span></div></div></div>'
            + '<div style="background:#1a1a2e;display:flex;flex-direction:column;border-left:1px solid #2d2d44">'
            + '<div style="padding:10px 14px;border-bottom:1px solid #2d2d44;font-size:12px;font-weight:600;color:#a5b4fc;display:flex;align-items:center;justify-content:space-between">'
            + '<span>\uD83D\uDCAC Live-Chat</span><span id="' + uid + '-viewers" style="font-size:10px;color:#6366f1">\uD83D\uDC64 --</span></div>'
            + '<div id="' + uid + '-chat" style="flex:1;overflow-y:auto;padding:10px 14px;font-size:12px;color:#94a3b8;min-height:200px">'
            + '<div style="text-align:center;padding:20px 0;opacity:.4;font-size:11px">Willkommen im Chat!</div></div>'
            + '<div style="padding:8px 10px;border-top:1px solid #2d2d44;display:flex;gap:6px">'
            + '<input type="text" id="' + uid + '-input" placeholder="Nachricht..." style="flex:1;padding:6px 10px;border:1px solid #2d2d44;border-radius:6px;background:#0f0f23;color:#e2e8f0;font-size:12px" onkeydown="if(event.key===\'Enter\')glWChat(\'' + uid + '\')">'
            + '<button onclick="glWChat(\'' + uid + '\')" style="padding:6px 12px;background:#6366f1;color:#fff;border:none;border-radius:6px;font-size:12px;cursor:pointer">\u27A4</button>'
            + '</div></div></div>';
    } else {
        html += '<div style="position:relative;padding-bottom:' + aspect + ';background:#000">'
            + '<div id="' + uid + '-player" style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;color:#fff;cursor:pointer" onclick="glWPlay(\'' + uid + '\',' + c.webinar_id + ')">'
            + thumb
            + '<div style="position:relative;z-index:2;width:72px;height:72px;border-radius:50%;background:rgba(255,255,255,.15);backdrop-filter:blur(8px);display:flex;align-items:center;justify-content:center">'
            + '<span style="font-size:32px;margin-left:4px">\u25B6</span></div></div></div>';
    }

    // CTA Bar (hidden, shows after delay)
    if (c.show_cta) {
        html += '<div id="' + uid + '-cta" style="padding:14px 16px;background:linear-gradient(135deg,#6366f1,#8b5cf6);text-align:center;display:none">'
            + '<span style="color:#fff;font-size:15px;font-weight:700">\uD83C\uDFAF Angebot wird freigeschaltet...</span></div>';
    }

    html += '<div style="padding:8px 14px;background:#1e1b4b;display:flex;align-items:center;justify-content:space-between">'
        + '<span style="color:#a5b4fc;font-size:11px">' + esc(c.webinar_title || 'Webinar') + '</span>'
        + '<span style="color:#6366f1;font-size:10px">\uD83D\uDD34 LIVE</span></div>';

    html += '</div>';
    return html;
}

// ═══════════════════════════════════════════
// WEBINAR OPTIN — Anmeldeformular
// ═══════════════════════════════════════════
function renderWebinarOptin(c, s) {
    var acc = s.accentColor || '#8b5cf6';
    var rad = s.borderRadius || '16px';
    var uid = 'wo_' + Math.random().toString(36).substr(2, 6);

    if (!c.webinar_id) return '<div style="padding:40px;text-align:center;color:#8b5cf6;font-size:14px">Kein Webinar ausgew&auml;hlt</div>';

    var html = '<div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:' + rad + ';padding:24px;max-width:440px;margin:0 auto">'
        + '<div style="text-align:center;margin-bottom:16px">'
        + '<div style="font-size:18px;font-weight:700;margin-bottom:4px">' + esc(c.headline || '') + '</div>'
        + (c.subtext ? '<div style="font-size:13px;color:#64748b">' + esc(c.subtext) + '</div>' : '') + '</div>';

    if (c.show_date_info && c.scheduled_at) {
        html += '<div style="display:flex;align-items:center;gap:8px;padding:10px 14px;background:' + acc + '12;border:1px solid ' + acc + '30;border-radius:10px;margin-bottom:14px">'
            + '<span style="font-size:20px">\uD83D\uDCC5</span>'
            + '<div style="font-size:13px;font-weight:600">' + esc(c.scheduled_at) + (c.duration_minutes ? ' &middot; ' + c.duration_minutes + ' Min.' : '') + '</div></div>';
    }

    if (c.show_seats && c.seats_total) {
        var left = Math.max(0, (c.seats_total || 0) - (c.seats_sold || 0));
        var pct = Math.min(100, ((c.seats_sold || 0) / (c.seats_total || 1)) * 100);
        html += '<div style="margin-bottom:14px"><div style="display:flex;justify-content:space-between;font-size:11px;color:#64748b;margin-bottom:4px">'
            + '<span>\uD83D\uDCBA ' + left + ' frei</span><span>' + Math.round(pct) + '% belegt</span></div>'
            + '<div style="height:6px;background:#e2e8f0;border-radius:3px;overflow:hidden"><div style="height:100%;width:' + pct + '%;background:' + (pct > 80 ? '#ef4444' : '#10b981') + ';border-radius:3px"></div></div></div>';
    }

    html += '<div id="' + uid + '-form">'
        + '<input type="text" id="' + uid + '-n" placeholder="Dein Name" style="width:100%;padding:10px 14px;border:1.5px solid #e2e8f0;border-radius:10px;font-size:13px;margin-bottom:8px;box-sizing:border-box">'
        + '<input type="email" id="' + uid + '-e" placeholder="Deine E-Mail" style="width:100%;padding:10px 14px;border:1.5px solid #e2e8f0;border-radius:10px;font-size:13px;margin-bottom:8px;box-sizing:border-box">';
    if (c.show_phone) html += '<input type="tel" id="' + uid + '-p" placeholder="Telefon (optional)" style="width:100%;padding:10px 14px;border:1.5px solid #e2e8f0;border-radius:10px;font-size:13px;margin-bottom:8px;box-sizing:border-box">';
    html += '<label style="display:flex;align-items:flex-start;gap:8px;font-size:11px;color:#64748b;cursor:pointer;margin-bottom:12px">'
        + '<input type="checkbox" id="' + uid + '-g" style="margin-top:2px"><span>' + esc(c.gdpr_text || 'Datenschutz akzeptieren') + '</span></label>'
        + '<button onclick="glWReg(\'' + uid + '\')" style="width:100%;padding:14px;border:none;border-radius:12px;background:' + acc + ';color:#fff;font-size:16px;font-weight:700;cursor:pointer">' + esc(c.button_text || 'Jetzt anmelden') + '</button>'
        + '<div style="text-align:center;margin-top:8px;font-size:10px;color:#94a3b8">\uD83D\uDD12 Kein Spam.</div></div>'
        + '<div id="' + uid + '-ok" style="display:none;text-align:center;padding:20px"><div style="font-size:36px;margin-bottom:8px">\u2705</div>'
        + '<div style="font-weight:700">' + esc(c.success_text || 'Geschafft!') + '</div></div></div>';
    return html;
}

// ═══════════════════════════════════════════
// Iframe JS injection
// ═══════════════════════════════════════════
function injectWebinarScripts(doc) {
    if (doc.getElementById('gl-webinar-scripts')) return;
    var s = doc.createElement('script');
    s.id = 'gl-webinar-scripts';
    s.textContent = [
        'function glWPlay(uid, wid) {',
        '  var el = document.getElementById(uid + "-player"); if (!el) return;',
        '  el.style.cursor = "default";',
        '  el.onclick = null;',
        '  fetch("/api/v1/vsl-public/" + wid).then(function(r){return r.json()}).then(function(d){',
        '    var url = d && d.data && d.data.vsl ? d.data.vsl.video_url : (d && d.data && d.data.webinar ? d.data.webinar.video_url : "");',
        '    if (!url) { el.innerHTML = "<div style=\\"padding:40px;text-align:center;color:#fff\\">Kein Video</div>"; return; }',
        '    if (url.indexOf("iframe") >= 0 || url.indexOf("bunny") >= 0) {',
        '      el.innerHTML = "<iframe src=\\"" + url + "\\" style=\\"position:absolute;inset:0;width:100%;height:100%;border:none\\" allow=\\"autoplay;fullscreen\\" allowfullscreen></iframe>";',
        '    } else {',
        '      el.innerHTML = "<video src=\\"" + url + "\\" style=\\"position:absolute;inset:0;width:100%;height:100%;object-fit:contain\\" controls autoplay></video>";',
        '    }',
        '    var cta = document.getElementById(uid + "-cta");',
        '    if (cta) setTimeout(function(){ cta.style.display = "block"; }, 5000);',
        '  }).catch(function(){ el.innerHTML = "<div style=\\"padding:40px;text-align:center;color:#ef4444\\">Ladefehler</div>"; });',
        '}',
        'function glWChat(uid) {',
        '  var inp = document.getElementById(uid + "-input"); if (!inp) return;',
        '  var msg = inp.value.trim(); if (!msg) return; inp.value = "";',
        '  var chat = document.getElementById(uid + "-chat"); if (!chat) return;',
        '  var m = document.createElement("div");',
        '  m.style.cssText = "margin-bottom:6px;padding:5px 8px;background:#2d2d44;border-radius:6px;font-size:12px;color:#e2e8f0";',
        '  m.innerHTML = "<strong style=\\"color:#a5b4fc\\">Du:</strong> " + msg.replace(/</g,"&lt;");',
        '  chat.appendChild(m); chat.scrollTop = chat.scrollHeight;',
        '}',
        'function glWReg(uid) {',
        '  var g = document.getElementById(uid + "-g");',
        '  if (g && !g.checked) { alert("Bitte Datenschutz best\\u00e4tigen"); return; }',
        '  var e = document.getElementById(uid + "-e");',
        '  if (!e || !e.value.trim()) { alert("Bitte E-Mail eingeben"); return; }',
        '  document.getElementById(uid + "-form").style.display = "none";',
        '  document.getElementById(uid + "-ok").style.display = "block";',
        '}'
    ].join('\n');
    doc.body.appendChild(s);
}

})();
