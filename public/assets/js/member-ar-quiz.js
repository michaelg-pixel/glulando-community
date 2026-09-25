/**
 * member-ar-quiz.js v1.2 (25.09.2026)
 *
 * v1.2: Antworten als Liste oder 2er-Raster, Preisbild (Upload ueber
 *       POST /upload/image), Warenwert, Auszahlungsart (Sachpreis /
 *       Ueberweisung / Gutschein), Newsletter-Thema fuer den Einwilligungs-
 *       text. Alle Vorlagen haben 4 Antworten je Frage (passt ins Raster).
 *
 * v1.1: Karte "Landingpage & Rechtliches": Kurz-URL (/q/{slug}),
 *       Gewinnspiel verknuepfen, Veranstalter, Impressum, Datenschutz.
 *       Vorschau oeffnet die Kurz-URL, sobald sie gespeichert ist.
 *
 * Bereich "Quiz": je Anmeldeformular ein Schritt-fuer-Schritt-Quiz.
 * Backend: GET/POST /member/autoresponder/forms/{id}/quiz (MemberArQuizController).
 *
 * VORLAGEN fuer vier Nischen — Meta-konform formuliert: keine Frage
 * unterstellt ein persoenliches Merkmal ("Bist du uebergewichtig?"),
 * sondern fragt nach Zielen und Vorlieben. Genau das prueft Meta auch
 * auf der Zielseite einer Anzeige.
 *
 * EINGABEN OHNE NEUZEICHNEN: Tippen aendert nur den Zustand. Neu gezeichnet
 * wird nur bei Strukturaenderungen (Frage/Antwort hinzu, Thema, Vorlage) —
 * sonst verloere das Feld bei jedem Buchstaben den Fokus.
 *
 * Kein MutationObserver — setInterval mit Waechter.
 */
(function () {
  'use strict';

  var PATH = '/autoresponder/quiz';
  var FORMS_PATH = '/autoresponder/formulare';
  var FLOWS_PATH = '/autoresponder/kampagnen';
  var API_FORMS = '/member/autoresponder/forms';

  var _forms = [], _fid = 0, _form = null, _quiz = null, _themes = [], _stats = {};
  var _limits = { questions: 6, answers: 6 };
  var _raffles = [], _base = '/q/', _savedSlug = '';
  var _busy = false, _root = null, _dirty = false;

  // ── Vorlagen ───────────────────────────────────────────────────
  function a(emoji, text, tag) { return { emoji: emoji, text: text, tag: tag }; }
  var TPL = {
    abnehmen: {
      theme: 'abnehmen', layout: 'grid',
      intro: { title: 'Welcher Abnehm-Typ bist du?', text: '3 kurze Fragen \u2013 danach nimmst du automatisch am Gewinnspiel teil.', button: 'Quiz starten' },
      questions: [
        { text: 'Was ist dein Ziel?', answers: [
          a('\uD83C\uDFAF', 'Ein paar Kilo weniger', 'abn-ziel-wenig'), a('\uD83D\uDCAA', 'Deutlich abnehmen', 'abn-ziel-viel'),
          a('\u2696\uFE0F', 'Gewicht halten', 'abn-ziel-halten'), a('\uD83C\uDF3F', 'Mich fitter und wohler fühlen', 'abn-ziel-wohl')] },
        { text: 'Was hat dich bisher am meisten gebremst?', answers: [
          a('\uD83C\uDF6B', 'Heißhunger', 'abn-hindernis-hunger'), a('\u23F0', 'Zu wenig Zeit', 'abn-hindernis-zeit'),
          a('\uD83D\uDD0B', 'Motivation', 'abn-hindernis-motivation'), a('\uD83E\uDD2F', 'Zu viele widersprüchliche Tipps', 'abn-hindernis-info')] },
        { text: 'Wie möchtest du vorgehen?', answers: [
          a('\uD83E\uDD57', 'Ernährung umstellen', 'abn-weg-ernaehrung'), a('\uD83D\uDEB6', 'Mehr Bewegung', 'abn-weg-bewegung'),
          a('\u2728', 'Beides kombinieren', 'abn-weg-beides'), a('\uD83E\uDD1D', 'Mit Begleitung', 'abn-weg-begleitung')] }
      ],
      final: { title: 'Dein Ergebnis ist fertig!', text: 'Wohin dürfen wir es dir schicken? Damit bist du auch beim Gewinnspiel dabei.' }
    },
    fitness: {
      theme: 'fitness', layout: 'grid',
      intro: { title: 'Finde dein perfektes Training', text: '3 Fragen, 30 Sekunden \u2013 und du bist im Gewinnspiel.', button: 'Jetzt starten' },
      questions: [
        { text: 'Was willst du erreichen?', answers: [
          a('\uD83D\uDCAA', 'Muskeln aufbauen', 'fit-ziel-muskel'), a('\uD83C\uDFC3', 'Ausdauer steigern', 'fit-ziel-ausdauer'),
          a('\uD83E\uDDD8', 'Beweglicher werden', 'fit-ziel-mobil'), a('\u26A1', 'Allgemein fitter sein', 'fit-ziel-allround')] },
        { text: 'Wo trainierst du am liebsten?', answers: [
          a('\uD83C\uDFE0', 'Zuhause', 'fit-ort-home'), a('\uD83C\uDFCB\uFE0F', 'Im Studio', 'fit-ort-studio'),
          a('\uD83C\uDF33', 'Draußen', 'fit-ort-outdoor'), a('\uD83C\uDD95', 'Ich fange gerade erst an', 'fit-ort-neu')] },
        { text: 'Wie viel Zeit hast du pro Woche?', answers: [
          a('\u23F1\uFE0F', 'Unter 1 Stunde', 'fit-zeit-1'), a('\uD83D\uDD52', '1 bis 3 Stunden', 'fit-zeit-3'),
          a('\uD83D\uDD58', '3 bis 5 Stunden', 'fit-zeit-5'), a('\uD83D\uDD25', 'Mehr als 5 Stunden', 'fit-zeit-mehr')] }
      ],
      final: { title: 'Dein Trainingsprofil steht!', text: 'Wohin sollen wir es schicken? Damit nimmst du auch am Gewinnspiel teil.' }
    },
    esoterik: {
      theme: 'esoterik', layout: 'grid',
      intro: { title: 'Was sagt deine innere Stimme?', text: '3 Fragen \u2013 danach bist du automatisch im Gewinnspiel.', button: 'Reise beginnen' },
      questions: [
        { text: 'Was zieht dich am meisten an?', answers: [
          a('\uD83C\uDCCF', 'Tarot und Karten', 'eso-thema-tarot'), a('\u2728', 'Astrologie', 'eso-thema-astro'),
          a('\uD83E\uDDD8', 'Meditation und Achtsamkeit', 'eso-thema-meditation'), a('\uD83D\uDD2E', 'Energiearbeit', 'eso-thema-energie')] },
        { text: 'Wie lange beschäftigst du dich schon damit?', answers: [
          a('\uD83C\uDF31', 'Ich bin ganz neu dabei', 'eso-level-neu'), a('\uD83C\uDF3F', 'Seit einiger Zeit', 'eso-level-mittel'),
          a('\uD83C\uDF33', 'Schon viele Jahre', 'eso-level-erfahren'), a('\uD83D\uDD0D', 'Ich bin einfach neugierig', 'eso-level-neugierig')] },
        { text: 'Was wünschst du dir gerade am meisten?', answers: [
          a('\uD83D\uDCA1', 'Klarheit', 'eso-wunsch-klarheit'), a('\uD83C\uDF0A', 'Innere Ruhe', 'eso-wunsch-ruhe'),
          a('\uD83E\uDDED', 'Orientierung', 'eso-wunsch-orientierung'), a('\uD83C\uDF1F', 'Inspiration', 'eso-wunsch-inspiration')] }
      ],
      final: { title: 'Deine Botschaft wartet auf dich', text: 'Wohin dürfen wir sie senden? Damit bist du auch beim Gewinnspiel dabei.' }
    },
    persoenlichkeit: {
      theme: 'persoenlichkeit', layout: 'grid',
      intro: { title: 'Wo liegt dein größtes Potenzial?', text: '3 kurze Fragen \u2013 danach nimmst du am Gewinnspiel teil.', button: 'Test starten' },
      questions: [
        { text: 'Welcher Bereich ist dir gerade am wichtigsten?', answers: [
          a('\uD83E\uDD81', 'Selbstvertrauen', 'pe-bereich-selbstvertrauen'), a('\uD83D\uDCC5', 'Gewohnheiten und Disziplin', 'pe-bereich-gewohnheiten'),
          a('\uD83D\uDCAC', 'Beziehungen und Kommunikation', 'pe-bereich-beziehung'), a('\uD83D\uDE80', 'Beruf und Ziele', 'pe-bereich-beruf')] },
        { text: 'Wie lernst du am liebsten?', answers: [
          a('\uD83C\uDFAC', 'Mit Videos', 'pe-lernen-video'), a('\uD83D\uDCD6', 'Durch Lesen', 'pe-lernen-lesen'),
          a('\uD83D\uDC65', 'Im Austausch mit anderen', 'pe-lernen-gruppe'), a('\u270D\uFE0F', 'Mit Übungen', 'pe-lernen-uebung')] },
        { text: 'Wann möchtest du loslegen?', answers: [
          a('\u26A1', 'Sofort', 'pe-start-sofort'), a('\uD83D\uDCC6', 'In den nächsten Wochen', 'pe-start-bald'),
          a('\uD83D\uDD0D', 'Erst mal informieren', 'pe-start-info'), a('\u23F3', 'Wenn der Zeitpunkt passt', 'pe-start-spaeter')] }
      ],
      final: { title: 'Deine Auswertung ist bereit', text: 'Wohin dürfen wir sie schicken? Damit bist du auch beim Gewinnspiel dabei.' }
    }
  };

  function G() { return window.GLAutoresponder || {}; }
  function esc(s) {
    var g = G();
    if (g.esc) return g.esc(s);
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }
  function toast(kind, msg) {
    if (typeof Toast === 'undefined' || !msg) return;
    if (kind === 'error') { if (Toast.error) Toast.error(msg); } else if (Toast.success) Toast.success(msg);
  }
  function clone(o) { return JSON.parse(JSON.stringify(o)); }

  function empty() {
    return { enabled: false, theme: 'neutral', layout: 'list', prize: { image: '', value: 0, mode: 'item' },
      intro: { title: '', text: '', button: '', image: '' },
      questions: [{ text: '', answers: [{ emoji: '', text: '', tag: '' }, { emoji: '', text: '', tag: '' }] }],
      final: { title: '', text: '' }, slug: '',
      legal: { raffle_id: 0, organizer: '', address: '', email: '', impressum_url: '', privacy_url: '', topic: '' } };
  }

  // ── Styles ─────────────────────────────────────────────────────
  function styles() {
    if (document.getElementById('gl-qz-styles')) return;
    var css =
      '.gl-qz-wrap{max-width:720px;margin:0 auto;padding:16px}' +
      '.gl-qz-h1{font-size:19px;font-weight:700;margin:0 0 4px;color:var(--text,#1e293b)}' +
      '.gl-qz-lead{font-size:13px;line-height:1.6;color:var(--text-muted,#64748b);margin:0 0 14px}' +
      '.gl-qz-card{background:var(--card-bg,#fff);border:1px solid var(--border,#e5e7eb);border-radius:12px;padding:14px;margin-bottom:12px}' +
      '.gl-qz-lbl{display:block;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;' +
        'color:var(--text-muted,#94a3b8);margin:12px 0 6px}.gl-qz-lbl:first-child{margin-top:0}' +
      '.gl-qz-in,.gl-qz-sel{width:100%;box-sizing:border-box;padding:11px 12px;font-size:16px;font-family:inherit;' +
        'border:1px solid var(--border,#e2e8f0);border-radius:10px;background:var(--card-bg,#fff);color:var(--text,#0f172a)}' +
      '.gl-qz-row{display:flex;gap:8px;align-items:center;margin-top:8px}' +
      '.gl-qz-row .em{width:54px;flex:0 0 54px;text-align:center}.gl-qz-row .tx{flex:2;min-width:0}.gl-qz-row .tg{flex:1.3;min-width:0}' +
      '.gl-qz-x{flex:0 0 36px;height:40px;border:1px solid var(--border,#e2e8f0);border-radius:9px;background:transparent;' +
        'color:#DC2626;cursor:pointer;font-size:16px}' +
      '.gl-qz-b{border:1px solid var(--border,#e2e8f0);border-radius:9px;padding:10px 14px;font-size:13px;font-weight:700;' +
        'cursor:pointer;font-family:inherit;background:transparent;color:var(--text-muted,#475569)}' +
      '.gl-qz-b.pri{background:#0891B2;border-color:#0891B2;color:#fff}.gl-qz-b:disabled{opacity:.5;cursor:default}' +
      '.gl-qz-acts{display:flex;gap:8px;flex-wrap:wrap;margin-top:12px}' +
      '.gl-qz-themes{display:grid;grid-template-columns:repeat(auto-fill,minmax(118px,1fr));gap:8px}' +
      '.gl-qz-th{border:2px solid transparent;border-radius:12px;padding:0;cursor:pointer;overflow:hidden;background:none;font-family:inherit;text-align:left}' +
      '.gl-qz-th.on{border-color:#0891B2}' +
      '.gl-qz-th i{display:block;height:46px}.gl-qz-th b{display:block;font-size:12px;padding:6px 8px;color:var(--text,#0f172a);background:var(--card-bg,#fff)}' +
      '.gl-qz-tpl{display:flex;gap:8px;flex-wrap:wrap}' +
      '.gl-qz-q{border:1px solid var(--border,#e5e7eb);border-radius:11px;padding:12px;margin-top:10px}' +
      '.gl-qz-qh{display:flex;align-items:center;gap:8px;font-size:12px;font-weight:700;color:var(--text-muted,#64748b)}' +
      '.gl-qz-qh span{flex:1}' +
      '.gl-qz-st{font-size:11px;color:var(--text-muted,#94a3b8);flex:0 0 auto;min-width:52px;text-align:right}' +
      '.gl-qz-tog{display:flex;align-items:center;gap:10px;font-size:14px;font-weight:600;color:var(--text,#0f172a)}' +
      '.gl-qz-tog input{width:20px;height:20px}' +
      '.gl-qz-note{font-size:11.5px;line-height:1.55;color:var(--text-muted,#94a3b8);margin-top:6px}' +
      '.gl-qz-empty{padding:26px 14px;text-align:center;font-size:13.5px;line-height:1.6;color:var(--text-muted,#94a3b8)}' +
      '@media(max-width:560px){.gl-qz-row{flex-wrap:wrap}.gl-qz-row .tx{flex:1 1 calc(100% - 110px)}.gl-qz-row .tg{flex:1 1 100%;order:3}}' +
      'body.gl-ar-dark .gl-qz-h1{color:#f1f5f9}' +
      'body.gl-ar-dark .gl-qz-card,body.gl-ar-dark .gl-qz-th b{background:#111C33;border-color:#1e2d4d;color:#e2e8f0}' +
      'body.gl-ar-dark .gl-qz-in,body.gl-ar-dark .gl-qz-sel{background:#0B1220;border-color:#1e2d4d;color:#e2e8f0}' +
      'body.gl-ar-dark .gl-qz-q{border-color:#1e2d4d}body.gl-ar-dark .gl-qz-tog{color:#e2e8f0}' +
      'body.gl-ar-dark .gl-qz-b{border-color:#1e2d4d;color:#cbd5e1}body.gl-ar-dark .gl-qz-b.pri{color:#fff}';
    var s = document.createElement('style');
    s.id = 'gl-qz-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  // ── Ansicht ────────────────────────────────────────────────────
  function inp(path, val, ph, max, cls) {
    return '<input class="gl-qz-in' + (cls ? ' ' + cls : '') + '" data-p="' + path + '" maxlength="' + max +
      '" placeholder="' + esc(ph) + '" value="' + esc(val || '') + '">';
  }

  function stat(qi, ai) {
    var q = 'q' + (qi + 1), s = _stats[q];
    if (!s) return '';
    var sum = 0, k;
    for (k in s) sum += s[k];
    var n = s['a' + (ai + 1)] || 0;
    return '<span class="gl-qz-st">' + n + (sum ? ' \u00b7 ' + Math.round(n / sum * 100) + '%' : '') + '</span>';
  }

  function questionView(q, qi) {
    var rows = q.answers.map(function (an, ai) {
      return '<div class="gl-qz-row">' +
        inp('q.' + qi + '.a.' + ai + '.emoji', an.emoji, '\uD83D\uDE00', 8, 'em') +
        inp('q.' + qi + '.a.' + ai + '.text', an.text, 'Antwort ' + (ai + 1), 80, 'tx') +
        '<input class="gl-qz-in tg" list="gl-qz-tags" data-p="q.' + qi + '.a.' + ai + '.tag" maxlength="60" ' +
          'placeholder="Tag (optional)" value="' + esc(an.tag || '') + '">' +
        stat(qi, ai) +
        (q.answers.length > 2 ? '<button type="button" class="gl-qz-x" data-da="' + qi + '.' + ai + '" aria-label="Antwort entfernen">\u00d7</button>' : '') +
      '</div>';
    }).join('');
    return '<div class="gl-qz-q"><div class="gl-qz-qh"><span>FRAGE ' + (qi + 1) + '</span>' +
      (_quiz.questions.length > 1 ? '<button type="button" class="gl-qz-b" data-dq="' + qi + '">Frage entfernen</button>' : '') +
      '</div>' + inp('q.' + qi + '.text', q.text, 'Deine Frage', 160) + rows +
      (q.answers.length < _limits.answers
        ? '<div class="gl-qz-acts"><button type="button" class="gl-qz-b" data-aa="' + qi + '">+ Antwort</button></div>' : '') +
      '</div>';
  }

  function editorView() {
    if (!_quiz) return '';
    var themes = _themes.map(function (t) {
      return '<button type="button" class="gl-qz-th' + (_quiz.theme === t.key ? ' on' : '') + '" data-th="' + esc(t.key) + '">' +
        '<i style="background:' + esc(t.bg) + ';box-shadow:inset -28px 0 0 ' + esc(t.accent) + '"></i><b>' + esc(t.label) + '</b></button>';
    }).join('');
    var live = _form && _form.status === 'live';

    return '<div class="gl-qz-card">' +
        '<label class="gl-qz-tog"><input type="checkbox" data-p="enabled"' + (_quiz.enabled ? ' checked' : '') + '> ' +
          'Quiz f\u00fcr dieses Formular aktivieren</label>' +
        '<div class="gl-qz-note">Aktiv zeigt das Formular zuerst die Fragen und fragt die E-Mail erst am Schluss ab. ' +
          'Jede Antwort kann einen Tag setzen \u2014 damit verzweigst du sp\u00e4ter in Kampagnen.</div>' +
      '</div>' +
      '<div class="gl-qz-card"><label class="gl-qz-lbl">Vorlage laden</label><div class="gl-qz-tpl">' +
        '<button type="button" class="gl-qz-b" data-tpl="abnehmen">Abnehmen</button>' +
        '<button type="button" class="gl-qz-b" data-tpl="fitness">Fitness</button>' +
        '<button type="button" class="gl-qz-b" data-tpl="esoterik">Spiritualit\u00e4t</button>' +
        '<button type="button" class="gl-qz-b" data-tpl="persoenlichkeit">Pers\u00f6nlichkeit</button></div>' +
        '<div class="gl-qz-note">Ersetzt Fragen und Texte. Die Formulierungen fragen nach Zielen, nicht nach ' +
          'pers\u00f6nlichen Merkmalen \u2014 so bleibt die Seite Meta-konform.</div></div>' +
      '<div class="gl-qz-card"><label class="gl-qz-lbl">Design</label><div class="gl-qz-themes">' + themes + '</div>' +
        '<label class="gl-qz-lbl">Antworten</label><div class="gl-qz-tpl">' +
          '<button type="button" class="gl-qz-b' + (_quiz.layout !== 'grid' ? ' pri' : '') + '" data-lay="list">Liste</button>' +
          '<button type="button" class="gl-qz-b' + (_quiz.layout === 'grid' ? ' pri' : '') + '" data-lay="grid">2er-Raster (Kacheln)</button></div>' +
        '<div class="gl-qz-note">Raster: quadratische Kacheln, ideal mit 4 Antworten und Emoji. Bei ungerader Anzahl ' +
          'geht die letzte Kachel \u00fcber die volle Breite.</div></div>' +
      '<div class="gl-qz-card"><label class="gl-qz-lbl">Startseite</label>' +
        inp('intro.title', _quiz.intro.title, '\u00dcberschrift', 120) +
        '<label class="gl-qz-lbl">Text</label>' + inp('intro.text', _quiz.intro.text, 'Kurzer Einleitungstext', 300) +
        '<label class="gl-qz-lbl">Knopf</label>' + inp('intro.button', _quiz.intro.button, 'Los geht\'s', 40) +
        '<label class="gl-qz-lbl">Bild (https, optional)</label>' + inp('intro.image', _quiz.intro.image, 'https://\u2026', 500) +
      '</div>' +
      '<div class="gl-qz-card"><label class="gl-qz-lbl">Fragen</label>' +
        _quiz.questions.map(questionView).join('') +
        (_quiz.questions.length < _limits.questions
          ? '<div class="gl-qz-acts"><button type="button" class="gl-qz-b" data-aq="1">+ Frage</button></div>' : '') +
        '<div class="gl-qz-note">Empfehlung: 3 Fragen mit 3\u20134 Antworten. Jede weitere Frage kostet ' +
          'erfahrungsgem\u00e4\u00df ein paar Prozent Abschl\u00fcsse.</div>' +
      '</div>' +
      legalView() +
      '<div class="gl-qz-card"><label class="gl-qz-lbl">Abschluss (vor der E-Mail-Abfrage)</label>' +
        inp('final.title', _quiz.final.title, 'Fast geschafft!', 120) +
        '<label class="gl-qz-lbl">Text</label>' + inp('final.text', _quiz.final.text, 'Wohin d\u00fcrfen wir dein Ergebnis schicken?', 300) +
      '</div>' +
      '<div class="gl-qz-acts" style="position:sticky;bottom:10px">' +
        '<button type="button" class="gl-qz-b pri" id="gl-qz-save" style="flex:1">Speichern</button>' +
        '<button type="button" class="gl-qz-b" id="gl-qz-prev"' + (live ? '' : ' disabled title="Formular ist noch Entwurf"') + '>Vorschau</button>' +
      '</div>' +
      (live ? '' : '<div class="gl-qz-note">Die Vorschau funktioniert, sobald das Formular auf \u201elive\u201c steht.</div>');
  }

  function prizeView() {
    var pz = _quiz.prize;
    var modes = [['item', 'Sachpreis wird verschickt'], ['cash', 'Auszahlung per \u00dcberweisung'], ['voucher', 'Gutschein per E-Mail']];
    return '<label class="gl-qz-lbl">Preisbild</label>' +
      (pz.image ? '<img src="' + esc(pz.image) + '" alt="" style="display:block;width:120px;height:120px;object-fit:contain;' +
        'background:#fff;border-radius:12px;border:1px solid var(--border,#e2e8f0);margin:0 0 8px">' : '') +
      '<div class="gl-qz-tpl"><button type="button" class="gl-qz-b" id="gl-qz-up">' + (pz.image ? 'Bild ersetzen' : 'Bild hochladen') + '</button>' +
        (pz.image ? '<button type="button" class="gl-qz-b" data-noimg="1">Entfernen</button>' : '') +
        '<input type="file" id="gl-qz-file" accept="image/*" style="display:none"></div>' +
      '<div class="gl-qz-note">Nur eigene oder lizenzierte Bilder \u2014 Herstellerfotos sind meist urheberrechtlich gesch\u00fctzt.</div>' +
      '<label class="gl-qz-lbl">Wert in Euro</label>' +
      '<input class="gl-qz-in" data-p="prize.value" type="number" inputmode="numeric" min="0" max="100000" step="1" value="' +
        (pz.value ? +pz.value : '') + '" placeholder="199">' +
      '<label class="gl-qz-lbl">Wie bekommt der Gewinner den Preis?</label>' +
      '<select class="gl-qz-sel" data-p="prize.mode">' + modes.map(function (m) {
        return '<option value="' + m[0] + '"' + (pz.mode === m[0] ? ' selected' : '') + '>' + m[1] + '</option>'; }).join('') + '</select>' +
      '<div class="gl-qz-note">Steht so auf der Seite und in den Teilnahmebedingungen. Einen Sachpreis zeigen und ' +
        'stillschweigend Geld \u00fcberweisen w\u00e4re irref\u00fchrend.</div>';
  }

  var MAXUP = 5 * 1024 * 1024;
  async function upload(f, btn) {
    if (!/^image\//i.test(f.type)) { toast('error', 'Nur Bilddateien.'); return; }
    if (f.size > MAXUP) { toast('error', 'Bild zu gro\u00df (max. 5 MB).'); return; }
    var base = (typeof API !== 'undefined' && API.base) ? API.base : '/api/v1';
    if (btn) { btn.disabled = true; btn.textContent = 'L\u00e4dt hoch\u2026'; }
    try {
      var fd = new FormData();
      fd.append('file', f);
      fd.append('type', 'image');
      var h = {};
      if (typeof State !== 'undefined' && State.token) h['Authorization'] = 'Bearer ' + State.token;
      var r = await fetch(base + '/upload/image', { method: 'POST', headers: h, body: fd });
      var d = {};
      try { d = await r.json(); } catch (x) { d = {}; }
      var url = (d && d.data && d.data.url) || (d && d.url) || '';
      if (r.ok && url) {
        if (url.charAt(0) === '/') url = location.origin + url;
        _quiz.prize.image = url; _dirty = true; paint();
        toast('success', 'Bild hochgeladen \u2014 jetzt speichern.');
        return;
      }
      toast('error', (d && d.message) || 'Upload fehlgeschlagen.');
    } catch (e) {
      toast('error', 'Netzwerkfehler beim Upload.');
    }
    if (btn) { btn.disabled = false; btn.textContent = 'Bild hochladen'; }
  }

  function legalView() {
    var lg = _quiz.legal;
    var ro = '<option value="0">\u2013 kein Gewinnspiel \u2013</option>' + _raffles.map(function (r) {
      return '<option value="' + r.id + '"' + (+lg.raffle_id === r.id ? ' selected' : '') + '>' + esc(r.title) +
        (r.running ? '' : ' (beendet)') + '</option>';
    }).join('');
    var url = _savedSlug ? _base + _savedSlug : '';
    return '<div class="gl-qz-card"><label class="gl-qz-lbl">Landingpage (Kurz-URL f\u00fcr Anzeigen)</label>' +
        '<div class="gl-qz-row" style="margin-top:0"><span style="font-size:13px;color:#94a3b8;white-space:nowrap">' +
          esc(_base.replace(/^https?:\/\//, '')) + '</span>' + inp('slug', _quiz.slug, 'abnehmen-quiz', 60, 'tx') + '</div>' +
        (url ? '<div class="gl-qz-note">Live unter <a href="' + esc(url) + '" target="_blank" rel="noopener">' + esc(url) + '</a></div>'
             : '<div class="gl-qz-note">Nach dem Speichern ist die Seite unter dieser Adresse erreichbar.</div>') +
        '<label class="gl-qz-lbl">Impressum (Link)</label>' + inp('legal.impressum_url', lg.impressum_url, 'https://deine-seite.de/impressum', 500) +
        '<label class="gl-qz-lbl">Datenschutz (Link)</label>' + inp('legal.privacy_url', lg.privacy_url, 'https://deine-seite.de/datenschutz', 500) +
        '<div class="gl-qz-note">Pflicht f\u00fcr die Kurz-URL. Der Footer zeigt dazu den Meta-Hinweis.</div>' +
      '</div>' +
      '<div class="gl-qz-card"><label class="gl-qz-lbl">Gewinnspiel</label>' +
        '<select class="gl-qz-sel" data-p="legal.raffle_id">' + ro + '</select>' +
        '<div class="gl-qz-note">Teilnehmer bekommen automatisch den Tag des Gewinnspiels, solange es l\u00e4uft. ' +
          'Die Teilnahmebedingungen entstehen daraus unter <b>/teilnahme</b>.</div>' +
        (+lg.raffle_id ? prizeView() +
          '<label class="gl-qz-lbl">Veranstalter (Name oder Firma)</label>' + inp('legal.organizer', lg.organizer, 'Max Muster GmbH', 120) +
          '<label class="gl-qz-lbl">Anschrift</label><textarea class="gl-qz-in" data-p="legal.address" rows="3" maxlength="300" ' +
            'placeholder="Stra\u00dfe Nr.\nPLZ Ort">' + esc(lg.address) + '</textarea>' +
          '<label class="gl-qz-lbl">E-Mail f\u00fcr R\u00fcckfragen</label>' + inp('legal.email', lg.email, 'kontakt@deine-seite.de', 190) +
          '<label class="gl-qz-lbl">Worum geht es im Newsletter?</label>' + inp('legal.topic', lg.topic, 'Fitness-Tipps und passende Angebote', 160) +
          '<div class="gl-qz-note">Steht im Einwilligungstext. Nenne auch Angebote, wenn du welche verschickst \u2014 ' +
            'sonst deckt die Einwilligung sie nicht.</div>' +
          '<div class="gl-qz-note">Die Teilnahmebedingungen sind eine Vorlage \u2014 bitte einmal durchlesen, ' +
            'verantwortlich bleibt der Veranstalter.</div>' : '') +
      '</div>';
  }

  function paint() {
    if (!_root) return;
    var opts = '<option value="0">\u2013 Formular w\u00e4hlen \u2013</option>' + _forms.map(function (f) {
      return '<option value="' + f.id + '"' + (f.id === _fid ? ' selected' : '') + '>' + esc(f.name) +
        (f.status === 'live' ? '' : ' (Entwurf)') + '</option>';
    }).join('');
    _root.innerHTML = '<div class="gl-qz-wrap">' +
      '<h1 class="gl-qz-h1">Quiz</h1>' +
      '<p class="gl-qz-lead">Ein paar Fragen vor der Anmeldung: h\u00f6here Eintragsquote, und du wei\u00dft ' +
        'sofort, was jeden Kontakt interessiert.</p>' +
      '<div class="gl-qz-card"><label class="gl-qz-lbl">Formular</label><select class="gl-qz-sel" id="gl-qz-form">' + opts + '</select></div>' +
      (_fid ? editorView() : (_forms.length ? '' : '<div class="gl-qz-card"><div class="gl-qz-empty">Lege zuerst unter ' +
        '<b>Formulare</b> ein Anmeldeformular an.</div></div>')) +
      '<datalist id="gl-qz-tags"></datalist></div>';
    fillTags();
  }

  var _tagList = null;
  function fillTags() {
    var dl = document.getElementById('gl-qz-tags');
    if (!dl) return;
    if (_tagList) { dl.innerHTML = _tagList; return; }
    Promise.resolve(API.get('/member/autoresponder/tags/manage')).then(function (r) {
      _tagList = ((r && r.tags) || []).map(function (t) { return '<option value="' + esc(t.tag_key) + '">'; }).join('');
      var d2 = document.getElementById('gl-qz-tags');
      if (d2) d2.innerHTML = _tagList;
    }).catch(function () {});
  }

  // ── Zustand ────────────────────────────────────────────────────
  function setPath(p, v) {
    var s = p.split('.');
    if (s[0] === 'enabled') { _quiz.enabled = !!v; return; }
    if (s[0] === 'slug') { _quiz.slug = v; return; }
    if (s[0] === 'prize') { _quiz.prize[s[1]] = s[1] === 'value' ? (parseInt(v, 10) || 0) : v; return; }
    if (s[0] === 'legal') { _quiz.legal[s[1]] = s[1] === 'raffle_id' ? (parseInt(v, 10) || 0) : v; return; }
    if (s[0] === 'intro' || s[0] === 'final') { _quiz[s[0]][s[1]] = v; return; }
    if (s[0] === 'q') {
      var q = _quiz.questions[+s[1]];
      if (!q) return;
      if (s[2] === 'text') { q.text = v; return; }
      if (s[2] === 'a') { var an = q.answers[+s[3]]; if (an) an[s[4]] = v; }
    }
  }

  async function loadForm(id) {
    _fid = id; _quiz = null; _stats = {}; _dirty = false;
    if (!id) { paint(); return; }
    var r = null;
    try { r = await API.get(API_FORMS + '/' + id + '/quiz'); } catch (e) { r = null; }
    if (!r) { _fid = 0; paint(); return; }
    _form = r.form || null;
    _themes = r.themes || [];
    _stats = r.stats || {};
    _raffles = r.raffles || [];
    if (r.base) _base = r.base;
    if (r.limits) _limits = r.limits;
    _quiz = r.quiz ? toEditable(r.quiz) : empty();
    _savedSlug = _quiz.slug || '';
    paint();
  }

  /** Serverform -> Editor: fehlende Felder auffuellen. */
  function toEditable(q) {
    var e = empty();
    e.enabled = !!q.enabled;
    e.theme = q.theme || 'neutral';
    e.intro = Object.assign(e.intro, q.intro || {});
    e.final = Object.assign(e.final, q.final || {});
    e.slug = q.slug || '';
    e.layout = q.layout === 'grid' ? 'grid' : 'list';
    e.prize = Object.assign(e.prize, q.prize || {});
    e.legal = Object.assign(e.legal, q.legal || {});
    if (q.questions && q.questions.length) {
      e.questions = q.questions.map(function (x) {
        return { text: x.text, answers: (x.answers || []).map(function (y) {
          return { emoji: y.emoji || '', text: y.text || '', tag: y.tag || '' }; }) };
      });
    }
    return e;
  }

  async function save(btn) {
    if (_busy || !_fid) return;
    _busy = true;
    if (btn) { btn.disabled = true; btn.textContent = 'Speichert\u2026'; }
    var r = null;
    try { r = await API.post(API_FORMS + '/' + _fid + '/quiz', _quiz); } catch (e) { r = null; }
    _busy = false;
    if (btn) { btn.disabled = false; btn.textContent = 'Speichern'; }
    if (!r) return;
    _dirty = false;
    if (r.quiz) { _quiz = toEditable(r.quiz); _savedSlug = _quiz.slug || ''; paint(); }
    toast('success', 'Quiz gespeichert.');
  }

  function bind(root) {
    if (root.__glQzBound) return;
    root.__glQzBound = true;

    root.addEventListener('input', function (e) {
      var p = e.target && e.target.getAttribute && e.target.getAttribute('data-p');
      if (!p || !_quiz) return;
      setPath(p, e.target.type === 'checkbox' ? e.target.checked : e.target.value);
      _dirty = true;
    });

    root.addEventListener('change', function (e) {
      var dp = e.target && e.target.getAttribute && e.target.getAttribute('data-p');
      if (dp && _quiz && e.target.tagName === 'SELECT') {
        setPath(dp, e.target.value); _dirty = true;
        if (dp === 'legal.raffle_id') paint();
        return;
      }
      if (e.target && e.target.id === 'gl-qz-file') {
        var fl = e.target.files && e.target.files[0];
        if (fl) upload(fl, _root.querySelector('#gl-qz-up'));
        return;
      }
      if (e.target && e.target.id === 'gl-qz-form') {
        var id = parseInt(e.target.value, 10) || 0;
        if (_dirty && !confirm('Ungespeicherte \u00c4nderungen verwerfen?')) { e.target.value = String(_fid); return; }
        loadForm(id);
      }
    });

    root.addEventListener('click', function (e) {
      var b = e.target && e.target.closest ? e.target.closest('button') : null;
      if (!b || b.disabled || !_quiz) return;
      var v;
      if (b.id === 'gl-qz-save') { save(b); return; }
      if (b.id === 'gl-qz-prev') {
        window.open(_savedSlug ? _base + _savedSlug : '/api/v1/ar/form/' + _fid, '_blank', 'noopener'); return;
      }
      if ((v = b.getAttribute('data-th'))) { _quiz.theme = v; _dirty = true; paint(); return; }
      if ((v = b.getAttribute('data-lay'))) { _quiz.layout = v === 'grid' ? 'grid' : 'list'; _dirty = true; paint(); return; }
      if (b.id === 'gl-qz-up') { var fi = _root.querySelector('#gl-qz-file'); if (fi) { fi.value = ''; fi.click(); } return; }
      if (b.getAttribute('data-noimg')) { _quiz.prize.image = ''; _dirty = true; paint(); return; }
      if ((v = b.getAttribute('data-tpl'))) {
        if (!TPL[v]) return;
        var t = clone(TPL[v]);
        _quiz.theme = t.theme; _quiz.layout = t.layout || 'list'; _quiz.intro = Object.assign({ image: _quiz.intro.image || '' }, t.intro);
        _quiz.questions = t.questions; _quiz.final = t.final; _quiz.enabled = true;
        _dirty = true; paint(); return;
      }
      if (b.getAttribute('data-aq')) {
        _quiz.questions.push({ text: '', answers: [{ emoji: '', text: '', tag: '' }, { emoji: '', text: '', tag: '' }] });
        _dirty = true; paint(); return;
      }
      if ((v = b.getAttribute('data-dq'))) { _quiz.questions.splice(+v, 1); _dirty = true; paint(); return; }
      if ((v = b.getAttribute('data-aa'))) {
        _quiz.questions[+v].answers.push({ emoji: '', text: '', tag: '' }); _dirty = true; paint(); return;
      }
      if ((v = b.getAttribute('data-da'))) {
        var pr = v.split('.');
        _quiz.questions[+pr[0]].answers.splice(+pr[1], 1); _dirty = true; paint();
      }
    });
  }

  // ── Einstieg ───────────────────────────────────────────────────
  async function render(el) {
    if (!el) return;
    styles();
    _root = el;
    el.innerHTML = '<div class="gl-qz-wrap"><div class="skeleton" style="height:220px;border-radius:14px"></div></div>';
    var r = null;
    try { r = await API.get(API_FORMS); } catch (e) { r = null; }
    _forms = ((r && r.forms) || []).map(function (f) {
      return { id: parseInt(f.id, 10) || 0, name: f.name, status: f.status };
    });
    bind(el);
    var pre = parseInt((location.search.match(/[?&]form=(\d+)/) || [])[1] || '0', 10) || 0;
    if (!pre && _forms.length === 1) pre = _forms[0].id;
    if (pre) await loadForm(pre); else paint();
  }

  async function Page(_, el) {
    if (typeof Layout !== 'undefined' && Layout.setTitle) Layout.setTitle('Quiz');
    await render(el);
  }

  if (typeof Router !== 'undefined' && Router.add) Router.add(PATH, Page, { auth: true });

  // ── Menueeintrag: hinter "Formulare", sonst hinter "Kampagnen" ──
  var IC = '<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" ' +
    'stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/>' +
    '<path d="M9.5 9a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6V14"/><path d="M12 17.5h.01"/></svg>';
  function railSync() {
    var rail = document.getElementById('gl-ar-rail');
    if (!rail || rail.querySelector('[data-go="' + PATH + '"]')) return;
    var anchor = rail.querySelector('[data-go="' + FORMS_PATH + '"]') || rail.querySelector('[data-go="' + FLOWS_PATH + '"]');
    if (!anchor || !anchor.parentNode) return;
    var b = document.createElement('button');
    b.className = 'gl-arn-i';
    b.type = 'button';
    b.setAttribute('data-go', PATH);
    b.innerHTML = IC + '<span>Quiz</span>';
    anchor.parentNode.insertBefore(b, anchor.nextSibling);
    if (location.pathname === PATH) b.classList.add('on');
  }
  setInterval(railSync, 500);
  railSync();
})();
