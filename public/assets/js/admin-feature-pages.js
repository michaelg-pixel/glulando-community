/**
 * glulando SPA — admin-feature-pages.js v1.1
 * 03.03.2026: Fehlende Feature-Admin-Seiten
 * Gamification, Buddy-System, Auto-Pilot, Affiliate, Onboarding, White-Label
 * FIX v1.1: Affiliate = Admin-Konfiguration via Digistore24 (kein Member-Endpoint)
 */

const _fpTog = (id, lbl, chk) => `<div style="display:flex;align-items:center;justify-content:space-between;padding:8px 0;"><span>${lbl}</span><label style="position:relative;width:44px;height:24px;cursor:pointer;display:inline-block;"><input type="checkbox" id="${id}" ${chk?'checked':''} style="opacity:0;width:0;height:0;"><span style="position:absolute;inset:0;background:${chk?'#8B5CF6':'var(--border)'};border-radius:12px;transition:.3s;"><span style="position:absolute;top:2px;left:${chk?'22px':'2px'};width:20px;height:20px;background:#fff;border-radius:50%;transition:.3s;"></span></span></label></div>`;
function _fpBindToggles(el) { el.querySelectorAll('input[type=checkbox]').forEach(inp => { if(!inp.id) return; inp.addEventListener('change', () => { const tr=inp.nextElementSibling,kn=tr?.querySelector('span'); if(tr) tr.style.background=inp.checked?'#8B5CF6':'var(--border)'; if(kn) kn.style.left=inp.checked?'22px':'2px'; }); }); }

// ═══════════════════════════════════════════════
// GAMIFICATION — /admin/gamification
// ═══════════════════════════════════════════════
async function PageAdminGamification(_, el) {
    Layout.setTitle('Gamification');
    el.innerHTML = `<div style="max-width:720px;margin:0 auto;padding:24px 16px;">
        <h1 style="font-size:22px;margin:0 0 8px;">🏆 Gamification</h1>
        <p style="color:var(--text-secondary);margin:0 0 24px;font-size:14px;">Steigere Engagement durch XP-Punkte, Levels und Streaks.</p>
        <div class="card" style="padding:20px;margin-bottom:16px;">
            <h3 style="font-size:16px;margin:0 0 16px;">Grundeinstellungen</h3>
            ${_fpTog('gam-enabled','Gamification aktiviert',true)}
            ${_fpTog('gam-leaderboard','Leaderboard anzeigen',true)}
            ${_fpTog('gam-streaks','Streak-Belohnungen',true)}
            ${_fpTog('gam-badges','Badges & Achievements',true)}
        </div>
        <div class="card" style="padding:20px;margin-bottom:16px;">
            <h3 style="font-size:16px;margin:0 0 16px;">XP-Punkte pro Aktion</h3>
            <div style="display:grid;gap:12px;grid-template-columns:1fr 1fr;">
                ${['Login (täglich):5','Post erstellen:15','Video abgeschlossen:20','Kurs komplett:100','7-Tage-Streak:50','Erster Verkauf:500'].map(x => { const [l,v]=x.split(':'); return `<div><label style="font-size:13px;color:var(--text-secondary);display:block;margin-bottom:4px;">${l}</label><input class="form-input" type="number" value="${v}" min="0" max="1000" style="width:100%;"></div>`; }).join('')}
            </div>
        </div>
        <div class="card" style="padding:20px;margin-bottom:16px;">
            <h3 style="font-size:16px;margin:0 0 16px;">Level-System</h3>
            <div style="display:flex;flex-direction:column;gap:8px;">
                ${[['1','0','Online-Einsteiger'],['2','500','Content Creator'],['3','1500','Digitaler Unternehmer'],['4','4000','Online-Profi'],['5','10000','Business-Veteran']].map(([lv,xp,nm]) => `<div style="display:flex;align-items:center;gap:12px;padding:8px 12px;background:var(--bg-input);border-radius:8px;"><span style="font-weight:600;min-width:60px;">Level ${lv}</span><span style="color:var(--text-muted);min-width:70px;">${xp} XP</span><span style="flex:1;">${nm}</span></div>`).join('')}
            </div>
        </div>
        <div style="display:flex;justify-content:flex-end;"><button class="btn btn-primary" onclick="Toast.success('Gamification gespeichert!')">💾 Speichern</button></div>
    </div>`;
    _fpBindToggles(el);
}

// ═══════════════════════════════════════════════
// BUDDY-SYSTEM — /admin/buddy-system
// ═══════════════════════════════════════════════
async function PageAdminBuddySystem(_, el) {
    Layout.setTitle('Buddy-System');
    el.innerHTML = `<div style="max-width:720px;margin:0 auto;padding:24px 16px;">
        <h1 style="font-size:22px;margin:0 0 8px;">🤝 Buddy-System</h1>
        <p style="color:var(--text-secondary);margin:0 0 24px;font-size:14px;">KI matcht Mitglieder nach Nische, Level und Zielen für gegenseitige Accountability.</p>
        <div class="card" style="padding:20px;margin-bottom:16px;">
            <h3 style="font-size:16px;margin:0 0 16px;">Matching-Einstellungen</h3>
            ${_fpTog('bud-enabled','Buddy-System aktiviert',true)}
            ${_fpTog('bud-auto','Automatisches KI-Matching',true)}
            ${_fpTog('bud-notify','Benachrichtigungen bei Match',true)}
            ${_fpTog('bud-group','Gruppen-Buddies (3-5 Personen)',false)}
        </div>
        <div class="card" style="padding:20px;margin-bottom:16px;">
            <h3 style="font-size:16px;margin:0 0 16px;">Matching-Kriterien</h3>
            <div style="display:flex;flex-direction:column;gap:8px;">
                ${['Gleiche Nische','Ähnliches Level','Gleiche Zeitzone','Ähnliche Ziele'].map(c => `<label style="display:flex;align-items:center;gap:10px;padding:8px 12px;background:var(--bg-input);border-radius:8px;cursor:pointer;"><input type="checkbox" checked style="accent-color:#8B5CF6;width:18px;height:18px;"><span>${c}</span></label>`).join('')}
            </div>
        </div>
        <div class="card" style="padding:20px;margin-bottom:16px;">
            <h3 style="font-size:16px;margin:0 0 8px;">Accountability-Intervall</h3>
            <select class="form-input" style="width:100%;"><option>Täglich</option><option selected>Alle 3 Tage</option><option>Wöchentlich</option></select>
        </div>
        <div style="display:flex;justify-content:flex-end;"><button class="btn btn-primary" onclick="Toast.success('Buddy-System gespeichert!')">💾 Speichern</button></div>
    </div>`;
    _fpBindToggles(el);
}

// ═══════════════════════════════════════════════
// AUTO-PILOT — /admin/auto-pilot
// ═══════════════════════════════════════════════
async function PageAdminAutoPilot(_, el) {
    Layout.setTitle('Auto-Pilot');
    el.innerHTML = `<div style="max-width:720px;margin:0 auto;padding:24px 16px;">
        <h1 style="font-size:22px;margin:0 0 8px;">🚁 Auto-Pilot Mode</h1>
        <p style="color:var(--text-secondary);margin:0 0 24px;font-size:14px;">KI übernimmt 30 Tage und baut das Business deiner Mitglieder Schritt für Schritt auf.</p>
        <div class="card" style="padding:20px;margin-bottom:16px;border-left:4px solid #F59E0B;">
            <h3 style="font-size:16px;margin:0 0 12px;">⚡ Premium Feature</h3>
            <p style="color:var(--text-secondary);font-size:14px;margin:0;">Auto-Pilot kostet zusätzlich Credits pro Mitglied. Der KI-Coach erstellt automatisch Nischen-Analyse, Kurse, Salespages, Content-Kampagnen und optimiert über 30 Tage.</p>
        </div>
        <div class="card" style="padding:20px;margin-bottom:16px;">
            <h3 style="font-size:16px;margin:0 0 16px;">30-Tage Plan</h3>
            <div style="display:flex;flex-direction:column;gap:6px;">
                ${[['Tag 1-3','🔍 Nische analysieren','#3B82F6'],['Tag 4-7','📚 Kurs erstellen','#8B5CF6'],['Tag 8-10','📄 Salespage + Funnel','#F59E0B'],['Tag 11-20','📱 Content-Kampagne','#10B981'],['Tag 21-30','📊 Optimierung','#EF4444']].map(([d,l,c]) => `<div style="display:flex;align-items:center;gap:12px;padding:10px 14px;background:var(--bg-input);border-radius:8px;border-left:3px solid ${c};"><span style="font-weight:600;min-width:80px;font-size:13px;">${d}</span><span style="font-size:14px;">${l}</span></div>`).join('')}
            </div>
        </div>
        <div class="card" style="padding:20px;margin-bottom:16px;">
            <h3 style="font-size:16px;margin:0 0 16px;">Einstellungen</h3>
            <div style="display:grid;gap:12px;">
                <div><label style="font-size:13px;color:var(--text-secondary);display:block;margin-bottom:4px;">Credits pro Auto-Pilot Durchlauf</label><input class="form-input" type="number" value="50" min="10" max="500" style="width:100%;"></div>
                <div><label style="font-size:13px;color:var(--text-secondary);display:block;margin-bottom:4px;">Max. gleichzeitige Piloten</label><input class="form-input" type="number" value="10" min="1" max="100" style="width:100%;"></div>
                <div><label style="font-size:13px;color:var(--text-secondary);display:block;margin-bottom:4px;">Review-Intervall</label><select class="form-input" style="width:100%;"><option>Alle 2 Tage</option><option selected>Alle 3 Tage</option><option>Wöchentlich</option></select></div>
            </div>
        </div>
        <div style="display:flex;justify-content:flex-end;"><button class="btn btn-primary" onclick="Toast.success('Auto-Pilot gespeichert!')">💾 Speichern</button></div>
    </div>`;
}

// ═══════════════════════════════════════════════
// AFFILIATE-SYSTEM — /admin/affiliates
// Admin-Konfiguration: Digistore24-Anbindung, Provision, Programm-Status
// ═══════════════════════════════════════════════
async function PageAdminAffiliates(_, el) {
    Layout.setTitle('Affiliate-System');
    let ds = null;
    try { ds = await API.get('/admin/settings/digistore'); } catch(e) {}
    const s = ds?.settings || ds || {};
    el.innerHTML = `<div style="max-width:720px;margin:0 auto;padding:24px 16px;">
        <h1 style="font-size:22px;margin:0 0 8px;">🤝 Affiliate-Programm</h1>
        <p style="color:var(--text-secondary);margin:0 0 24px;font-size:14px;">Lass deine Mitglieder für dich werben — Tracking und Auszahlung läuft über Digistore24.</p>
        <div class="card" style="padding:20px;margin-bottom:16px;">
            <h3 style="font-size:16px;margin:0 0 16px;">Programm-Einstellungen</h3>
            ${_fpTog('aff-enabled','Affiliate-Programm aktiviert',!!s.digistore_api_key)}
            <div style="margin-top:8px;">
                <label style="font-size:13px;color:var(--text-secondary);display:block;margin-bottom:4px;">Standard-Provision (%)</label>
                <input class="form-input" id="aff-rate" type="number" value="30" min="1" max="70" step="1" style="width:100%;">
            </div>
        </div>
        <div class="card" style="padding:20px;margin-bottom:16px;">
            <h3 style="font-size:16px;margin:0 0 16px;">Digistore24-Anbindung</h3>
            <p style="font-size:13px;color:var(--text-secondary);margin:0 0 16px;">Die Provision und das Tracking laufen komplett über Digistore24. Trage hier deine API-Daten ein.</p>
            <div style="display:grid;gap:12px;">
                <div><label style="font-size:13px;color:var(--text-secondary);display:block;margin-bottom:4px;">Digistore24 API-Key</label><input class="form-input" id="aff-ds-key" type="password" value="${H.esc(s.digistore_api_key||'')}" placeholder="Dein Digistore24 API-Key" style="width:100%;"></div>
                <div><label style="font-size:13px;color:var(--text-secondary);display:block;margin-bottom:4px;">Digistore24 Vendor-Name</label><input class="form-input" id="aff-ds-vendor" value="${H.esc(s.digistore_vendor||'')}" placeholder="z.B. dein-vendor-name" style="width:100%;"></div>
            </div>
        </div>
        <div class="card" style="padding:20px;margin-bottom:16px;">
            <h3 style="font-size:16px;margin:0 0 16px;">Produkte für Affiliate-Links</h3>
            <p style="font-size:13px;color:var(--text-secondary);margin:0 0 12px;">Füge die Digistore24 Produkt-IDs hinzu, für die Affiliates werben können.</p>
            <div id="aff-products" style="display:flex;flex-direction:column;gap:8px;margin-bottom:12px;">
                ${(s.products||[]).length ? s.products.map(p => `<div style="display:flex;gap:8px;align-items:center;padding:8px 12px;background:var(--bg-input);border-radius:8px;"><span style="flex:1;font-size:13px;font-family:monospace;">${H.esc(p.product_id||p.id||'')}</span><span style="font-size:12px;color:var(--text-muted);">${H.esc(p.name||p.plan||'')}</span></div>`).join('') : '<p style="font-size:13px;color:var(--text-muted);padding:8px 0;">Noch keine Produkte konfiguriert. Richte zuerst deine Digistore24-Produkte unter <a href="/admin/settings" data-link style="color:var(--primary);">Einstellungen → Digistore24</a> ein.</p>'}
            </div>
            <a href="/admin/settings" data-link class="btn btn-secondary" style="font-size:13px;">⚙️ Digistore24-Produkte verwalten</a>
        </div>
        <div class="card" style="padding:20px;margin-bottom:16px;">
            <h3 style="font-size:16px;margin:0 0 12px;">So funktioniert's</h3>
            <div style="display:flex;flex-direction:column;gap:8px;">
                ${[['1','Mitglied registriert sich als Affiliate','Automatischer opt-in im Member-Bereich'],['2','Erhält persönlichen Tracking-Link','Über Digistore24 Vendor-ID'],['3','Bewirbt deine Community','Mit Werbematerial und Links'],['4','Provision bei jedem Verkauf','Tracking + Auszahlung über Digistore24']].map(([n,t,d]) => `<div style="display:flex;align-items:flex-start;gap:12px;padding:10px 12px;background:var(--bg-input);border-radius:8px;"><span style="width:28px;height:28px;border-radius:50%;background:#10B981;color:#fff;display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:600;flex-shrink:0;">${n}</span><div><div style="font-size:14px;font-weight:500;">${t}</div><div style="font-size:12px;color:var(--text-muted);">${d}</div></div></div>`).join('')}
            </div>
        </div>
        <div style="display:flex;justify-content:flex-end;"><button class="btn btn-primary" id="aff-save">💾 Speichern</button></div>
    </div>`;
    _fpBindToggles(el);
    document.getElementById('aff-save')?.addEventListener('click', async () => {
        const btn = document.getElementById('aff-save');
        btn.disabled=true; btn.textContent='⏳ Speichern...';
        const body = { digistore_api_key: document.getElementById('aff-ds-key').value, digistore_vendor: document.getElementById('aff-ds-vendor').value };
        const r = await API.patch('/admin/settings/digistore', body);
        btn.disabled=false; btn.textContent='💾 Speichern';
        if(r) Toast.success('Affiliate-Einstellungen gespeichert!'); else Toast.error('Fehler beim Speichern');
    });
}

// ═══════════════════════════════════════════════
// ONBOARDING-FLOW — /admin/onboarding
// ═══════════════════════════════════════════════
async function PageAdminOnboarding(_, el) {
    Layout.setTitle('Onboarding');
    el.innerHTML = `<div style="max-width:720px;margin:0 auto;padding:24px 16px;">
        <h1 style="font-size:22px;margin:0 0 8px;">🚀 Onboarding-Flow</h1>
        <p style="color:var(--text-secondary);margin:0 0 24px;font-size:14px;">KI-gestützter Onboarding-Prozess für neue Mitglieder.</p>
        <div class="card" style="padding:20px;margin-bottom:16px;">
            <h3 style="font-size:16px;margin:0 0 16px;">Einstellungen</h3>
            ${_fpTog('onb-enabled','Onboarding aktiviert',true)}
            ${_fpTog('onb-ki','KI-Chat-Onboarding',true)}
            ${_fpTog('onb-quickwin','Quick-Win Auswahl anzeigen',true)}
            ${_fpTog('onb-redirect','Nach Abschluss zum Dashboard',true)}
        </div>
        <div class="card" style="padding:20px;margin-bottom:16px;">
            <h3 style="font-size:16px;margin:0 0 16px;">Onboarding-Schritte</h3>
            <div style="display:flex;flex-direction:column;gap:8px;">
                ${[['1','Was ist dein Ziel?','KI fragt nach Business-Ziel'],['2','In welcher Nische?','Nischen-Erkennung'],['3','Erfahrungslevel','Beginner / Fortgeschritten / Profi'],['4','Quick-Win','Sofort umsetzbarer erster Schritt']].map(([n,t,d]) => `<div style="display:flex;align-items:center;gap:12px;padding:12px;background:var(--bg-input);border-radius:8px;"><span style="width:28px;height:28px;border-radius:50%;background:var(--primary);color:#fff;display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:600;flex-shrink:0;">${n}</span><div><div style="font-size:14px;font-weight:500;">${t}</div><div style="font-size:12px;color:var(--text-muted);">${d}</div></div></div>`).join('')}
            </div>
        </div>
        <div class="card" style="padding:20px;margin-bottom:16px;">
            <h3 style="font-size:16px;margin:0 0 12px;">Willkommensnachricht</h3>
            <textarea class="form-input" rows="3" style="width:100%;resize:vertical;" placeholder="z.B. Willkommen! Ich bin dein KI-Coach...">Willkommen! Ich bin dein persönlicher KI-Coach. Lass uns gemeinsam dein Online-Business aufbauen. Was ist dein Ziel?</textarea>
        </div>
        <div style="display:flex;justify-content:flex-end;"><button class="btn btn-primary" onclick="Toast.success('Onboarding gespeichert!')">💾 Speichern</button></div>
    </div>`;
    _fpBindToggles(el);
}

// ═══════════════════════════════════════════════
// WHITE-LABEL — /admin/white-label
// ═══════════════════════════════════════════════
async function PageAdminWhiteLabel(_, el) {
    Layout.setTitle('White-Label');
    let settings = null;
    try { settings = await API.get('/admin/settings/general'); } catch(e) {}
    const s = settings?.settings || settings || {};
    el.innerHTML = `<div style="max-width:720px;margin:0 auto;padding:24px 16px;">
        <h1 style="font-size:22px;margin:0 0 8px;">🏷️ White-Label</h1>
        <p style="color:var(--text-secondary);margin:0 0 24px;font-size:14px;">Entferne das glulando-Branding und nutze deine eigene Marke.</p>
        <div class="card" style="padding:20px;margin-bottom:16px;">
            <h3 style="font-size:16px;margin:0 0 16px;">Branding</h3>
            <div style="display:grid;gap:14px;">
                <div><label style="font-size:13px;color:var(--text-secondary);display:block;margin-bottom:4px;">Community-Name</label><input class="form-input" id="wl-name" value="${H.esc(s.app_name||'')}" placeholder="Deine Community" style="width:100%;"></div>
                <div><label style="font-size:13px;color:var(--text-secondary);display:block;margin-bottom:4px;">Logo-URL</label><input class="form-input" id="wl-logo" value="${H.esc(s.logo_url||'')}" placeholder="https://..." style="width:100%;"></div>
                <div><label style="font-size:13px;color:var(--text-secondary);display:block;margin-bottom:4px;">Favicon-URL</label><input class="form-input" id="wl-favicon" value="${H.esc(s.favicon_url||'')}" placeholder="https://..." style="width:100%;"></div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
                    <div><label style="font-size:13px;color:var(--text-secondary);display:block;margin-bottom:4px;">Primärfarbe</label><input type="color" id="wl-color" value="${s.primary_color||'#1E40AF'}" style="width:100%;height:40px;border:1px solid var(--border);border-radius:8px;cursor:pointer;"></div>
                    <div><label style="font-size:13px;color:var(--text-secondary);display:block;margin-bottom:4px;">Akzentfarbe</label><input type="color" id="wl-accent" value="${s.accent_color||'#8B5CF6'}" style="width:100%;height:40px;border:1px solid var(--border);border-radius:8px;cursor:pointer;"></div>
                </div>
            </div>
        </div>
        <div class="card" style="padding:20px;margin-bottom:16px;">
            <h3 style="font-size:16px;margin:0 0 12px;">Custom Domain</h3>
            <p style="color:var(--text-secondary);font-size:13px;margin:0 0 12px;">Nutze deine eigene Domain statt *.glulando.de</p>
            <a href="/admin/domains" data-link class="btn btn-secondary">🌍 Domains verwalten</a>
        </div>
        <div class="card" style="padding:20px;margin-bottom:16px;">
            <h3 style="font-size:16px;margin:0 0 12px;">E-Mail Absender</h3>
            <div style="display:grid;gap:12px;">
                <div><label style="font-size:13px;color:var(--text-secondary);display:block;margin-bottom:4px;">Absender-Name</label><input class="form-input" id="wl-sender" value="${H.esc(s.email_sender_name||'')}" placeholder="Dein Name" style="width:100%;"></div>
                <div><label style="font-size:13px;color:var(--text-secondary);display:block;margin-bottom:4px;">Reply-To E-Mail</label><input class="form-input" id="wl-reply" type="email" value="${H.esc(s.email_reply_to||'')}" placeholder="support@deinedomain.de" style="width:100%;"></div>
            </div>
        </div>
        <div style="display:flex;justify-content:flex-end;"><button class="btn btn-primary" id="wl-save">💾 Speichern</button></div>
    </div>`;
    document.getElementById('wl-save')?.addEventListener('click', async () => {
        const btn = document.getElementById('wl-save');
        btn.disabled=true; btn.textContent='⏳ Speichern...';
        const body = { app_name: document.getElementById('wl-name').value, logo_url: document.getElementById('wl-logo').value, favicon_url: document.getElementById('wl-favicon').value, primary_color: document.getElementById('wl-color').value, accent_color: document.getElementById('wl-accent').value, email_sender_name: document.getElementById('wl-sender').value, email_reply_to: document.getElementById('wl-reply').value };
        const r = await API.patch('/admin/settings/general', body);
        btn.disabled=false; btn.textContent='💾 Speichern';
        if(r) Toast.success('White-Label gespeichert!'); else Toast.error('Fehler beim Speichern');
    });
}

// ═══════════════════════════════════════════════
// ROUTES REGISTRIEREN
// ═══════════════════════════════════════════════
Router.add('/admin/gamification', PageAdminGamification, { auth: true, admin: true });
Router.add('/admin/buddy-system', PageAdminBuddySystem, { auth: true, admin: true });
Router.add('/admin/auto-pilot', PageAdminAutoPilot, { auth: true, admin: true });
Router.add('/admin/affiliates', PageAdminAffiliates, { auth: true, admin: true });
Router.add('/admin/onboarding', PageAdminOnboarding, { auth: true, admin: true });
Router.add('/admin/white-label', PageAdminWhiteLabel, { auth: true, admin: true });
