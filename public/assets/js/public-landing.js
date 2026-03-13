/**
 * glulando — Public Landing Page v1.6
 * v1.6: Re-execute inline scripts instead of stripping (fixes counter/countdown in SPA)
 */

async function PagePublicLanding({ slug }, el) {
    const nav = document.querySelector('.sidebar') || document.getElementById('sidebar');
    if (nav) nav.style.display = 'none';
    const main = document.querySelector('.main-content') || document.getElementById('main-content');
    if (main) { main.style.marginLeft = '0'; main.style.padding = '0'; }

    el.style.cssText = 'min-height:100vh;padding:0;margin:0;max-width:100%;';
    el.innerHTML = '<div style="display:flex;align-items:center;justify-content:center;min-height:60vh;"><div class="spinner"></div></div>';

    const resp = await _lpFetch(slug);
    const p = resp?.data?.page || resp?.page || null;
    if (!p) { el.innerHTML = _lpNotFound(); return; }

    document.title = p.meta_title || p.title || 'Willkommen';
    if (p.meta_description) { const m = document.createElement('meta'); m.name='description'; m.content=p.meta_description; document.head.appendChild(m); }
    if (p.og_image_url) { const m = document.createElement('meta'); m.setAttribute('property','og:image'); m.content=p.og_image_url; document.head.appendChild(m); }
    if (p.custom_css) { const s = document.createElement('style'); s.textContent = p.custom_css; document.head.appendChild(s); }

    const isFullPage = p.body_html && (p.body_html.includes('<style') || p.body_html.includes('<!DOCTYPE') || p.body_html.includes('<html'));
    if (isFullPage) {
        el.innerHTML = _lpRenderFull(p);
    } else {
        el.innerHTML = _lpRender(p);
    }

    // Re-execute inline scripts (innerHTML doesn't run them in SPA mode)
    _lpExecScripts(el);

    _lpBindEvents(el, p, slug);

    // Fallback: animate any counters/countdowns not yet handled by inline scripts
    setTimeout(function() {
        _lpAnimateCounters(el);
        _lpRunCountdowns(el);
    }, 400);
}

async function _lpFetch(slug) {
    try {
        const res = await fetch('/api/v1/p/' + slug);
        if (!res.ok) return null;
        return await res.json();
    } catch { return null; }
}

/** Re-execute script tags that were set via innerHTML (which doesn't execute them) */
function _lpExecScripts(container) {
    container.querySelectorAll('script').forEach(function(old) {
        var ns = document.createElement('script');
        if (old.src) { ns.src = old.src; }
        else { ns.textContent = old.textContent; }
        old.parentNode.replaceChild(ns, old);
    });
}

/** Animate [data-cnt] counter elements — skips already-animated ones */
function _lpAnimateCounters(container) {
    var els = container.querySelectorAll('[data-cnt]');
    if (!els.length) return;
    els.forEach(function(el) {
        if (el.dataset.cntDone) return; // already animated by inline script
        el.dataset.cntDone = '1';
        var target = parseFloat(el.dataset.cnt) || 0;
        var suffix = el.dataset.cntSuffix || '';
        var dur = (parseFloat(el.dataset.cntDur) || 2) * 1000;
        var dir = el.dataset.cntDir || 'up';
        var isFloat = String(target).indexOf('.') >= 0;
        var dec = isFloat ? 1 : 0;
        var startVal = dir === 'down' ? target * 2 : 0;
        var endVal = target;
        var startTime = performance.now();

        function step(now) {
            var progress = Math.min((now - startTime) / dur, 1);
            progress = 1 - Math.pow(1 - progress, 3);
            var val = startVal + (endVal - startVal) * progress;
            el.textContent = val.toFixed(dec).replace(/\B(?=(\d{3})+(?!\d))/g, '.') + suffix;
            if (progress < 1) requestAnimationFrame(step);
        }
        requestAnimationFrame(step);
    });
}

/** Run [data-cd-el] countdown elements — skips already-running ones */
function _lpRunCountdowns(container) {
    container.querySelectorAll('[data-cd-el]').forEach(function(w) {
        if (w.dataset.cdRunning) return; // already started by inline script
        w.dataset.cdRunning = '1';
        var dur = parseInt(w.dataset.cdDur) || 900;
        var ea = w.dataset.cdAction || 'text';
        var et = w.dataset.cdExptext || 'Abgelaufen';
        var ru = w.dataset.cdRedirect || '';
        var eh = w.dataset.cdHtml || '';
        var fd = w.dataset.cdFixed || '';
        var sd = w.dataset.cdDays === '1';
        var end;
        if (fd) { end = new Date(fd).getTime(); }
        else {
            var k = 'gl_pv_' + w.id;
            var s = sessionStorage.getItem(k);
            if (!s) { s = Date.now() + dur * 1000; sessionStorage.setItem(k, s); }
            end = parseInt(s);
        }
        var ds = w.querySelectorAll('.gl-cd-d');
        function update() {
            var r = Math.max(0, Math.floor((end - Date.now()) / 1000));
            var dd, hh, mm, ss;
            if (sd) {
                dd = Math.floor(r / 86400); hh = Math.floor((r % 86400) / 3600);
                mm = Math.floor((r % 3600) / 60); ss = r % 60;
                if (ds[0]) ds[0].textContent = String(dd).padStart(2, '0');
                if (ds[1]) ds[1].textContent = String(hh).padStart(2, '0');
                if (ds[2]) ds[2].textContent = String(mm).padStart(2, '0');
                if (ds[3]) ds[3].textContent = String(ss).padStart(2, '0');
            } else {
                hh = Math.floor(r / 3600); mm = Math.floor((r % 3600) / 60); ss = r % 60;
                if (ds[0]) ds[0].textContent = String(hh).padStart(2, '0');
                if (ds[1]) ds[1].textContent = String(mm).padStart(2, '0');
                if (ds[2]) ds[2].textContent = String(ss).padStart(2, '0');
            }
            if (r <= 0) {
                clearInterval(iv);
                if (ea === 'hide') w.style.display = 'none';
                else if (ea === 'redirect' && ru) window.location.href = ru;
                else if (ea === 'text') w.innerHTML = '<div style="padding:16px;text-align:center;font-weight:700;font-size:18px;opacity:.7">' + et + '</div>';
                else if (ea === 'optin' || ea === 'html') { try { w.outerHTML = decodeURIComponent(eh); } catch(e) { w.innerHTML = et; } }
            }
        }
        var iv = setInterval(update, 1000);
        update();
    });
}

function _lpRenderFull(p) {
    var html = p.body_html;
    if (html.includes('<body')) {
        var bodyMatch = html.match(/<body[^>]*>([\s\S]*?)<\/body>/i);
        var styleMatch = html.match(/<style[\s\S]*?<\/style>/gi);
        html = (styleMatch ? styleMatch.join('\n') : '') + (bodyMatch ? bodyMatch[1] : html);
    }
    return '<div id="lp-wrap" style="min-height:100vh;">' + html + '</div>';
}

function _lpRender(p) {
    var bg  = p.background_color || '#FFFFFF';
    var fg  = p.text_color       || '#111111';
    var pri = p.primary_color    || '#1E40AF';
    var cta = p.cta_color        || pri;
    var ff  = p.font_family      || 'Inter';

    return '<div id="lp-wrap" style="background:' + bg + ';color:' + fg + ';font-family:\'' + ff + '\',sans-serif;min-height:100vh;">'
        + '<div style="max-width:720px;margin:0 auto;padding:48px 20px 32px;text-align:center;">'
        + (p.hero_image_url ? '<img src="' + H.esc(p.hero_image_url) + '" alt="" style="max-width:100%;max-height:240px;object-fit:contain;margin-bottom:32px;border-radius:12px;">' : '')
        + (p.headline ? '<h1 style="font-size:clamp(24px,5vw,42px);font-weight:800;line-height:1.2;margin:0 0 16px;">' + H.esc(p.headline) + '</h1>' : '')
        + (p.subheadline ? '<p style="font-size:clamp(16px,3vw,22px);opacity:.75;margin:0 0 32px;line-height:1.5;">' + H.esc(p.subheadline) + '</p>' : '')
        + (p.cta_text && p.cta_url && !p.optin_enabled ? '<a href="' + H.esc(p.cta_url) + '" class="lp-cta-btn" style="display:inline-block;background:' + cta + ';color:#fff;padding:16px 40px;border-radius:10px;font-size:18px;font-weight:700;text-decoration:none;box-shadow:0 4px 20px ' + cta + '55;transition:transform .15s,box-shadow .15s;">' + H.esc(p.cta_text) + '</a>' : '')
        + '</div>'
        + (p.body_html ? '<div style="max-width:720px;margin:0 auto;padding:0 20px 40px;" id="lp-body">' + p.body_html + '</div>' : '')
        + (p.optin_enabled ? '<div style="max-width:520px;margin:0 auto;padding:0 20px 56px;"><div id="lp-optin" style="background:' + _lpLighten(bg) + ';border:1px solid ' + pri + '33;border-radius:16px;padding:32px 28px;text-align:center;">'
            + (p.optin_headline ? '<h2 style="font-size:22px;font-weight:700;margin:0 0 24px;">' + H.esc(p.optin_headline) + '</h2>' : '')
            + '<div style="display:flex;flex-direction:column;gap:12px;" id="optin-form">'
            + '<input id="lp-name" class="form-input" placeholder="Dein Vorname" style="text-align:center;font-size:16px;padding:14px;">'
            + '<input id="lp-email" class="form-input" type="email" placeholder="Deine E-Mail-Adresse" style="text-align:center;font-size:16px;padding:14px;">'
            + '<button id="lp-submit" style="background:' + cta + ';color:#fff;border:none;border-radius:10px;padding:16px;font-size:17px;font-weight:700;cursor:pointer;box-shadow:0 4px 20px ' + cta + '55;">' + H.esc(p.optin_button_text || 'Jetzt kostenlos anmelden') + ' \u2192</button>'
            + '<p style="font-size:12px;opacity:.55;margin:4px 0 0;">\ud83d\udd12 Kein Spam. Jederzeit abmeldbar.</p>'
            + '</div>'
            + '<div id="optin-success" style="display:none;padding:24px 0;"><div style="font-size:48px;margin-bottom:12px;">\ud83c\udf89</div><h3 style="font-size:20px;font-weight:700;margin:0 0 8px;">Du bist dabei!</h3><p style="opacity:.7;margin:0;">Du wirst gleich weitergeleitet...</p></div>'
            + '</div></div>' : '')
        + '<div style="text-align:center;padding:24px;font-size:12px;opacity:.35;border-top:1px solid ' + fg + '11;">Powered by glulando</div>'
        + '</div>'
        + '<style>#lp-body img{max-width:100%;border-radius:8px}#lp-body h2,#lp-body h3{margin-top:28px}#lp-body p{line-height:1.7;margin-bottom:14px}.lp-cta-btn:hover{transform:translateY(-2px);box-shadow:0 8px 28px ' + cta + '77!important}@media(max-width:480px){#lp-optin{padding:24px 16px;border-radius:12px}}</style>';
}

function _lpBindEvents(el, p, slug) {
    var submitBtn = el.querySelector('#lp-submit');
    if (!submitBtn) return;

    submitBtn.addEventListener('click', async function() {
        var name  = document.getElementById('lp-name')?.value?.trim() || '';
        var email = document.getElementById('lp-email')?.value?.trim() || '';
        if (!email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) { _lpShake('lp-email'); return; }

        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span style="border:2px solid #fff3;border-top-color:#fff;display:inline-block;width:18px;height:18px;border-radius:50%;animation:spin .8s linear infinite;"></span>';

        try {
            var res  = await fetch('/api/v1/p/' + slug + '/optin', { method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({ email: email, name: name }) });
            var json = await res.json();
            var formEl = document.getElementById('optin-form');
            var succEl = document.getElementById('optin-success');
            if (formEl) formEl.style.display = 'none';
            if (succEl) succEl.style.display = 'block';

            var customRedirect = json?.data?.redirect_url || p.optin_redirect_url;
            setTimeout(function() {
                if (customRedirect && (customRedirect.startsWith('http') || customRedirect.startsWith('/'))) {
                    if (customRedirect.startsWith('http')) window.location.href = customRedirect;
                    else Router.navigate('/register?' + new URLSearchParams({ email: email, name: name, redirect: customRedirect }));
                } else {
                    Router.navigate('/register?' + new URLSearchParams({ email: email, name: name }));
                }
            }, 1500);
        } catch(e) {
            submitBtn.disabled = false;
            submitBtn.textContent = p.optin_button_text || 'Jetzt kostenlos anmelden';
        }
    });

    ['lp-name', 'lp-email'].forEach(function(id) {
        var inp = document.getElementById(id);
        if (inp) inp.addEventListener('keydown', function(e) { if (e.key === 'Enter') submitBtn.click(); });
    });
}

function _lpShake(id) {
    var el = document.getElementById(id);
    if (!el) return;
    el.style.border = '2px solid #EF4444';
    setTimeout(function() { el.style.border = ''; }, 2000);
}

function _lpLighten(hex) {
    return (hex === '#FFFFFF' || hex === '#ffffff') ? '#F8FAFC' : hex + '22';
}

function _lpNotFound() {
    return '<div style="display:flex;flex-direction:column;align-items:center;justify-content:center;min-height:80vh;text-align:center;padding:32px;">'
        + '<div style="font-size:64px;margin-bottom:16px;">\ud83d\udd0d</div>'
        + '<h2 style="font-size:22px;font-weight:700;margin:0 0 8px;">Seite nicht gefunden</h2>'
        + '<p style="color:#6B7280;margin:0 0 24px;">Diese Seite existiert nicht oder ist nicht \u00f6ffentlich.</p>'
        + '<a href="/" style="background:#1E40AF;color:#fff;padding:12px 28px;border-radius:8px;text-decoration:none;font-weight:600;">Zur Startseite</a></div>';
}

Router.add('/p/:slug', PagePublicLanding, { auth: false });
