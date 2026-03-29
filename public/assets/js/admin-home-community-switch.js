/**
 * glulando — Admin Home Community Switch v1.1
 * v1.1: FIX — Sidebar-Liste (#ask-com-list) visuell aktualisieren nach Switch
 * v1.0: Chat leeren + Chips + Intelligence neu laden
 */
(function() {
'use strict';

window.addEventListener('community-switch', function(e) {
    var detail = e.detail || {};
    var webappId = detail.webapp_id;
    var community = detail.community;
    if (!webappId) return;

    // 1. Chat leeren + Skeleton
    var msgs = document.getElementById('ah-msgs');
    if (msgs) {
        msgs.innerHTML =
            '<div class="ah-msg ah-msg-ai"><div class="ah-dot"></div><div class="ah-bub">' +
            '<span class="ah-skel ah-skel-l"></span>' +
            '<span class="ah-skel ah-skel-m"></span>' +
            '<span class="ah-skel ah-skel-s"></span>' +
            '</div></div>';
    }

    // 2. Sidebar Community-Liste visuell aktualisieren
    var comList = document.getElementById('ask-com-list');
    if (comList) {
        comList.querySelectorAll('.ask-com').forEach(function(item) {
            var id = parseInt(item.dataset.wid);
            var color = community?.primary_color || '#6b7280';
            if (id === webappId) {
                item.classList.add('on');
                item.style.borderLeftColor = color;
                item.style.background = '#f0fdf4';
            } else {
                item.classList.remove('on');
                item.style.borderLeftColor = 'transparent';
                item.style.background = '';
            }
        });
    }

    // 3. Chips aktualisieren
    var chipsEl = document.getElementById('ah-chips');
    if (chipsEl) {
        var name = community?.name || 'Community';
        var short = name.split(' ')[0];
        var chips = [
            {l: short + ' Status', m: 'Wie steht es um ' + name + '?'},
            {l: 'Kurs erstellen', m: 'Erstelle einen Kurs fuer ' + name},
            {l: 'Members', m: 'Zeig mir die Members von ' + name},
            {l: 'Funnel bauen', m: 'Erstelle einen Funnel fuer ' + name}
        ];
        chipsEl.innerHTML = chips.map(function(c) {
            return '<button class="ah-chip" data-msg="' + c.m + '">' + c.l + '</button>';
        }).join('');
    }

    // 4. Intelligence/Greeting neu laden
    setTimeout(function() {
        loadCommunityBriefing(webappId, community);
    }, 100);
});

async function loadCommunityBriefing(webappId, community) {
    var bub = document.querySelector('#ah-msgs .ah-msg-ai:first-child .ah-bub');
    if (!bub) return;

    try {
        var res = await API.get('/admin/intelligence?webapp_id=' + webappId);
        if (res && res.message) {
            var html = '';
            if (res.briefing_label) {
                var icon = '&#128202;';
                if (res.briefing_type === 'morning') icon = '&#9728;&#65039;';
                else if (res.briefing_type === 'midday') icon = '&#9749;';
                else if (res.briefing_type === 'evening') icon = '&#127769;';
                html += '<div class="ah-brief-label"><span class="ah-brief-icon">' + icon + '</span> ' + res.briefing_label + '</div>';
            }
            var body = typeof renderMarkdown === 'function' ? renderMarkdown(res.message) : res.message;
            if (typeof window.parseAndRenderActions === 'function') body = window.parseAndRenderActions(body);
            html += body;
            bub.innerHTML = html;
            if (res.snapshot && res.snapshot.anomalies && res.snapshot.anomalies.length) {
                var badge = document.createElement('div');
                badge.className = 'ah-intel-badge';
                badge.innerHTML = '&#9888; ' + res.snapshot.anomalies.length + ' Priorit\u00e4t(en)';
                badge.onclick = function() { if (window._ahShowAnomalies) window._ahShowAnomalies(res.snapshot.anomalies); };
                bub.appendChild(badge);
            }
        } else {
            bub.innerHTML = buildFallback(community);
        }
    } catch(e) {
        bub.innerHTML = buildFallback(community);
    }
}

function buildFallback(community) {
    var name = community?.name || 'Community';
    var members = community?.member_count || 0;
    var hour = new Date().getHours();
    var greet = hour < 12 ? 'Guten Morgen' : hour < 17 ? 'Hallo' : 'Guten Abend';
    var user = (typeof State !== 'undefined' && State.user) ? (State.user.first_name || State.user.name || 'Admin') : 'Admin';
    return '<div class="ah-brief-label"><span class="ah-brief-icon">&#128202;</span> Community-Wechsel</div>' +
        greet + ', <strong>' + (typeof H !== 'undefined' ? H.esc(user) : user) + '</strong>! ' +
        'Du arbeitest jetzt im Kontext von <strong>' + (typeof H !== 'undefined' ? H.esc(name) : name) + '</strong>.' +
        (members > 0 ? ' Diese Community hat ' + members + ' Members.' : '') +
        '<br><br>Was m&ouml;chtest du f&uuml;r diese Community tun?';
}

})();
