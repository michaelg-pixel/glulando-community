/**
 * glulando — Admin Push Notifications UI v2.6 (Lite)
 * v2.6: DS24-E-Mail-Hinweis am Upgrade-CTA. Banner + Block-Meldung weisen den
 *        Admin jetzt darauf hin, beim Kauf bei Digistore24 DIESELBE E-Mail zu
 *        verwenden, mit der er hier eingeloggt ist — sonst matcht der IPN den
 *        Kauf nicht auf seinen Account (landet als pending_signup). E-Mail kommt
 *        aus dem Limit-Status (PushLimitController v1.1, Feld 'email').
 * v2.5: Limit-Banner + Upgrade-CTA. Nicht-Kaeufer von 'unlimited_push_notifications'
 *        sehen oben einen Hinweis (Rest-Kontingent heute) mit DS24-Checkout-CTA.
 *        Beim Senden bei erreichtem Tageslimit (broadcast -> upgrade_required)
 *        klare Block-Meldung + CTA. Kaeufer sehen keinen Banner (unbegrenzt).
 *        Nach Kauf schaltet der DS24-IPN das Feature automatisch frei.
 * v2.4: KI-Bild-Fehlermeldung zeigt jetzt echte API-Diagnose (z.B. "Fal.ai: 401")
 *        statt generischem "KI-Bild Fehler" — Backend liefert lastError in json.message.
 * v2.3: Push-URLs auf /dashboard — echte Community mit Kommentaren.
 * v2.2: FIX — Templates füllen jetzt auch Haupt-Link (push-url).
 * v2.1: Fix Light-Theme — CSS-Fallbacks auf Hell (Plattform ist Light-Mode)
 * v2.0: Tabs Senden/Analytics + KPI-Cards + Recent + Top + Vorschlaege
 * Route: /admin/push
 */

async function PageAdminPush(_, el) {
    Layout.setTitle('Push-Nachrichten');
    let pushImageUrl = '';
    let pushUpgradeUrl = '/admin/upgrade';
    let pushBuyerEmail = '';
    let activeTab = 'send';

    el.innerHTML = `
    <style>
      .pn-wrap{max-width:1100px;margin:0 auto;}
      .pn-head{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:14px;}
      .pn-tabs{display:flex;gap:6px;background:#f3f4f6;padding:4px;border-radius:10px;border:1px solid #e5e7eb;}
      .pn-tab{flex:1;min-width:120px;padding:9px 14px;border-radius:7px;font-size:14px;font-weight:600;color:#6b7280;cursor:pointer;text-align:center;transition:.15s;border:none;background:transparent;}
      .pn-tab.active{background:linear-gradient(135deg,#6366f1,#8b5cf6);color:#fff;box-shadow:0 2px 8px rgba(99,102,241,.3);}
      .pn-kpi-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin-bottom:18px;}
      .pn-kpi{background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:14px 16px;position:relative;overflow:hidden;box-shadow:0 1px 2px rgba(0,0,0,.03);}
      .pn-kpi::before{content:'';position:absolute;top:0;left:0;right:0;height:3px;background:linear-gradient(90deg,var(--c1,#6366f1),var(--c2,#8b5cf6));}
      .pn-kpi-label{font-size:12px;color:#6b7280;text-transform:uppercase;letter-spacing:.5px;margin-bottom:6px;}
      .pn-kpi-val{font-size:26px;font-weight:700;color:#111;line-height:1;}
      .pn-kpi-sub{font-size:12px;color:#6b7280;margin-top:4px;}
      .pn-grid2{display:grid;grid-template-columns:1fr 1fr;gap:14px;}
      @media(max-width:880px){.pn-grid2{grid-template-columns:1fr;}}
      .pn-card{background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:14px;box-shadow:0 1px 2px rgba(0,0,0,.03);}
      .pn-card-title{font-size:15px;font-weight:600;margin:0 0 10px;display:flex;align-items:center;gap:8px;color:#111;}
      .pn-list{display:flex;flex-direction:column;gap:8px;}
      .pn-item{padding:10px 12px;border-radius:9px;background:#f9fafb;border:1px solid #f3f4f6;display:flex;justify-content:space-between;gap:10px;align-items:flex-start;}
      .pn-item-l{flex:1;min-width:0;}
      .pn-item-title{font-size:13px;font-weight:600;color:#111;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
      .pn-item-body{font-size:12px;color:#6b7280;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-top:2px;}
      .pn-item-meta{font-size:11px;color:#9ca3af;margin-top:4px;}
      .pn-item-r{text-align:right;font-size:12px;flex-shrink:0;}
      .pn-stat{font-weight:700;color:#111;}
      .pn-ctr{display:inline-block;padding:2px 7px;border-radius:6px;font-size:11px;font-weight:600;}
      .pn-ctr.good{background:rgba(34,197,94,.15);color:#16a34a;}
      .pn-ctr.mid{background:rgba(245,158,11,.15);color:#d97706;}
      .pn-ctr.low{background:rgba(148,163,184,.15);color:#64748b;}
      .pn-empty{padding:30px 14px;text-align:center;color:#9ca3af;font-size:13px;}
      .pn-tip{padding:10px 12px;border-radius:9px;background:rgba(99,102,241,.08);border-left:3px solid #6366f1;font-size:12px;color:#1f2937;line-height:1.5;}
      .pn-tip + .pn-tip{margin-top:8px;}
      .pn-trend{display:flex;gap:3px;align-items:flex-end;height:50px;margin-top:8px;}
      .pn-bar{flex:1;background:linear-gradient(180deg,#8b5cf6,#6366f1);border-radius:3px 3px 0 0;min-height:3px;}
      .pn-upg{border-radius:11px;padding:12px 14px;display:flex;align-items:center;gap:12px;flex-wrap:wrap;}
      .pn-upg-info{background:rgba(99,102,241,.08);border:1px solid rgba(99,102,241,.25);}
      .pn-upg-warn{background:rgba(245,158,11,.1);border:1px solid rgba(245,158,11,.4);}
      .pn-upg-txt{flex:1;min-width:200px;font-size:13px;color:#1f2937;line-height:1.45;}
      .pn-upg-txt b{color:#111;}
      .pn-upg-cta{flex-shrink:0;display:inline-block;padding:9px 16px;border-radius:8px;font-size:13px;font-weight:700;color:#fff;text-decoration:none;background:linear-gradient(135deg,#6366f1,#8b5cf6);box-shadow:0 2px 8px rgba(99,102,241,.3);white-space:nowrap;}
      .pn-upg-cta:hover{filter:brightness(1.06);}
      .pn-upg-mail{flex-basis:100%;font-size:12px;color:#6b7280;line-height:1.45;margin-top:2px;}
      .pn-upg-mail b{color:#1f2937;}
      #pn-limit-banner:empty{display:none;}
      #pn-limit-banner{margin-bottom:14px;}
      @media(max-width:560px){.pn-upg-cta{width:100%;text-align:center;}}
    </style>

    <div class="pn-wrap">
      <div class="pn-head">
        <h1 class="page-title" style="margin:0">Push-Nachrichten</h1>
        <div id="pn-subs-badge" class="badge badge-neutral">Lade...</div>
      </div>

      <div id="pn-limit-banner"></div>

      <div class="pn-tabs" role="tablist">
        <button class="pn-tab active" data-tab="send" role="tab">✉️ Senden</button>
        <button class="pn-tab" data-tab="analytics" role="tab">📊 Analytics</button>
      </div>

      <div id="pn-tab-send" class="pn-tab-pane" style="margin-top:14px;"></div>
      <div id="pn-tab-analytics" class="pn-tab-pane" style="margin-top:14px;display:none;"></div>
    </div>`;

    renderSendTab();
    loadSubsBadge();
    loadLimitStatus();

    el.querySelectorAll('.pn-tab').forEach(t => t.addEventListener('click', () => {
        activeTab = t.dataset.tab;
        el.querySelectorAll('.pn-tab').forEach(x => x.classList.toggle('active', x.dataset.tab === activeTab));
        document.getElementById('pn-tab-send').style.display = activeTab === 'send' ? 'block' : 'none';
        document.getElementById('pn-tab-analytics').style.display = activeTab === 'analytics' ? 'block' : 'none';
        if (activeTab === 'analytics') loadAnalytics();
    }));

    async function loadSubsBadge() {
        try {
            const stats = await GlPush.stats();
            const n = stats.subscribers || 0;
            const b = document.getElementById('pn-subs-badge');
            if (b) {
                b.textContent = n + ' Abonnenten';
                b.className = 'badge ' + (n > 0 ? 'badge-success' : 'badge-warning');
            }
        } catch(e){}
    }

    // v2.6: gibt die E-Mail-Hinweiszeile zurueck (leer, wenn keine E-Mail bekannt)
    function buyerMailHint() {
        if (!pushBuyerEmail) return '';
        return `<div class="pn-upg-mail">📧 Wichtig: Verwende beim Kauf bei Digistore24 unbedingt deine E-Mail <b>${escapeHtml(pushBuyerEmail)}</b> — nur dann wird das Feature automatisch deinem Konto freigeschaltet.</div>`;
    }

    // v2.5: Limit-/Upgrade-Status laden (nur Nicht-Kaeufer sehen Banner)
    async function loadLimitStatus() {
        const box = document.getElementById('pn-limit-banner');
        if (!box) return;
        try {
            const token = typeof State !== 'undefined' ? State.token : localStorage.getItem('gl_token');
            const res = await fetch('/api/v1/admin/push/limit-status', { headers:{'Authorization':'Bearer '+token} });
            const s = await res.json();
            if (s && s.upgrade_url) pushUpgradeUrl = s.upgrade_url;
            if (s && s.email) pushBuyerEmail = s.email;
            if (!s || s.purchased) { box.innerHTML = ''; return; }   // Käufer: unbegrenzt, kein Banner
            renderLimitBanner(s.used || 0, s.limit || 0, s.remaining || 0);
        } catch(e){ box.innerHTML = ''; }
    }

    function renderLimitBanner(used, limit, remaining) {
        const box = document.getElementById('pn-limit-banner');
        if (!box) return;
        const reached = remaining <= 0;
        const txt = reached
            ? `🔒 <b>Tageslimit erreicht</b> (${used}/${limit} heute). Schalte <b>unbegrenzte Push-Nachrichten</b> frei und sende ohne Limit.`
            : `Du kannst heute noch <b>${remaining} von ${limit}</b> Push-Nachricht${limit===1?'':'en'} senden. Für unbegrenztes Senden:`;
        box.innerHTML = `<div class="pn-upg ${reached?'pn-upg-warn':'pn-upg-info'}">
            <div class="pn-upg-txt">${txt}</div>
            <a class="pn-upg-cta" href="${pushUpgradeUrl}" target="_blank" rel="noopener">⚡ Jetzt freischalten</a>
            ${buyerMailHint()}
        </div>`;
    }

    function renderSendTab() {
        document.getElementById('pn-tab-send').innerHTML = `
        <div class="pn-grid2">
            <div class="pn-card">
                <div class="pn-card-title">✉️ Nachricht senden</div>
                <div class="form-group">
                    <label class="form-label">Empfänger</label>
                    <select class="form-input" id="push-target">
                        <option value="broadcast">Alle Abonnenten</option>
                        <option value="self">Nur ich (Test)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Titel</label>
                    <input class="form-input" id="push-title" placeholder="z.B. Neuer Tipp in deiner Community!" maxlength="80">
                </div>
                <div class="form-group">
                    <label class="form-label">Nachricht</label>
                    <textarea class="form-textarea" id="push-body" rows="3" placeholder="z.B. Schau jetzt rein und entdecke den neuen Beitrag." maxlength="200"></textarea>
                    <div class="text-sm text-muted mt-1"><span id="push-chars">0</span>/200 Zeichen</div>
                </div>
                <div class="form-group">
                    <label class="form-label">Link (wohin beim Tippen öffnen?)</label>
                    <input class="form-input" id="push-url" placeholder="/dashboard oder https://...">
                    <div class="text-sm text-muted mt-1">Leer lassen = öffnet Community-Feed</div>
                </div>
                <div class="form-group">
                    <label class="form-label">Bild (optional)</label>
                    <div id="push-img-upload-area">
                        <input type="file" id="push-img-file" accept="image/jpeg,image/png,image/webp" style="display:none">
                        <div style="display:flex;gap:8px;flex-wrap:wrap;">
                            <button class="btn btn-secondary btn-sm" id="push-img-btn" type="button">📤 Hochladen</button>
                            <button class="btn btn-sm" id="push-ai-img-btn" type="button" style="background:linear-gradient(135deg,#8b5cf6,#6366f1);color:#fff;border:none;">🤖 KI-Bild</button>
                        </div>
                        <div class="text-sm text-muted mt-1">JPG/PNG/WebP, ideal 720×480, max 2 MB. KI-Bilder werden automatisch mit „KI generiert" gekennzeichnet.</div>
                    </div>
                    <div id="push-img-preview" style="display:none;margin-top:8px;">
                        <div style="position:relative;display:inline-block;max-width:280px;border-radius:8px;overflow:hidden;border:1px solid #e5e7eb;">
                            <img id="push-img-thumb" src="" style="width:100%;display:block;" alt="Push-Bild">
                            <button id="push-img-remove" type="button" style="position:absolute;top:6px;right:6px;background:rgba(0,0,0,.7);color:#fff;border:none;width:28px;height:28px;border-radius:50%;cursor:pointer;font-size:16px;">×</button>
                        </div>
                    </div>
                </div>
                <div class="form-group">
                    <div class="flex items-center justify-between mb-2">
                        <label class="form-label" style="margin:0">Action-Buttons (optional)</label>
                        <button class="btn btn-secondary btn-xs" id="push-toggle-actions" type="button">+ Buttons</button>
                    </div>
                    <div id="push-actions-wrap" style="display:none;">
                        <div class="flex gap-2 mb-2" style="flex-wrap:wrap;">
                            <input class="form-input" id="push-act1-title" placeholder="Button 1 Text" style="flex:1;min-width:120px">
                            <input class="form-input" id="push-act1-url" placeholder="Button 1 URL" style="flex:1;min-width:120px">
                        </div>
                        <div class="flex gap-2" style="flex-wrap:wrap;">
                            <input class="form-input" id="push-act2-title" placeholder="Button 2 Text" style="flex:1;min-width:120px">
                            <input class="form-input" id="push-act2-url" placeholder="Button 2 URL" style="flex:1;min-width:120px">
                        </div>
                    </div>
                </div>
                <button class="btn btn-primary btn-block" id="push-send-btn">Senden</button>
                <div id="push-result" class="mt-3"></div>
            </div>

            <div>
                <div class="pn-card" style="margin-bottom:14px;">
                    <div class="pn-card-title">📋 Vorlagen</div>
                    <div class="flex flex-col gap-2" id="push-templates">
                        <button class="btn btn-secondary btn-sm push-tpl" data-title="Neuer Beitrag in der Community" data-body="Schau jetzt im Feed vorbei — es gibt einen neuen Post!" data-url="/dashboard" data-act1="Zum Feed" data-act1url="/dashboard">📝 Neuer Beitrag</button>
                        <button class="btn btn-secondary btn-sm push-tpl" data-title="Empfehlung der Woche" data-body="Unsere KI-Experten haben einen heißen Tipp für dich — jetzt ansehen." data-url="/dashboard">💡 Affiliate-Tipp</button>
                        <button class="btn btn-secondary btn-sm push-tpl" data-title="Dein Coach hat eine Nachricht" data-body="Dein KI-Coach hat einen Tipp für dich. Schau mal rein!" data-url="/dashboard">🎯 Coach-Nachricht</button>
                        <button class="btn btn-secondary btn-sm push-tpl" data-title="Community-Update" data-body="Es gibt neue Beiträge in der Community. Schau vorbei!" data-url="/dashboard" data-act1="Jetzt anschauen" data-act1url="/dashboard">🔥 Community-Update</button>
                    </div>
                </div>
                <div class="pn-card">
                    <div class="pn-card-title">💡 Tipps</div>
                    <div class="pn-tip">Kurze Titel (max. 40 Zeichen) erzielen die höchste CTR.</div>
                    <div class="pn-tip">Bilder erhöhen die Klickrate um bis zu 56%.</div>
                    <div class="pn-tip">Nicht mehr als 1–2 Push pro Woche — sonst Abmeldungen.</div>
                </div>
            </div>
        </div>`;

        bindSendHandlers();
    }

    function bindSendHandlers() {
        document.getElementById('push-body').addEventListener('input', e => {
            document.getElementById('push-chars').textContent = e.target.value.length;
        });

        function showImage(url){pushImageUrl=url;document.getElementById('push-img-thumb').src=url;document.getElementById('push-img-preview').style.display='block';document.getElementById('push-img-upload-area').style.display='none';}
        function clearImage(){pushImageUrl='';document.getElementById('push-img-thumb').src='';document.getElementById('push-img-preview').style.display='none';document.getElementById('push-img-upload-area').style.display='block';}

        const fileInput = document.getElementById('push-img-file');
        document.getElementById('push-img-btn').addEventListener('click', () => fileInput.click());
        fileInput.addEventListener('change', async () => {
            const file = fileInput.files[0]; if (!file) return;
            if (file.size > 2*1024*1024) { Toast.error('Max. 2 MB'); fileInput.value=''; return; }
            const btn = document.getElementById('push-img-btn'); btn.disabled = true; btn.textContent = '⏳ Lade...';
            try {
                const token = typeof State !== 'undefined' ? State.token : localStorage.getItem('gl_token');
                const fd = new FormData(); fd.append('file', file); fd.append('purpose', 'push');
                const res = await fetch('/api/v1/upload/image', { method:'POST', headers:{'Authorization':'Bearer '+token}, body: fd });
                const json = await res.json();
                const url = json?.data?.url || json?.url;
                if (!url) throw new Error(json?.message || 'Upload fehlgeschlagen');
                showImage(url); Toast.success('Bild hochgeladen');
            } catch(e){ Toast.error('Upload fehlgeschlagen'); }
            btn.disabled = false; btn.textContent = '📤 Hochladen'; fileInput.value = '';
        });
        document.getElementById('push-img-remove').addEventListener('click', clearImage);

        document.getElementById('push-ai-img-btn').addEventListener('click', async () => {
            const title = document.getElementById('push-title').value.trim();
            const body = document.getElementById('push-body').value.trim();
            if (!title && !body) { Toast.error('Erst Titel oder Nachricht eingeben'); return; }
            const btn = document.getElementById('push-ai-img-btn'); btn.disabled = true; btn.textContent = '⏳ Generiere...';
            try {
                const token = typeof State !== 'undefined' ? State.token : localStorage.getItem('gl_token');
                const res = await fetch('/api/v1/admin/push/generate-image', {
                    method:'POST', headers:{'Authorization':'Bearer '+token,'Content-Type':'application/json'},
                    body: JSON.stringify({title, body})
                });
                const json = await res.json();
                const url = json?.data?.url;
                if (!url) throw new Error(json?.message || 'KI-Bild fehlgeschlagen');
                showImage(url); Toast.success('KI-Bild generiert (inkl. „KI generiert"-Badge)');
            } catch(e){ Toast.error(e.message || 'KI-Bild Fehler'); }
            btn.disabled = false; btn.textContent = '🤖 KI-Bild';
        });

        document.getElementById('push-toggle-actions').addEventListener('click', () => {
            const w = document.getElementById('push-actions-wrap');
            const btn = document.getElementById('push-toggle-actions');
            const open = w.style.display === 'none';
            w.style.display = open ? 'block' : 'none';
            btn.textContent = open ? '− Buttons' : '+ Buttons';
        });

        document.getElementById('push-templates').addEventListener('click', e => {
            const btn = e.target.closest('.push-tpl'); if (!btn) return;
            document.getElementById('push-title').value = btn.dataset.title || '';
            document.getElementById('push-body').value = btn.dataset.body || '';
            document.getElementById('push-chars').textContent = (btn.dataset.body || '').length;
            if (btn.dataset.url) document.getElementById('push-url').value = btn.dataset.url;
            if (btn.dataset.act1) {
                document.getElementById('push-act1-title').value = btn.dataset.act1 || '';
                document.getElementById('push-act1-url').value = btn.dataset.act1url || '';
                document.getElementById('push-actions-wrap').style.display = 'block';
                document.getElementById('push-toggle-actions').textContent = '− Buttons';
            }
        });

        function buildPayload() {
            const p = {
                title: document.getElementById('push-title').value.trim(),
                body: document.getElementById('push-body').value.trim(),
                url: document.getElementById('push-url').value.trim() || '/dashboard',
            };
            if (pushImageUrl) p.image = pushImageUrl;
            const a1t = document.getElementById('push-act1-title').value.trim();
            const a1u = document.getElementById('push-act1-url').value.trim();
            const a2t = document.getElementById('push-act2-title').value.trim();
            const a2u = document.getElementById('push-act2-url').value.trim();
            const acts=[], aurls={};
            if (a1t){acts.push({action:'act1',title:a1t}); if(a1u)aurls.act1=a1u;}
            if (a2t){acts.push({action:'act2',title:a2t}); if(a2u)aurls.act2=a2u;}
            if (acts.length){p.actions=acts; p.actionUrls=aurls;}
            return p;
        }

        document.getElementById('push-send-btn').addEventListener('click', async () => {
            const payload = buildPayload();
            const target = document.getElementById('push-target').value;
            const resultEl = document.getElementById('push-result');
            if (!payload.title || !payload.body) { Toast.error('Titel und Nachricht sind Pflicht'); return; }
            const btn = document.getElementById('push-send-btn'); btn.disabled = true; btn.textContent = '⏳ Wird gesendet...';
            try {
                let result;
                if (target === 'self') result = await GlPush.testPush(payload);
                else { if (!confirm('Push an ALLE Abonnenten senden?')){btn.disabled=false;btn.textContent='Senden';return;} result = await GlPush.broadcast(payload); }
                resultEl.style.display = 'block';
                if (result.upgrade_required) {
                    // v2.5: Tageslimit erreicht — Block-Meldung + Upgrade-CTA
                    // v2.6: + DS24-E-Mail-Hinweis
                    const url = result.upgrade_url || pushUpgradeUrl;
                    resultEl.innerHTML = `<div class="pn-upg pn-upg-warn">
                        <div class="pn-upg-txt">🔒 ${escapeHtml(result.message || 'Tageslimit für Push-Nachrichten erreicht.')}</div>
                        <a class="pn-upg-cta" href="${url}" target="_blank" rel="noopener">⚡ Unbegrenzt freischalten</a>
                        ${buyerMailHint()}
                    </div>`;
                    Toast.error('Push-Limit erreicht');
                    renderLimitBanner(result.used || 0, result.limit || 0, 0);
                } else if (result.sent > 0) {
                    resultEl.innerHTML = `<div class="pn-tip" style="border-left-color:#22c55e;background:rgba(34,197,94,.08);">✓ ${result.sent} Push gesendet${result.failed?', '+result.failed+' fehlgeschlagen':''}</div>`;
                    Toast.success(result.sent + ' Push gesendet!');
                    if (target !== 'self') loadLimitStatus();
                } else {
                    resultEl.innerHTML = `<div class="pn-tip" style="border-left-color:#f59e0b;background:rgba(245,158,11,.08);">${result.failed?result.failed+' fehlgeschlagen':'Keine Abonnenten'}</div>`;
                    Toast.error('Keine Push gesendet');
                }
            } catch(e){ Toast.error('Fehler beim Senden'); }
            btn.disabled = false; btn.textContent = 'Senden';
        });
    }

    async function loadAnalytics() {
        const target = document.getElementById('pn-tab-analytics');
        target.innerHTML = `<div class="pn-empty">⏳ Lade Analytics...</div>`;
        try {
            const token = typeof State !== 'undefined' ? State.token : localStorage.getItem('gl_token');
            const res = await fetch('/api/v1/admin/push/analytics', { headers:{'Authorization':'Bearer '+token} });
            const json = await res.json();
            const d = json?.data || json;
            if (!d || !d.totals) { target.innerHTML = `<div class="pn-empty">Keine Daten</div>`; return; }
            renderAnalytics(d);
        } catch(e){ target.innerHTML = `<div class="pn-empty">Fehler beim Laden</div>`; }
    }

    function renderAnalytics(d) {
        const t = d.totals;
        const tips = buildTips(d);
        const trendMax = Math.max(1, ...(d.trend||[]).map(r => +r.sent || 0));
        const trendBars = (d.trend||[]).map(r => {
            const h = Math.max(3, Math.round((+r.sent||0) / trendMax * 50));
            return `<div class="pn-bar" style="height:${h}px" title="${r.d}: ${r.sent} gesendet, ${r.clicked} geklickt"></div>`;
        }).join('');

        document.getElementById('pn-tab-analytics').innerHTML = `
        <div class="pn-kpi-grid">
            <div class="pn-kpi" style="--c1:#3b82f6;--c2:#06b6d4;">
                <div class="pn-kpi-label">📤 Gesendet (gesamt)</div>
                <div class="pn-kpi-val">${t.sent.toLocaleString('de-DE')}</div>
                <div class="pn-kpi-sub">${t.campaigns} Kampagnen · ${t.sent_7d} in 7T</div>
            </div>
            <div class="pn-kpi" style="--c1:#22c55e;--c2:#16a34a;">
                <div class="pn-kpi-label">📬 Empfangen</div>
                <div class="pn-kpi-val">${t.delivered.toLocaleString('de-DE')}</div>
                <div class="pn-kpi-sub">${t.delivery_rate}% Zustellrate</div>
            </div>
            <div class="pn-kpi" style="--c1:#8b5cf6;--c2:#6366f1;">
                <div class="pn-kpi-label">👆 Geklickt</div>
                <div class="pn-kpi-val">${t.clicked.toLocaleString('de-DE')}</div>
                <div class="pn-kpi-sub">${t.clicked_7d} in 7T</div>
            </div>
            <div class="pn-kpi" style="--c1:#f59e0b;--c2:#ef4444;">
                <div class="pn-kpi-label">📈 CTR</div>
                <div class="pn-kpi-val">${t.ctr}%</div>
                <div class="pn-kpi-sub">${d.subscribers} Abonnenten</div>
            </div>
        </div>

        ${trendBars ? `<div class="pn-card" style="margin-bottom:14px;"><div class="pn-card-title">📉 Trend (14 Tage)</div><div class="pn-trend">${trendBars}</div></div>` : ''}

        <div class="pn-grid2">
            <div class="pn-card">
                <div class="pn-card-title">🕐 Letzte Push-Nachrichten</div>
                <div class="pn-list">${renderRecent(d.recent)}</div>
            </div>
            <div class="pn-card">
                <div class="pn-card-title">🏆 Beste Performer</div>
                <div class="pn-list">${renderTop(d.top)}</div>
            </div>
        </div>

        <div class="pn-card" style="margin-top:14px;">
            <div class="pn-card-title">💡 Vorschläge</div>
            ${tips.map(x => `<div class="pn-tip" style="border-left-color:${x.c};background:${x.bg};">${x.t}</div>`).join('')}
        </div>`;
    }

    function renderRecent(rows) {
        if (!rows || !rows.length) return `<div class="pn-empty">Noch keine Push gesendet</div>`;
        return rows.slice(0, 8).map(r => {
            const ctr = r.sent_count > 0 ? Math.round(r.clicked_count*1000/r.sent_count)/10 : 0;
            const ctrCls = ctr >= 10 ? 'good' : (ctr >= 3 ? 'mid' : 'low');
            const date = new Date(r.created_at).toLocaleString('de-DE',{day:'2-digit',month:'2-digit',hour:'2-digit',minute:'2-digit'});
            return `<div class="pn-item">
                <div class="pn-item-l">
                    <div class="pn-item-title">${escapeHtml(r.title)}</div>
                    <div class="pn-item-body">${escapeHtml((r.body||'').substring(0,80))}</div>
                    <div class="pn-item-meta">${date} · ${r.target_type==='self'?'Test':'Broadcast'}</div>
                </div>
                <div class="pn-item-r">
                    <div class="pn-stat">${r.sent_count}/${r.clicked_count}</div>
                    <span class="pn-ctr ${ctrCls}">${ctr}%</span>
                </div>
            </div>`;
        }).join('');
    }

    function renderTop(rows) {
        if (!rows || !rows.length) return `<div class="pn-empty">Noch keine Daten</div>`;
        return rows.map((r,i) => {
            const ctr = r.ctr || 0;
            const ctrCls = ctr >= 10 ? 'good' : (ctr >= 3 ? 'mid' : 'low');
            const medal = ['🥇','🥈','🥉','4️⃣','5️⃣'][i] || '•';
            return `<div class="pn-item">
                <div class="pn-item-l">
                    <div class="pn-item-title">${medal} ${escapeHtml(r.title)}</div>
                    <div class="pn-item-meta">${r.sent_count} gesendet · ${r.clicked_count} geklickt</div>
                </div>
                <div class="pn-item-r"><span class="pn-ctr ${ctrCls}">${ctr}%</span></div>
            </div>`;
        }).join('');
    }

    function buildTips(d) {
        const tips = [];
        const t = d.totals;
        if (d.subscribers < 10) tips.push({c:'#f59e0b',bg:'rgba(245,158,11,.08)',t:'⚠️ Du hast nur '+d.subscribers+' Abonnenten. Aktiviere Push prominenter im Feed, um mehr zu gewinnen.'});
        if (t.campaigns === 0) tips.push({c:'#6366f1',bg:'rgba(99,102,241,.08)',t:'🚀 Sende deine erste Push-Kampagne! Nutze eine Vorlage für den Schnellstart.'});
        if (t.ctr > 0 && t.ctr < 3) tips.push({c:'#ef4444',bg:'rgba(239,68,68,.08)',t:'📉 CTR unter 3% — kürzere Titel, klare Call-to-Actions und Bilder testen.'});
        if (t.ctr >= 10) tips.push({c:'#22c55e',bg:'rgba(34,197,94,.08)',t:'🎯 Top CTR von '+t.ctr+'%! Wiederhole erfolgreiche Muster aus den Best Performern.'});
        if (t.sent_7d > 14) tips.push({c:'#f59e0b',bg:'rgba(245,158,11,.08)',t:'⏰ '+t.sent_7d+' Push in 7 Tagen — möglicherweise zu häufig. Risiko: Abmeldungen steigen.'});
        if (t.failed > t.sent * 0.1 && t.sent > 0) tips.push({c:'#ef4444',bg:'rgba(239,68,68,.08)',t:'⚠️ Hohe Fehlerrate — viele Abonnements könnten abgelaufen sein. Prüfe Push-Subscriptions.'});
        if (!tips.length) tips.push({c:'#22c55e',bg:'rgba(34,197,94,.08)',t:'✓ Alles im grünen Bereich! Weiter so.'});
        return tips;
    }

    function escapeHtml(s) { return String(s||'').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])); }
}

Router.add('/admin/push', PageAdminPush, { auth: true, admin: true });
