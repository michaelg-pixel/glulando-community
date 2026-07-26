/**
 * member-rewards-redeem-section-patch.js v1.0
 *
 * FIX: Auf /rewards (PageMemberGamification, admin-gamification.js v2.5) stand
 * unten der Platzhalter "Punkte einloesen - bald verfuegbar". Die Einloesung
 * existiert aber laengst (/gamification/rewards + /gamification/redeem/{id},
 * genutzt vom Sheet in member-wa-mobile-rewards-chip.js).
 *
 * Dieser Patch ersetzt den Platzhalter durch die echte Reward-Liste mit
 * Einloese-Buttons. Rein additiv, kein Eingriff in admin-gamification.js.
 * Findet er den Platzhalter nicht (Text geaendert / andere Seite), tut er nichts.
 */
(function () {
'use strict';
if (typeof API === 'undefined') return;

var PLACEHOLDER_TEXT = 'bald verf';           // "bald verfuegbar" / "bald verfügbar"
var REPEATABLE = ['post_boost', 'super_like', 'coach_dm', 'ai_premium',
                  'coaching_discount', 'multiplier', 'referral_boost'];
var ICONS = {
    badge: '\u{1F3C6}', avatar_frame: '\u{1F31F}', post_boost: '\u{1F451}',
    coach_dm: '\u{1F4DC}', multiplier: '\u{1F680}', referral_boost: '\u{1F465}',
    super_like: '\u2728', ai_premium: '\u{1F916}', pdf_unlock: '\u{1F4C4}',
    event_vip: '\u{1F39F}', coaching_discount: '\u{1F4B0}', space_premium: '\u{1F511}',
    course: '\u{1F4DA}', tool: '\u{1F6E0}\uFE0F'
};

function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
}
function fmt(n) { return (parseInt(n, 10) || 0).toLocaleString('de-DE'); }
function ico(t) { return ICONS[t] || '\u{1F381}'; }

function injectCss() {
    if (document.getElementById('gl-rwd-css')) return;
    var s = document.createElement('style');
    s.id = 'gl-rwd-css';
    s.textContent = [
        '.gl-rwd-head{padding:14px 16px;border-bottom:1px solid var(--border);}',
        '.gl-rwd-head h3{margin:0 0 4px 0;font-size:16px;}',
        '.gl-rwd-row{display:flex;align-items:center;gap:12px;padding:12px 14px;',
        'border-bottom:1px solid var(--border);}',
        '.gl-rwd-row:last-child{border-bottom:none;}',
        '.gl-rwd-ico{width:40px;height:40px;border-radius:10px;flex-shrink:0;',
        'display:flex;align-items:center;justify-content:center;font-size:20px;',
        'background:linear-gradient(135deg,#7C3AED,#EC4899);color:#fff;}',
        '.gl-rwd-info{flex:1;min-width:0;}',
        '.gl-rwd-title{font-size:14px;font-weight:600;line-height:1.3;}',
        '.gl-rwd-desc{font-size:12px;color:var(--text-muted);margin-top:2px;line-height:1.4;}',
        '.gl-rwd-btn{padding:8px 12px;border-radius:10px;border:none;cursor:pointer;',
        'font-size:12px;font-weight:700;font-family:inherit;flex-shrink:0;line-height:1;',
        'background:linear-gradient(135deg,#FFD700,#FFA500);color:#5a3a00;white-space:nowrap;}',
        '.gl-rwd-btn:disabled{opacity:.5;cursor:not-allowed;background:#e5e7eb;color:#9ca3af;}',
        '.gl-rwd-btn:active:not(:disabled){transform:scale(.95);}',
        '.gl-rwd-empty{padding:24px 16px;text-align:center;color:var(--text-muted);font-size:14px;}',
        '@media(max-width:480px){.gl-rwd-row{gap:10px;padding:11px 12px;}',
        '.gl-rwd-ico{width:34px;height:34px;font-size:17px;}',
        '.gl-rwd-btn{padding:7px 10px;font-size:11px;}}'
    ].join('');
    document.head.appendChild(s);
}

function findPlaceholder() {
    var cards = document.querySelectorAll('.card');
    for (var i = 0; i < cards.length; i++) {
        if (cards[i].getAttribute('data-gl-rwd')) continue;
        var t = cards[i].textContent || '';
        if (t.indexOf(PLACEHOLDER_TEXT) > -1 && t.indexOf('Punkte einl') > -1) return cards[i];
    }
    return null;
}

function rowHtml(r, balance) {
    var cost = parseInt(r.points_cost, 10) || 0;
    var afford = balance >= cost;
    var redeemed = (parseInt(r.already_redeemed, 10) || 0) > 0;
    var repeat = REPEATABLE.indexOf(r.reward_type) !== -1;
    var maxed = r.max_redemptions && r.current_redemptions >= r.max_redemptions;
    var disabled = !afford || (redeemed && !repeat) || maxed;

    var label = fmt(cost) + ' P einl\u00F6sen';
    if (maxed) label = 'Ausverkauft';
    else if (redeemed && !repeat) label = '\u2713 Eingel\u00F6st';
    else if (!afford) label = 'Noch ' + fmt(cost - balance) + ' P';

    return '<div class="gl-rwd-row">' +
        '<div class="gl-rwd-ico">' + ico(r.reward_type) + '</div>' +
        '<div class="gl-rwd-info">' +
        '<div class="gl-rwd-title">' + esc(r.title) + '</div>' +
        (r.description ? '<div class="gl-rwd-desc">' + esc(r.description) + '</div>' : '') +
        '</div>' +
        '<button type="button" class="gl-rwd-btn" data-gl-redeem="' + esc(r.id) + '" ' +
        'data-cost="' + cost + '"' + (disabled ? ' disabled' : '') + '>' + label + '</button>' +
        '</div>';
}

function bind(host) {
    host.querySelectorAll('[data-gl-redeem]').forEach(function (btn) {
        btn.addEventListener('click', async function () {
            var id = btn.getAttribute('data-gl-redeem');
            var cost = parseInt(btn.getAttribute('data-cost'), 10) || 0;
            if (!window.confirm('Belohnung f\u00FCr ' + fmt(cost) + ' Punkte einl\u00F6sen?')) return;

            var old = btn.textContent;
            btn.disabled = true;
            btn.textContent = '\u2026';
            var res = null;
            try { res = await API.post('/gamification/redeem/' + id); } catch (e) { res = null; }

            if (res) {
                if (typeof Toast !== 'undefined') {
                    Toast.success((res.effect && res.effect.message) || 'Eingel\u00F6st!');
                }
                try { window.dispatchEvent(new Event('gulu:points-changed')); } catch (e) {}
                render(host);
            } else {
                if (typeof Toast !== 'undefined') Toast.error('Einl\u00F6sung fehlgeschlagen');
                btn.disabled = false;
                btn.textContent = old;
            }
        });
    });
}

async function render(host) {
    host.innerHTML = '<div class="gl-rwd-head"><h3>\u{1F381} Punkte einl\u00F6sen</h3>' +
        '<p class="text-sm text-muted" style="margin:0;">Lade\u2026</p></div>';

    var data = null;
    try { data = await API.get('/gamification/rewards'); } catch (e) { data = null; }

    var rewards = (data && data.rewards) || [];
    var balance = (data && typeof data.balance === 'number') ? data.balance : 0;

    var head = '<div class="gl-rwd-head"><h3>\u{1F381} Punkte einl\u00F6sen</h3>' +
        '<p class="text-sm text-muted" style="margin:0;">Dein Guthaben: <b>' +
        fmt(balance) + ' Punkte</b></p></div>';

    if (!rewards.length) {
        host.innerHTML = head +
            '<div class="gl-rwd-empty">Aktuell sind keine Belohnungen verf\u00FCgbar.<br>' +
            'Sammle weiter Punkte \u2013 neue Kurse und Inhalte kommen laufend dazu.</div>';
        return;
    }

    var rows = '';
    for (var i = 0; i < rewards.length; i++) rows += rowHtml(rewards[i], balance);
    host.innerHTML = head + rows;
    bind(host);
}

function tryPatch() {
    if (location.pathname.indexOf('/rewards') === -1) return;
    var ph = findPlaceholder();
    if (!ph) return;
    injectCss();
    ph.setAttribute('data-gl-rwd', '1');
    ph.classList.add('card');
    ph.style.background = '';
    ph.style.border = '';
    ph.style.padding = '0';
    render(ph);
}

setInterval(tryPatch, 600);
document.addEventListener('DOMContentLoaded', tryPatch);
tryPatch();

})();
