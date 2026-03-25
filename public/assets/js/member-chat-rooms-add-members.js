/**
 * member-chat-rooms-add-members.js v1.0
 * Mitglieder direkt zu Gruppen/Chatraeumen einladen
 * Erweitert showGroupInfo mit "Mitglieder hinzufuegen" + Entfernen
 * Abhaengig von: member-chat-rooms.js, member-chat-rooms-invite.js
 */
(function(){
'use strict';

/* Override showGroupInfo um Add-Members + Remove zu integrieren */
var _prevShowGroupInfo = window.showGroupInfo;

window.showGroupInfo = function(room){
    if(!room || !room.members) return;

    var myId = State.user?.id;
    var myRole = null;
    (room.members || []).forEach(function(m){
        if(m.id == myId) myRole = m.role;
    });
    var canManage = myRole === 'owner' || myRole === 'admin';

    var overlay = document.createElement('div');
    overlay.className = 'modal-overlay';
    overlay.id = 'cr-info-modal';

    var memberHtml = (room.members || []).map(function(m){
        var isMe = m.id == myId;
        var removeBtn = '';
        if(canManage && !isMe && myRole === 'owner'){
            removeBtn = '<button class="cr-remove-member btn btn-ghost btn-sm" data-uid="'+m.id+'" data-name="'+H.esc(m.name)+'" style="margin-left:auto;color:var(--danger);font-size:11px;padding:2px 8px;">Entfernen</button>';
        }
        var badge = '';
        if(m.role === 'owner') badge = '<span class="badge badge-warning" style="font-size:10px;">Owner</span>';
        else if(m.role === 'admin') badge = '<span class="badge badge-info" style="font-size:10px;">Admin</span>';

        var av = m.avatar
            ? '<img src="'+H.esc(m.avatar)+'" style="width:32px;height:32px;border-radius:50%;object-fit:cover;">'
            : '<div class="avatar" style="width:32px;height:32px;font-size:13px;">'+((m.name && m.name[0]) || '?').toUpperCase()+'</div>';

        return '<div class="flex items-center gap-3 mb-2" style="padding:6px 0;">'
            + av
            + '<div style="flex:1;min-width:0;">'
            + '<span class="text-sm font-semibold">' + H.esc(m.name) + '</span> '
            + badge
            + (isMe ? ' <span class="text-sm text-muted">(Du)</span>' : '')
            + '</div>'
            + removeBtn
            + '</div>';
    }).join('');

    overlay.innerHTML = '<div class="modal" style="max-width:440px;max-height:85vh;display:flex;flex-direction:column;">'
        + '<div class="modal-header" style="flex-shrink:0;"><h3>' + H.esc((room.avatar_emoji || room.emoji || '') + ' ' + (room.name || 'Gruppe')) + '</h3>'
        + '<button class="btn btn-ghost btn-sm" onclick="document.getElementById(\'cr-info-modal\')?.remove()">&#10005;</button></div>'
        + '<div class="modal-body" style="overflow-y:auto;flex:1;">'

        /* Einlade-Link Sektion */
        + '<div id="cr-invite-section" class="mb-3" style="padding:12px;background:var(--bg-hover,rgba(255,255,255,.05));border-radius:10px;">'
        + '<div class="flex justify-between items-center mb-2"><span class="font-semibold text-sm">Einlade-Link</span></div>'
        + '<div id="cr-invite-content"><button class="btn btn-primary btn-sm" id="cr-gen-invite" style="width:100%">Einlade-Link erstellen</button></div>'
        + '</div>'

        /* Mitglieder hinzufuegen Sektion */
        + (canManage ? '<div class="mb-3" style="padding:12px;background:var(--bg-hover,rgba(255,255,255,.05));border-radius:10px;">'
            + '<div class="flex justify-between items-center mb-2"><span class="font-semibold text-sm">Mitglieder einladen</span></div>'
            + '<div id="cr-add-member-area">'
            + '<button class="btn btn-secondary btn-sm" id="cr-add-member-btn" style="width:100%">+ Mitglieder hinzufuegen</button>'
            + '</div>'
            + '</div>' : '')

        /* Mitgliederliste */
        + '<h4 class="text-sm font-semibold mb-2">' + (room.member_count || room.members.length) + ' Mitglieder</h4>'
        + '<div id="cr-member-list">' + memberHtml + '</div>'

        + '</div>'
        + '<div class="modal-footer" style="flex-shrink:0;"><button class="btn btn-danger btn-sm" id="cr-leave-btn">Verlassen</button></div>'
        + '</div>';

    document.body.appendChild(overlay);

    /* Einlade-Link generieren (gleiche Logik wie invite.js) */
    document.getElementById('cr-gen-invite')?.addEventListener('click', async function(){
        var btn = this;
        btn.disabled = true; btn.textContent = 'Wird generiert...';
        try {
            var res = await API.post('/chat-rooms/' + room.id + '/invite-link');
            if(res && res.link){
                showInviteLink(res.link, room.id);
            } else {
                Toast.error('Fehler beim Erstellen');
                btn.disabled = false; btn.textContent = 'Einlade-Link erstellen';
            }
        } catch(e){
            Toast.error('Keine Berechtigung');
            btn.disabled = false; btn.textContent = 'Einlade-Link erstellen';
        }
    });

    /* Mitglieder hinzufuegen */
    document.getElementById('cr-add-member-btn')?.addEventListener('click', function(){
        loadAddMemberUI(room);
    });

    /* Mitglieder entfernen */
    overlay.querySelectorAll('.cr-remove-member').forEach(function(btn){
        btn.addEventListener('click', async function(){
            var uid = btn.dataset.uid;
            var name = btn.dataset.name;
            if(!confirm(name + ' aus der Gruppe entfernen?')) return;
            btn.disabled = true; btn.textContent = '...';
            try {
                await API.del('/chat-rooms/' + room.id + '/members/' + uid);
                Toast.success(name + ' entfernt');
                btn.closest('.flex').remove();
                /* Raum neu laden fuer aktualisierte Memberliste */
                var fresh = await API.get('/chat-rooms/' + room.id + '/messages?limit=1');
                if(fresh?.room) room.members = fresh.room.members;
            } catch(e){
                Toast.error('Fehler beim Entfernen');
                btn.disabled = false; btn.textContent = 'Entfernen';
            }
        });
    });

    /* Verlassen */
    document.getElementById('cr-leave-btn')?.addEventListener('click', async function(){
        if(!confirm('Wirklich verlassen?')) return;
        await API.del('/chat-rooms/' + room.id);
        overlay.remove();
        Toast.info('Verlassen');
        Router.navigate('/messages');
    });
};

/* Mitglieder-Auswahl UI laden */
async function loadAddMemberUI(room){
    var area = document.getElementById('cr-add-member-area');
    if(!area) return;
    area.innerHTML = '<div class="text-sm text-muted">Mitglieder werden geladen...</div>';

    var data = await API.get('/users?limit=100');
    var allUsers = data?.users || data?.data || [];
    var existingIds = (room.members || []).map(function(m){ return m.id; });

    /* Nur User anzeigen die noch nicht Mitglied sind */
    var available = allUsers.filter(function(u){
        return existingIds.indexOf(u.id) === -1;
    });

    if(!available.length){
        area.innerHTML = '<div class="text-sm text-muted" style="padding:8px 0;">Alle Mitglieder sind bereits in der Gruppe.</div>';
        return;
    }

    /* Suchfeld + Liste */
    area.innerHTML = '<input class="form-input mb-2" id="cr-member-search" placeholder="Suchen..." style="font-size:13px;padding:8px 12px;border-radius:8px;">'
        + '<div id="cr-member-pick" style="max-height:200px;overflow-y:auto;"></div>'
        + '<div class="flex gap-2 mt-2">'
        + '<button class="btn btn-primary btn-sm" id="cr-add-selected" disabled>Hinzufuegen</button>'
        + '<button class="btn btn-ghost btn-sm" id="cr-add-cancel">Abbrechen</button>'
        + '</div>';

    renderMemberList(available, room);

    /* Suche */
    document.getElementById('cr-member-search').addEventListener('input', function(e){
        var q = e.target.value.toLowerCase();
        var filtered = available.filter(function(u){
            var name = (u.first_name || u.name || u.email || '').toLowerCase();
            return name.indexOf(q) !== -1;
        });
        renderMemberList(filtered, room);
    });

    /* Abbrechen */
    document.getElementById('cr-add-cancel').addEventListener('click', function(){
        area.innerHTML = '<button class="btn btn-secondary btn-sm" id="cr-add-member-btn" style="width:100%">+ Mitglieder hinzufuegen</button>';
        document.getElementById('cr-add-member-btn')?.addEventListener('click', function(){
            loadAddMemberUI(room);
        });
    });
}

function renderMemberList(users, room){
    var pick = document.getElementById('cr-member-pick');
    if(!pick) return;

    pick.innerHTML = users.map(function(u){
        var name = u.first_name || u.name || u.email || 'Unbekannt';
        var ini = name[0].toUpperCase();
        var av = u.avatar_url
            ? '<img src="'+H.esc(u.avatar_url)+'" style="width:28px;height:28px;border-radius:50%;object-fit:cover;">'
            : '<div class="avatar" style="width:28px;height:28px;font-size:11px;">'+ini+'</div>';

        return '<label style="display:flex;align-items:center;gap:8px;padding:6px 4px;cursor:pointer;border-radius:6px;transition:background .15s;" onmouseover="this.style.background=\'var(--bg-hover)\'" onmouseout="this.style.background=\'none\'">'
            + '<input type="checkbox" class="cr-pick-check" value="'+u.id+'" style="width:16px;height:16px;flex-shrink:0;">'
            + av
            + '<span class="text-sm" style="flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">' + H.esc(name) + '</span>'
            + '</label>';
    }).join('');

    if(!users.length){
        pick.innerHTML = '<div class="text-sm text-muted" style="padding:8px;">Keine Ergebnisse</div>';
    }

    /* Checkbox-Handler */
    pick.querySelectorAll('.cr-pick-check').forEach(function(cb){
        cb.addEventListener('change', function(){
            var any = pick.querySelector('.cr-pick-check:checked');
            var btn = document.getElementById('cr-add-selected');
            if(btn) btn.disabled = !any;
        });
    });

    /* Add-Button Handler */
    var addBtn = document.getElementById('cr-add-selected');
    if(addBtn){
        /* Handler neu binden */
        var newBtn = addBtn.cloneNode(true);
        addBtn.parentNode.replaceChild(newBtn, addBtn);
        newBtn.id = 'cr-add-selected';
        newBtn.disabled = !pick.querySelector('.cr-pick-check:checked');

        newBtn.addEventListener('click', async function(){
            var checked = pick.querySelectorAll('.cr-pick-check:checked');
            if(!checked.length) return;
            newBtn.disabled = true;
            newBtn.textContent = 'Wird hinzugefuegt...';

            var added = 0;
            for(var i = 0; i < checked.length; i++){
                var uid = parseInt(checked[i].value);
                try {
                    var res = await API.post('/chat-rooms/' + room.id + '/members', { user_id: uid });
                    if(res) added++;
                } catch(e){ /* skip already member */ }
            }

            if(added > 0){
                Toast.success(added + ' Mitglied' + (added > 1 ? 'er' : '') + ' hinzugefuegt!');
                /* Modal schliessen + Chat neu laden */
                document.getElementById('cr-info-modal')?.remove();
                if(typeof Router !== 'undefined') Router.navigate('/messages/' + room.id, true);
            } else {
                Toast.info('Keine neuen Mitglieder hinzugefuegt');
                newBtn.disabled = false;
                newBtn.textContent = 'Hinzufuegen';
            }
        });
    }
}

/* Einlade-Link anzeigen (aus invite.js uebernommen) */
function showInviteLink(link, roomId){
    var el = document.getElementById('cr-invite-content');
    if(!el) return;
    el.innerHTML = '<div class="flex gap-2 items-center mb-2">'
        + '<input class="form-input" id="cr-invite-url" value="' + H.esc(link) + '" readonly style="font-size:12px;padding:6px 10px;flex:1;min-width:0;">'
        + '<button class="btn btn-primary btn-sm" id="cr-copy-invite" style="flex-shrink:0;white-space:nowrap">Kopieren</button>'
        + '</div>'
        + '<button class="btn btn-ghost btn-sm text-danger" id="cr-revoke-invite" style="font-size:11px;padding:4px 8px">Link deaktivieren</button>';

    document.getElementById('cr-copy-invite')?.addEventListener('click', function(){
        var input = document.getElementById('cr-invite-url');
        if(!input) return;
        if(navigator.clipboard){
            navigator.clipboard.writeText(input.value).then(function(){ Toast.success('Link kopiert!'); });
        } else {
            input.select(); document.execCommand('copy'); Toast.success('Link kopiert!');
        }
    });

    document.getElementById('cr-revoke-invite')?.addEventListener('click', async function(){
        if(!confirm('Link wirklich deaktivieren?')) return;
        await API.post('/chat-rooms/' + roomId + '/revoke-invite');
        Toast.info('Link deaktiviert');
        el.innerHTML = '<button class="btn btn-primary btn-sm" id="cr-gen-invite" style="width:100%">Neuen Link erstellen</button>';
        document.getElementById('cr-gen-invite')?.addEventListener('click', async function(){
            this.disabled = true;
            var res = await API.post('/chat-rooms/' + roomId + '/invite-link');
            if(res && res.link) showInviteLink(res.link, roomId);
        });
    });
}

})();
