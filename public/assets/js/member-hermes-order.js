/**
 * member-hermes-order.js v1.2 (22.11.2026)
 * v1.2: + Knopf "Interessen-Abfrage" (legt die Abfrage-Kampagne als Entwurf an).
 * v1.1 (22.11.2026)
 * v1.1: Entwurf laeuft als Hintergrund-Auftrag (gl-ar-ai-job.js): das Handy
 *       darf sich waehrend der Wartezeit sperren.
 *
 * AUFTRAG AN HERMES. Neben der Kugel im Autoresponder sitzt ein Knopf
 * "Auftrag". Dort schreibt man einen Link und optional einen Satz dazu,
 * z. B. "https://… — warm, eher kurz, fuer Einsteiger". Hermes baut daraus
 * eine komplette Kampagne als ENTWURF: erst Vorschau, dann ein Tipp auf
 * "Anlegen". Gesendet wird nichts — der Entwurf muss auf der Buehne
 * geprueft und aktiviert werden.
 *
 * WARUM KEIN EIGENES BACKEND: der KI-Funnel kann genau das schon
 * (/flows/ai/preview und /flows/ai). Ein zweiter Weg zur selben Kampagne
 * waere doppelte Pflege. Hermes ist hier nur der schnellere Zugang,
 * gebaut fuers Handy: ein Feld, grosse Knoepfe, Ergebnis in der Blase.
 *
 * OHNE LINK KEIN FUNNEL: die Mails entstehen aus dem Text der Angebots-
 * seite. Ohne Seite muesste die KI raten — dann sagt Hermes das offen,
 * statt etwas Ausgedachtes anzulegen.
 *
 * Der letzte Entwurf liegt im sessionStorage: sperrt sich das Handy waehrend
 * der Wartezeit nicht, aber wechselt man kurz die App, ist er noch da.
 *
 * ADDITIV: braucht GLHermes (Bubble). Fehlt es, passiert nichts.
 * Kein MutationObserver — Intervall mit Wachflagge.
 */
(function () {
  'use strict';

  var HOME = '/autoresponder';
  var FLOWS = '/autoresponder/kampagnen';
  var SS = 'gl_hz_order_v1';
  var busy = false;

  function onAr() {
    return location.pathname === HOME || location.pathname.indexOf(HOME + '/') === 0;
  }
  function esc(s) {
    var d = document.createElement('div');
    d.textContent = String(s == null ? '' : s);
    return d.innerHTML;
  }
  function nav(p) {
    if (typeof Router !== 'undefined' && Router.navigate) Router.navigate(p);
    else location.href = p;
  }
  function keep(v) {
    try { if (v) sessionStorage.setItem(SS, JSON.stringify(v)); else sessionStorage.removeItem(SS); }
    catch (e) { /* still */ }
  }
  function kept() {
    try { return JSON.parse(sessionStorage.getItem(SS) || 'null'); } catch (e) { return null; }
  }

  function styles() {
    if (document.getElementById('gl-hzo-css')) return;
    var s = document.createElement('style');
    s.id = 'gl-hzo-css';
    s.textContent =
      /* Links neben der Kugel (58-66px breit, 16px Rand), gleiche Hoehe. */
      '.gl-hzo-btn{position:fixed;right:92px;z-index:10800;min-height:42px;' +
        'bottom:calc(30px + env(safe-area-inset-bottom,0px));' +
        'padding:0 15px;border-radius:21px;border:0;background:#0E7490;color:#fff;' +
        'font-family:inherit;font-size:13px;font-weight:600;' +
        'box-shadow:0 6px 18px rgba(14,116,144,.35);cursor:pointer}' +
      '.gl-hzo-sheet{position:fixed;right:16px;z-index:10802;width:360px;' +
        'bottom:calc(90px + env(safe-area-inset-bottom,0px));' +
        'max-width:calc(100vw - 32px);max-height:calc(100vh - 120px);overflow:auto;' +
        'background:#fff;color:#1e293b;border-radius:16px;padding:16px;' +
        'box-shadow:0 18px 50px rgba(15,23,42,.25);font-size:13.5px;line-height:1.5}' +
      '.gl-hzo-sheet h4{margin:0 0 6px;font-size:14px}' +
      /* 16px: darunter zoomt iOS beim Fokus in das Feld. */
      '.gl-hzo-ta{width:100%;min-height:96px;font-family:inherit;font-size:16px;line-height:1.4;' +
        'border:1px solid #cbd5e1;' +
        'border-radius:10px;padding:10px 12px;box-sizing:border-box;resize:vertical}' +
      '.gl-hzo-row{display:flex;gap:8px;margin-top:10px}' +
      '.gl-hzo-row button{flex:1;min-height:44px;border-radius:10px;font-family:inherit;' +
        'font-size:13.5px;font-weight:600;' +
        'cursor:pointer;border:1px solid #cbd5e1;background:#f8fafc;color:#1e293b}' +
      '.gl-hzo-row .p{background:#0891B2;border-color:#0891B2;color:#fff}' +
      '.gl-hzo-row button:disabled{opacity:.55;cursor:default}' +
      '.gl-hzo-st{margin-top:10px;font-size:12.5px;color:#475569}' +
      '.gl-hzo-err{margin-top:10px;font-size:12.5px;color:#92400E;background:#FEF3C7;' +
        'border-radius:9px;padding:9px 11px}' +
      '.gl-hzo-sum ul{margin:6px 0 0;padding-left:18px}' +
      '.gl-hzo-hint{font-size:11.5px;opacity:.7;margin-top:6px}' +
      '.gl-hzo-lnk{display:block;width:100%;margin-top:12px;min-height:40px;background:none;border:0;' +
        'color:#0E7490;font-family:inherit;font-size:12.5px;font-weight:600;cursor:pointer;text-decoration:underline}' +
      '@media (max-width:600px){.gl-hzo-sheet{left:12px;right:12px;width:auto;max-width:none}}';
    document.head.appendChild(s);
  }

  /** Erste Adresse im Text ist die Seite, der Rest die Vorgabe. */
  function parse(text) {
    var m = String(text || '').match(/https?:\/\/[^\s<>"')]+/i);
    if (!m) return null;
    var url = m[0].replace(/[.,;:!?]+$/, '');
    var extra = text.replace(m[0], ' ').replace(/\s+/g, ' ').replace(/^[\s\-–—:,]+|[\s\-–—:,]+$/g, '');
    return { url: url, extra: extra.slice(0, 600) };
  }

  function sheet() { return document.getElementById('gl-hzo-sheet'); }
  function close() { var s = sheet(); if (s && !busy) s.remove(); }

  function form(note) {
    var s = sheet();
    if (!s) return;
    s.innerHTML =
      '<h4>Auftrag an Hermes</h4>' +
      '<div>Link zur Angebots- oder Freebie-Seite, gern mit einem Satz dazu.</div>' +
      '<textarea class="gl-hzo-ta" id="gl-hzo-in" placeholder="https://…  — z. B. eher kurz, für Einsteiger"></textarea>' +
      '<div class="gl-hzo-hint">Ich baue daraus einen Kampagnen-Entwurf. Versendet wird erst, wenn du ihn aktivierst.</div>' +
      (note ? '<div class="gl-hzo-err" role="alert">' + esc(note) + '</div>' : '') +
      '<div class="gl-hzo-row"><button type="button" id="gl-hzo-x">Schließen</button>' +
      '<button type="button" class="p" id="gl-hzo-go">Entwurf bauen</button></div>' +
      '<button type="button" class="gl-hzo-lnk" id="gl-hzo-int">Oder: Interessen-Abfrage als Entwurf anlegen</button>' +
      '<div id="gl-hzo-st"></div>';
    s.querySelector('#gl-hzo-x').onclick = close;
    s.querySelector('#gl-hzo-go').onclick = run;
    s.querySelector('#gl-hzo-int').onclick = interests;
  }

  /** Mail "Was interessiert dich?" als Entwurf. Gesendet wird nichts. */
  async function interests() {
    if (busy) return;
    busy = true;
    API.lastError = '';
    var r = null;
    try { r = await API.post('/member/autoresponder/flows/interests', {}); } catch (e) { r = null; }
    busy = false;
    var st = document.getElementById('gl-hzo-st');
    if (!r || !r.id) {
      if (st) st.innerHTML = '<div class="gl-hzo-err" role="alert">' + esc(API.lastError || 'Konnte nicht angelegt werden.') + '</div>';
      return;
    }
    close();
    var g = window.GLHermes;
    if (g && g.say) g.say('interests_' + r.id,
      'Die Interessen-Abfrage liegt als Entwurf bereit. Sie fragt, welches Thema jemand möchte, ' +
      'und setzt per Tipp das passende Tag. Gesendet wird erst, wenn du sie startest.',
      { label: 'Öffnen', fn: function () {
        if (window.GLArStage) window.GLArStage.open(r.id, function () {}); else nav(FLOWS);
      } });
  }

  async function run() {
    if (busy) return;
    var inp = document.getElementById('gl-hzo-in');
    var job = parse(inp ? inp.value : '');
    if (!job) { form('Ich brauche einen Link zur Seite, aus der die Mails entstehen sollen. Ohne Seite müsste ich raten.'); return; }

    busy = true;
    var go = document.getElementById('gl-hzo-go');
    if (go) { go.disabled = true; go.textContent = 'Arbeitet…'; }
    var st = document.getElementById('gl-hzo-st');
    if (st) st.innerHTML = '<div class="gl-hzo-st">Ich lese die Seite und schreibe die Mails — das dauert ein bis drei Minuten. Das Handy darf sich sperren, ich arbeite weiter.</div>';

    var r = window.GLArAiJob ? await window.GLArAiJob.draft(job.url, job.extra) : { error: 'Hintergrund-Auftrag nicht verfügbar.' };
    busy = false;

    if (!r || !r.draft) {
      form((r && r.error) || 'Der Entwurf konnte nicht erstellt werden.');
      var again = document.getElementById('gl-hzo-in');
      if (again) again.value = (job.url + ' ' + job.extra).trim();
      return;
    }
    var v = { url: r.url || job.url, draft: r.draft };
    keep(v);
    summary(v);
  }

  function count(d) {
    return (d.seq1 || []).length + (d.seq2 || []).length + (d.seq3 || []).length +
      (d.type === 'sale' && d.thanks && d.thanks.subject ? 1 : 0);
  }

  function summary(v) {
    var s = sheet();
    if (!s) return;
    var d = v.draft;
    var subj = (d.seq1 || []).slice(0, 3).map(function (m) { return '<li>' + esc(m.subject) + '</li>'; }).join('');
    s.innerHTML =
      '<h4>Entwurf: ' + esc(d.name) + '</h4>' +
      '<div class="gl-hzo-sum">' + (d.type === 'lead' ? 'Aufbau-Strecke (Freebie)' : 'Verkaufs-Strecke') +
      ' · ' + count(d) + ' Mails · Start nach bestätigter Anmeldung' +
      '<ul>' + subj + '</ul></div>' +
      '<div class="gl-hzo-hint">Wird als Entwurf angelegt. Danach alle Mails auf der Bühne prüfen und erst dann aktivieren.</div>' +
      '<div class="gl-hzo-row"><button type="button" id="gl-hzo-no">Verwerfen</button>' +
      '<button type="button" class="p" id="gl-hzo-ok">Anlegen</button></div>' +
      '<div id="gl-hzo-st"></div>';
    s.querySelector('#gl-hzo-no').onclick = function () { keep(null); form(''); };
    s.querySelector('#gl-hzo-ok').onclick = function () { create(v); };
  }

  async function create(v) {
    if (busy) return;
    busy = true;
    var ok = document.getElementById('gl-hzo-ok');
    if (ok) { ok.disabled = true; ok.textContent = 'Legt an…'; }
    API.lastError = '';
    var r = null;
    try {
      r = await API.post('/member/autoresponder/flows/ai',
        { url: v.url, start: 'start_doi', draft: v.draft, hour: 9 });
    } catch (e) { r = null; }
    busy = false;

    if (!r || !r.id) {
      if (ok) { ok.disabled = false; ok.textContent = 'Anlegen'; }
      var st = document.getElementById('gl-hzo-st');
      if (st) st.innerHTML = '<div class="gl-hzo-err" role="alert">' +
        esc(API.lastError || 'Die Kampagne konnte nicht angelegt werden.') + '</div>';
      return;
    }
    keep(null);
    close();
    var g = window.GLHermes;
    var text = 'Kampagne „' + (r.name || v.draft.name) + '“ ist als Entwurf angelegt. ' +
      'Prüf die Mails und aktiviere sie, wenn alles passt.' + (r.warn ? ' Hinweis: ' + r.warn : '');
    var act = { label: 'Öffnen', fn: function () {
      if (window.GLArStage) window.GLArStage.open(r.id, function () {});
      else nav(FLOWS);
    } };
    if (g && g.say) g.say('order_' + r.id, text, act);
  }

  function toggle() {
    if (sheet()) { close(); return; }
    styles();
    var s = document.createElement('div');
    s.className = 'gl-hzo-sheet';
    s.id = 'gl-hzo-sheet';
    s.setAttribute('role', 'dialog');
    s.setAttribute('aria-label', 'Auftrag an Hermes');
    document.body.appendChild(s);
    var v = kept();
    if (v && v.draft) summary(v); else form('');
    var inp = document.getElementById('gl-hzo-in');
    if (inp) inp.focus();
  }

  /** Waechter: Knopf nur im Autoresponder und nur, wenn die Kugel da ist. */
  function watch() {
    var b = document.getElementById('gl-hzo-btn');
    var show = onAr() && !!document.getElementById('gl-hz-dock');
    if (show && !b) {
      styles();
      b = document.createElement('button');
      b.id = 'gl-hzo-btn';
      b.type = 'button';
      b.className = 'gl-hzo-btn';
      b.textContent = '✎ Auftrag';
      b.setAttribute('aria-label', 'Hermes einen Auftrag geben');
      b.onclick = toggle;
      document.body.appendChild(b);
    } else if (!show && b) {
      b.remove();
      if (!busy) { var s = sheet(); if (s) s.remove(); }
    }
  }

  setInterval(watch, 1000);
})();
