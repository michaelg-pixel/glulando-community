/**
 * glulando.de — Webinar Preview Renderers v1.0
 * Rendert webinar_embed + webinar_optin in der oeffentlichen LP-Vorschau
 * mit echtem Video-Player, Live-Chat und CTA-Button
 */
(function() {
if (typeof LPBuilder === 'undefined' || !LPBuilder.openPreview) return;

// ── Hook into rEl via monkey-patching openPreview ──
var _origOpen = LPBuilder.openPreview;
LPBuilder.openPreview = function() {
    // Inject renderers before preview opens
    injectRenderers();
    _origOpen.call(LPBuilder);
};

function injectRenderers() {
    // Find the rEl function by patching Elements.render for preview context
    // Since rEl is local to preview-v2, we hook via element type registration
    if (window.__webinarRenderersInjected) return;
    window.__webinarRenderersInjected = true;

    // Store original LPBuilderElements.render if available
    if (window.LPBuilderElements) {
        var _origRender = window.LPBuilderElements.render;
        window.LPBuilderElements.render = function(el) {
            if (el.type === 'webinar_embed') return renderWebinarPlayer(el.content, el.styles);
            if (el.type === 'webinar_optin') return renderWebinarOptin(el.content, el.styles);
            return _origRender(el);
        };
    }
}

function esc(s) { return (s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }

// ═══════════════════════════════════════════
// WEBINAR EMBED — Player + Chat + CTA
// ═══════════════════════════════════════════
window.__lpWebinarEmbedRender = function(c, p) {
    return renderWebinarPlayer(c, {});
};

function renderWebinarPlayer(c, s) {
    if (!c.webinar_id) {
        return '<div style="border:2px dashed #8b5cf6;border-radius:12px;padding:40px;text-align:center;background:rgba(139,92,246,0.05)">'
            + '<div style="font-size:36px;margin-bottom:8px">\uD83C\uDFA5</div>'
            + '<div style="font-weight:700;color:#8b5cf6">Webinar-Element</div>'
            + '<div style="font-size:13px;color:#64748b">Kein Webinar ausgew&auml;hlt</div></div>';
    }

    var uid = 'we_' + Math.random().toString(36).substr(2, 6);
    var rad = s.borderRadius || '12px';
    var aspect = c.aspect === '4:3' ? '75%' : '56.25%';

    // Video Player
    var playerHtml = '<div style="position:relative;padding-bottom:' + aspect + ';background:#000;border-radius:' + rad + ' ' + rad + ' 0 0;overflow:hidden">'
        + '<div id="' + uid + '-player" style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;color:#fff;cursor:pointer" onclick="glWebinarPlay(\'' + uid + '\',' + esc(String(c.webinar_id)) + ')">';

    if (c.webinar_thumb) {
        playerHtml += '<img src="' + esc(c.webinar_thumb) + '" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover">';
    }
    playerHtml += '<div style="position:relative;z-index:2;width:72px;height:72px;border-radius:50%;background:rgba(255,255,255,.2);backdrop-filter:blur(8px);display:flex;align-items:center;justify-content:center">'
        + '<span style="font-size:32px;margin-left:4px">\u25B6</span></div>'
        + '</div></div>';

    // Layout: Player + optionaler Chat
    var html = '<div style="border-radius:' + rad + ';overflow:hidden;border:1px solid #e2e8f0;background:#0f0f23">';

    if (c.show_chat) {
        // Side-by-side auf Desktop, stacked auf Mobile
        html += '<div style="display:grid;grid-template-columns:1fr 300px;gap:0" class="grid">'
            + '<div>' + playerHtml + '</div>'
            + '<div style="background:#1a1a2e;display:flex;flex-direction:column;border-left:1px solid #2d2d44;min-height:300px">'
            + '<div style="padding:10px 14px;border-bottom:1px solid #2d2d44;font-size:12px;font-weight:600;color:#a5b4fc">\uD83D\uDCAC Live-Chat</div>'
            + '<div id="' + uid + '-chat" style="flex:1;overflow-y:auto;padding:10px 14px;font-size:13px;color:#94a3b8">'
            + '<div style="text-align:center;padding:20px 0;opacity:.5">Chat wird geladen...</div>'
            + '</div>'
            + '<div style="padding:8px 10px;border-top:1px solid #2d2d44;display:flex;gap:6px">'
            + '<input type="text" id="' + uid + '-chatinput" placeholder="Nachricht..." style="flex:1;padding:6px 10px;border:1px solid #2d2d44;border-radius:6px;background:#0f0f23;color:#e2e8f0;font-size:12px">'
            + '<button onclick="glWebinarChat(\'' + uid + '\',' + esc(String(c.webinar_id)) + ')" style="padding:6px 12px;background:#6366f1;color:#fff;border:none;border-radius:6px;font-size:12px;cursor:pointer">\u27A4</button>'
            + '</div></div>'
            + '</div>';
    } else {
        html += playerHtml;
    }

    // CTA Bar
    if (c.show_cta) {
        html += '<div id="' + uid + '-cta" style="padding:12px 16px;background:linear-gradient(135deg,#6366f1,#8b5cf6);text-align:center;display:none">'
            + '<span style="color:#fff;font-size:14px;font-weight:700">Angebot wird gleich freigeschaltet...</span>'
            + '</div>';
    }

    html += '</div>';

    // Info Bar
    html += '<div style="display:flex;align-items:center;justify-content:space-between;padding:10px 14px;background:#1e1b4b;border-radius:0 0 ' + rad + ' ' + rad + '">'
        + '<div style="display:flex;gap:6px">';
    if (c.show_chat) html += '<span style="background:#10b981;color:#fff;padding:2px 8px;border-radius:4px;font-size:10px;font-weight:600">\uD83D\uDCAC Chat</span>';
    if (c.show_cta) html += '<span style="background:#f59e0b;color:#fff;padding:2px 8px;border-radius:4px;font-size:10px;font-weight:600">\uD83C\uDFAF CTA</span>';
    html += '</div><span style="color:#a5b4fc;font-size:11px">' + esc(c.webinar_title || 'Webinar') + '</span></div>';

    return html;
}

// ═══════════════════════════════════════════
// WEBINAR OPTIN — Anmeldeformular
// ═══════════════════════════════════════════
window.__lpWebinarOptinRender = function(c, p) {
    return renderWebinarOptin(c, {});
};

function renderWebinarOptin(c, s) {
    var acc = s.accentColor || '#8b5cf6';
    var rad = s.borderRadius || '16px';
    var uid = 'wo_' + Math.random().toString(36).substr(2, 6);

    if (!c.webinar_id) {
        return '<div style="border:2px dashed #8b5cf6;border-radius:' + rad + ';padding:40px;text-align:center;background:rgba(139,92,246,0.05)">'
            + '<div style="font-size:36px;margin-bottom:8px">\uD83D\uDCC5</div>'
            + '<div style="font-weight:700;color:#8b5cf6">Webinar-Anmeldung</div>'
            + '<div style="font-size:13px;color:#64748b">Kein Webinar ausgew&auml;hlt</div></div>';
    }

    var html = '<div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:' + rad + ';padding:24px;max-width:440px;margin:0 auto">'
        + '<div style="text-align:center;margin-bottom:16px">'
        + '<div style="font-size:18px;font-weight:700;margin-bottom:4px">' + esc(c.headline || '') + '</div>'
        + (c.subtext ? '<div style="font-size:13px;color:#64748b">' + esc(c.subtext) + '</div>' : '')
        + '</div>';

    // Datum
    if (c.show_date_info && c.scheduled_at) {
        html += '<div style="display:flex;align-items:center;gap:8px;padding:10px 14px;background:' + acc + '12;border:1px solid ' + acc + '30;border-radius:10px;margin-bottom:14px">'
            + '<span style="font-size:20px">\uD83D\uDCC5</span>'
            + '<div><div style="font-size:13px;font-weight:600">' + esc(c.scheduled_at) + '</div>'
            + (c.duration_minutes ? '<div style="font-size:12px;color:#64748b">' + c.duration_minutes + ' Min.</div>' : '')
            + '</div></div>';
    }

    // Pl&auml;tze
    if (c.show_seats && c.seats_total) {
        var left = Math.max(0, (c.seats_total || 0) - (c.seats_sold || 0));
        var pct = Math.min(100, ((c.seats_sold || 0) / (c.seats_total || 1)) * 100);
        html += '<div style="margin-bottom:14px">'
            + '<div style="display:flex;justify-content:space-between;font-size:11px;color:#64748b;margin-bottom:4px">'
            + '<span>\uD83D\uDCBA ' + left + ' Pl&auml;tze frei</span><span>' + Math.round(pct) + '% belegt</span></div>'
            + '<div style="height:6px;background:#e2e8f0;border-radius:3px;overflow:hidden">'
            + '<div style="height:100%;width:' + pct + '%;background:' + (pct > 80 ? '#ef4444' : '#10b981') + ';border-radius:3px"></div></div></div>';
    }

    // Formular
    html += '<div id="' + uid + '-form">'
        + '<input type="text" id="' + uid + '-name" placeholder="Dein Name" style="width:100%;padding:10px 14px;border:1.5px solid #e2e8f0;border-radius:10px;font-size:13px;margin-bottom:8px;box-sizing:border-box">'
        + '<input type="email" id="' + uid + '-email" placeholder="Deine E-Mail-Adresse" style="width:100%;padding:10px 14px;border:1.5px solid #e2e8f0;border-radius:10px;font-size:13px;margin-bottom:8px;box-sizing:border-box">';
    if (c.show_phone) {
        html += '<input type="tel" id="' + uid + '-phone" placeholder="Telefon (optional)" style="width:100%;padding:10px 14px;border:1.5px solid #e2e8f0;border-radius:10px;font-size:13px;margin-bottom:8px;box-sizing:border-box">';
    }
    html += '<label style="display:flex;align-items:flex-start;gap:8px;font-size:11px;color:#64748b;cursor:pointer;margin-bottom:12px">'
        + '<input type="checkbox" id="' + uid + '-gdpr" style="margin-top:2px">'
        + '<span>' + esc(c.gdpr_text || 'Ich stimme der Verarbeitung meiner Daten zu.') + '</span></label>'
        + '<button onclick="glWebinarRegister(\'' + uid + '\',' + esc(String(c.webinar_id)) + ')" style="width:100%;padding:14px;border:none;border-radius:12px;background:' + acc + ';color:#fff;font-size:16px;font-weight:700;cursor:pointer">'
        + esc(c.button_text || 'Jetzt anmelden') + '</button>'
        + '<div style="text-align:center;margin-top:8px;font-size:10px;color:#94a3b8">\uD83D\uDD12 Deine Daten sind sicher.</div>'
        + '</div>'
        + '<div id="' + uid + '-success" style="display:none;text-align:center;padding:20px">'
        + '<div style="font-size:36px;margin-bottom:8px">\u2705</div>'
        + '<div style="font-weight:700;font-size:16px">' + esc(c.success_text || 'Geschafft!') + '</div>'
        + '</div>'
        + '</div>';

    return html;
}

// ═══════════════════════════════════════════
// Public JS Functions (injected into preview iframe)
// ═══════════════════════════════════════════

// Patch openPreview to inject webinar scripts
var _origOpen2 = LPBuilder.openPreview;
LPBuilder.openPreview = function() {
    _origOpen2.call(LPBuilder);
    // After preview renders, inject webinar JS into iframe
    setTimeout(injectWebinarScripts, 500);
};

function injectWebinarScripts() {
    var frame = document.getElementById('builder-preview-frame');
    if (!frame) return;
    var doc = frame.contentDocument || frame.contentWindow.document;
    if (!doc) return;

    var script = doc.createElement('script');
    script.textContent = ''
        + 'function glWebinarPlay(uid, wid) {'
        + '  var el = document.getElementById(uid + "-player");'
        + '  if (!el) return;'
        + '  fetch("/api/v1/vsl-public/" + wid).then(function(r){return r.json()}).then(function(d){'
        + '    var url = d?.data?.vsl?.video_url || d?.data?.webinar?.video_url || "";'
        + '    if (!url) { el.innerHTML = "<div style=\\"padding:40px;text-align:center;color:#fff\\">Kein Video verf\\u00fcgbar</div>"; return; }'
        + '    if (url.indexOf("iframe.mediadelivery.net") >= 0 || url.indexOf("bunny") >= 0) {'
        + '      el.innerHTML = "<iframe src=\\"" + url + "\\" style=\\"position:absolute;inset:0;width:100%;height:100%;border:none\\" allow=\\"autoplay;fullscreen\\" allowfullscreen></iframe>";'
        + '    } else {'
        + '      el.innerHTML = "<video src=\\"" + url + "\\" style=\\"position:absolute;inset:0;width:100%;height:100%;object-fit:contain\\" controls autoplay></video>";'
        + '    }'
        + '    var cta = document.getElementById(uid + "-cta");'
        + '    if (cta) { setTimeout(function(){ cta.style.display = "block"; }, 5000); }'
        + '  }).catch(function(){ el.innerHTML = "<div style=\\"padding:40px;text-align:center;color:#ef4444\\">Fehler beim Laden</div>"; });'
        + '}'

        + 'function glWebinarChat(uid, wid) {'
        + '  var input = document.getElementById(uid + "-chatinput");'
        + '  var msg = input ? input.value.trim() : "";'
        + '  if (!msg) return;'
        + '  input.value = "";'
        + '  var chat = document.getElementById(uid + "-chat");'
        + '  if (chat) {'
        + '    var m = document.createElement("div");'
        + '    m.style.cssText = "margin-bottom:8px;padding:6px 10px;background:#2d2d44;border-radius:8px;font-size:12px;color:#e2e8f0";'
        + '    m.innerHTML = "<strong style=\\"color:#a5b4fc\\">Du:</strong> " + msg.replace(/</g,"&lt;");'
        + '    chat.appendChild(m);'
        + '    chat.scrollTop = chat.scrollHeight;'
        + '  }'
        + '}'

        + 'function glWebinarRegister(uid, wid) {'
        + '  var gdpr = document.getElementById(uid + "-gdpr");'
        + '  if (gdpr && !gdpr.checked) { alert("Bitte Datenschutz best\\u00e4tigen"); return; }'
        + '  var name = document.getElementById(uid + "-name")?.value || "";'
        + '  var email = document.getElementById(uid + "-email")?.value || "";'
        + '  if (!email) { alert("Bitte E-Mail eingeben"); return; }'
        + '  document.getElementById(uid + "-form").style.display = "none";'
        + '  document.getElementById(uid + "-success").style.display = "block";'
        + '}';

    doc.body.appendChild(script);
}

})();
