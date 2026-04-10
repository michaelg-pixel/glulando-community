/**
 * admin-home-live-insights.js v1.0
 * Rendert Live-Daten direkt im Admin-Home Chat:
 * - SVG-Sparklines (Member, Credits, Posts, Aktive User)
 * - Online-User Avatare
 * - Credit Burn-Rate Warnung
 * - Proaktive KI-Insights (Kurs-Abschlüsse, Top-Posts, Churn, Funnel-Anomalien)
 * 
 * Push-Notifications werden von der KI automatisch gesendet.
 */
(function(){

var _insightsLoaded = false;

/* ═══════════════════════════════════════════
 * SVG SPARKLINE RENDERER
 * ═══════════════════════════════════════════ */

function sparklineSVG(values, color, w, h) {
    if (!values || !values.length) return '';
    var max = Math.max.apply(null, values);
    if (max === 0) max = 1;
    var pad = 2;
    var points = values.map(function(v, i) {
        var x = pad + (i / (values.length - 1 || 1)) * (w - pad * 2);
        var y = h - pad - ((v / max) * (h - pad * 2));
        return x.toFixed(1) + ',' + y.toFixed(1);
    });
    // Gradient fill
    var areaPoints = points.join(' ') + ' ' + (w - pad) + ',' + (h - pad) + ' ' + pad + ',' + (h - pad);
    var id = 'sp' + Math.random().toString(36).substr(2, 6);
    return '<svg width="' + w + '" height="' + h + '" viewBox="0 0 ' + w + ' ' + h + '" xmlns="http://www.w3.org/2000/svg">' +
        '<defs><linearGradient id="' + id + '" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="' + color + '" stop-opacity="0.3"/><stop offset="100%" stop-color="' + color + '" stop-opacity="0.02"/></linearGradient></defs>' +
        '<polygon points="' + areaPoints + '" fill="url(#' + id + ')"/>' +
        '<polyline points="' + points.join(' ') + '" fill="none" stroke="' + color + '" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>' +
        '<circle cx="' + points[points.length - 1].split(',')[0] + '" cy="' + points[points.length - 1].split(',')[1] + '" r="3" fill="' + color + '"/>' +
        '</svg>';
}

function renderSparklineCard(label, icon, values, color, suffix) {
    var total = values.reduce(function(a, b) { return a + b; }, 0);
    var last = values[values.length - 1] || 0;
    var prev = values[values.length - 2] || 0;
    var trend = last > prev ? '↑' : (last < prev ? '↓' : '→');
    var trendColor = last > prev ? '#22c55e' : (last < prev ? '#ef4444' : '#94a3b8');

    return '<div class="ali-spark-card">' +
        '<div class="ali-spark-head">' +
            '<span class="ali-spark-icon">' + icon + '</span>' +
            '<span class="ali-spark-label">' + label + '</span>' +
            '<span class="ali-spark-trend" style="color:' + trendColor + '">' + trend + ' ' + last + (suffix || '') + '</span>' +
        '</div>' +
        '<div class="ali-spark-chart">' + sparklineSVG(values, color, 160, 36) + '</div>' +
        '<div class="ali-spark-total">7d: ' + total + (suffix || '') + '</div>' +
    '</div>';
}

/* ═══════════════════════════════════════════
 * ONLINE USERS RENDERER
 * ═══════════════════════════════════════════ */

function renderOnlineUsers(data) {
    if (!data || !data.users || !data.users.length) {
        return '<div class="ali-online-empty">Gerade keine Member online</div>';
    }
    var html = '<div class="ali-online-head"><span class="ali-pulse"></span><span>' + data.total_online + ' Member online</span></div>';
    html += '<div class="ali-online-list">';
    data.users.slice(0, 12).forEach(function(u) {
        if (u.avatar_url) {
            html += '<div class="ali-avatar" title="' + H.esc(u.name) + '"><img src="' + H.esc(u.avatar_url) + '" alt="" onerror="this.style.display=\'none\';this.nextSibling.style.display=\'flex\'"><span class="ali-av-ini" style="display:none">' + u.initials + '</span></div>';
        } else {
            html += '<div class="ali-avatar" title="' + H.esc(u.name) + '"><span class="ali-av-ini">' + u.initials + '</span></div>';
        }
    });
    if (data.total_online > 12) {
        html += '<div class="ali-avatar ali-av-more">+' + (data.total_online - 12) + '</div>';
    }
    html += '</div>';
    return html;
}

/* ═══════════════════════════════════════════
 * BURN-RATE WARNUNG
 * ═══════════════════════════════════════════ */

function renderBurnRate(br) {
    if (!br || br.level === 'ok') return '';

    var colors = {
        critical: { bg: '#fef2f2', border: '#fecaca', text: '#dc2626', icon: '🚨' },
        warning:  { bg: '#fffbeb', border: '#fde68a', text: '#d97706', icon: '⚡' },
        spike:    { bg: '#eff6ff', border: '#bfdbfe', text: '#2563eb', icon: '📊' },
    };
    var c = colors[br.level] || colors.warning;

    var msg = '';
    if (br.level === 'critical') {
        msg = br.balance === 0 
            ? 'Credits aufgebraucht! Lade jetzt nach, damit die KI weiterarbeiten kann.'
            : 'Nur noch ' + br.balance + ' Credits — reicht für ca. ' + br.days_left + ' Tage.';
    } else if (br.level === 'warning') {
        msg = br.balance + ' Credits, ca. ' + br.days_left + ' Tage Reichweite bei ' + br.daily_avg + ' Cr/Tag.';
    } else if (br.level === 'spike') {
        msg = 'Heute ' + br.used_24h + ' Credits verbraucht — ' + Math.round(br.used_24h / Math.max(1, br.daily_avg) * 100) + '% vom Tagesschnitt (' + br.daily_avg + ' Cr/Tag).';
    }

    return '<div class="ali-burn" style="background:' + c.bg + ';border-color:' + c.border + '">' +
        '<span class="ali-burn-icon">' + c.icon + '</span>' +
        '<div class="ali-burn-body">' +
            '<div class="ali-burn-msg" style="color:' + c.text + '">' + msg + '</div>' +
            (br.level === 'critical' ? '<button class="ali-burn-btn" onclick="Router.navigate(\'/admin/credits\')">Credits aufladen</button>' : '') +
        '</div>' +
    '</div>';
}

/* ═══════════════════════════════════════════
 * PROAKTIVE INSIGHTS RENDERER
 * ═══════════════════════════════════════════ */

function renderInsight(insight) {
    var html = '<div class="ali-insight ali-insight-' + insight.type + '">';
    html += '<div class="ali-ins-head"><span class="ali-ins-icon">' + insight.icon + '</span><span class="ali-ins-title">' + H.esc(insight.title) + '</span></div>';

    if (insight.detail) {
        html += '<div class="ali-ins-detail">' + H.esc(insight.detail) + '</div>';
    }

    // Churn: Member-Liste mit Tagen
    if (insight.type === 'churn_warning' && insight.members) {
        html += '<div class="ali-ins-members">';
        insight.members.forEach(function(m) {
            html += '<span class="ali-ins-member">' + H.esc(m.name) + ' <small>(' + m.days_inactive + 'd)</small></span>';
        });
        html += '</div>';
        html += '<div class="ali-ins-note">KI sendet automatisch Re-Engagement Push 💜</div>';
    }

    // Top-Post: Engagement-Zahlen
    if (insight.type === 'top_post') {
        html += '<div class="ali-ins-stats">❤️ ' + insight.likes + ' Likes · 💬 ' + insight.comments + ' Kommentare</div>';
    }

    // Funnel: Conversion-Rate visualisieren
    if (insight.type === 'funnel_anomaly') {
        var barWidth = Math.max(5, insight.rate);
        html += '<div class="ali-ins-funnel-bar"><div class="ali-ins-funnel-fill" style="width:' + barWidth + '%"></div><span>' + insight.rate + '% Conversion</span></div>';
    }

    // Kurs-Abschlüsse: Suggestion
    if (insight.type === 'course_completions') {
        html += '<div class="ali-ins-note">Tipp: Ein Glückwunsch-Post motiviert die Community!</div>';
    }

    // Ghost Members
    if (insight.type === 'ghost_members') {
        html += '<div class="ali-ins-note">KI sendet Welcome-Push automatisch an neue Member 🎉</div>';
    }

    // Action-Button (nur für navigate, nicht für push)
    if (insight.action && insight.action.type === 'navigate') {
        html += '<button class="ali-ins-btn" onclick="Router.navigate(\'' + insight.action.to + '\')">' + H.esc(insight.action.label) + '</button>';
    }

    html += '</div>';
    return html;
}

/* ═══════════════════════════════════════════
 * HAUPTFUNKTION: Alles in Chat rendern
 * ═══════════════════════════════════════════ */

function renderInsightsMessage(data) {
    var msgs = document.getElementById('ah-msgs');
    if (!msgs) return;

    // Bestehende Insights entfernen
    var old = document.getElementById('ali-insights-msg');
    if (old) old.remove();

    var html = '';

    // 1) Burn-Rate Warnung (oben, auffällig)
    if (data.burn_rate) {
        html += renderBurnRate(data.burn_rate);
    }

    // 2) Sparklines
    if (data.sparklines) {
        html += '<div class="ali-sparks">';
        var sp = data.sparklines;
        html += renderSparklineCard('Members', '👥', sp.member_growth.map(function(d){return d.value}), '#6366f1', '');
        html += renderSparklineCard('Aktiv', '🟢', sp.active_users.map(function(d){return d.value}), '#22c55e', '');
        html += renderSparklineCard('Credits', '💎', sp.credit_usage.map(function(d){return d.value}), '#f59e0b', '');
        html += renderSparklineCard('Posts', '📝', sp.posts.map(function(d){return d.value}), '#0ea5e9', '');
        html += '</div>';
    }

    // 3) Online Users
    if (data.online_users) {
        html += '<div class="ali-online-wrap">' + renderOnlineUsers(data.online_users) + '</div>';
    }

    // 4) Proaktive Insights
    if (data.insights && data.insights.length) {
        html += '<div class="ali-insights-label">KI-Insights</div>';
        data.insights.forEach(function(ins) {
            html += renderInsight(ins);
        });
    }

    // Auto-Push Info
    if (data.auto_push_sent > 0) {
        html += '<div class="ali-auto-push-info">🤖 KI hat ' + data.auto_push_sent + ' Re-Engagement Push(es) automatisch gesendet</div>';
    }

    if (!html) return;

    var div = document.createElement('div');
    div.className = 'ah-msg ah-msg-ai';
    div.id = 'ali-insights-msg';
    div.style.cssText = 'animation:ahIn .3s ease';
    div.innerHTML = '<div class="ah-dot" style="background:linear-gradient(135deg,#818cf8,#6366f1)"></div>' +
        '<div class="ah-bub" style="max-width:90%;width:100%">' + html + '</div>';

    // Nach dem ersten Greeting einfügen
    var greeting = msgs.querySelector('.ah-msg');
    if (greeting && greeting.nextSibling) {
        msgs.insertBefore(div, greeting.nextSibling);
    } else {
        msgs.appendChild(div);
    }
}

/* ═══════════════════════════════════════════
 * DATEN LADEN
 * ═══════════════════════════════════════════ */

async function loadInsights() {
    if (location.pathname !== '/admin/home') return;
    if (_insightsLoaded) return;
    _insightsLoaded = true;

    try {
        var data = await API.get('/admin/home-insights');
        if (data) renderInsightsMessage(data);
    } catch(e) {
        console.warn('[LiveInsights]', e);
    }
}

// Auto-Refresh alle 5 Minuten
var _refreshInterval = null;
function startRefresh() {
    if (_refreshInterval) return;
    _refreshInterval = setInterval(function() {
        if (location.pathname !== '/admin/home') { clearInterval(_refreshInterval); _refreshInterval = null; return; }
        _insightsLoaded = false;
        loadInsights();
    }, 300000);
}

/* ═══════════════════════════════════════════
 * CSS
 * ═══════════════════════════════════════════ */

var css = document.createElement('style');
css.id = 'ali-css';
css.textContent = [
    /* Sparklines Grid */
    '.ali-sparks{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin:10px 0}',
    '.ali-spark-card{border-radius:10px;padding:8px 10px;transition:all .2s;background:#f8fafc;border:1px solid #e2e8f0}',
    '.ali-spark-card:hover{border-color:#6366f1;box-shadow:0 2px 8px rgba(99,102,241,.1)}',
    '.ali-spark-head{display:flex;align-items:center;gap:4px;margin-bottom:4px}',
    '.ali-spark-icon{font-size:12px}',
    '.ali-spark-label{font-size:10px;font-weight:700;text-transform:uppercase;color:#64748b;flex:1}',
    '.ali-spark-trend{font-size:10px;font-weight:700}',
    '.ali-spark-chart{margin:4px 0}',
    '.ali-spark-chart svg{width:100%;height:36px}',
    '.ali-spark-total{font-size:9px;color:#94a3b8;text-align:right}',

    /* Online Users */
    '.ali-online-wrap{margin:10px 0;padding:10px;border-radius:10px;background:#f0fdf4;border:1px solid #bbf7d0}',
    '.ali-online-head{display:flex;align-items:center;gap:6px;font-size:12px;font-weight:700;color:#16a34a;margin-bottom:8px}',
    '.ali-pulse{width:8px;height:8px;border-radius:50%;background:#22c55e;animation:aliPulse 2s infinite}',
    '@keyframes aliPulse{0%,100%{box-shadow:0 0 0 0 rgba(34,197,94,.4)}50%{box-shadow:0 0 0 6px rgba(34,197,94,0)}}',
    '.ali-online-list{display:flex;flex-wrap:wrap;gap:4px}',
    '.ali-avatar{width:32px;height:32px;border-radius:50%;overflow:hidden;position:relative;border:2px solid #22c55e}',
    '.ali-avatar img{width:100%;height:100%;object-fit:cover}',
    '.ali-av-ini{width:100%;height:100%;display:flex;align-items:center;justify-content:center;background:#e0e7ff;color:#4f46e5;font-size:11px;font-weight:700}',
    '.ali-av-more{background:#f1f5f9;border-color:#cbd5e1;display:flex;align-items:center;justify-content:center;font-size:9px;font-weight:700;color:#64748b}',
    '.ali-online-empty{font-size:11px;color:#94a3b8;padding:4px 0}',

    /* Burn-Rate */
    '.ali-burn{display:flex;align-items:flex-start;gap:8px;padding:10px 12px;border-radius:10px;border:1px solid;margin:8px 0}',
    '.ali-burn-icon{font-size:18px;flex-shrink:0;margin-top:1px}',
    '.ali-burn-body{flex:1;min-width:0}',
    '.ali-burn-msg{font-size:12px;font-weight:600;line-height:1.5}',
    '.ali-burn-btn{margin-top:6px;padding:5px 14px;border-radius:8px;border:none;background:#dc2626;color:#fff;font-size:11px;font-weight:600;cursor:pointer}',
    '.ali-burn-btn:hover{background:#b91c1c}',

    /* Insights */
    '.ali-insights-label{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#6366f1;margin:12px 0 6px;padding-top:8px;border-top:1px solid #e2e8f0}',
    '.ali-insight{padding:10px 12px;border-radius:10px;margin-bottom:8px;background:#f8fafc;border:1px solid #e2e8f0;transition:all .2s}',
    '.ali-insight:hover{border-color:#6366f1}',
    '.ali-ins-head{display:flex;align-items:center;gap:6px;margin-bottom:4px}',
    '.ali-ins-icon{font-size:16px;flex-shrink:0}',
    '.ali-ins-title{font-size:12px;font-weight:700;color:#1e293b}',
    '.ali-ins-detail{font-size:11px;color:#64748b;line-height:1.5;margin-bottom:4px}',
    '.ali-ins-stats{font-size:11px;color:#64748b;margin-top:4px}',
    '.ali-ins-members{display:flex;flex-wrap:wrap;gap:4px;margin:6px 0}',
    '.ali-ins-member{padding:2px 8px;border-radius:12px;background:#fef2f2;color:#dc2626;font-size:10px;font-weight:600}',
    '.ali-ins-member small{opacity:.6}',
    '.ali-ins-note{font-size:10px;color:#6366f1;font-style:italic;margin-top:4px}',
    '.ali-ins-btn{margin-top:6px;padding:5px 14px;border-radius:8px;border:1px solid #e2e8f0;background:#fff;color:#4f46e5;font-size:11px;font-weight:600;cursor:pointer;transition:all .15s}',
    '.ali-ins-btn:hover{background:#eef2ff;border-color:#6366f1}',

    /* Funnel bar */
    '.ali-ins-funnel-bar{position:relative;height:18px;background:#fee2e2;border-radius:9px;margin:6px 0;overflow:hidden}',
    '.ali-ins-funnel-fill{height:100%;background:linear-gradient(90deg,#22c55e,#86efac);border-radius:9px;transition:width .5s}',
    '.ali-ins-funnel-bar span{position:absolute;right:8px;top:50%;transform:translateY(-50%);font-size:10px;font-weight:700;color:#1e293b}',

    /* Auto-Push Info */
    '.ali-auto-push-info{font-size:10px;color:#6366f1;padding:6px 10px;border-radius:8px;background:#eef2ff;margin-top:8px;text-align:center}',

    /* Mobile */
    '@media(max-width:640px){',
    '  .ali-sparks{grid-template-columns:1fr 1fr;gap:6px}',
    '  .ali-spark-card{padding:6px 8px}',
    '  .ali-spark-chart svg{height:28px}',
    '  .ali-avatar{width:26px;height:26px}',
    '  .ali-insight{padding:8px 10px}',
    '}'
].join('\n');
if (document.getElementById('ali-css')) document.getElementById('ali-css').remove();
document.head.appendChild(css);

/* ═══════════════════════════════════════════
 * ROUTE-WATCH
 * ═══════════════════════════════════════════ */

var _lastPath = '';
setInterval(function() {
    var p = location.pathname;
    if (p !== _lastPath) { _lastPath = p; _insightsLoaded = false; }
    if (p === '/admin/home' && !_insightsLoaded) {
        setTimeout(function() { loadInsights(); startRefresh(); }, 2000);
    }
}, 400);

if (location.pathname === '/admin/home') {
    setTimeout(function() { loadInsights(); startRefresh(); }, 2000);
}

})();
