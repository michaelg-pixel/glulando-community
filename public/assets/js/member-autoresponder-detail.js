/**
 * member-autoresponder-detail.js v1.0 (25.08.2026)
 *
 * Detail-Sheet des Autoresponders: Kontaktdetails, Status, Tags, Neuanlage.
 * Wird von member-autoresponder.js ueber window.GLAutoresponderDetail
 * aufgerufen. Getrennt, damit beide Dateien klein bleiben.
 *
 * Bottom-Sheet statt Modal: auf dem Telefon ist der untere Bildschirmrand
 * mit dem Daumen erreichbar, die Bildschirmmitte nicht.
 *
 * 'bounced' und 'complained' sind bewusst NICHT waehlbar — die entstehen
 * nur aus echten Zustellereignissen. Das Backend lehnt sie ebenfalls ab.
 */
(function () {
  'use strict';

  var esc = function (s) {
    if (typeof H !== 'undefined' && H.esc) return H.esc(s);
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  };
  var ok = function (m) { if (typeof Toast !== 'undefined') Toast.success(m); };
  var err = function (m) { if (typeof Toast !== 'undefined') Toast.error(m); };

  var STATUS = [['confirmed', 'Best\u00e4tigt'], ['pending', 'Offen'], ['unsubscribed', 'Abgemeldet']];
  var PROOF = { doi: 'Double-Opt-in', member: 'Registrierung', legacy: 'Altbestand' };

  function styles() {
    if (document.getElementById('gl-ard-styles')) return;
    var css =
      '.gl-ard-bg{position:fixed;inset:0;background:rgba(15,23,42,.45);z-index:10050;display:flex;align-items:flex-end;justify-content:center}' +
      '.gl-ard{background:var(--card-bg,#fff);width:100%;max-width:560px;border-radius:18px 18px 0 0;max-height:88vh;overflow-y:auto;animation:glArUp .2s ease}' +
      '@keyframes glArUp{from{transform:translateY(24px);opacity:.6}to{transform:translateY(0);opacity:1}}' +
      '.gl-ard-h{display:flex;align-items:center;justify-content:space-between;padding:16px 18px 10px;position:sticky;top:0;background:var(--card-bg,#fff)}' +
      '.gl-ard-h b{font-size:15px;color:var(--text,#1e293b);overflow:hidden;text-overflow:ellipsis;white-space:nowrap}' +
      '.gl-ard-x{background:none;border:0;font-size:22px;line-height:1;color:var(--text-muted,#94a3b8);cursor:pointer;padding:0 4px;font-family:inherit}' +
      '.gl-ard-b{padding:0 18px 24px}' +
      '.gl-ard-lbl{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.4px;color:var(--text-muted,#94a3b8);margin:16px 0 7px}' +
      '.gl-ard-meta{font-size:12.5px;color:var(--text-muted,#64748b);line-height:1.7}' +
      '.gl-ard-seg{display:flex;gap:6px}' +
      '.gl-ard-seg button{flex:1;padding:9px 4px;font-size:12.5px;border:1px solid var(--border,#e2e8f0);border-radius:9px;background:var(--card-bg,#fff);color:var(--text-muted,#64748b);cursor:pointer;font-family:inherit}' +
      '.gl-ard-seg button.on{background:#1E40AF;color:#fff;border-color:#1E40AF;font-weight:600}' +
      '.gl-ard-tags{display:flex;flex-wrap:wrap;gap:6px}' +
      '.gl-ard-tag{display:inline-flex;align-items:center;gap:6px;padding:5px 10px;font-size:12px;border-radius:99px;background:#eef2ff;color:#3730a3;font-weight:600}' +
      '.gl-ard-tag span{cursor:pointer;opacity:.6;font-size:14px;line-height:1}' +
      '.gl-ard-row{display:flex;gap:7px;margin-top:9px}' +
      '.gl-ard-in{flex:1;min-width:0;padding:10px 12px;font-size:14px;border:1px solid var(--border,#e2e8f0);border-radius:9px;background:var(--card-bg,#fff);color:var(--text,#1e293b);font-family:inherit}' +
      '.gl-ard-go{flex-shrink:0;background:#1E40AF;color:#fff;border:0;border-radius:9px;padding:0 16px;font-size:13px;font-weight:700;cursor:pointer;font-family:inherit}' +
      '.gl-ard-go:disabled{opacity:.55;cursor:default}' +
      '.gl-ard-note{font-size:11.5px;color:var(--text-muted,#94a3b8);margin-top:8px;line-height:1.5}';
    var s = document.createElement('style');
    s.id = 'gl-ard-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  function sheet(title, body) {
    styles();
    var bg = document.createElement('div');
    bg.className = 'gl-ard-bg';
    bg.innerHTML = '<div class="gl-ard"><div class="gl-ard-h"><b>' + title +
      '</b><button class="gl-ard-x" type="button">\u00d7</button></div>' +
      '<div class="gl-ard-b">' + body + '</div></div>';
    bg.addEventListener('click', function (e) {
      if (e.target === bg || e.target.classList.contains('gl-ard-x')) bg.remove();
    });
    document.body.appendChild(bg);
    return bg;
  }

  function fmt(d) {
    if (!d) return '\u2014';
    try { return new Date(String(d).replace(' ', 'T')).toLocaleDateString('de-DE'); }
    catch (e) { return esc(d); }
  }

  function tagChips(tags) {
    if (!tags || !tags.length) {
      return '<div class="gl-ard-note">Noch keine Tags vergeben.</div>';
    }
    return '<div class="gl-ard-tags">' + tags.map(function (t) {
      return '<span class="gl-ard-tag">' + esc(t) +
        '<span data-del="' + esc(t) + '">\u00d7</span></span>';
    }).join('') + '</div>';
  }

  // ── Detail ───────────────────────────────────────────────────────
  async function open(id, onChange) {
    if (!id) return;
    var r = null;
    try { r = await API.get('/member/autoresponder/contacts/' + id); } catch (e) { r = null; }
    if (!r || !r.contact) { err('Kontakt nicht gefunden'); return; }

    var c = r.contact;
    var body =
      '<div class="gl-ard-lbl">Kontakt</div>' +
      '<div class="gl-ard-meta">' +
        (c.name ? esc(c.name) + '<br>' : '') +
        'Quelle: ' + esc(c.source || '\u2014') + '<br>' +
        'Nachweis: ' + (PROOF[c.consent_proof] || '\u2014') +
        (c.consent_at ? ' (' + fmt(c.consent_at) + ')' : '') + '<br>' +
        'Angelegt: ' + fmt(c.created_at) +
      '</div>' +
      '<div class="gl-ard-lbl">Status</div>' +
      '<div class="gl-ard-seg" id="gl-ard-seg">' + STATUS.map(function (s) {
        return '<button data-v="' + s[0] + '"' + (c.status === s[0] ? ' class="on"' : '') +
          '>' + s[1] + '</button>';
      }).join('') + '</div>' +
      (c.status === 'bounced' || c.status === 'complained'
        ? '<div class="gl-ard-note">Diese Adresse ist gesperrt und wird nicht mehr angeschrieben.</div>'
        : '') +
      '<div class="gl-ard-lbl">Tags</div>' +
      '<div id="gl-ard-tags">' + tagChips(r.tags) + '</div>' +
      '<div class="gl-ard-row">' +
        '<input class="gl-ard-in" id="gl-ard-tin" placeholder="Neuer Tag\u2026" maxlength="60">' +
        '<button class="gl-ard-go" id="gl-ard-tgo">Hinzuf\u00fcgen</button>' +
      '</div>';

    var bg = sheet(esc(c.email), body);
    var changed = false;

    bg.querySelector('#gl-ard-seg').addEventListener('click', async function (e) {
      var b = e.target.closest('button[data-v]');
      if (!b) return;
      var v = b.getAttribute('data-v');
      var res = null;
      try { res = await API.patch('/member/autoresponder/contacts/' + id, { status: v }); }
      catch (ex) { res = null; }
      if (!res) { err('Status nicht ge\u00e4ndert'); return; }
      bg.querySelectorAll('#gl-ard-seg button').forEach(function (x) { x.classList.remove('on'); });
      b.classList.add('on');
      changed = true;
      ok('Status aktualisiert');
    });

    async function addTag() {
      var inp = bg.querySelector('#gl-ard-tin');
      var btn = bg.querySelector('#gl-ard-tgo');
      var val = (inp.value || '').trim();
      if (!val) return;
      btn.disabled = true;
      var res = null;
      try { res = await API.post('/member/autoresponder/contacts/' + id + '/tag', { key: val }); }
      catch (e) { res = null; }
      btn.disabled = false;
      if (!res) { err('Tag nicht gesetzt'); return; }
      inp.value = '';
      bg.querySelector('#gl-ard-tags').innerHTML = tagChips(res.tags);
      changed = true;
      ok('Tag gesetzt');
    }

    bg.querySelector('#gl-ard-tgo').onclick = addTag;
    bg.querySelector('#gl-ard-tin').addEventListener('keydown', function (e) {
      if (e.key === 'Enter') { e.preventDefault(); addTag(); }
    });

    bg.querySelector('#gl-ard-tags').addEventListener('click', async function (e) {
      var t = e.target.getAttribute && e.target.getAttribute('data-del');
      if (!t) return;
      var res = null;
      try {
        res = await API.del('/member/autoresponder/contacts/' + id + '/tag/' + encodeURIComponent(t));
      } catch (ex) { res = null; }
      if (!res) { err('Tag nicht entfernt'); return; }
      bg.querySelector('#gl-ard-tags').innerHTML = tagChips(res.tags);
      changed = true;
    });

    // Liste erst beim Schliessen neu laden — waehrend das Sheet offen ist,
    // wuerde ein Neuaufbau darunter den Blick verlieren.
    bg.addEventListener('click', function (e) {
      if ((e.target === bg || e.target.classList.contains('gl-ard-x')) && changed && onChange) onChange();
    });
  }

  // ── Neuanlage ────────────────────────────────────────────────────
  function openNew(onDone) {
    var body =
      '<div class="gl-ard-lbl">E-Mail</div>' +
      '<input class="gl-ard-in" id="gl-ard-nm" type="email" placeholder="name@beispiel.de" style="width:100%">' +
      '<div class="gl-ard-lbl">Name (optional)</div>' +
      '<input class="gl-ard-in" id="gl-ard-nn" placeholder="Vorname Nachname" style="width:100%" maxlength="120">' +
      '<div class="gl-ard-row"><button class="gl-ard-go" id="gl-ard-ngo" style="width:100%;padding:12px">Kontakt anlegen</button></div>' +
      '<div class="gl-ard-note">Der Kontakt wird als <b>offen</b> angelegt. Ohne ' +
      'Double-Opt-in darfst du ihn nicht bewerben \u2014 eine Einwilligung ' +
      'muss nachweisbar sein.</div>';

    var bg = sheet('Neuer Kontakt', body);
    var btn = bg.querySelector('#gl-ard-ngo');

    btn.onclick = async function () {
      var mail = (bg.querySelector('#gl-ard-nm').value || '').trim();
      var name = (bg.querySelector('#gl-ard-nn').value || '').trim();
      if (!mail || mail.indexOf('@') < 1) { err('Bitte eine g\u00fcltige E-Mail eingeben'); return; }
      btn.disabled = true;
      btn.textContent = 'Wird angelegt\u2026';
      var res = null, msg = '';
      try {
        res = await API.post('/member/autoresponder/contacts', { email: mail, name: name });
      } catch (e) {
        res = null;
        msg = (e && e.message) ? e.message : '';
      }
      if (!res) {
        btn.disabled = false;
        btn.textContent = 'Kontakt anlegen';
        err(msg || 'Kontakt konnte nicht angelegt werden');
        return;
      }
      ok('Kontakt angelegt');
      bg.remove();
      if (onDone) onDone();
    };
  }

  window.GLAutoresponderDetail = { open: open, openNew: openNew };
})();
