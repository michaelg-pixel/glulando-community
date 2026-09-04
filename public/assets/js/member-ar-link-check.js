/**
 * member-ar-link-check.js v1.1 (04.09.2026)
 *
 * v1.1 — DER BUTTON-LINK WURDE NIE GEPRUEFT. Geschickt wurde allein der
 *       Inhalt des Textfelds. Die Adresse aus "Button (optional)" — und
 *       damit auch der eben ausgewaehlte Digistore24-Link — lag in einem
 *       eigenen Feld und blieb aussen vor. Die Liste zeigte deshalb
 *       weiterhin nur die alten Links aus dem Text, was aussah, als sei
 *       der neue Link gar nicht uebernommen worden.
 *
 *       Das war die unwichtigere Haelfte: der Button ist der Link, auf
 *       den geklickt werden SOLL. Ist er tot, ist die Mail wertlos —
 *       auch wenn jeder Link im Fliesstext lebt.
 *
 *       Die Adresse wird als Anhang an den geprueften Text gehaengt, statt
 *       das Backend zu aendern: /member/mail/linkcheck nimmt HTML entgegen
 *       und sucht sich die Links selbst. Steht sie bereits im Text, wird
 *       sie nicht doppelt angehaengt.
 *
 * Prueft auf Knopfdruck, ob die Links einer Mail noch leben.
 *
 * WARUM: die Spam-Ampel darueber bewertet den Text. Ein Link auf eine
 * abgeschaltete Verkaufsseite besteht jede Textpruefung — die Mail geht
 * raus, wirkt sauber und bringt null Umsatz. In der Vorschau klickt kaum
 * jemand jeden Link durch.
 *
 * AUF KLICK, NICHT AUTOMATISCH: jede Pruefung ist ein echter Aufruf nach
 * draussen. Bei jedem Tastendruck mitzupruefen waere langsam und wuerde
 * fremde Server unnoetig belasten.
 *
 * 'unknown' WIRD NICHT ALS FEHLER GEZEIGT: viele Verkaufsseiten wehren
 * automatische Zugriffe ab. Waeren die rot, wuerde die Anzeige nach
 * kurzer Zeit ignoriert — und der eine echte Fehler ginge darin unter.
 *
 * Haengt sich an dieselben Textfelder wie member-ar-spam-check.js und
 * setzt sich HINTER dessen Ampel. Kein MutationObserver.
 */
(function () {
  'use strict';

  var SETS = [
    { body: 'f-body',        url: 'f-cta_url' },
    { body: 'sq-body_html',  url: 'sq-cta_url' },
    { body: 'sqp-body_html', url: 'sqp-cta_url' }
  ];

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }

  function val(id) {
    var el = id ? document.getElementById(id) : null;
    return el ? (el.value || '') : '';
  }

  function styles() {
    if (document.getElementById('gl-arlc-styles')) return;
    var css =
      '.gl-arlc{margin-top:9px;padding:11px 12px;border:1px solid #e2e8f0;border-radius:11px;' +
        'background:#fff;font-size:12.5px;line-height:1.5;color:#64748b}' +
      '.gl-arlc-b{display:flex;align-items:center;justify-content:space-between;gap:10px}' +
      '.gl-arlc-b span{font-weight:700;color:#334155;font-size:13px}' +
      '.gl-arlc-go{flex-shrink:0;padding:9px 14px;border-radius:9px;border:1px solid #0891B2;' +
        'background:#fff;color:#0891B2;font-size:12.5px;font-weight:700;cursor:pointer;' +
        'font-family:inherit;min-height:38px}' +
      '.gl-arlc-go[disabled]{opacity:.55;cursor:default}' +
      '.gl-arlc-u{list-style:none;margin:10px 0 0;padding:0}' +
      '.gl-arlc-u li{display:flex;gap:9px;padding:8px 0;border-top:1px solid #f1f5f9}' +
      '.gl-arlc-i{flex-shrink:0;width:20px;height:20px;border-radius:6px;font-size:11px;' +
        'font-weight:800;display:flex;align-items:center;justify-content:center;' +
        'background:#f1f5f9;color:#94a3b8}' +
      '.gl-arlc-i.ok{background:#ECFDF5;color:#047857}' +
      '.gl-arlc-i.broken{background:#FEF2F2;color:#B91C1C}' +
      '.gl-arlc-x{min-width:0;flex:1}' +
      '.gl-arlc-x b{display:block;color:#334155;font-size:12.5px;font-weight:600;' +
        'overflow:hidden;text-overflow:ellipsis;white-space:nowrap}' +
      '.gl-arlc-x i{font-style:normal;color:#94a3b8;font-size:11.5px}' +
      '.gl-arlc-x i.bad{color:#B91C1C;font-weight:600}' +
      '.gl-arlc-n{margin-top:9px;font-size:11.5px;color:#94a3b8}' +
      'body.gl-ar-dark .gl-arlc{background:#111C33;border-color:#1e2d4d;color:#94a3b8}' +
      'body.gl-ar-dark .gl-arlc-b span,body.gl-ar-dark .gl-arlc-x b{color:#e2e8f0}' +
      'body.gl-ar-dark .gl-arlc-u li{border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-arlc-go{background:#0B1220}' +
      'body.gl-ar-dark .gl-arlc-i{background:#0B1220}';
    var s = document.createElement('style');
    s.id = 'gl-arlc-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  function head(box, label, busy) {
    var b = box.querySelector('.gl-arlc-b');
    if (!b) return;
    b.querySelector('span').textContent = label;
    var go = b.querySelector('.gl-arlc-go');
    go.disabled = !!busy;
    go.textContent = busy ? 'Pr\u00fcft\u2026' : 'Links pr\u00fcfen';
  }

  function render(box, r) {
    var items = r.items || [];
    var broken = parseInt(r.broken, 10) || 0;

    head(box, broken > 0
      ? (broken === 1 ? '1 Link funktioniert nicht' : broken + ' Links funktionieren nicht')
      : 'Alle gepr\u00fcften Links erreichbar', false);

    var li = items.map(function (i) {
      var st = i.status === 'ok' ? 'ok' : (i.status === 'broken' ? 'broken' : '');
      var mark = st === 'ok' ? '\u2713' : (st === 'broken' ? '\u2715' : '?');
      return '<li><span class="gl-arlc-i ' + st + '">' + mark + '</span>' +
        '<span class="gl-arlc-x"><b>' + esc(i.label) + '</b>' +
        '<i class="' + (st === 'broken' ? 'bad' : '') + '">' + esc(i.hint) + '</i></span></li>';
    }).join('');

    var note = '';
    if (r.truncated) {
      note = '<div class="gl-arlc-n">Gepr\u00fcft wurden die ersten ' + (r.checked || 0) +
        ' von ' + (r.total || 0) + ' Links.</div>';
    }

    var old = box.querySelector('.gl-arlc-u');
    if (old) old.remove();
    var oldN = box.querySelector('.gl-arlc-n');
    if (oldN) oldN.remove();

    box.insertAdjacentHTML('beforeend',
      (li ? '<ul class="gl-arlc-u">' + li + '</ul>' : '') + note);
  }

  /**
   * Text plus Button-Adresse. Der Button ist der wichtigste Link der Mail
   * und steht in einem eigenen Feld — ohne diesen Anhang bliebe genau er
   * ungeprueft.
   */
  function payload(set) {
    var html = val(set.body) || '';
    var cta = String(val(set.url)).trim();
    if (cta && /^https?:\/\//i.test(cta) && html.indexOf(cta) === -1) {
      html += '<p><a href="' + esc(cta) + '">Button</a></p>';
    }
    return html;
  }

  async function run(set, box) {
    var html = payload(set);
    if (!html.trim()) { head(box, 'Kein Text zum Pr\u00fcfen', false); return; }

    head(box, 'Wird gepr\u00fcft\u2026', true);

    var res = null;
    try {
      res = await API.post('/member/mail/linkcheck', { body_html: html });
    } catch (e) { res = null; }

    if (!box.isConnected) return;

    if (!res) {
      head(box, 'Pr\u00fcfung gerade nicht m\u00f6glich', false);
      return;
    }
    if (!res.checked) {
      head(box, 'Keine Links in dieser Mail', false);
      var u = box.querySelector('.gl-arlc-u');
      if (u) u.remove();
      return;
    }
    render(box, res);
  }

  function attach(set) {
    var el = document.getElementById(set.body);
    if (!el || el.getAttribute('data-gllc') === '1') return;
    el.setAttribute('data-gllc', '1');
    styles();

    var box = document.createElement('div');
    box.className = 'gl-arlc';
    box.innerHTML = '<div class="gl-arlc-b"><span>Links dieser Mail</span>' +
      '<button type="button" class="gl-arlc-go">Links pr\u00fcfen</button></div>';

    // Klicks im Kasten duerfen die Blaetter nicht schliessen.
    box.addEventListener('click', function (e) { e.stopPropagation(); });
    box.querySelector('.gl-arlc-go').addEventListener('click', function () {
      run(set, box);
    });

    // Hinter die Spam-Ampel, falls die schon da ist — sonst direkt hinter
    // das Textfeld. Beide Blaetter laufen im selben Intervall, die
    // Reihenfolge ist deshalb nicht garantiert.
    var amp = el.nextElementSibling;
    if (amp && amp.classList && amp.classList.contains('gl-arsp')) {
      amp.insertAdjacentElement('afterend', box);
    } else {
      el.insertAdjacentElement('afterend', box);
    }
  }

  setInterval(function () {
    for (var i = 0; i < SETS.length; i++) attach(SETS[i]);
  }, 800);
})();
