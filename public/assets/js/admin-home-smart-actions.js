/**
 * admin-home-smart-actions.js v5.8 LITE
 * v5.8: FIX — Verkaufs-Analyse lief bei aktivem localStorage-Toggle bei JEDEM
 *   Home-Besuch automatisch los und schrieb ungefragt den Analyse-Block in den
 *   Chat (Admin musste ihn jedes Mal loeschen). Auto-Run entfernt: Analyse
 *   startet jetzt NUR auf aktiven Toggle-Klick. Toggle ist beim Laden immer
 *   "Standard" (Zustand wird nicht mehr aus localStorage wiederhergestellt).
 * v5.7: BUGFIX Doppel-Toast. API.request zeigt bei !res.ok bereits selbst einen
 *   Fehler-Toast + gibt null zurueck. Post-Zweig zeigte dann nochmal einen Toast.
 *   Jetzt: Erfolg = r.post (data.data wird von API ausgepackt), Fehler-Toast nur
 *   noch wenn r ein Objekt ist (also kein bereits getoasteter API-Fehler).
 * v5.6: Anleitung-Intro ueber den Karten (Admin weiss sofort was zu tun ist).
 * v5.5: Post-Karten erstellen den Feed-Beitrag DIREKT (API.post /posts mit
 *   is_ai_generated:true), bleiben auf Home, Erfolgs-Toast. Kein Seitenwechsel
 *   mehr. Backend: PostController v4.14 setzt das Pflicht-Label "KI-generiert".
 * v5.4: Segmentierung — Push-Aktionen tragen ein Segment (all|active|inactive|
 *   ghost). Karte zeigt Zielgruppe, Versand via GlPush.broadcast({segment}).
 *   Backend: PushController v2.9 -> PushService::sendToSegment (last_login_at).
 * v5.3: Push-Karten senden echt (GlPush.broadcast) mit Freigabe-Abfrage
 * v5.2: Karten-Buttons via document-Delegation (ueberleben Re-Render)
 * v5.1: Auto-Run bei aktivem Toggle, Karten-Ersatz, body-Observer raus
 * v5.0: Verkaufs-Tiefenanalyse fuer Lite (EU AI Act konform)
 * Admin-only. Mobile-first. Max 300 Zeilen.
 */
(function(){
'use strict';

var _busy = false;
var _analyseOn = false; // Session-Zustand, NICHT mehr persistent (kein Auto-Run)

var SEG_LABELS = {
    all:      'alle Abonnenten',
    active:   'aktive Member (Login < 7 Tage)',
    inactive: 'inaktive Member (Login > 7 Tage)',
    ghost:    'Member, die nie eingeloggt waren'
};
function segOk(s){ return SEG_LABELS.hasOwnProperty(s); }

function isAnalyseOn(){ return _analyseOn; }
function setAnalyse(on){ _analyseOn = !!on; }
function isHome(){ return location.pathname === '/admin/home'; }

/* ── Toggle (oben rechts in der Chat-Bar) ── */
function injectToggle(){
    if(document.getElementById('ah-analyse-toggle')) return;
    var bar = document.getElementById('ah-bar');
    if(!bar) return;

    var on = isAnalyseOn();
    var btn = document.createElement('button');
    btn.id = 'ah-analyse-toggle';
    btn.className = 'ah-at-btn' + (on ? ' ah-at-on' : '');
    btn.title = on ? 'Verkaufs-Tiefenanalyse aktiv' : 'Standard-Modus';
    btn.innerHTML = '<span class="ah-at-ico">' + (on ? '&#9889;' : '&#128202;') + '</span>' +
        '<span class="ah-at-label">' + (on ? 'Verkaufs-Analyse' : 'Standard') + '</span>';

    btn.addEventListener('click', function(e){
        e.stopPropagation();
        var now = !isAnalyseOn();
        setAnalyse(now);
        btn.className = 'ah-at-btn' + (now ? ' ah-at-on' : '');
        btn.querySelector('.ah-at-ico').innerHTML = now ? '&#9889;' : '&#128202;';
        btn.querySelector('.ah-at-label').textContent = now ? 'Verkaufs-Analyse' : 'Standard';
        btn.title = now ? 'Verkaufs-Tiefenanalyse aktiv' : 'Standard-Modus';
        if(typeof Toast !== 'undefined'){
            Toast.show(now
                ? '&#9889; Verkaufs-Analyse l\u00e4uft \u2014 ich werte deine Community-Daten aus'
                : '&#128202; Standard-Modus \u2014 normaler Chat');
        }
        if(now) runSalesAnalysis();
    });
    bar.appendChild(btn);
}

/* ── Lite-Datenbasis laden (nur sichere Endpoints) ── */
async function loadLiteContext(){
    var r = await Promise.all([
        API.get('/admin/dashboard').catch(function(){ return null; }),
        API.get('/admin/home-insights').catch(function(){ return null; })
    ]);
    return { dashboard: r[0], insights: r[1] };
}

/* ── Prompt: KI soll konkrete Verkaufs-Aktionen als JSON liefern ── */
function buildSalesPrompt(ctx){
    var L = ['Du bist Verkaufs-Stratege fuer eine KI-Affiliate-Community.',
        'Analysiere NUR die echten Daten unten und leite konkrete Umsatz-Aktionen ab.',
        'Nutze ausschliesslich Verhaltensdaten (Logins, Posts, Klicks). KEINE Stimmungs-/Emotionsannahmen.',
        '','ECHTE DATEN:'];

    var d = ctx.dashboard || {}, m = d.members || {};
    L.push('MEMBERS: gesamt=' + (m.total||0) + ', neu heute=' + (m.new_today||0) +
        ', aktiv 7d=' + (m.active_7d||0) + ', online=' + (m.active_today||0));

    var ins = (ctx.insights && ctx.insights.insights) || [];
    var churn = ins.find(function(i){ return i.type==='churn_warning'; });
    if(churn) L.push('ABSPRINGER: ' + (churn.members ? churn.members.length : '?') + ' Member 7d+ inaktiv');
    var ghost = ins.find(function(i){ return i.type==='ghost_members'; });
    if(ghost) L.push('GHOST: ' + (ghost.count||0) + ' neue Member nie eingeloggt');
    var top = ins.find(function(i){ return i.type==='top_post'; });
    if(top) L.push('TOP-POST: ' + (top.multiplier||'?') + 'x ueber Schnitt, von ' + (top.author||'?'));

    var sp = (ctx.insights && ctx.insights.sparklines) || {};
    if(sp.posts){ L.push('POSTS 7d: ' + sp.posts.reduce(function(a,b){return a+(b.value||0);},0)); }

    L.push('',
        'Gib 2-4 Aktionen zurueck, die direkt mehr Affiliate-/Produkt-Umsatz bringen.',
        'Bei typ=push: titel = Push-Titel (max 60 Zeichen), text = Push-Nachricht (max 180 Zeichen),',
        '  segment = Zielgruppe: "inactive" (Abspringer zurueckholen), "active" (Aktive zu Kauf anregen),',
        '  "ghost" (nie eingeloggte aktivieren) oder "all" (alle). Waehle passend zum Grund.',
        'Bei typ=post: text = fertiger Feed-Beitrag (kein segment noetig).',
        'grund = welche Zahl loest das aus, zielgruppe = Klartext-Beschreibung.',
        'Realistische Versprechen, kein "schnell reich". Keine Hochpreis-Pushes an Notlagen.',
        '',
        'ANTWORTE NUR MIT JSON, kein Markdown, kein Fliesstext:',
        '[{"titel":"...","typ":"post|push","segment":"all|active|inactive|ghost","zielgruppe":"...","grund":"...","text":"..."}]');
    return L.join('\n');
}

/* ── Globale Button-Delegation (einmalig, ueberlebt Re-Render) ── */
if(!window._saClickBound){
    window._saClickBound = true;
    document.addEventListener('click', function(e){
        var go = e.target.closest('.sa-go');
        var skip = e.target.closest('.sa-skip');
        if(!go && !skip) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        var card = (go || skip).closest('.sa-card');
        if(!card) return;
        if(skip){ card.remove(); return; }

        var ta = card.querySelector('.sa-text');
        var txt = ta ? ta.value.trim() : '';
        if(!txt) return;

        /* PUSH: echt senden an Segment, mit Freigabe-Abfrage */
        if(go.dataset.typ === 'push'){
            var seg = go.dataset.seg || 'all';
            if(!segOk(seg)) seg = 'all';
            if(typeof GlPush === 'undefined' || !GlPush.broadcast){
                try { localStorage.setItem('gl_composer_draft', txt); } catch(_){}
                Router.navigate('/admin/push');
                return;
            }
            var title = (card.querySelector('.sa-title')?.textContent || 'Neuigkeit').trim().slice(0,60);
            if(!confirm('Push an ' + SEG_LABELS[seg] + ' senden?\n\n\u201e' + title + '\u201c')) return;
            go.disabled = true; go.textContent = 'Sende...';
            GlPush.broadcast({ title: title, body: txt.slice(0,180), url: '/dashboard', segment: seg })
                .then(function(r){
                    if(r && r.upgrade_required){
                        if(typeof Toast !== 'undefined') Toast.error(r.message || 'Tageslimit erreicht');
                        go.disabled = false; go.innerHTML = '&#9989; Freigeben &amp; senden';
                        return;
                    }
                    if(r && r.sent > 0){
                        if(typeof Toast !== 'undefined') Toast.success(r.sent + ' Push gesendet!');
                        card.remove();
                    } else {
                        if(typeof Toast !== 'undefined') Toast.error('Keine passenden Abonnenten erreicht');
                        go.disabled = false; go.innerHTML = '&#9989; Freigeben &amp; senden';
                    }
                })
                .catch(function(){
                    if(typeof Toast !== 'undefined') Toast.error('Fehler beim Senden');
                    go.disabled = false; go.innerHTML = '&#9989; Freigeben &amp; senden';
                });
            return;
        }

        /* POST: direkt im Feed erstellen, mit KI-Label, auf Home bleiben.
           API.post packt data.data aus -> Erfolg = r.post vorhanden.
           Bei Fehler hat API.request bereits selbst einen Toast gezeigt + null
           zurueckgegeben -> hier KEIN zweiter Toast (sonst doppelt). */
        go.disabled = true; go.textContent = 'Poste...';
        API.post('/posts', { content: txt, is_ai_generated: true })
            .then(function(r){
                if(r && r.post){
                    if(typeof Toast !== 'undefined') Toast.success('\u2705 Beitrag ver\u00f6ffentlicht (mit KI-Label)');
                    card.remove();
                } else {
                    if(r && typeof Toast !== 'undefined') Toast.error('Beitrag konnte nicht erstellt werden');
                    go.disabled = false; go.innerHTML = '&#9989; Freigeben &amp; ver\u00f6ffentlichen';
                }
            })
            .catch(function(){
                if(typeof Toast !== 'undefined') Toast.error('Fehler beim Ver\u00f6ffentlichen');
                go.disabled = false; go.innerHTML = '&#9989; Freigeben &amp; ver\u00f6ffentlichen';
            });
    }, true);
}

/* ── Vorschlags-Karten rendern (ersetzt vorherigen Block) ── */
function renderCards(actions){
    var msgs = document.getElementById('ah-msgs');
    if(!msgs) return;
    var old = document.getElementById('sa-result');
    if(old) old.remove();

    var wrap = document.createElement('div');
    wrap.className = 'ah-msg ah-msg-ai';
    wrap.id = 'sa-result';
    var inner = '<div class="ah-dot"></div><div class="ah-bub" style="max-width:94%;width:100%">' +
        '<div class="sa-head">&#127919; ' + actions.length + ' Verkaufs-Chancen aus deinen Daten</div>' +
        '<div class="sa-intro">&#128161; <b>So nutzt du das:</b> Vorschlag-Text antippen &amp; anpassen, dann <b>Freigeben</b>.<br>' +
        '&#128226; <b>Push</b> = Benachrichtigung an die gew\u00e4hlte Gruppe \u00b7 &#128221; <b>Post</b> = Beitrag im Feed (mit KI-Label).<br>' +
        'Nicht passend? \u2192 <b>Verwerfen</b>. Mehr Ideen? Frag mich einfach unten im Chat.</div>';
    actions.forEach(function(a, i){
        var isPush = a.typ === 'push';
        var seg = (isPush && segOk(a.segment)) ? a.segment : 'all';
        var badge = isPush ? '&#128276; Push' : '&#128221; Post';
        var goLabel = isPush ? '&#9989; Freigeben &amp; senden' : '&#9989; Freigeben &amp; ver\u00f6ffentlichen';
        inner += '<div class="sa-card" data-i="' + i + '">' +
            '<div class="sa-top"><span class="sa-badge">' + badge + '</span>' +
                '<span class="sa-title">' + H.esc(a.titel||'Aktion') + '</span></div>' +
            (a.grund ? '<div class="sa-why">' + H.esc(a.grund) + '</div>' : '') +
            (isPush ? '<div class="sa-seg">&#128226; Empf\u00e4nger: ' + H.esc(SEG_LABELS[seg]) + '</div>'
                    : (a.zielgruppe ? '<div class="sa-tgt">&#127919; ' + H.esc(a.zielgruppe) + '</div>' : '')) +
            '<textarea class="sa-text" rows="3">' + H.esc(a.text||'') + '</textarea>' +
            '<div class="sa-btns">' +
                '<button type="button" class="sa-go" data-typ="' + (a.typ||'post') + '" data-seg="' + seg + '">' + goLabel + '</button>' +
                '<button type="button" class="sa-skip">Verwerfen</button>' +
            '</div></div>';
    });
    inner += '<div class="sa-note">&#128274; Nur du siehst diese Analyse. Push geht nur an die gew\u00e4hlte Zielgruppe. Feed-Beitr\u00e4ge erscheinen mit \u201eKI-generiert\u201c-Label.</div></div>';
    wrap.innerHTML = inner;
    msgs.appendChild(wrap);
    msgs.scrollTop = msgs.scrollHeight;
}

/* ── Hauptlauf ── */
async function runSalesAnalysis(){
    if(!isHome() || _busy) return;
    _busy = true;
    var msgs = document.getElementById('ah-msgs');
    if(!msgs){ _busy = false; return; }

    var typ = document.createElement('div');
    typ.className = 'ah-msg ah-msg-ai'; typ.id = 'sa-typ';
    typ.innerHTML = '<div class="ah-dot"></div><div class="ah-bub"><span class="ah-typing"><span></span><span></span><span></span></span>' +
        '<div style="font-size:10px;color:#94a3b8;margin-top:6px">&#9889; Werte Community-Daten aus...</div></div>';
    msgs.appendChild(typ); msgs.scrollTop = msgs.scrollHeight;

    try {
        var ctx = await loadLiteContext();
        var prompt = buildSalesPrompt(ctx);
        var res = await API.post('/bubble/message', { message: prompt,
            context: { type:'admin_sales_analysis', page:'/admin/home', page_title:'Verkaufs-Analyse', page_content:prompt } });
        document.getElementById('sa-typ')?.remove();

        var actions = null;
        if(res && res.message){
            var raw = res.message.replace(/```json|```/g, '').trim();
            var s = raw.indexOf('['), e = raw.lastIndexOf(']');
            if(s !== -1 && e !== -1){ try { actions = JSON.parse(raw.slice(s, e+1)); } catch(_){} }
        }
        if(actions && actions.length) renderCards(actions);
        else {
            var d = document.createElement('div'); d.className = 'ah-msg ah-msg-ai';
            d.innerHTML = '<div class="ah-dot"></div><div class="ah-bub">Noch zu wenig Aktivit\u00e4t f\u00fcr belastbare Vorschl\u00e4ge. Sobald mehr Member aktiv sind, liefere ich konkrete Verkaufs-Chancen. Du kannst mich auch direkt fragen, z.B. \u201eSchreib mir einen Post f\u00fcr neue Member\u201c.</div>';
            msgs.appendChild(d);
        }
    } catch(err){
        document.getElementById('sa-typ')?.remove();
        msgs.innerHTML += '<div class="ah-msg ah-msg-ai"><div class="ah-dot"></div><div class="ah-bub" style="opacity:.6">Analyse fehlgeschlagen, bitte erneut versuchen.</div></div>';
    }
    msgs.scrollTop = msgs.scrollHeight;
    _busy = false;
}
window.ahRunSalesAnalysis = runSalesAnalysis;

/* ── CSS ── */
var css = document.createElement('style'); css.id = 'ah-smart-css';
css.textContent = [
    '.ah-at-btn{display:flex;align-items:center;gap:4px;padding:4px 10px;border-radius:16px;border:1.5px solid #e2e8f0;background:#f8fafc;font-size:11px;font-weight:600;cursor:pointer;transition:all .2s;color:#94a3b8;white-space:nowrap;margin-left:auto}',
    '.ah-at-btn:hover{border-color:#6366f1;color:#6366f1}',
    '.ah-at-on{background:linear-gradient(135deg,#eef2ff,#e0e7ff);border-color:#6366f1;color:#4f46e5}',
    '.ah-at-ico{font-size:14px;line-height:1}.ah-at-label{line-height:1}',
    '.sa-head{font-weight:700;font-size:13px;margin-bottom:8px;color:#1e293b}',
    '.sa-intro{font-size:11px;color:#475569;background:#f1f5f9;border-radius:8px;padding:8px 10px;margin-bottom:10px;line-height:1.7}',
    '.sa-intro b{color:#1e293b}',
    '.sa-card{border:1px solid #e2e8f0;border-radius:10px;padding:10px;margin-bottom:8px;background:#fff}',
    '.sa-top{display:flex;align-items:center;gap:6px;margin-bottom:4px}',
    '.sa-badge{font-size:10px;font-weight:700;padding:2px 8px;border-radius:10px;background:#eef2ff;color:#4f46e5;flex-shrink:0}',
    '.sa-title{font-size:13px;font-weight:700;color:#1e293b}',
    '.sa-why{font-size:11px;color:#64748b;line-height:1.5;margin:2px 0}',
    '.sa-tgt{font-size:11px;color:#0ea5e9;font-weight:600;margin:2px 0}',
    '.sa-seg{font-size:11px;color:#d97706;font-weight:600;margin:2px 0;background:#fffbeb;border:1px solid #fde68a;border-radius:6px;padding:3px 8px;display:inline-block}',
    '.sa-text{width:100%;border:1px solid #e2e8f0;border-radius:8px;padding:8px;font-size:12px;line-height:1.5;resize:vertical;margin-top:6px;font-family:inherit;color:#1e293b;background:#f8fafc}',
    '.sa-text:focus{outline:none;border-color:#6366f1;background:#fff}',
    '.sa-btns{display:flex;gap:6px;margin-top:8px}',
    '.sa-go{flex:1;padding:8px;border-radius:8px;border:none;background:#22c55e;color:#fff;font-size:12px;font-weight:600;cursor:pointer}',
    '.sa-go:hover{background:#16a34a}.sa-go:disabled{opacity:.6;cursor:wait}',
    '.sa-skip{padding:8px 14px;border-radius:8px;border:1px solid #e2e8f0;background:#fff;color:#64748b;font-size:12px;cursor:pointer}',
    '.sa-skip:hover{background:#f1f5f9}',
    '.sa-note{font-size:10px;color:#94a3b8;margin-top:8px;line-height:1.5}',
    '@media(max-width:640px){.ah-at-label{display:none}.ah-at-btn{padding:4px 8px}}'
].join('\n');
if(document.getElementById('ah-smart-css')) document.getElementById('ah-smart-css').remove();
document.head.appendChild(css);

/* ── Init: nur Toggle einblenden. KEIN Auto-Run mehr ──
   v5.8: Verkaufs-Analyse lief bei aktivem localStorage-Toggle bei JEDEM
   Home-Besuch automatisch los und schrieb ungefragt in den Chat. Jetzt
   startet die Analyse ausschliesslich auf aktiven Klick (Toggle-Handler). */
setInterval(function(){
    if(!isHome()) return;
    injectToggle();
}, 600);

})();
