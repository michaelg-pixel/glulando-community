/**
 * admin-member-detail-v2.js v1.0
 * Unified Member Detail Modal: Info, KI-Analyse, Gamification, Badges, Punkte
 */
(function(){

var CSS_ID = 'amd2-css';
function injectCSS() {
    if (document.getElementById(CSS_ID)) return;
    var s = document.createElement('style'); s.id = CSS_ID;
    s.textContent = [
        '#amd2{position:fixed;inset:0;z-index:9999;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,.6);padding:12px;animation:amd2f .2s}',
        '@keyframes amd2f{from{opacity:0}to{opacity:1}}',
        '#amd2-box{width:100%;max-width:600px;max-height:90vh;overflow-y:auto;border-radius:14px;scrollbar-width:thin}',
        'body:not(.dark) #amd2-box{background:#fff;border:1px solid #e2e8f0;color:#1e293b;box-shadow:0 16px 48px rgba(0,0,0,.2)}',
        '.dark #amd2-box{background:#131625;border:1px solid rgba(255,255,255,.08);color:#e2e8f0}',
        '.amd2-hd{padding:16px 20px;display:flex;justify-content:space-between;align-items:flex-start;position:sticky;top:0;z-index:2;border-radius:14px 14px 0 0}',
        'body:not(.dark) .amd2-hd{background:#fff;border-bottom:1px solid #f1f5f9}',
        '.dark .amd2-hd{background:#131625;border-bottom:1px solid rgba(255,255,255,.06)}',
        '.amd2-bd{padding:16px 20px 24px}',
        '.amd2-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin-bottom:14px}',
        '.amd2-st{border-radius:10px;padding:10px;text-align:center}',
        'body:not(.dark) .amd2-st{background:#f8fafc;border:1px solid #e2e8f0}',
        '.dark .amd2-st{background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.07)}',
        '.amd2-sv{font-size:20px;font-weight:700;line-height:1}.amd2-sl{font-size:9px;text-transform:uppercase;letter-spacing:.5px;margin-top:3px;opacity:.5}',
        '.amd2-sec{margin-bottom:14px}',
        '.amd2-sh{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.6px;margin:0 0 8px;opacity:.5}',
        '.amd2-card{border-radius:10px;padding:12px 14px;margin-bottom:8px}',
        'body:not(.dark) .amd2-card{background:#f8fafc;border:1px solid #e2e8f0}',
        '.dark .amd2-card{background:rgba(255,255,255,.04);border:1px solid rgba(255,255,255,.07)}',
        '.amd2-ai{border-radius:10px;padding:12px 14px}',
        'body:not(.dark) .amd2-ai{background:#eff6ff;border:1px solid #bfdbfe}',
        '.dark .amd2-ai{background:rgba(99,102,241,.08);border:1px solid rgba(99,102,241,.15)}',
        '.amd2-ai p{margin:0;font-size:13px;line-height:1.6}',
        '.amd2-tag{display:inline-block;padding:3px 10px;border-radius:10px;font-size:11px;font-weight:600;margin:2px}',
        '.amd2-tg{background:rgba(34,197,94,.12);color:#16a34a}.dark .amd2-tg{color:#4ade80}',
        '.amd2-tr{background:rgba(239,68,68,.1);color:#dc2626}.dark .amd2-tr{color:#fca5a5}',
        '.amd2-tb{background:rgba(59,130,246,.1);color:#2563eb}.dark .amd2-tb{color:#93c5fd}',
        '.amd2-badge{display:inline-flex;align-items:center;gap:4px;padding:5px 12px;border-radius:8px;font-size:12px;font-weight:600;margin:3px}',
        'body:not(.dark) .amd2-badge{background:#fef3c7;border:1px solid #fde68a;color:#92400e}',
        '.dark .amd2-badge{background:rgba(251,191,36,.12);border:1px solid rgba(251,191,36,.2);color:#fbbf24}',
        '.amd2-row{display:flex;gap:8px;margin-bottom:8px;flex-wrap:wrap}',
        '.amd2-btn{padding:8px 14px;border-radius:8px;font-size:12px;font-weight:600;cursor:pointer;border:none;transition:all .15s}',
        'body:not(.dark) .amd2-btn{background:#f1f5f9;color:#475569;border:1px solid #e2e8f0}',
        '.dark .amd2-btn{background:rgba(255,255,255,.07);color:#e2e8f0;border:1px solid rgba(255,255,255,.1)}',
        '.amd2-btn:hover{transform:translateY(-1px);opacity:.85}',
        '.amd2-btn-p{background:linear-gradient(135deg,#6366f1,#8b5cf6)!important;color:#fff!important;border:none!important}',
        '.amd2-prog{height:6px;border-radius:3px;overflow:hidden;margin-top:3px}',
        'body:not(.dark) .amd2-prog{background:#e2e8f0}.dark .amd2-prog{background:rgba(255,255,255,.08)}',
        '.amd2-pf{height:100%;border-radius:3px;transition:width .4s}',
        '.amd2-x{background:none;border:none;font-size:20px;cursor:pointer;color:inherit;opacity:.5;padding:4px 8px;border-radius:6px}',
        '.amd2-x:hover{opacity:1;background:rgba(128,128,128,.12)}',
        '.amd2-meta{display:grid;grid-template-columns:1fr 1fr;gap:6px;margin-bottom:14px}',
        '.amd2-mi{font-size:12px;padding:6px 10px;border-radius:6px}',
        'body:not(.dark) .amd2-mi{background:#f8fafc;border:1px solid #e2e8f0}',
        '.dark .amd2-mi{background:rgba(255,255,255,.03);border:1px solid rgba(255,255,255,.06)}',
        '.amd2-mi span{display:block;font-size:10px;text-transform:uppercase;opacity:.5;margin-bottom:2px}',
        '.amd2-skel{border-radius:8px;animation:amd2p 1.2s infinite}',
        'body:not(.dark) .amd2-skel{background:#f1f5f9}.dark .amd2-skel{background:rgba(255,255,255,.05)}',
        '@keyframes amd2p{0%,100%{opacity:1}50%{opacity:.4}}',
        '@media(max-width:520px){.amd2-grid{grid-template-columns:repeat(2,1fr)}.amd2-meta{grid-template-columns:1fr}}'
    ].join('');
    document.head.appendChild(s);
}

function esc(s) { return H?.esc ? H.esc(s) : String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); }
function fmtDate(d) { return d ? new Date(d).toLocaleString('de-DE', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '\u2013'; }

window.showMemberDetailV2 = async function(memberId) {
    document.getElementById('amd2')?.remove();
    injectCSS();
    var ov = document.createElement('div'); ov.id = 'amd2';
    ov.innerHTML = '<div id="amd2-box"><div class="amd2-hd"><div class="amd2-skel" style="height:20px;width:180px"></div><button class="amd2-x">\u2715</button></div><div class="amd2-bd"><div class="amd2-skel" style="height:300px"></div></div></div>';
    document.body.appendChild(ov);
    ov.querySelector('.amd2-x').onclick = function() { ov.remove(); };
    ov.onclick = function(e) { if (e.target === ov) ov.remove(); };
    document.addEventListener('keydown', function onEsc(e) { if (e.key === 'Escape') { ov.remove(); document.removeEventListener('keydown', onEsc); }});

    // Load detail + insight parallel
    var [detail, insight] = await Promise.all([
        API.get('/admin/members/' + memberId + '/detail'),
        API.get('/admin/members/' + memberId + '/insight').catch(function() { return null; })
    ]);
    if (!detail?.member) { ov.querySelector('.amd2-bd').innerHTML = '<p style="color:#f87171">Nicht gefunden.</p>'; return; }
    renderDetail(detail, insight, ov, memberId);
};

function renderDetail(d, ins, ov, mid) {
    var m = d.member, g = d.gamification || {}, cr = d.credits || {}, act = d.activity || {};
    var ai = ins?.analysis || {};
    var name = (m.first_name || '') + ' ' + (m.last_name || '') || m.name || m.email;
    name = name.trim();

    // Header
    ov.querySelector('.amd2-hd').innerHTML =
        '<div><h3 style="margin:0;font-size:17px;">' + esc(name) + '</h3>' +
        '<p style="margin:2px 0 0;font-size:12px;opacity:.6">' + esc(m.email) + '</p></div>' +
        '<div style="display:flex;align-items:center;gap:6px;">' +
        '<span class="badge ' + (m.status === 'active' ? 'badge-success' : m.status === 'banned' ? 'badge-danger' : 'badge-warning') + '">' + esc(m.status || 'active') + '</span>' +
        '<button class="amd2-x">\u2715</button></div>';
    ov.querySelector('.amd2-x').onclick = function() { ov.remove(); };

    var bd = ov.querySelector('.amd2-bd');
    var html = '';

    // Meta Info
    html += '<div class="amd2-meta">' +
        mi('Registriert', fmtDate(m.created_at)) +
        mi('Letzter Login', fmtDate(m.last_login_at)) +
        mi('IP-Adresse', m.registration_ip || '\u2013') +
        mi('Level', (m.access_level || 'free').toUpperCase()) +
    '</div>';

    // Stats Grid
    html += '<div class="amd2-grid">' +
        st(act.posts_count || 0, 'Posts') + st(act.comments_count || 0, 'Kommentare') +
        st(act.chat_messages || 0, 'KI-Chats') + st(act.courses_enrolled || 0, 'Kurse') +
    '</div>';

    // KI-Analyse (kurz)
    if (ai.profile) {
        html += '<div class="amd2-sec"><p class="amd2-sh">\uD83E\uDD16 KI-Analyse</p><div class="amd2-ai"><p>' + esc(ai.profile) + '</p>';
        var tags = '';
        (ai.strengths || []).forEach(function(s) { tags += '<span class="amd2-tag amd2-tg">\u2713 ' + esc(s) + '</span>'; });
        (ai.risks || []).forEach(function(s) { tags += '<span class="amd2-tag amd2-tr">\u26A0 ' + esc(s) + '</span>'; });
        if (tags) html += '<div style="margin-top:8px;display:flex;flex-wrap:wrap;gap:4px">' + tags + '</div>';
        html += '</div></div>';
    }

    // Kurse
    if (d.courses && d.courses.length) {
        html += '<div class="amd2-sec"><p class="amd2-sh">\uD83D\uDCDA Kurs-Fortschritt</p>';
        d.courses.slice(0, 5).forEach(function(c) {
            var p = Math.min(100, parseInt(c.progress_percent) || 0);
            var col = c.completed ? '#22c55e' : p > 50 ? '#6366f1' : '#f97316';
            html += '<div style="margin-bottom:6px"><div style="display:flex;justify-content:space-between;font-size:13px"><span>' + esc(c.title) + '</span><span style="font-weight:600">' + p + '%' + (c.completed ? ' \u2713' : '') + '</span></div>' +
                '<div class="amd2-prog"><div class="amd2-pf" style="width:' + p + '%;background:' + col + '"></div></div></div>';
        });
        html += '</div>';
    }

    // Gamification
    html += '<div class="amd2-sec"><p class="amd2-sh">\uD83C\uDFC6 Gamification</p><div class="amd2-card">' +
        '<div style="display:flex;gap:16px;flex-wrap:wrap;font-size:13px">' +
        gm('\uD83C\uDF1F', 'XP', g.xp_total) + gm('\uD83D\uDCC8', 'Level', g.level + ' (' + esc(g.level_name) + ')') +
        gm('\uD83D\uDD25', 'Streak', g.streak_days + 'd') + gm('\uD83C\uDFC5', 'Punkte', g.points) +
        '</div>';

    // Badges
    var badges = g.badges || [];
    if (badges.length) {
        html += '<div style="margin-top:10px;display:flex;flex-wrap:wrap;gap:4px">';
        badges.forEach(function(b) { html += '<span class="amd2-badge">\uD83C\uDFC5 ' + esc(typeof b === 'string' ? b : b.name || b.title || 'Badge') + '</span>'; });
        html += '</div>';
    }
    html += '</div></div>';

    // Credits
    html += '<div class="amd2-sec"><p class="amd2-sh">\uD83D\uDCB0 Credits</p><div class="amd2-card">' +
        '<div style="display:flex;gap:20px;font-size:13px">' +
        gm('\uD83D\uDCB3', 'Guthaben', cr.balance) + gm('\uD83D\uDED2', 'Gekauft', cr.total_purchased) + gm('\u26A1', 'Verbraucht', cr.total_used) +
        '</div></div></div>';

    // Aktionen
    html += '<div class="amd2-sec"><p class="amd2-sh">\u2699\uFE0F Aktionen</p><div class="amd2-row">' +
        '<button class="amd2-btn amd2-btn-p" id="amd2-give-pts">\uD83C\uDF81 Punkte schenken</button>' +
        '<button class="amd2-btn" id="amd2-give-badge">\uD83C\uDFC5 Badge vergeben</button>' +
        '<button class="amd2-btn" id="amd2-send-mail">\u2709\uFE0F E-Mail</button>' +
        '<button class="amd2-btn" id="amd2-login-as">\uD83D\uDD11 Einloggen als</button>' +
    '</div>' +
    '<div id="amd2-action-area"></div></div>';

    bd.innerHTML = html;

    // Action Bindings
    document.getElementById('amd2-give-pts')?.addEventListener('click', function() { showPointsForm(mid); });
    document.getElementById('amd2-give-badge')?.addEventListener('click', function() { showBadgeForm(mid, g.badges || []); });
    document.getElementById('amd2-send-mail')?.addEventListener('click', function() {
        var subj = prompt('Betreff?', 'Hallo ' + name + '!'); if (!subj) return;
        var msg = prompt('Nachricht?'); if (!msg) return;
        API.post('/admin/members/' + mid + '/mail', { subject: subj, message: msg }).then(function() { Toast.success('E-Mail gesendet!'); });
    });
    document.getElementById('amd2-login-as')?.addEventListener('click', function() {
        API.post('/admin/members/' + mid + '/login-as').then(function(r) {
            if (r?.token) window.open(r.url + '?imp_token=' + encodeURIComponent(r.token), '_blank');
        });
    });
}

function showPointsForm(mid) {
    var area = document.getElementById('amd2-action-area'); if (!area) return;
    area.innerHTML = '<div class="amd2-card">' +
        '<p style="margin:0 0 8px;font-size:13px;font-weight:600">\uD83C\uDF81 Punkte schenken</p>' +
        '<div style="display:flex;gap:8px;flex-wrap:wrap">' +
            '<input class="form-input" id="amd2-pts-amt" type="number" placeholder="z.B. 50" style="width:80px;flex:none">' +
            '<input class="form-input" id="amd2-pts-reason" placeholder="Grund (z.B. Bonus)" style="flex:1;min-width:120px">' +
            '<button class="amd2-btn amd2-btn-p" id="amd2-pts-send">Vergeben</button></div></div>';
    document.getElementById('amd2-pts-send')?.addEventListener('click', async function() {
        var pts = parseInt(document.getElementById('amd2-pts-amt')?.value);
        var reason = (document.getElementById('amd2-pts-reason')?.value || '').trim();
        if (!pts || pts < 1) { Toast.error('Punkte eingeben'); return; }
        if (!reason) { Toast.error('Grund eingeben'); return; }
        var res = await API.post('/admin/gamification/award-points', { user_id: parseInt(mid), points: pts, reason: reason });
        if (res) { Toast.success(pts + ' Punkte vergeben!'); area.innerHTML = '<p style="color:#22c55e;font-size:13px;text-align:center;padding:8px">\u2713 ' + pts + ' Punkte vergeben</p>'; }
    });
}

function showBadgeForm(mid, existing) {
    var area = document.getElementById('amd2-action-area'); if (!area) return;
    area.innerHTML = '<div class="amd2-card">' +
        '<p style="margin:0 0 8px;font-size:13px;font-weight:600">\uD83C\uDFC5 Badge vergeben</p>' +
        '<div style="display:flex;gap:8px;flex-wrap:wrap">' +
            '<input class="form-input" id="amd2-badge-name" placeholder="Badge-Name (z.B. Top Learner)" style="flex:1;min-width:140px">' +
            '<button class="amd2-btn amd2-btn-p" id="amd2-badge-send">Vergeben</button></div></div>';
    document.getElementById('amd2-badge-send')?.addEventListener('click', async function() {
        var name = (document.getElementById('amd2-badge-name')?.value || '').trim();
        if (!name) { Toast.error('Badge-Name eingeben'); return; }
        var badges = existing.slice();
        badges.push({ name: name, given_at: new Date().toISOString(), given_by: 'admin' });
        var res = await API.patch('/admin/members/' + mid + '/gamification', { badges_earned: JSON.stringify(badges) });
        if (res) { Toast.success('Badge "' + name + '" vergeben!'); area.innerHTML = '<p style="color:#22c55e;font-size:13px;text-align:center;padding:8px">\u2713 Badge vergeben</p>'; }
    });
}

function st(v, l) { return '<div class="amd2-st"><div class="amd2-sv">' + esc(String(v)) + '</div><div class="amd2-sl">' + esc(l) + '</div></div>'; }
function mi(l, v) { return '<div class="amd2-mi"><span>' + esc(l) + '</span><strong>' + esc(String(v)) + '</strong></div>'; }
function gm(icon, l, v) { return '<div>' + icon + ' <span style="opacity:.6">' + esc(l) + ':</span> <strong>' + esc(String(v)) + '</strong></div>'; }

})();
