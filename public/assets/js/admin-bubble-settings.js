/**
 * glulando — Admin Bubble Settings v1.2
 * v1.2: FIX Save-Handler prüft API-Response, Reload nach Save,
 *       BubbleAgent-Cache invalidieren, bessere Fehlerbehandlung
 * v1.1: Dark-Mode Fix, richtiges page-content Target, Color-Picker sichtbar
 * Route: /admin/bubble-settings
 */

Router.add('/admin/bubble-settings', async function(_, el) {
    Layout.setTitle('KI-Bubble Einstellungen');
    el.innerHTML = '<div style="max-width:720px;margin:0 auto;padding:24px 16px;" id="bs-wrap"><p style="text-align:center;padding:40px;opacity:.5">Lade...</p></div>';

    var data = await API.get('/admin/bubble/settings');
    if (!data) {
        document.getElementById('bs-wrap').innerHTML = '<p style="color:#ef4444;text-align:center;padding:40px;">Fehler beim Laden der Einstellungen.</p>';
        return;
    }

    var isDark = document.body.classList.contains('dark');
    var bg = isDark ? '#1E293B' : '#fff';
    var bgSec = isDark ? '#0F172A' : '#F1F5F9';
    var border = isDark ? 'rgba(255,255,255,.1)' : 'rgba(0,0,0,.1)';
    var borderLight = isDark ? 'rgba(255,255,255,.06)' : 'rgba(0,0,0,.06)';
    var txt = isDark ? '#F1F5F9' : '#1E293B';
    var txtMuted = isDark ? '#94A3B8' : '#64748B';
    var curColor = data.bubble_color || '#6366f1';
    var presets = ['#6366f1','#3B82F6','#06B6D4','#10B981','#F59E0B','#EF4444','#8B5CF6','#EC4899','#F97316','#14B8A6'];

    document.getElementById('bs-wrap').innerHTML =
        '<div style="margin-bottom:24px;">'+
            '<h1 style="font-size:22px;font-weight:700;margin:0;color:'+txt+'">KI-Bubble Einstellungen</h1>'+
            '<p style="color:'+txtMuted+';font-size:14px;margin-top:4px;">Konfiguriere Aussehen deiner KI-Bubble.</p>'+
        '</div>'+

        '<div style="margin-bottom:20px;background:'+bg+';border:1px solid '+border+';border-radius:14px;overflow:hidden;">'+
            '<div style="padding:14px 20px;border-bottom:1px solid '+borderLight+';">'+
                '<h3 style="margin:0;font-size:15px;font-weight:600;color:'+txt+'">Coach-Avatar</h3>'+
                '<p style="margin:3px 0 0;font-size:12px;color:'+txtMuted+'">Dein Foto erscheint in der Bubble.</p>'+
            '</div>'+
            '<div style="padding:20px;display:flex;align-items:center;gap:20px;flex-wrap:wrap;">'+
                '<div id="bs-avatar-preview" style="width:80px;height:80px;border-radius:50%;background:'+bgSec+';display:flex;align-items:center;justify-content:center;overflow:hidden;border:3px solid '+border+';flex-shrink:0;">'+
                    (data.avatar_url ? '<img src="'+data.avatar_url+'" style="width:100%;height:100%;object-fit:cover"/>' : '<span style="font-size:28px;color:'+txtMuted+'">&#128100;</span>')+
                '</div>'+
                '<div style="flex:1;min-width:180px;">'+
                    '<label style="display:inline-flex;align-items:center;gap:6px;padding:8px 16px;background:#6366f1;color:#fff;border-radius:8px;cursor:pointer;font-size:13px;font-weight:500;">'+
                        '&#128247; Bild hochladen <input type="file" id="bs-avatar-file" accept="image/jpeg,image/png,image/gif,image/webp" style="display:none;"/>'+
                    '</label>'+
                    '<button id="bs-avatar-remove" style="margin-left:8px;font-size:13px;padding:8px 12px;border-radius:8px;border:1px solid '+border+';background:none;color:'+txtMuted+';cursor:pointer;'+(data.avatar_url?'':'display:none;')+'">Entfernen</button>'+
                    '<div style="margin-top:6px;font-size:11px;color:'+txtMuted+'">JPG, PNG, GIF, WebP &middot; Max 2 MB</div>'+
                '</div>'+
            '</div>'+
        '</div>'+

        '<div style="margin-bottom:20px;background:'+bg+';border:1px solid '+border+';border-radius:14px;overflow:hidden;">'+
            '<div style="padding:14px 20px;border-bottom:1px solid '+borderLight+';">'+
                '<h3 style="margin:0;font-size:15px;font-weight:600;color:'+txt+'">Coach-Name</h3>'+
            '</div>'+
            '<div style="padding:20px;">'+
                '<input type="text" id="bs-coach-name" value="'+H.esc(data.coach_name||'')+'" placeholder="'+H.esc(data.webapp_name||'z.B. Coach Lars')+'" maxlength="100" style="width:100%;padding:10px 14px;background:'+bgSec+';border:1px solid '+border+';border-radius:8px;color:'+txt+';font-size:14px;outline:none;box-sizing:border-box;"/>'+
                '<div style="margin-top:6px;font-size:11px;color:'+txtMuted+'">Leer = Community-Name ("'+H.esc(data.webapp_name||'Deine Community')+'")</div>'+
            '</div>'+
        '</div>'+

        '<div style="margin-bottom:20px;background:'+bg+';border:1px solid '+border+';border-radius:14px;overflow:hidden;">'+
            '<div style="padding:14px 20px;border-bottom:1px solid '+borderLight+';">'+
                '<h3 style="margin:0;font-size:15px;font-weight:600;color:'+txt+'">Bubble-Farbe</h3>'+
            '</div>'+
            '<div style="padding:20px;">'+
                '<div style="display:flex;align-items:center;gap:14px;flex-wrap:wrap;">'+
                    '<div style="position:relative;width:48px;height:48px;border-radius:12px;overflow:hidden;border:2px solid '+border+';flex-shrink:0;">'+
                        '<input type="color" id="bs-bubble-color" value="'+H.esc(curColor)+'" style="width:64px;height:64px;border:none;cursor:pointer;position:absolute;top:-8px;left:-8px;"/>'+
                    '</div>'+
                    '<div id="bs-color-presets" style="display:flex;gap:8px;flex-wrap:wrap;">'+
                        presets.map(function(c){
                            return '<button data-color="'+c+'" style="width:34px;height:34px;border-radius:10px;border:2px solid '+(c===curColor?'#fff':'transparent')+';background:'+c+';cursor:pointer;transition:all .2s;" title="'+c+'"></button>';
                        }).join('')+
                    '</div>'+
                '</div>'+
                '<div id="bs-color-hex" style="margin-top:10px;font-size:12px;color:'+txtMuted+'">Aktuell: <strong style="color:'+txt+'">'+H.esc(curColor)+'</strong></div>'+
            '</div>'+
        '</div>'+

        '<div style="margin-bottom:20px;background:'+bg+';border:1px solid '+border+';border-radius:14px;overflow:hidden;">'+
            '<div style="padding:14px 20px;border-bottom:1px solid '+borderLight+';">'+
                '<h3 style="margin:0;font-size:15px;font-weight:600;color:'+txt+'">Vorschau</h3>'+
            '</div>'+
            '<div style="padding:24px;display:flex;align-items:center;justify-content:center;background:'+bgSec+';gap:20px;">'+
                '<div style="position:relative;width:64px;height:64px;flex-shrink:0;">'+
                    '<div id="bs-preview-inner" style="width:64px;height:64px;border-radius:50%;display:flex;align-items:center;justify-content:center;overflow:hidden;position:relative;z-index:2;border:3px solid '+H.esc(curColor)+';"></div>'+
                    '<div id="bs-preview-ring1" style="position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);width:84px;height:84px;border-radius:50%;border:2px solid '+H.esc(curColor)+';opacity:.35;"></div>'+
                    '<div id="bs-preview-ring2" style="position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);width:100px;height:100px;border-radius:50%;border:1.5px solid '+H.esc(curColor)+';opacity:.15;"></div>'+
                '</div>'+
                '<div>'+
                    '<div id="bs-preview-name" style="font-weight:600;font-size:15px;color:'+txt+'">'+H.esc(data.coach_name||data.webapp_name||'KI-Coach')+'</div>'+
                    '<div style="font-size:12px;color:'+txtMuted+'">Online</div>'+
                '</div>'+
            '</div>'+
        '</div>'+

        '<button id="bs-save-btn" style="width:100%;padding:13px;background:#6366f1;color:#fff;border:none;border-radius:10px;font-size:15px;font-weight:600;cursor:pointer;">Speichern</button>';

    _bsUpdatePreview();
    _bsBindEvents(data);

}, { auth: true, admin: true });

function _bsUpdatePreview() {
    var color = document.getElementById('bs-bubble-color')?.value || '#6366f1';
    var name = document.getElementById('bs-coach-name')?.value?.trim();
    var preview = document.getElementById('bs-preview-inner');
    var nameEl = document.getElementById('bs-preview-name');
    var ring1 = document.getElementById('bs-preview-ring1');
    var ring2 = document.getElementById('bs-preview-ring2');
    var hexEl = document.getElementById('bs-color-hex');
    var avatarImg = document.querySelector('#bs-avatar-preview img');

    if (preview) {
        if (avatarImg) {
            preview.innerHTML = '<img src="'+avatarImg.src+'" style="width:100%;height:100%;object-fit:cover;border-radius:50%;"/>';
        } else {
            var initials = name ? name.split(/\s+/).map(function(w){return w[0]}).join('').substring(0,2).toUpperCase() : 'KI';
            preview.innerHTML = '<div style="width:100%;height:100%;background:'+color+';display:flex;align-items:center;justify-content:center;border-radius:50%;color:#fff;font-weight:700;font-size:20px;">'+initials+'</div>';
        }
        preview.style.borderColor = color;
    }
    if (nameEl) nameEl.textContent = name || 'KI-Coach';
    if (ring1) ring1.style.borderColor = color;
    if (ring2) ring2.style.borderColor = color;
    if (hexEl) hexEl.innerHTML = 'Aktuell: <strong style="color:'+color+'">'+H.esc(color)+'</strong>';
}

function _bsBindEvents(data) {
    document.getElementById('bs-avatar-file')?.addEventListener('change', async function(e) {
        var file = e.target.files[0]; if (!file) return;
        if (file.size > 2*1024*1024) { Toast.error('Max 2 MB'); return; }
        Toast.info('Hochladen...');
        var fd = new FormData(); fd.append('file', file);
        try {
            var res = await fetch(API.base+'/admin/bubble/avatar',{method:'POST',headers:{'Authorization':'Bearer '+State.token},body:fd});
            var json = await res.json();
            if (res.ok && json.data?.avatar_url) {
                document.getElementById('bs-avatar-preview').innerHTML = '<img src="'+json.data.avatar_url+'" style="width:100%;height:100%;object-fit:cover"/>';
                document.getElementById('bs-avatar-remove').style.display = '';
                _bsUpdatePreview();
                // BubbleAgent-Cache invalidieren
                if (typeof BubbleAgent !== 'undefined') {
                    BubbleAgent.coach.avatar = json.data.avatar_url;
                    BubbleAgent.initialized = false;
                }
                Toast.success('Avatar hochgeladen!');
            } else { Toast.error(json.message || 'Fehler'); }
        } catch(_) { Toast.error('Upload-Fehler'); }
        e.target.value = '';
    });

    document.getElementById('bs-avatar-remove')?.addEventListener('click', async function() {
        if (!confirm('Avatar entfernen?')) return;
        var res = await API.del('/admin/bubble/avatar');
        if (res !== null) {
            var isDark = document.body.classList.contains('dark');
            document.getElementById('bs-avatar-preview').innerHTML = '<span style="font-size:28px;color:'+(isDark?'#94A3B8':'#64748B')+'">&#128100;</span>';
            document.getElementById('bs-avatar-remove').style.display = 'none';
            _bsUpdatePreview();
            if (typeof BubbleAgent !== 'undefined') {
                BubbleAgent.coach.avatar = null;
                BubbleAgent.initialized = false;
            }
            Toast.success('Avatar entfernt');
        }
    });

    document.getElementById('bs-color-presets')?.addEventListener('click', function(e) {
        var btn = e.target.closest('[data-color]'); if (!btn) return;
        document.getElementById('bs-bubble-color').value = btn.dataset.color;
        document.querySelectorAll('#bs-color-presets button').forEach(function(b){b.style.borderColor='transparent'});
        btn.style.borderColor = '#fff';
        _bsUpdatePreview();
    });

    document.getElementById('bs-bubble-color')?.addEventListener('input', function() {
        document.querySelectorAll('#bs-color-presets button').forEach(function(b){b.style.borderColor='transparent'});
        _bsUpdatePreview();
    });

    document.getElementById('bs-coach-name')?.addEventListener('input', _bsUpdatePreview);

    document.getElementById('bs-save-btn')?.addEventListener('click', async function() {
        var btn = document.getElementById('bs-save-btn');
        btn.disabled = true; btn.style.opacity = '.6'; btn.textContent = 'Speichern...';

        var coachName = document.getElementById('bs-coach-name')?.value?.trim() || '';
        var bubbleColor = document.getElementById('bs-bubble-color')?.value || '#6366f1';

        var result = await API.patch('/admin/bubble/settings', {
            coach_name: coachName,
            bubble_color: bubbleColor,
        });

        if (result !== null) {
            // BubbleAgent-Cache sofort aktualisieren
            if (typeof BubbleAgent !== 'undefined') {
                BubbleAgent.coach.name = coachName || data.webapp_name || 'KI-Coach';
                BubbleAgent.coach.color = bubbleColor;
                var p = BubbleAgent.coach.name.trim().split(/\s+/);
                BubbleAgent.coach.initials = p.length > 1
                    ? (p[0][0] + p[p.length-1][0]).toUpperCase()
                    : p[0].substring(0,2).toUpperCase();
                BubbleAgent.initialized = false;
            }
            Toast.success('Gespeichert!');
        }
        // Bei Fehler zeigt API.patch bereits Toast.error

        btn.disabled = false; btn.style.opacity = '1'; btn.textContent = 'Speichern';
    });
}
