/**
 * member-group-invite.js v1.0
 * Mitglieder ueber Profil-Popup in Gruppen einladen
 * + Push mit Accept/Decline + Follow-Up Cron (3x)
 * + Pending-Einladungen Badge + Accept/Decline UI
 */
(function(){
'use strict';
if(typeof Router==='undefined') return;

/* ── CSS ── */
var sty = document.createElement('style');
sty.textContent = `
.gi-picker{max-height:240px;overflow-y:auto;margin:8px 0}
.gi-group-item{display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:10px;cursor:pointer;transition:background .15s}
.gi-group-item:hover{background:var(--bg-hover,#f1f5f9)}
.gi-group-item.gi-selected{background:#dcfce7;border:2px solid #22c55e}
.gi-invite-btn{width:100%;margin-top:8px}
.gi-pending-card{padding:14px;border-radius:12px;background:var(--bg-hover,#f8fafc);margin-bottom:10px;border-left:4px solid #00a884}
.gi-pending-actions{display:flex;gap:8px;margin-top:10px}
`;
document.head.appendChild(sty);

/* ── Override showMemberProfile — Gruppen-Einladen Button ergaenzen ── */
var _origShow = window.showMemberProfile;
window.showMemberProfile = async function(uid){
    await _origShow(uid);

    /* Nicht fuer eigenes Profil oder Fake-Members */
    if(!uid || (State.user && +uid === +State.user.id)) return;
    if(parseInt(uid) >= 900000) return;

    /* Button einfuegen nach DM-Button */
    var modal = document.querySelector('.mp-modal');
    if(!modal) return;
    var dmBtn = document.getElementById('mp-dm-btn');
    var invBtn = document.createElement('button');
    invBtn.className = 'mp-modal-dm';
    invBtn.style.cssText = 'background:#3b82f6;margin-top:8px;';
    invBtn.innerHTML = '&#128101; In Gruppe einladen';
    invBtn.addEventListener('click', function(){ showGroupPicker(uid); });

    if(dmBtn){
        dmBtn.parentNode.insertBefore(invBtn, dmBtn.nextSibling);
    } else {
        modal.appendChild(invBtn);
    }
};

/* ── Gruppen-Picker Modal ── */
async function showGroupPicker(targetUid){
    /* Overlay schliessen */
    document.querySelector('.mp-overlay')?.remove();

    var ov = document.createElement('div');
    ov.className = 'mp-overlay';
    ov.innerHTML = '<div class="mp-modal" style="text-align:left;padding:24px;">'
        + '<button class="mp-modal-close">&times;</button>'
        + '<h3 style="font-size:18px;font-weight:700;margin-bottom:4px;">In Gruppe einladen</h3>'
        + '<p class="text-sm text-muted" style="margin-bottom:12px;">W\u00e4hle eine Gruppe aus:</p>'
        + '<div id="gi-picker-list" class="gi-picker"><div class="text-sm text-muted">Lade Gruppen...</div></div>'
        + '<button class="btn btn-primary gi-invite-btn" id="gi-send-btn" disabled>Einladung senden</button>'
        + '</div>';
    document.body.appendChild(ov);
    ov.addEventListener('click', function(e){ if(e.target === ov) ov.remove(); });
    ov.querySelector('.mp-modal-close').onclick = function(){ ov.remove(); };

    try {
        var res = await API.get('/group-invitations/my-groups');
        var groups = res?.groups || [];
        var list = document.getElementById('gi-picker-list');
        if(!list) return;

        if(!groups.length){
            list.innerHTML = '<div class="text-sm text-muted" style="padding:16px 0;text-align:center;">Du hast noch keine Gruppen erstellt.<br><a href="#" onclick="Router.navigate(\'/messages\');document.querySelector(\'.mp-overlay\')?.remove();return false;" style="color:var(--primary)">Jetzt Gruppe erstellen</a></div>';
            return;
        }

        var selectedId = null;
        list.innerHTML = groups.map(function(g){
            var emoji = g.avatar_emoji || '\uD83D\uDC65';
            return '<div class="gi-group-item" data-rid="'+g.id+'">'
                + '<span style="font-size:24px;">'+emoji+'</span>'
                + '<div style="flex:1;min-width:0;">'
                + '<div class="font-semibold text-sm">'+H.esc(g.name || 'Gruppe')+'</div>'
                + '<div class="text-sm text-muted">'+(g.cnt || 0)+' Mitglieder</div>'
                + '</div></div>';
        }).join('');

        list.querySelectorAll('.gi-group-item').forEach(function(item){
            item.addEventListener('click', function(){
                list.querySelectorAll('.gi-group-item').forEach(function(i){ i.classList.remove('gi-selected'); });
                item.classList.add('gi-selected');
                selectedId = parseInt(item.dataset.rid);
                document.getElementById('gi-send-btn').disabled = false;
            });
        });

        document.getElementById('gi-send-btn')?.addEventListener('click', async function(){
            if(!selectedId) return;
            var btn = this;
            btn.disabled = true;
            btn.textContent = 'Wird gesendet...';
            try {
                var r = await API.post('/group-invitations', { room_id: selectedId, invitee_id: parseInt(targetUid) });
                if(r){
                    Toast.success('Einladung gesendet! \uD83D\uDCE8');
                    ov.remove();
                }
            } catch(e){
                var msg = e?.message || 'Fehler beim Senden';
                Toast.error(msg);
                btn.disabled = false;
                btn.textContent = 'Einladung senden';
            }
        });
    } catch(e){
        document.getElementById('gi-picker-list').innerHTML = '<div class="text-sm" style="color:var(--danger)">Fehler beim Laden</div>';
    }
}

/* ── Route: /group-invite-decline/{id} — Ablehnen via Push-Button ── */
Router.add('/group-invite-decline/:id', async function(params){
    var id = params.id;
    if(!id){ Router.navigate('/dashboard'); return; }
    try {
        await API.post('/group-invitations/' + id + '/decline');
        Toast.info('Einladung abgelehnt.');
    } catch(e){
        Toast.error('Fehler beim Ablehnen.');
    }
    Router.navigate('/dashboard');
}, { auth: true });

/* ── Pending-Einladungen Widget (Dashboard) ── */
async function checkPendingInvites(){
    try {
        var res = await API.get('/group-invitations/pending');
        var invites = res?.invitations || [];
        if(!invites.length) return;

        /* Badge am Chats-Tab */
        var chatTab = document.querySelector('.wa-nav [data-tab="chats"], .wa-bottom-nav [data-tab="chats"]');
        if(chatTab){
            var existing = chatTab.querySelector('.gi-badge');
            if(!existing){
                var badge = document.createElement('span');
                badge.className = 'gi-badge';
                badge.style.cssText = 'position:absolute;top:-2px;right:-2px;width:8px;height:8px;border-radius:50%;background:#ef4444;';
                chatTab.style.position = 'relative';
                chatTab.appendChild(badge);
            }
        }

        /* In-App Banner (einmal pro Session) */
        if(sessionStorage.getItem('gi-shown')) return;
        sessionStorage.setItem('gi-shown', '1');

        var inv = invites[0]; // Neueste anzeigen
        var banner = document.createElement('div');
        banner.style.cssText = 'position:fixed;top:16px;left:16px;right:16px;z-index:10000;animation:mpSlideUp .3s;';
        banner.innerHTML = '<div class="gi-pending-card" style="background:#fff;box-shadow:0 4px 20px rgba(0,0,0,.15);border-radius:14px;">'
            + '<div class="flex items-center gap-3 mb-1">'
            + (inv.inviter_avatar ? '<img src="'+H.esc(inv.inviter_avatar)+'" style="width:36px;height:36px;border-radius:50%;object-fit:cover;">' : '<div class="avatar" style="width:36px;height:36px;font-size:14px;">'+(inv.inviter_first||inv.inviter_name||'?')[0].toUpperCase()+'</div>')
            + '<div><div class="font-semibold text-sm">'+H.esc(inv.inviter_first || inv.inviter_name || 'Jemand')+'</div>'
            + '<div class="text-sm text-muted">l\u00e4dt dich in "'+H.esc(inv.room_name || 'Gruppe')+'" ein</div></div>'
            + '<button onclick="this.closest(\'div[style]\').remove()" style="margin-left:auto;background:none;border:none;font-size:18px;color:#94a3b8;cursor:pointer;">&times;</button>'
            + '</div>'
            + '<div class="gi-pending-actions">'
            + '<button class="btn btn-primary btn-sm" id="gi-accept-banner" style="flex:1;">Beitreten</button>'
            + '<button class="btn btn-ghost btn-sm" id="gi-decline-banner" style="flex:1;">Ablehnen</button>'
            + '</div></div>';
        document.body.appendChild(banner);

        document.getElementById('gi-accept-banner')?.addEventListener('click', async function(){
            this.disabled = true;
            this.textContent = '...';
            try {
                var r = await API.post('/group-invitations/' + inv.id + '/accept');
                Toast.success('Willkommen in der Gruppe! \uD83C\uDF89');
                banner.remove();
                if(r?.room_id) Router.navigate('/messages/' + r.room_id);
            } catch(e){ Toast.error('Fehler'); this.disabled = false; this.textContent = 'Beitreten'; }
        });

        document.getElementById('gi-decline-banner')?.addEventListener('click', async function(){
            this.disabled = true;
            try {
                await API.post('/group-invitations/' + inv.id + '/decline');
                Toast.info('Einladung abgelehnt.');
                banner.remove();
            } catch(e){ Toast.error('Fehler'); this.disabled = false; }
        });

        /* Auto-hide nach 15s */
        setTimeout(function(){ if(banner.parentNode) banner.remove(); }, 15000);

    } catch(e){ /* silent */ }
}

/* Pending-Check nach Seitenload */
setTimeout(function(){
    if(State.user && State.user.role !== 'admin') checkPendingInvites();
}, 3000);

})();
