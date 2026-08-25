/**
 * member-autoresponder-domain.js v1.1 (25.08.2026)
 * v1.1: Vier Fehler aus der Erstfassung behoben:
 *       1. bind() haengte bei JEDEM Neuzeichnen einen weiteren Click-Handler
 *          an denselben Container — nach drei Durchlaeufen waere ein Klick
 *          dreifach ausgefuehrt worden (Domain dreimal gespeichert). Jetzt
 *          genau einmal, gemerkt am Container selbst.
 *       2. Der Zustand lag im Modul und ueberlebte den Seitenwechsel. Wer
 *          den Bereich verliess und zurueckkam, sah den alten Stand. Jetzt
 *          wird bei jedem Aufruf frisch geladen.
 *       3. Toast.error/success wurden losgeloest aufgerufen — je nach
 *          Fassung braucht die Methode ihr Objekt.
 *       4. Autofokus im Eingabefeld entfernt: auf dem Telefon springt sonst
 *          beim Oeffnen die Tastatur auf und schiebt die Erklaerung weg.
 * v1.0: Erstfassung.
 *
 * Assistent fuer die Absenderdomain. Drei Zustaende, immer nur einer
 * sichtbar — auf dem Telefon ist eine lange Liste aus Eingabe, Eintraegen
 * und Erfolgsmeldung nicht ueberblickbar.
 *
 *   none      → Domain eintragen
 *   pending   → DNS-Eintraege setzen und pruefen
 *   verified  → bestaetigt, Domain wechselbar
 *
 * MOBIL: Werte brechen an jeder Stelle um (DKIM-Namen sind lang) und
 * liegen in eigener Zeile ueber dem Kopierknopf. Niemand tippt einen
 * DKIM-Namen ab — der Kopierknopf ist hier kein Komfort, sondern die
 * einzige realistische Bedienung.
 *
 * ANBIETERHILFE: Der Kunde weiss meist nicht, wo "TXT-Eintrag" in seinem
 * Kundenmenue steht. Eine Zeile je verbreitetem Anbieter halbiert die
 * Supportlast und kostet uns nichts.
 *
 * KEIN ERFUNDENER FORTSCHRITT: Haken kommen ausschliesslich aus der
 * DNS-Antwort des Servers. Solange DKIM nicht vorbereitet ist, wird der
 * Schritt als "in Vorbereitung" gezeigt statt mit leeren Feldern.
 *
 * Kein MutationObserver (CPU-Freeze).
 */
(function () {
  'use strict';

  var API_BASE = '/member/autoresponder/domain';
  var _state = null;
  var _busy = false;

  function esc(s) {
    var g = window.GLAutoresponder || {};
    if (g.esc) return g.esc(s);
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }

  function toast(kind, msg) {
    if (typeof Toast === 'undefined' || !msg) return;
    if (kind === 'error') { if (Toast.error) Toast.error(msg); }
    else if (Toast.success) Toast.success(msg);
  }

  // ── Anbieterhilfe ────────────────────────────────────────────────
  var HELP_DEFAULT = 'Dort findest du die Eintragsmaske meist unter "DNS".';
  var HELP = {
    'all-inkl': 'KAS → Domain → DNS-Einstellungen → "Neuer Eintrag"',
    'ionos': 'Domains & SSL → Domain → DNS → "Eintrag hinzufügen"',
    'strato': 'Domainverwaltung → Domain → DNS-Verwaltung',
    'cloudflare': 'DNS → Records → "Add record" (Proxy auf "DNS only" stellen)',
    'other': 'Suche im Kundenmenü deines Anbieters nach "DNS" oder "Nameserver".'
  };

  function styles() {
    if (document.getElementById('gl-dom-styles')) return;
    var css =
      '.gl-dom-lead{font-size:13.5px;line-height:1.65;color:var(--text-muted,#64748b);margin:0 0 14px}' +
      '.gl-dom-in{width:100%;box-sizing:border-box;padding:13px 14px;font-size:16px;' +
        'font-family:inherit;border:1px solid var(--border,#e2e8f0);border-radius:11px;' +
        'background:var(--card-bg,#fff);color:var(--text,#0f172a)}' +
      '.gl-dom-in:focus{outline:2px solid #22D3EE;outline-offset:-1px}' +
      '.gl-dom-btn{width:100%;background:#0891B2;color:#fff;border:0;font-weight:700;' +
        'font-size:14.5px;padding:13px;border-radius:11px;cursor:pointer;font-family:inherit;' +
        'margin-top:10px}' +
      '.gl-dom-btn:disabled{opacity:.55;cursor:default}' +
      '.gl-dom-btn.ghost{background:transparent;color:#0E7490;border:1px solid var(--border,#e2e8f0)}' +
      '.gl-dom-err{font-size:12.5px;color:#dc2626;margin-top:8px;line-height:1.5}' +
      '.gl-dom-rec{background:var(--card-bg,#fff);border:1px solid var(--border,#e5e7eb);' +
        'border-radius:12px;padding:13px 13px 11px;margin-bottom:9px}' +
      '.gl-dom-rh{display:flex;align-items:center;gap:8px;margin-bottom:9px}' +
      '.gl-dom-rh b{font-size:13.5px;font-weight:700;flex:1;min-width:0}' +
      '.gl-dom-type{font-size:10px;font-weight:700;letter-spacing:.5px;padding:3px 7px;' +
        'border-radius:6px;background:#ECFEFF;color:#155E75;flex-shrink:0}' +
      '.gl-dom-st{width:19px;height:19px;border-radius:50%;flex-shrink:0;font-size:11px;' +
        'display:flex;align-items:center;justify-content:center;background:#e2e8f0;color:#64748b}' +
      '.gl-dom-st.ok{background:#10B981;color:#fff}.gl-dom-st.no{background:#FEE2E2;color:#b91c1c}' +
      '.gl-dom-lbl{font-size:10.5px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;' +
        'color:var(--text-muted,#94a3b8);margin:7px 0 3px}' +
      '.gl-dom-val{display:flex;align-items:flex-start;gap:7px}' +
      '.gl-dom-val code{flex:1;min-width:0;font-size:12px;line-height:1.5;font-family:ui-monospace,' +
        'SFMono-Regular,Menlo,monospace;background:#f1f5f9;border-radius:7px;padding:7px 9px;' +
        'overflow-wrap:anywhere;word-break:break-word;color:#0f172a}' +
      '.gl-dom-cp{flex-shrink:0;border:1px solid var(--border,#e2e8f0);background:var(--card-bg,#fff);' +
        'border-radius:7px;padding:7px 10px;font-size:11.5px;font-weight:600;cursor:pointer;' +
        'font-family:inherit;color:#0E7490}' +
      '.gl-dom-cp:active{background:#ECFEFF}' +
      '.gl-dom-note{font-size:11.5px;line-height:1.55;color:var(--text-muted,#94a3b8);margin-top:9px}' +
      '.gl-dom-soon{font-size:12.5px;line-height:1.6;color:var(--text-muted,#94a3b8);' +
        'background:#f8fafc;border-radius:9px;padding:10px 11px}' +
      '.gl-dom-sel{width:100%;box-sizing:border-box;padding:10px 11px;font-size:16px;' +
        'font-family:inherit;border:1px solid var(--border,#e2e8f0);border-radius:10px;' +
        'background:var(--card-bg,#fff);color:var(--text,#0f172a)}' +
      '.gl-dom-hint{font-size:12px;line-height:1.6;color:var(--text-muted,#64748b);margin-top:7px}' +
      '.gl-dom-ok{background:linear-gradient(135deg,#0891B2,#0E7490);color:#fff;border-radius:14px;' +
        'padding:18px 16px;text-align:center;margin-bottom:12px}' +
      '.gl-dom-ok b{display:block;font-size:16px;margin:6px 0 5px}' +
      '.gl-dom-ok span{font-size:12.5px;line-height:1.6;opacity:.85}' +
      'body.gl-ar-dark .gl-dom-val code{background:#0B1220;color:#e2e8f0}' +
      'body.gl-ar-dark .gl-dom-cp,body.gl-ar-dark .gl-dom-in,body.gl-ar-dark .gl-dom-sel{' +
        'background:#111C33;border-color:#1e2d4d;color:#e2e8f0}' +
      'body.gl-ar-dark .gl-dom-soon{background:#111C33}' +
      'body.gl-ar-dark .gl-dom-type{background:rgba(34,211,238,.16);color:#a5f3fc}';
    var s = document.createElement('style');
    s.id = 'gl-dom-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  // ── Bausteine ────────────────────────────────────────────────────
  function mark(v) {
    if (v === true) return '<span class="gl-dom-st ok">\u2713</span>';
    if (v === false) return '<span class="gl-dom-st no">!</span>';
    return '<span class="gl-dom-st">\u00b7</span>';
  }

  function field(label, value) {
    return '<div class="gl-dom-lbl">' + esc(label) + '</div>' +
      '<div class="gl-dom-val"><code>' + esc(value) + '</code>' +
      '<button class="gl-dom-cp" type="button" data-cp="' + esc(value) + '">Kopieren</button></div>';
  }

  function record(r, checks) {
    var head = '<div class="gl-dom-rh">' + mark(checks[r.key]) +
      '<b>' + esc(r.title) + '</b>' +
      '<span class="gl-dom-type">' + esc(r.type) + '</span></div>';

    if (r.pending_setup) {
      return '<div class="gl-dom-rec">' + head +
        '<div class="gl-dom-soon">' + esc(r.note) + '</div></div>';
    }

    return '<div class="gl-dom-rec">' + head +
      field('Name', r.short) +
      field('Wert', r.value) +
      '<div class="gl-dom-note">' + esc(r.note) + '</div></div>';
  }

  function providerBox() {
    var opts = [
      ['', 'Bitte wählen'], ['all-inkl', 'All-Inkl'], ['ionos', 'IONOS'],
      ['strato', 'Strato'], ['cloudflare', 'Cloudflare'], ['other', 'Anderer Anbieter']
    ];
    return '<div class="gl-ar-card" style="margin-bottom:12px">' +
      '<div class="gl-dom-lbl" style="margin-top:0">Wo liegt deine Domain?</div>' +
      '<select class="gl-dom-sel" id="gl-dom-prov">' +
      opts.map(function (o) {
        return '<option value="' + o[0] + '">' + esc(o[1]) + '</option>';
      }).join('') + '</select>' +
      '<div class="gl-dom-hint" id="gl-dom-hint">' + esc(HELP_DEFAULT) + '</div></div>';
  }

  // ── Ansichten ────────────────────────────────────────────────────
  function viewNone() {
    return '<div class="gl-ar-card">' +
      '<p class="gl-dom-lead">Deine Mails brauchen eine eigene Absenderdomain. ' +
      'Ohne sie landen sie im Spam — und Beschwerden würden auf einer fremden ' +
      'Domain auflaufen statt auf deiner.</p>' +
      '<input class="gl-dom-in" id="gl-dom-input" type="text" inputmode="url" ' +
      'autocapitalize="off" autocorrect="off" spellcheck="false" ' +
      'placeholder="deine-firma.de">' +
      '<div class="gl-dom-err" id="gl-dom-err" style="display:none"></div>' +
      '<button class="gl-dom-btn" type="button" id="gl-dom-save">Weiter</button>' +
      '<div class="gl-dom-note">Ohne https:// und ohne www. Eine Freemail-Adresse ' +
      '(GMX, Web.de, Gmail) funktioniert nicht.</div></div>';
  }

  function viewPending(s) {
    var recs = s.records || [];
    var req = recs.filter(function (r) { return r.required; });
    var checks = s.checks || {};
    var ok = req.filter(function (r) { return checks[r.key] === true; }).length;

    return '<div class="gl-ar-card" style="margin-bottom:12px">' +
      '<div class="gl-ar-quota-top"><span>Domain <b>' + esc(s.domain) + '</b></span>' +
      '<span>' + ok + ' von ' + req.length + '</span></div>' +
      '<p class="gl-dom-lead" style="margin:9px 0 0">Setze diese Einträge im ' +
      'DNS deiner Domain. Danach unten prüfen — je nach Anbieter dauert es ' +
      'einige Minuten bis Stunden, bis sie sichtbar sind.</p></div>' +
      providerBox() +
      recs.map(function (r) { return record(r, checks); }).join('') +
      '<button class="gl-dom-btn" type="button" id="gl-dom-check">Jetzt prüfen</button>' +
      '<button class="gl-dom-btn ghost" type="button" id="gl-dom-change">Andere Domain verwenden</button>';
  }

  function viewOk(s) {
    return '<div class="gl-dom-ok"><div style="font-size:34px">\u2713</div>' +
      '<b>' + esc(s.domain) + ' ist bestätigt</b>' +
      '<span>Deine Mails werden signiert und als von dir stammend erkannt.</span></div>' +
      '<div class="gl-ar-card"><p class="gl-dom-lead" style="margin:0">' +
      'Lass die Einträge stehen. Werden sie gelöscht, verlierst du die ' +
      'Zustellbarkeit — meist ohne sichtbare Fehlermeldung.</p></div>' +
      '<button class="gl-dom-btn ghost" type="button" id="gl-dom-change">Andere Domain verwenden</button>';
  }

  // ── Verhalten ────────────────────────────────────────────────────
  function copy(text, btn) {
    function done() {
      var old = btn.textContent;
      btn.textContent = 'Kopiert';
      setTimeout(function () { btn.textContent = old; }, 1400);
    }
    function fallback() {
      var ta = document.createElement('textarea');
      ta.value = text;
      ta.style.cssText = 'position:fixed;top:-2000px;opacity:0';
      document.body.appendChild(ta);
      ta.select();
      try { document.execCommand('copy'); done(); }
      catch (e) { toast('error', 'Kopieren nicht möglich'); }
      ta.remove();
    }
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(done).catch(fallback);
    } else fallback();
  }

  /**
   * Delegierter Klick-Handler — genau EINMAL je Container. Der Container
   * wird bei jedem Seitenaufruf neu erzeugt, die Markierung verschwindet
   * also von selbst mit ihm.
   */
  function bindOnce(root, rerender) {
    if (!root.__glDomBound) {
      root.__glDomBound = true;
      root.addEventListener('click', function (e) {
        var t = e.target;
        if (!t || !t.closest) return;

        var cp = t.closest('.gl-dom-cp');
        if (cp) { copy(cp.getAttribute('data-cp') || '', cp); return; }
        if (t.closest('#gl-dom-save'))   { submit(rerender); return; }
        var chk = t.closest('#gl-dom-check');
        if (chk) { runCheck(chk, rerender); return; }
        if (t.closest('#gl-dom-change')) {
          _state = { status: 'none', domain: null, records: [], checks: {} };
          rerender();
        }
      });

      root.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && e.target && e.target.id === 'gl-dom-input') {
          e.preventDefault();
          submit(rerender);
        }
      });
    }

    // Diese Elemente entstehen bei jedem Zeichnen neu.
    var prov = root.querySelector('#gl-dom-prov');
    if (prov) prov.addEventListener('change', function () {
      var h = root.querySelector('#gl-dom-hint');
      if (h) h.textContent = HELP[prov.value] || HELP_DEFAULT;
    });
  }

  function showErr(msg) {
    var el = document.getElementById('gl-dom-err');
    if (!el) { toast('error', msg); return; }
    el.textContent = msg;
    el.style.display = 'block';
  }

  async function submit(rerender) {
    if (_busy) return;
    var inp = document.getElementById('gl-dom-input');
    var btn = document.getElementById('gl-dom-save');
    if (!inp) return;

    var val = (inp.value || '').trim();
    if (!val) { showErr('Bitte eine Domain eintragen.'); return; }

    _busy = true;
    if (btn) { btn.disabled = true; btn.textContent = 'Wird gespeichert\u2026'; }

    var r = null, msg = '';
    try {
      r = await API.post(API_BASE, { domain: val });
    } catch (ex) {
      msg = (ex && (ex.message || ex.error)) || '';
    }
    _busy = false;

    if (!r) {
      if (btn) { btn.disabled = false; btn.textContent = 'Weiter'; }
      showErr(msg || 'Domain konnte nicht gespeichert werden. Bitte Schreibweise prüfen.');
      return;
    }
    _state = r;
    rerender();
  }

  async function runCheck(btn, rerender) {
    if (_busy) return;
    _busy = true;
    btn.disabled = true;
    btn.textContent = 'Wird geprüft\u2026';

    var r = null;
    try { r = await API.post(API_BASE + '/check', {}); } catch (e) { r = null; }
    _busy = false;

    if (!r) {
      btn.disabled = false;
      btn.textContent = 'Jetzt prüfen';
      toast('error', 'Prüfung gerade nicht möglich.');
      return;
    }

    var done = r.status === 'verified';
    _state = r;
    rerender();
    toast(done ? 'success' : 'error',
      done ? 'Domain bestätigt.' : 'Noch nicht alle Einträge gefunden.');
  }

  // ── Einstieg ─────────────────────────────────────────────────────
  /**
   * Bewusst bei JEDEM Aufruf frisch laden: der Stand kann sich zwischen
   * zwei Besuchen geaendert haben (DNS ist inzwischen sichtbar), und ein
   * gemerkter Zustand haette den alten Stand gezeigt.
   */
  async function render(root) {
    if (!root) return;
    styles();

    var G = window.GLAutoresponder || {};

    function paint() {
      var s = _state || { status: 'none', records: [], checks: {} };
      var body = s.status === 'verified' ? viewOk(s)
               : (s.status === 'pending' && s.domain) ? viewPending(s)
               : viewNone();
      root.innerHTML = (G.head ? G.head('Absenderdomain') : '') + body;
      bindOnce(root, paint);
    }

    _state = null;
    try { _state = await API.get(API_BASE); } catch (e) { _state = null; }

    if (!_state) {
      root.innerHTML = '<div class="gl-ar-empty">Bereich gerade nicht erreichbar.</div>';
      return;
    }
    paint();
  }

  window.GLArDomain = { render: render, reset: function () { _state = null; } };
})();
