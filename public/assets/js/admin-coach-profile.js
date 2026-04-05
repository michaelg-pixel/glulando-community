/**
 * glulando.de — Admin Coach Profile Editor v1.1
 * v1.1: FIX Router-Registrierung (window.Router → Router direkt)
 * Eigene Seite: /admin/coach-profile
 * - Name, Avatar, Headline, Bio
 * - Credentials (dynamische Liste)
 * - Social Links (Instagram, YouTube, TikTok etc.)
 * - Live-Vorschau
 */

(function() {
    'use strict';

    async function PageAdminCoachProfile(_, el) {
        Layout.setTitle('Coach-Profil');

        el.innerHTML = '<div style="max-width:700px;margin:0 auto;"><h1 class="page-title" style="font-size:20px;">\ud83c\udfc6 Coach-Profil</h1><div class="skeleton" style="height:400px;border-radius:12px;"></div></div>';

        var data;
        try {
            var resp = await API.get('/admin/coach-profile');
            data = resp || {};
        } catch (e) { data = {}; }

        var state = {
            coach_display_name: data.coach_display_name || '',
            coach_avatar_url: data.coach_avatar_url || '',
            coach_headline: data.coach_headline || '',
            coach_bio: data.coach_bio || '',
            coach_credentials: data.coach_credentials || [],
            coach_social_links: data.coach_social_links || {},
            coach_profile_visible: data.coach_profile_visible !== false,
        };

        el.innerHTML = '<div style="max-width:700px;margin:0 auto;">'
            + '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;flex-wrap:wrap;gap:8px;">'
            + '<h1 class="page-title" style="margin:0;font-size:20px;">\ud83c\udfc6 Coach-Profil</h1>'
            + '<label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-size:13px;"><input type="checkbox" id="cp-visible"' + (state.coach_profile_visible ? ' checked' : '') + '> Profil sichtbar f\u00fcr Members</label>'
            + '</div>'

            // Avatar + Name
            + '<div class="card mb-4"><div class="card-body">'
            + '<div style="display:flex;gap:16px;align-items:center;flex-wrap:wrap;">'
            + '<div id="cp-avatar-preview" style="width:80px;height:80px;border-radius:50%;background:var(--bg-secondary);overflow:hidden;flex-shrink:0;display:flex;align-items:center;justify-content:center;font-size:28px;color:var(--text-secondary);">' + avatarHtml(state.coach_avatar_url, state.coach_display_name) + '</div>'
            + '<div style="flex:1;min-width:200px;">'
            + '<div class="form-group" style="margin-bottom:8px;"><label class="form-label">Anzeigename</label>'
            + '<input class="form-input" id="cp-name" value="' + esc(state.coach_display_name) + '" placeholder="z.B. Coach Lisa"></div>'
            + '<div class="form-group" style="margin-bottom:0;"><label class="form-label">Avatar-URL</label>'
            + '<div style="display:flex;gap:8px;"><input class="form-input" id="cp-avatar" value="' + esc(state.coach_avatar_url) + '" placeholder="https://..." style="flex:1;">'
            + '<label class="btn btn-secondary btn-sm" style="cursor:pointer;white-space:nowrap;">\ud83d\udcf7<input type="file" id="cp-avatar-file" accept="image/*" style="display:none;"></label></div></div>'
            + '</div></div></div></div>'

            // Headline + Bio
            + '<div class="card mb-4"><div class="card-body">'
            + '<div class="form-group"><label class="form-label">Headline / Titel</label>'
            + '<input class="form-input" id="cp-headline" value="' + esc(state.coach_headline) + '" placeholder="z.B. Zertifizierter Ern\u00e4hrungsberater & Fitness-Coach"></div>'
            + '<div class="form-group" style="margin-bottom:0;"><label class="form-label">Bio / \u00dcber mich</label>'
            + '<textarea class="form-textarea" id="cp-bio" rows="4" placeholder="Erz\u00e4hle deinen Members wer du bist...">' + esc(state.coach_bio) + '</textarea>'
            + '<div class="form-hint">Wird in der Coach-Karte und auf der Coach-Seite angezeigt.</div></div>'
            + '</div></div>'

            // Credentials
            + '<div class="card mb-4"><div class="card-body">'
            + '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">'
            + '<label class="form-label" style="margin:0;">\ud83c\udfc5 Qualifikationen / Badges</label>'
            + '<button class="btn btn-secondary btn-sm" id="cp-add-cred">+ Hinzuf\u00fcgen</button></div>'
            + '<div id="cp-creds"></div>'
            + '</div></div>'

            // Social Links
            + '<div class="card mb-4"><div class="card-body">'
            + '<label class="form-label">\ud83c\udf10 Social Links</label>'
            + '<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;" id="cp-social">'
            + socialField('instagram', '\ud83d\udcf7 Instagram', state.coach_social_links.instagram)
            + socialField('youtube', '\u25b6\ufe0f YouTube', state.coach_social_links.youtube)
            + socialField('tiktok', '\ud83c\udfb5 TikTok', state.coach_social_links.tiktok)
            + socialField('linkedin', '\ud83d\udcbc LinkedIn', state.coach_social_links.linkedin)
            + socialField('facebook', '\ud83d\udc64 Facebook', state.coach_social_links.facebook)
            + socialField('website', '\ud83c\udf10 Website', state.coach_social_links.website)
            + '</div></div></div>'

            // Save
            + '<div style="display:flex;justify-content:flex-end;gap:8px;padding-bottom:40px;">'
            + '<button class="btn btn-primary btn-lg" id="cp-save">\ud83d\udcbe Speichern</button>'
            + '</div></div>';

        renderCredentials();

        // Avatar Upload
        document.getElementById('cp-avatar-file')?.addEventListener('change', async function(e) {
            var file = e.target.files[0];
            if (!file) return;
            try {
                var result = await AdminUpload.image(file, 'coach_avatar');
                document.getElementById('cp-avatar').value = result.url;
                document.getElementById('cp-avatar-preview').innerHTML = '<img src="' + esc(result.url) + '" style="width:100%;height:100%;object-fit:cover;">';
                Toast.success('Avatar hochgeladen!');
            } catch (err) { Toast.error('Upload fehlgeschlagen'); }
        });

        document.getElementById('cp-avatar')?.addEventListener('input', function() {
            document.getElementById('cp-avatar-preview').innerHTML = avatarHtml(this.value, document.getElementById('cp-name')?.value);
        });

        // Add Credential
        document.getElementById('cp-add-cred')?.addEventListener('click', function() {
            state.coach_credentials.push('Neue Qualifikation');
            renderCredentials();
        });

        // Save
        document.getElementById('cp-save')?.addEventListener('click', async function() {
            var btn = this;
            btn.disabled = true; btn.textContent = '\u23f3 Speichern...';

            var social = {};
            ['instagram','youtube','tiktok','linkedin','facebook','website'].forEach(function(p) {
                var v = document.getElementById('cp-social-' + p)?.value?.trim();
                if (v) social[p] = v;
            });

            var payload = {
                coach_display_name: document.getElementById('cp-name')?.value || '',
                coach_avatar_url: document.getElementById('cp-avatar')?.value || '',
                coach_headline: document.getElementById('cp-headline')?.value || '',
                coach_bio: document.getElementById('cp-bio')?.value || '',
                coach_credentials: state.coach_credentials.filter(function(c) { return c && c.trim(); }),
                coach_social_links: social,
                coach_profile_visible: document.getElementById('cp-visible')?.checked ?? true,
            };

            var res = await API.patch('/admin/coach-profile', payload);
            btn.disabled = false; btn.textContent = '\ud83d\udcbe Speichern';
            if (res !== false && res !== null) Toast.success('Coach-Profil gespeichert!');
        });

        function renderCredentials() {
            var wrap = document.getElementById('cp-creds');
            if (!wrap) return;
            if (!state.coach_credentials.length) {
                wrap.innerHTML = '<div class="text-sm text-muted" style="padding:8px 0;">Noch keine Qualifikationen. Klicke auf "+ Hinzuf\u00fcgen".</div>';
                return;
            }
            wrap.innerHTML = state.coach_credentials.map(function(c, i) {
                return '<div style="display:flex;gap:8px;align-items:center;margin-bottom:6px;">'
                    + '<input class="form-input cred-input" data-idx="' + i + '" value="' + esc(c) + '" placeholder="z.B. Zertifizierter Coach" style="flex:1;font-size:13px;">'
                    + '<button class="btn btn-ghost btn-sm cred-del" data-idx="' + i + '" style="color:var(--danger);">\u2715</button></div>';
            }).join('');

            wrap.querySelectorAll('.cred-input').forEach(function(inp) {
                inp.addEventListener('input', function() { state.coach_credentials[+this.dataset.idx] = this.value; });
            });
            wrap.querySelectorAll('.cred-del').forEach(function(btn) {
                btn.addEventListener('click', function() { state.coach_credentials.splice(+this.dataset.idx, 1); renderCredentials(); });
            });
        }
    }

    function socialField(key, label, value) {
        return '<div class="form-group" style="margin-bottom:0;"><label class="form-label" style="font-size:12px;">' + label + '</label>'
            + '<input class="form-input" id="cp-social-' + key + '" value="' + esc(value || '') + '" placeholder="https://..." style="font-size:13px;"></div>';
    }

    function avatarHtml(url, name) {
        if (url) return '<img src="' + esc(url) + '" style="width:100%;height:100%;object-fit:cover;">';
        return (name || 'C').charAt(0).toUpperCase();
    }

    function esc(s) { if (!s) return ''; var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

    // Route registrieren — direkt Router.add() (nicht window.Router, da const)
    Router.add('/admin/coach-profile', PageAdminCoachProfile, { auth: true, admin: true });
})();
