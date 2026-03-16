/**
 * glulando — Chat Rooms Invite Patch v1.0
 * Einlade-Link generieren, kopieren, widerrufen + Join-Route
 */
(function(){
'use strict';

// ── Frontend-Route: /messages/join/{token} ──
Router.add('/messages/join/:id', async function(params, el){
    Layout.setTitle('Beitritt...');
    el.innerHTML = '<div class="flex justify-center items-center" style="min-height:200px"><div class="spinner-sm"></div> <span style="margin-left:8px">Beitritt wird verarbeitet...</span></div>';
    var token = params.id;
    if(!token){ Toast.error('Ungueltiger Link'); Router.navigate('/messages'); return; }
    try {
        var res = await API.post('/chat-rooms/join/' + token);
        if(res && res.room_id){
            if(res.already_member){
                Toast.info('Du bist bereits Mitglied.');
            } else {
                Toast.success('Willkommen in der Gruppe!');
            }
            Router.navigate('/messages/' + res.room_id);
        } else {
            Toast.error('Beitritt fehlgeschlagen');
            Router.navigate('/messages');
        }
    } catch(e){
        Toast.error('Einlade-Link ungueltig oder abgelaufen');
        Router.navigate('/messages');
    }
}, { auth: true });

// ── showGroupInfo Override: Einlade-Link Button hinzufuegen ──
var _origShowGroupInfo = window.showGroupInfo;
window.showGroupInfo = function(room){
    if(!room.members) return;

    var overlay = document.createElement('div');
    overlay.className = 'modal-overlay';
    overlay.id = 'cr-info-modal';

    var memberHtml = (room.members || []).map(function(m){
        return '<div class="flex items-center gap-2 mb-2">'
            + '<div class="avatar" style="width:28px;height:28px;font-size:12px;">' + ((m.name && m.name[0]) || '?').toUpperCase() + '</div>'
            + '<span class="text-sm">' + H.esc(m.name) + '</span>'
            + (m.role === 'owner' ? '<span class="badge badge-warning" style="font-size:10px;">Owner</span>' : '')
            + '</div>';
    }).join('');

    overlay.innerHTML = '<div class="modal" style="max-width:400px;">'
        + '<div class="modal-header"><h3>' + H.esc((room.avatar_emoji || room.emoji || '') + ' ' + (room.name || 'Gruppe')) + '</h3>'
        + '<button class="btn btn-ghost btn-sm" onclick="document.getElementById(\'cr-info-modal\')?.remove()">&#10005;</button></div>'
        + '<div class="modal-body">'
        + '<div id="cr-invite-section" class="mb-3" style="padding:12px;background:var(--bg-hover,rgba(255,255,255,.05));border-radius:10px;">'
        + '<div class="flex justify-between items-center mb-2"><span class="font-semibold text-sm">Einlade-Link</span></div>'
        + '<div id="cr-invite-content"><button class="btn btn-primary btn-sm" id="cr-gen-invite" style="width:100%">Einlade-Link erstellen</button></div>'
        + '</div>'
        + '<h4 class="text-sm font-semibold mb-2">' + (room.member_count || room.members.length) + ' Mitglieder</h4>'
        + memberHtml
        + '</div>'
        + '<div class="modal-footer"><button class="btn btn-danger btn-sm" id="cr-leave-btn">Verlassen</button></div>'
        + '</div>';
    document.body.appendChild(overlay);

    // Einlade-Link generieren
    document.getElementById('cr-gen-invite')?.addEventListener('click', async function(){
        var btn = this;
        btn.disabled = true;
        btn.textContent = 'Wird generiert...';
        try {
            var res = await API.post('/chat-rooms/' + room.id + '/invite-link');
            if(res && res.link){
                showInviteLink(res.link, room.id);
            } else {
                Toast.error('Fehler beim Erstellen');
                btn.disabled = false;
                btn.textContent = 'Einlade-Link erstellen';
            }
        } catch(e){
            Toast.error('Keine Berechtigung');
            btn.disabled = false;
            btn.textContent = 'Einlade-Link erstellen';
        }
    });

    // Verlassen
    document.getElementById('cr-leave-btn')?.addEventListener('click', async function(){
        if(!confirm('Wirklich verlassen?')) return;
        await API.del('/chat-rooms/' + room.id);
        overlay.remove();
        Toast.info('Verlassen');
        Router.navigate('/messages');
    });
};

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
            navigator.clipboard.writeText(input.value).then(function(){
                Toast.success('Link kopiert!');
            });
        } else {
            input.select();
            document.execCommand('copy');
            Toast.success('Link kopiert!');
        }
    });

    document.getElementById('cr-revoke-invite')?.addEventListener('click', async function(){
        if(!confirm('Link wirklich deaktivieren? Bestehende Links funktionieren dann nicht mehr.')) return;
        await API.post('/chat-rooms/' + roomId + '/revoke-invite');
        Toast.info('Link deaktiviert');
        el.innerHTML = '<button class="btn btn-primary btn-sm" id="cr-gen-invite" style="width:100%">Neuen Einlade-Link erstellen</button>';
        document.getElementById('cr-gen-invite')?.addEventListener('click', async function(){
            this.disabled = true;
            var res = await API.post('/chat-rooms/' + roomId + '/invite-link');
            if(res && res.link) showInviteLink(res.link, roomId);
        });
    });
}

})();
