/**
 * glulando \u2014 Member Profile Coach Patch v1.1
 * v1.1: Avatar onerror-Fallback (toter user.avatar_url) + generische CTAs
 *       (Nachricht/In Gruppe einladen) fuer Coach (admin/superadmin) raus.
 *       data-role am Modal markiert, damit group-invite den Coach erkennt.
 * v1.0: Erweitert showMemberProfile() um Coach-Felder (Headline, Credentials, Social)
 * Patch l\u00e4dt nach member-profile.js
 */
(function(){
'use strict';

var _origShow = window.showMemberProfile;
if(typeof _origShow !== 'function') return;

window.showMemberProfile = async function(uid){
    if(!uid) return;
    if(window.State?.user && +uid === +State.user.id){
        Router.navigate('/profile'); return;
    }

    var isFake = parseInt(uid) >= 900000;
    var ov = document.createElement('div');
    ov.className = 'mp-overlay';
    ov.innerHTML = '<div class="mp-modal"><button class="mp-modal-close">&times;</button><div style="padding:20px 0;color:#94a3b8">Lade...</div></div>';
    document.body.appendChild(ov);
    ov.addEventListener('click', function(e){ if(e.target === ov) ov.remove(); });
    ov.querySelector('.mp-modal-close').onclick = function(){ ov.remove(); };

    try {
        var r = await API.get('/users/' + uid + '/public-profile');
        var p = r?.data || r;
        if(!p || !p.name){
            ov.querySelector('.mp-modal').innerHTML = '<button class="mp-modal-close" onclick="this.closest(\'.mp-overlay\').remove()">&times;</button>'
                + '<div style="padding:20px;color:#94a3b8">Nicht gefunden</div>';
            return;
        }

        // v1.1: Avatar mit onerror-Fallback (falls avatar_url tot/404 ist)
        var avH = p.avatar_url
            ? '<img class="mp-modal-av" src="' + H.esc(p.avatar_url) + '" onerror="this.outerHTML=\'<div class=&quot;mp-modal-av-ph&quot;>&#128100;</div>\'">'
            : '<div class="mp-modal-av-ph">&#128100;</div>';

        var rl = {admin:'Coach', member:'Mitglied', free:'Mitglied', superadmin:'Coach'};
        var roleBadge = rl[p.role] || 'Mitglied';
        var isCoach = (p.role === 'admin' || p.role === 'superadmin');

        // Role Badge mit Stern f\u00fcr Coach
        var roleH = '<div class="mp-modal-role">' + roleBadge;
        if(isCoach) roleH += ' \u2b50';
        roleH += '</div>';

        // Headline (nur Coach)
        var headlineH = '';
        if(p.headline){
            headlineH = '<div style="font-size:13px;color:#64748b;margin-bottom:8px;font-style:italic;">'
                + H.esc(p.headline) + '</div>';
        }

        // Bio
        var bioH = '';
        if(p.bio){
            bioH = '<div class="mp-modal-bio">' + H.esc(p.bio) + '</div>';
        }

        // Credentials (nur Coach)
        var credsH = '';
        if(p.credentials && p.credentials.length){
            credsH = '<div class="mp-modal-tags">';
            p.credentials.forEach(function(c){
                var label = typeof c === 'string' ? c : (c.label || c.name || '');
                if(label) credsH += '<span class="mp-modal-tag">' + H.esc(label) + '</span>';
            });
            credsH += '</div>';
        }

        // Interests (Members)
        var tagsH = '';
        if(p.interests){
            var tags = p.interests.split(',').map(function(t){ return t.trim(); }).filter(Boolean);
            if(tags.length){
                tagsH = '<div class="mp-modal-tags">';
                tags.forEach(function(t){ tagsH += '<span class="mp-modal-tag">' + H.esc(t) + '</span>'; });
                tagsH += '</div>';
            }
        }

        // Social Links (nur Coach)
        var socialH = '';
        if(p.social_links && typeof p.social_links === 'object'){
            var entries = Object.entries(p.social_links).filter(function(e){ return e[1]; });
            if(entries.length){
                socialH = '<div style="display:flex;gap:12px;justify-content:center;margin:8px 0;">';
                entries.forEach(function(e){
                    var icon = socIcon(e[0]);
                    socialH += '<a href="' + H.esc(e[1]) + '" target="_blank" rel="noopener" '
                        + 'style="color:#64748b;font-size:18px;text-decoration:none;" title="' + H.esc(e[0]) + '">'
                        + icon + '</a>';
                });
                socialH += '</div>';
            }
        }

        // Member since
        var since = p.member_since
            ? new Date(p.member_since).toLocaleDateString('de-DE', {month:'long', year:'numeric'})
            : '';
        var sinceH = since
            ? '<div class="mp-modal-since">' + (isCoach ? 'Coach' : 'Mitglied') + ' seit ' + since + '</div>'
            : '';

        // v1.1: DM-Button NICHT fuer Fake Members UND NICHT fuer Coach
        //       (Coach-Kontakt laeuft ueber den dedizierten Voucher-DM-Flow)
        var dmH = (isFake || isCoach) ? '' : '<button class="mp-modal-dm" id="mp-dm-btn">&#128172; Nachricht</button>';

        var modal = ov.querySelector('.mp-modal');
        modal.innerHTML = '<button class="mp-modal-close">&times;</button>'
            + avH
            + '<div class="mp-modal-name">' + H.esc(p.name) + '</div>'
            + roleH
            + headlineH
            + bioH
            + credsH
            + tagsH
            + socialH
            + sinceH
            + dmH;

        // v1.1: Rolle am Modal markieren -> group-invite blendet Invite fuer Coach aus
        modal.setAttribute('data-role', p.role || 'member');

        modal.querySelector('.mp-modal-close').onclick = function(){ ov.remove(); };
        if(!isFake && !isCoach){
            document.getElementById('mp-dm-btn')?.addEventListener('click', async function(){
                ov.remove();
                try { await API.post('/chat-rooms/dm/' + uid); } catch(e){}
                Router.navigate('/messages');
            });
        }
    } catch(er){
        ov.querySelector('.mp-modal').innerHTML = '<button class="mp-modal-close" onclick="this.closest(\'.mp-overlay\').remove()">&times;</button>'
            + '<div style="padding:20px;color:#ef4444">Fehler beim Laden</div>';
    }
};

function socIcon(platform){
    var p = (platform || '').toLowerCase();
    if(p === 'instagram') return '\ud83d\udcf7';
    if(p === 'youtube') return '\u25b6\ufe0f';
    if(p === 'tiktok') return '\ud83c\udfb5';
    if(p === 'twitter' || p === 'x') return '\ud835\udd4f';
    if(p === 'linkedin') return '\ud83d\udcbc';
    if(p === 'facebook') return '\ud83d\udc64';
    if(p === 'website') return '\ud83c\udf10';
    return '\ud83d\udd17';
}

})();
