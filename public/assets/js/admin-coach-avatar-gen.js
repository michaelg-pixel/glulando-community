/**
 * glulando \u2014 Admin Coach Avatar Generator v1.0
 * Injiziert KI-Avatar-Generator in /admin/coach-profile
 * Styles laden, Prompt eingeben, Avatar generieren via fal.ai
 * Patch-File: l\u00e4dt nach admin-coach-profile.js
 */
(function(){
'use strict';

var _injected = false;
var _styles = null;

function shouldInject(){
    return location.pathname === '/admin/coach-profile' && !_injected;
}

async function inject(){
    if(_injected) return;
    var avatarCard = document.querySelector('#cp-avatar-preview');
    if(!avatarCard) return;
    var parentCard = avatarCard.closest('.card');
    if(!parentCard || document.getElementById('ki-avatar-gen')) return;
    _injected = true;

    // Styles laden (einmalig)
    if(!_styles){
        try {
            var r = await API.get('/admin/coach-profile/avatar-styles');
            _styles = r;
        } catch(e){ _styles = {styles:[], genders:[]}; }
    }

    var sec = document.createElement('div');
    sec.id = 'ki-avatar-gen';
    sec.className = 'card mb-4';
    sec.innerHTML = buildUI();
    parentCard.parentNode.insertBefore(sec, parentCard.nextSibling);

    bindEvents();
}

function buildUI(){
    var stylesHtml = (_styles?.styles || []).map(function(s){
        var sel = s.id === 'professional' ? ' selected' : '';
        return '<option value="'+esc(s.id)+'"'+sel+'>'+esc(s.icon+' '+s.label)+'</option>';
    }).join('');

    var genderHtml = (_styles?.genders || []).map(function(g){
        return '<option value="'+esc(g.id)+'">'+esc(g.label)+'</option>';
    }).join('');

    return '<div class="card-header" style="display:flex;justify-content:space-between;align-items:center;">'
        + '<div><h3 style="margin:0;font-size:16px;">\u2728 KI-Avatar generieren</h3>'
        + '<p class="text-muted text-sm" style="margin:4px 0 0;">Professionelles Profilbild per KI erstellen</p></div>'
        + '</div>'
        + '<div class="card-body">'

        // Style + Gender Row
        + '<div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:12px;">'
        + '<div class="form-group" style="margin:0;"><label class="form-label">Style</label>'
        + '<select class="form-input" id="ki-av-style">'+stylesHtml+'</select></div>'
        + '<div class="form-group" style="margin:0;"><label class="form-label">Geschlecht</label>'
        + '<select class="form-input" id="ki-av-gender">'+genderHtml+'</select></div>'
        + '</div>'

        // Beschreibung
        + '<div class="form-group" style="margin-bottom:12px;">'
        + '<label class="form-label">Beschreibung <span class="text-muted">(optional)</span></label>'
        + '<input class="form-input" id="ki-av-desc" placeholder="z.B. Dunkle Haare, Brille, blaues Hemd...">'
        + '<div class="form-hint">Je genauer, desto besser das Ergebnis</div></div>'

        // Apply All Toggle
        + '<label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-size:13px;margin-bottom:16px;">'
        + '<input type="checkbox" id="ki-av-all" checked>'
        + ' Avatar f\u00fcr alle Communities \u00fcbernehmen</label>'

        // Preview + Button Row
        + '<div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap;">'
        + '<div id="ki-av-preview" style="width:80px;height:80px;border-radius:50%;background:var(--bg-secondary);overflow:hidden;display:flex;align-items:center;justify-content:center;flex-shrink:0;border:3px dashed var(--border);">'
        + '<span style="font-size:24px;opacity:.4;">\u{1F916}</span></div>'
        + '<div style="flex:1;">'
        + '<button class="btn btn-primary" id="ki-av-generate" style="width:100%;max-width:260px;">'
        + '\u2728 Avatar generieren</button>'
        + '<div id="ki-av-status" class="text-sm text-muted" style="margin-top:6px;"></div>'
        + '</div>'
        + '<button class="btn btn-secondary btn-sm" id="ki-av-apply" style="display:none;">'
        + '\u2705 \u00dcbernehmen</button>'
        + '</div>'

        + '</div>';
}

function bindEvents(){
    var genBtn = document.getElementById('ki-av-generate');
    var applyBtn = document.getElementById('ki-av-apply');
    if(genBtn) genBtn.addEventListener('click', doGenerate);
    if(applyBtn) applyBtn.addEventListener('click', doApply);
}

var _lastGenUrl = null;

async function doGenerate(){
    var btn = document.getElementById('ki-av-generate');
    var status = document.getElementById('ki-av-status');
    if(!btn) return;

    btn.disabled = true;
    btn.textContent = '\u23f3 Wird generiert...';
    if(status) status.textContent = 'KI erstellt dein Avatar \u2013 das dauert ca. 10\u201320 Sekunden...';

    var payload = {
        description: document.getElementById('ki-av-desc')?.value || '',
        style: document.getElementById('ki-av-style')?.value || 'professional',
        gender: document.getElementById('ki-av-gender')?.value || 'neutral',
        apply_all: document.getElementById('ki-av-all')?.checked ?? true
    };

    try {
        var res = await API.post('/admin/coach-profile/generate-avatar', payload);
        if(res && res.avatar_url){
            _lastGenUrl = res.avatar_url;
            showPreview(res.avatar_url);
            var count = res.applied_count || 1;
            if(status) status.innerHTML = '\u2705 Avatar generiert! Angewendet auf <strong>'+count+'</strong> Community'+(count>1?'s':'')+'.';

            // Sync zum Coach-Profil-Formular
            var cpAvatar = document.getElementById('cp-avatar');
            var cpPreview = document.getElementById('cp-avatar-preview');
            if(cpAvatar) cpAvatar.value = res.avatar_url;
            if(cpPreview) cpPreview.innerHTML = '<img src="'+esc(res.avatar_url)+'" style="width:100%;height:100%;object-fit:cover;">';

            // State sync
            if(window.State?.user) State.user.avatar_url = res.avatar_url;

            Toast.success('KI-Avatar generiert!');
        } else {
            if(status) status.textContent = '\u274c Generierung fehlgeschlagen.';
            Toast.error('Avatar konnte nicht generiert werden.');
        }
    } catch(e){
        if(status) status.textContent = '\u274c Fehler: ' + (e.message || 'Unbekannt');
        Toast.error('Fehler bei der Generierung');
    }

    btn.disabled = false;
    btn.textContent = '\u2728 Nochmal generieren';
}

function showPreview(url){
    var prev = document.getElementById('ki-av-preview');
    if(prev){
        prev.style.borderStyle = 'solid';
        prev.innerHTML = '<img src="'+esc(url)+'" style="width:100%;height:100%;object-fit:cover;">';
    }
    var applyBtn = document.getElementById('ki-av-apply');
    if(applyBtn) applyBtn.style.display = 'inline-flex';
}

async function doApply(){
    if(!_lastGenUrl) return;
    try {
        await API.patch('/admin/coach-profile', { coach_avatar_url: _lastGenUrl });
        Toast.success('Avatar gespeichert!');
    } catch(e){ Toast.error('Speichern fehlgeschlagen'); }
}

function cleanup(){
    var el = document.getElementById('ki-avatar-gen');
    if(el) el.remove();
    _injected = false;
}

function esc(s){
    if(!s) return '';
    var d = document.createElement('div');
    d.textContent = s;
    return d.innerHTML;
}

setInterval(function(){
    if(location.pathname === '/admin/coach-profile'){
        if(!_injected) setTimeout(inject, 400);
    } else if(_injected){
        cleanup();
    }
}, 800);

})();
