/* glulando — Admin-Signup Page (Standalone) v1.5 (LITE)
 * v1.5 12.05.2026: + accept_waiver-Checkbox im Consent-Gate Pflicht +
 *                  withdrawal_waiver:true im Payload. Backend
 *                  AuthController::signupAdmin() schreibt withdrawal_waiver_at +
 *                  IP in tenants und loggt consent_type=withdrawal_waiver in
 *                  consent_log. Erforderlich nach § 356 Abs. 5 BGB damit das
 *                  14-tägige Widerrufsrecht beim sofortigen Provisioning
 *                  wirksam erlischt.
 * v1.4 06.05.2026: + accept_ai_disclosure in Consent-Check + ai_consent im Payload.
 * v1.3 30.04.2026: + niche + ds24_affiliate_id im payload.
 * v1.2: Fix sdValid Race-Condition.
 * v1.1: Entferne unnoetige localStorage-Speicherung.
 * v1.0: Initial.
 *
 * Load: in public/views/admin-signup.php via <script defer>
 * Backend: POST /api/v1/auth/signup-admin
 *          GET  /api/v1/auth/check-subdomain?subdomain=xxx
 *
 * Field-Mapping Frontend -> Backend:
 *   first_name, last_name, community_name, subdomain, niche,
 *   ds24_affiliate_id, email, password -> 1:1
 *   accept_tos + accept_privacy + accept_dpa + accept_ai_disclosure -> tos_accepted: true
 *   accept_dpa            -> av_accepted: true
 *   accept_ai_disclosure  -> ai_consent: true
 *   accept_waiver         -> withdrawal_waiver: true   (v1.5)
 *   accept_newsletter     -> marketing_optin (optional)
 */
(function () {
  'use strict';

  var form    = document.getElementById('admin-signup');
  var sdInput = document.getElementById('sd-input');
  var sdStat  = document.getElementById('sd-status');
  var sdPrev  = document.getElementById('sd-preview');
  var errBox  = document.getElementById('err');
  var btn     = document.getElementById('btn');
  if (!form || !sdInput || !btn) return;
  var cnInput = form.querySelector('[name="community_name"]');

  var RESERVED = ['www','api','app','admin','mail','ftp','bridge','community',
    'platform','support','help','blog','docs','status','cdn','static','assets',
    'signup','login','register','test','staging','dev','stage','ns1','ns2','demo'];

  var sdValid   = false;
  var sdTimer   = null;
  var lastCheck = '';
  var sdTouched = false;

  sdInput.addEventListener('input', function () { sdTouched = true; });

  function slugify(s) {
    return (s || '')
      .toLowerCase()
      .replace(/\u00e4/g, 'ae').replace(/\u00f6/g, 'oe')
      .replace(/\u00fc/g, 'ue').replace(/\u00df/g, 'ss')
      .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
      .replace(/[^a-z0-9]+/g, '-')
      .replace(/^-+|-+$/g, '')
      .slice(0, 30);
  }

  if (cnInput) {
    cnInput.addEventListener('input', function () {
      if (sdTouched) return;
      var sug = slugify(cnInput.value);
      if (sug.length >= 3) {
        sdInput.value = sug;
        sdValid = false;
        updatePreview();
        validateLocal();
        scheduleRemoteCheck();
      }
    });
  }

  sdInput.addEventListener('input', function () {
    var v = sdInput.value.toLowerCase().replace(/[^a-z0-9-]/g, '');
    if (v !== sdInput.value) sdInput.value = v;
    sdValid = false;
    updatePreview();
    validateLocal();
    scheduleRemoteCheck();
  });

  function updatePreview() {
    var v = sdInput.value || 'deine-community';
    if (sdPrev) sdPrev.textContent = v + '.glulando.de';
  }

  function setStatus(text, cls) {
    sdStat.textContent = text;
    sdStat.className = 'sd-status' + (cls ? ' ' + cls : '');
  }

  function validateLocal() {
    var v = sdInput.value;
    if (!v)                       { sdValid = false; setStatus('3\u201330 Zeichen, nur a\u2013z, 0\u20139 und Bindestrich.'); return false; }
    if (v.length < 3)             { sdValid = false; setStatus('Mindestens 3 Zeichen.', 'err'); return false; }
    if (v.length > 30)            { sdValid = false; setStatus('Maximal 30 Zeichen.', 'err'); return false; }
    if (/^-|-$/.test(v))          { sdValid = false; setStatus('Darf nicht mit Bindestrich beginnen/enden.', 'err'); return false; }
    if (/--/.test(v))             { sdValid = false; setStatus('Keine doppelten Bindestriche.', 'err'); return false; }
    if (RESERVED.indexOf(v) >= 0) { sdValid = false; setStatus('Diese Subdomain ist reserviert.', 'err'); return false; }
    return true;
  }

  function scheduleRemoteCheck() {
    if (sdTimer) clearTimeout(sdTimer);
    if (!validateLocal()) return;
    setStatus('Pr\u00fcfe Verf\u00fcgbarkeit \u2026', 'loading');
    sdTimer = setTimeout(remoteCheck, 350);
  }

  function remoteCheck() {
    var v = sdInput.value;
    if (v === lastCheck && sdValid) return;
    lastCheck = v;
    fetch('/api/v1/auth/check-subdomain?subdomain=' + encodeURIComponent(v), {
      credentials: 'include',
      headers: { 'Accept': 'application/json' }
    })
      .then(function (r) { return r.json().catch(function () { return null; }); })
      .then(function (j) {
        if (v !== sdInput.value) return;
        var payload = (j && j.data) ? j.data : j;
        if (payload && payload.available === true) {
          sdValid = true;
          setStatus('\u2713 ' + v + '.glulando.de ist verf\u00fcgbar.', 'ok');
        } else {
          sdValid = false;
          var reason = (payload && (payload.reason || payload.message)) || 'Bereits vergeben.';
          setStatus(reason, 'err');
        }
      })
      .catch(function () {
        sdValid = true;
        setStatus('Pr\u00fcfung nicht m\u00f6glich \u2014 wird beim Absenden validiert.', 'loading');
      });
  }

  function showError(msg) {
    errBox.textContent = msg;
    errBox.classList.add('show');
    errBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
  }
  function clearError() { errBox.textContent = ''; errBox.classList.remove('show'); }

  function getCookie(name) {
    var m = document.cookie.match('(^|;)\\s*' + name + '\\s*=\\s*([^;]+)');
    return m ? decodeURIComponent(m.pop()) : '';
  }

  form.addEventListener('submit', function (ev) {
    ev.preventDefault();
    clearError();

    if (!validateLocal()) { showError('Bitte w\u00e4hle eine g\u00fcltige Subdomain.'); sdInput.focus(); return; }
    if (!sdValid)         { showError('Subdomain-Pr\u00fcfung l\u00e4uft noch. Bitte kurz warten.'); return; }

    var fd = new FormData(form);
    var allConsents = !!fd.get('accept_tos')
                   && !!fd.get('accept_privacy')
                   && !!fd.get('accept_dpa')
                   && !!fd.get('accept_ai_disclosure');
    if (!allConsents) { showError('Bitte akzeptiere AGB, Datenschutz, KI-Hinweis und AVV.'); return; }

    // v1.5: Widerrufsverzicht separat prüfen — eigene, deutliche Fehlermeldung.
    if (!fd.get('accept_waiver')) {
      showError('Bitte best\u00e4tige den Widerrufsverzicht. Ohne diese Zustimmung k\u00f6nnen wir deine Community nicht sofort einrichten.');
      return;
    }

    var payload = {
      first_name:        (fd.get('first_name')        || '').trim(),
      last_name:         (fd.get('last_name')         || '').trim(),
      community_name:    (fd.get('community_name')    || '').trim(),
      subdomain:         (fd.get('subdomain')         || '').trim().toLowerCase(),
      niche:             (fd.get('niche')             || '').trim(),
      ds24_affiliate_id: (fd.get('ds24_affiliate_id') || '').trim(),
      email:             (fd.get('email')             || '').trim().toLowerCase(),
      password:           fd.get('password') || '',
      plan:              'starter',
      tos_accepted:      true,
      av_accepted:       true,
      ai_consent:        true,
      withdrawal_waiver: true,        // v1.5: §356 Abs. 5 BGB — Widerrufsrecht erlischt
      marketing_optin:   !!fd.get('accept_newsletter')
    };
    var ref = getCookie('gl_ref');
    if (ref) payload.ref_code = ref;

    if (payload.password.length < 8) { showError('Passwort muss mindestens 8 Zeichen haben.'); return; }
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(payload.email)) {
      showError('Bitte eine g\u00fcltige E-Mail-Adresse eingeben.');
      return;
    }
    if (!payload.first_name || !payload.last_name || !payload.community_name) {
      showError('Bitte f\u00fclle alle Pflichtfelder aus.');
      return;
    }
    if (!payload.niche) {
      showError('Bitte w\u00e4hle die Nische deiner Community.');
      return;
    }
    if (!payload.ds24_affiliate_id) {
      showError('Bitte gib deine DS24-Affiliate-ID ein.');
      return;
    }
    if (!/^[a-zA-Z0-9_-]{1,50}$/.test(payload.ds24_affiliate_id)) {
      showError('DS24-Affiliate-ID darf nur Buchstaben, Zahlen, _ und - enthalten (max. 50 Zeichen).');
      return;
    }

    btn.disabled = true;
    var origLabel = btn.textContent;
    btn.textContent = 'Community wird erstellt \u2026';

    fetch('/api/v1/auth/signup-admin', {
      method: 'POST',
      credentials: 'include',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json'
      },
      body: JSON.stringify(payload)
    })
      .then(function (r) {
        return r.json().catch(function () { return null; })
          .then(function (j) { return { status: r.status, body: j }; });
      })
      .then(function (res) {
        var body = res.body || {};
        var ok = (res.status >= 200 && res.status < 300) && (body.success !== false);
        if (ok) {
          var data = body.data || body;
          var sub = data.subdomain || payload.subdomain;
          var proto = location.protocol === 'http:' ? 'http:' : 'https:';
          location.href = proto + '//' + sub + '.glulando.de/admin?welcome=1';
          return;
        }
        var msg = body.message || body.error || 'Registrierung fehlgeschlagen.';
        if (body.errors && body.errors.length) msg += ' (' + body.errors.join(', ') + ')';
        showError(msg);
        btn.disabled = false;
        btn.textContent = origLabel;
      })
      .catch(function () {
        showError('Netzwerkfehler. Bitte pr\u00fcfe deine Verbindung und versuche es erneut.');
        btn.disabled = false;
        btn.textContent = origLabel;
      });
  });

  window.addEventListener('pageshow', function (e) {
    if (e.persisted) {
      btn.disabled = false;
      btn.textContent = 'Community starten';
      clearError();
    }
  });

  updatePreview();
})();
