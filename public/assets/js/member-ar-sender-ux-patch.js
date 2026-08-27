/**
 * member-ar-sender-ux-patch.js v1.0 (27.08.2026)
 *
 * Fuenf Verbesserungen an /autoresponder/absender. ADDITIV — die Basisdatei
 * member-autoresponder-sender.js bleibt unveraendert.
 *
 * 1) TESTMAIL. Bisher speicherte man Name und Adresse und erfuhr nie, wie
 *    die Mail wirklich ankommt. Der Knopf erscheint nur, wenn die Seite
 *    "versandbereit" meldet — sonst waere er eine Sackgasse.
 * 2) PRUEFUNG WAEHREND DER EINGABE statt erst als 422 vom Server.
 * 3) IMPRESSUM-VORLAGE. Pflichtfeld mit Mindestlaenge, aber leerem Kasten —
 *    das ist die haeufigste Abbruchstelle.
 * 4) ADRESSE LIVE SAEUBERN. Wer "Kontakt Info" tippt, sah bisher in der
 *    Vorschau "kontaktinfo", im Feld aber weiter den falschen Wert.
 * 5) ECHTE POSTEINGANGS-VORSCHAU statt zweier Textzeilen.
 *
 * KEIN MutationObserver (CPU-Freeze). Die Seite zeichnet sich nach dem
 * Speichern komplett neu; deshalb ein kurzer Takt mit Merkzeichen am Knopf.
 */
(function () {
  'use strict';

  var PATH = '/autoresponder/absender';
  var EP = '/member/autoresponder/sender';
  var TPL = 'Vorname Nachname\nStra\u00dfe 1\n12345 Ort\nE-Mail: kontakt@deine-domain.de';
  var MIN_IMPRINT = 20;
  var _base = '';

  function $(id) { return document.getElementById(id); }
  function val(id) { var e = $(id); return e ? (e.value || '').trim() : ''; }

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }

  function styles() {
    if ($('gl-sux-styles')) return;
    var css =
      '.gl-sux-box{border:1px solid var(--border,#e2e8f0);border-radius:11px;padding:10px 11px;' +
        'background:#f8fafc}' +
      '.gl-sux-row{display:flex;gap:10px;align-items:flex-start}' +
      '.gl-sux-av{width:34px;height:34px;flex:0 0 34px;border-radius:50%;background:#0891B2;' +
        'color:#fff;font-weight:700;font-size:15px;display:flex;align-items:center;' +
        'justify-content:center}' +
      '.gl-sux-txt{min-width:0;flex:1 1 auto}' +
      '.gl-sux-n{font-size:13.5px;font-weight:700;color:var(--text,#0f172a);' +
        'white-space:nowrap;overflow:hidden;text-overflow:ellipsis}' +
      '.gl-sux-s{font-size:13px;color:var(--text,#0f172a);white-space:nowrap;overflow:hidden;' +
        'text-overflow:ellipsis}' +
      '.gl-sux-p{font-size:11.5px;color:var(--text-muted,#94a3b8);white-space:nowrap;' +
        'overflow:hidden;text-overflow:ellipsis}' +
      '.gl-sux-t{font-size:11px;color:var(--text-muted,#94a3b8);flex:0 0 auto}' +
      '.gl-sux-link{background:none;border:0;padding:6px 0 0;font-family:inherit;font-size:12px;' +
        'font-weight:600;color:#0E7490;cursor:pointer;text-decoration:underline}' +
      '.gl-sux-hint{font-size:12.5px;line-height:1.6;margin-top:9px;color:#B45309}' +
      '.gl-sux-hint b{display:block;font-weight:700;margin-bottom:2px}' +
      '.gl-sux-note{font-size:12.5px;line-height:1.6;margin-top:9px;color:#155E75}' +
      '.gl-sux-note.bad{color:#dc2626}' +
      'body.gl-ar-dark .gl-sux-box{background:#0B1220;border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-sux-n,body.gl-ar-dark .gl-sux-s{color:#e2e8f0}' +
      'body.gl-ar-dark .gl-sux-note{color:#a5f3fc}';
    var s = document.createElement('style');
    s.id = 'gl-sux-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  // ── Hilfsmittel ──────────────────────────────────────────────────
  function domain() {
    var s = document.querySelector('.gl-snd-suf');
    var t = s ? (s.textContent || '').replace(/^@/, '').trim() : '';
    return t || 'deine-domain.de';
  }

  function cleanLocal(s) {
    return String(s || '').toLowerCase().replace(/[^a-z0-9._\-]/g, '');
  }

  function snapshot() {
    return [val('gl-snd-local'), val('gl-snd-name'), val('gl-snd-reply'), val('gl-snd-imp')]
      .join('\u0001');
  }

  // ── 4) Adresse waehrend der Eingabe saeubern ─────────────────────
  function normalize(el) {
    var c = cleanLocal(el.value);
    if (c === el.value) return;
    var pos = el.selectionStart || 0;
    var diff = el.value.length - c.length;
    el.value = c;
    try { el.setSelectionRange(Math.max(0, pos - diff), Math.max(0, pos - diff)); }
    catch (e) { /* Feldtyp ohne Auswahlbereich */ }
  }

  // ── 5) Posteingangs-Vorschau ─────────────────────────────────────
  function mountPreview() {
    var old = $('gl-snd-prev');
    if (!old || $('gl-sux-prev')) return;
    old.style.display = 'none';
    var box = document.createElement('div');
    box.className = 'gl-sux-box';
    box.id = 'gl-sux-prev';
    old.parentNode.insertBefore(box, old.nextSibling);
  }

  function preview() {
    var box = $('gl-sux-prev');
    if (!box) return;
    var name = val('gl-snd-name') || 'Absendername';
    var addr = (cleanLocal(val('gl-snd-local')) || 'kontakt') + '@' + domain();
    box.innerHTML = '<div class="gl-sux-row">' +
      '<div class="gl-sux-av">' + esc(name.charAt(0).toUpperCase()) + '</div>' +
      '<div class="gl-sux-txt">' +
        '<div class="gl-sux-n">' + esc(name) + '</div>' +
        '<div class="gl-sux-s">Hier steht dein Betreff</div>' +
        '<div class="gl-sux-p">' + esc(addr) + ' \u00b7 Vorschautext der Mail\u2026</div>' +
      '</div><div class="gl-sux-t">jetzt</div></div>';
  }

  // ── 3) Impressum-Vorlage ─────────────────────────────────────────
  function mountTemplate() {
    var ta = $('gl-snd-imp');
    if (!ta || $('gl-sux-tpl')) return;
    var b = document.createElement('button');
    b.type = 'button';
    b.id = 'gl-sux-tpl';
    b.className = 'gl-sux-link';
    b.textContent = 'Vorlage einf\u00fcgen';
    ta.parentNode.insertBefore(b, ta.nextSibling);
    b.onclick = function () {
      if ((ta.value || '').trim() !== '') { ta.focus(); return; }
      ta.value = TPL;
      ta.focus();
      try { ta.setSelectionRange(0, 16); } catch (e) { /* egal */ }
      ta.dispatchEvent(new Event('input', { bubbles: true }));
    };
  }

  // ── 2) Pruefung waehrend der Eingabe ─────────────────────────────
  function problems() {
    var out = [];
    if (!cleanLocal(val('gl-snd-local'))) out.push('Postfachname fehlt.');
    if (!val('gl-snd-name')) out.push('Absendername fehlt.');
    var r = val('gl-snd-reply');
    if (r && !/^[^@\s]+@[^@\s]+\.[a-z]{2,}$/i.test(r)) {
      out.push('Antwort-Adresse ist unvollst\u00e4ndig.');
    }
    if (val('gl-snd-imp').length < MIN_IMPRINT) {
      out.push('Impressum ist zu kurz \u2014 Name, Anschrift und Kontakt geh\u00f6ren hinein.');
    }
    return out;
  }

  function sync() {
    preview();
    var save = $('gl-snd-save');
    var hint = $('gl-sux-hint');
    if (!save || !hint) return;
    if (save.disabled && save.textContent.indexOf('gespeichert') !== -1) return; // laeuft gerade

    var p = problems();
    var dirty = snapshot() !== _base;

    if (p.length && dirty) {
      hint.innerHTML = '<b>Fehlt noch:</b>' + esc(p.join(' '));
      hint.style.display = 'block';
    } else {
      hint.style.display = 'none';
    }
    save.disabled = p.length > 0 || !dirty;
    save.textContent = (!p.length && !dirty) ? 'Gespeichert \u2713' : 'Speichern';
  }

  // ── 1) Testmail ──────────────────────────────────────────────────
  function note(msg, bad) {
    var n = $('gl-sux-note');
    if (!n) return;
    n.className = 'gl-sux-note' + (bad ? ' bad' : '');
    n.textContent = msg;
    n.style.display = 'block';
  }

  async function sendTest(b) {
    var label = b.textContent;
    b.disabled = true;
    b.textContent = 'Wird gesendet\u2026';
    var r = null, msg = '';
    try { r = await API.post(EP + '/test', {}); }
    catch (ex) { msg = (ex && (ex.message || ex.error)) || ''; }
    b.disabled = false;
    b.textContent = label;
    if (!r) { note(msg || 'Testmail konnte nicht gesendet werden.', true); return; }
    note('Testmail unterwegs an ' + (r.sent_to || 'deine Adresse') +
      '. Schau auch im Spam-Ordner nach.', false);
  }

  function mountTest(save) {
    if ($('gl-sux-test') || !document.querySelector('.gl-snd-st.ok')) return;
    var b = document.createElement('button');
    b.type = 'button';
    b.id = 'gl-sux-test';
    b.className = 'gl-snd-btn ghost';
    b.textContent = 'Testmail an mich senden';
    save.parentNode.insertBefore(b, save.nextSibling);
    b.onclick = function () { sendTest(b); };
  }

  // ── Einhaengen ───────────────────────────────────────────────────
  function boxes(save) {
    if (!$('gl-sux-hint')) {
      var h = document.createElement('div');
      h.id = 'gl-sux-hint';
      h.className = 'gl-sux-hint';
      h.style.display = 'none';
      save.parentNode.appendChild(h);
    }
    if (!$('gl-sux-note')) {
      var n = document.createElement('div');
      n.id = 'gl-sux-note';
      n.className = 'gl-sux-note';
      n.style.display = 'none';
      save.parentNode.appendChild(n);
    }
  }

  function bind() {
    var loc = $('gl-snd-local');
    if (loc) loc.addEventListener('input', function () { normalize(loc); sync(); });
    ['gl-snd-name', 'gl-snd-reply', 'gl-snd-imp'].forEach(function (id) {
      var el = $(id);
      if (el) el.addEventListener('input', sync);
    });
  }

  function enhance() {
    if (location.pathname !== PATH) return;
    var save = $('gl-snd-save');
    if (!save || save.__glSux) return;
    save.__glSux = true;
    try {
      styles();
      mountPreview();
      mountTemplate();
      boxes(save);
      mountTest(save);
      bind();
      _base = snapshot();
      sync();
    } catch (e) {
      save.disabled = false;          // die Seite muss auch ohne uns nutzbar bleiben
    }
  }

  setInterval(enhance, 300);
  enhance();
})();
