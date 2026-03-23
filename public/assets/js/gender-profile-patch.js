/**
 * gender-profile-patch.js v1.0
 * Injiziert ein Gender-Dropdown in Member-Settings (/settings)
 * und Admin-Settings (/admin/settings).
 * Speichert via PATCH /users/me { gender: 'male'|'female'|'diverse'|'' }
 */
(function () {

    var GENDER_OPTIONS = [
        { value: '',        label: 'Keine Angabe' },
        { value: 'male',    label: 'Männlich' },
        { value: 'female',  label: 'Weiblich' },
        { value: 'diverse', label: 'Divers / Non-binär' },
    ];

    var _injected = false;

    function isTargetPage() {
        var p = location.pathname;
        return p === '/settings' || p === '/admin/settings' || p.startsWith('/admin/settings');
    }

    function buildWidget(currentGender) {
        var sel = '<select id="gl-gender-select" style="' +
            'width:100%;padding:9px 12px;border-radius:8px;font-size:14px;cursor:pointer;' +
            'outline:none;appearance:none;-webkit-appearance:none;background-image:url(\'data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 width=%2216%22 height=%2216%22 viewBox=%220 0 24 24%22 fill=%22none%22 stroke=%22%23888%22 stroke-width=%222%22><path d=%22M6 9l6 6 6-6%22/></svg>\');' +
            'background-repeat:no-repeat;background-position:right 10px center;padding-right:32px;">';
        GENDER_OPTIONS.forEach(function (o) {
            sel += '<option value="' + o.value + '"' + (o.value === (currentGender || '') ? ' selected' : '') + '>' + o.label + '</option>';
        });
        sel += '</select>';

        var wrap = document.createElement('div');
        wrap.id = 'gl-gender-section';
        wrap.className = 'card';
        wrap.style.cssText = 'margin-bottom:20px;';
        wrap.innerHTML =
            '<div class="card-header" style="padding:14px 18px;">' +
            '<h3 style="margin:0;font-size:15px;font-weight:600;">&#9887; Geschlecht</h3>' +
            '<p class="text-muted text-sm" style="margin:3px 0 0;font-size:12px;">Wird von der KI genutzt um dich korrekt anzusprechen</p>' +
            '</div>' +
            '<div class="card-body" style="padding:14px 18px;display:flex;align-items:center;gap:12px;flex-wrap:wrap;">' +
            '<div style="flex:1;min-width:160px;">' + sel + '</div>' +
            '<button id="gl-gender-save" class="btn btn-primary btn-sm" style="white-space:nowrap;flex-shrink:0;">Speichern</button>' +
            '<span id="gl-gender-status" style="font-size:12px;color:#4ade80;display:none;">&#10003; Gespeichert</span>' +
            '</div>';
        return wrap;
    }

    function inject() {
        if (_injected) return;
        if (!isTargetPage()) return;

        var container = document.querySelector(
            '.card-body, .settings-content, [data-page="settings"], .page-content'
        );
        if (!container) return;

        _injected = true;
        var currentGender = State?.user?.gender || '';
        var widget = buildWidget(currentGender);

        // Vor der ersten Card einfuegen
        var firstCard = container.closest('.card');
        if (firstCard && firstCard.parentNode) {
            firstCard.parentNode.insertBefore(widget, firstCard);
        } else {
            container.parentNode.insertBefore(widget, container);
        }

        document.getElementById('gl-gender-save').addEventListener('click', saveGender);
    }

    async function saveGender() {
        var sel = document.getElementById('gl-gender-select');
        var status = document.getElementById('gl-gender-status');
        var btn = document.getElementById('gl-gender-save');
        if (!sel) return;

        var val = sel.value; // '' | 'male' | 'female' | 'diverse'
        btn.disabled = true;
        try {
            var res = await API.patch('/users/me', { gender: val });
            if (res?.user) {
                if (State.user) State.user.gender = res.user.gender;
                if (status) { status.style.display = 'inline'; setTimeout(function () { status.style.display = 'none'; }, 2500); }
                if (typeof Toast !== 'undefined') Toast.success('Gespeichert');
            } else {
                if (typeof Toast !== 'undefined') Toast.error('Speichern fehlgeschlagen');
            }
        } catch (e) {
            if (typeof Toast !== 'undefined') Toast.error('Fehler beim Speichern');
        }
        btn.disabled = false;
    }

    // Polling-basierte Erkennung (SPA-Router)
    var _last = '';
    setInterval(function () {
        var cur = location.pathname;
        if (cur !== _last) {
            _last = cur;
            _injected = false;
        }
        if (isTargetPage() && !_injected) {
            setTimeout(inject, 400);
        }
    }, 500);

})();
