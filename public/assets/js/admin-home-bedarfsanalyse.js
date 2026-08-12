/**
 * admin-home-bedarfsanalyse.js v1.0 (12.08.2026)
 * Rendert die Community-Bedarfsanalyse (CommunityInsightsService) als Karte
 * im Admin-Home-Chat — direkt unter den Live-Insights.
 *
 * Zeigt: Top-Themen, offene Fragen, Kaufsignale, Kurs-/Produktideen,
 * naechste Schritte. Button "Neu analysieren" (kostet 1 KI-Call).
 *
 * Klassen bewusst mit gl-Praefix (gl-bda-*), damit injizierte Fremdstyles
 * nichts kapern koennen.
 */
(function () {

  var LOADED = false;
  var BUSY = false;

  function esc(s) {
    if (window.H && typeof H.esc === 'function') return H.esc(s == null ? '' : s);
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function deWeek(iso) {
    if (!iso) return '';
    var d = new Date(String(iso).substr(0, 10) + 'T00:00:00');
    if (isNaN(d.getTime())) return String(iso).substr(0, 10);
    return d.toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit', year: 'numeric' });
  }

  function freqClass(f) {
    if (f === 'hoch') return 'gl-bda-f-hi';
    if (f === 'mittel') return 'gl-bda-f-mid';
    return 'gl-bda-f-low';
  }

  /* ── Teil-Renderer ─────────────────────────────── */

  function secList(title, icon, items) {
    if (!items || !items.length) return '';
    var h = '<div class="gl-bda-sec"><div class="gl-bda-sec-t">' + icon + ' ' + esc(title) + '</div><ul class="gl-bda-ul">';
    items.slice(0, 6).forEach(function (t) {
      h += '<li>' + esc(t) + '</li>';
    });
    return h + '</ul></div>';
  }

  function secThemes(items) {
    if (!items || !items.length) return '';
    var h = '<div class="gl-bda-sec"><div class="gl-bda-sec-t">🎯 Top-Themen</div>';
    items.slice(0, 6).forEach(function (t) {
      h += '<div class="gl-bda-theme">' +
        '<div class="gl-bda-theme-h"><span class="gl-bda-dot ' + freqClass(t.haeufigkeit) + '"></span>' +
        '<span class="gl-bda-theme-n">' + esc(t.thema) + '</span></div>' +
        (t.warum ? '<div class="gl-bda-sub">' + esc(t.warum) + '</div>' : '') +
        '</div>';
    });
    return h + '</div>';
  }

  function secIdeas(title, icon, items, isCourse) {
    if (!items || !items.length) return '';
    var h = '<div class="gl-bda-sec"><div class="gl-bda-sec-t">' + icon + ' ' + esc(title) + '</div>';
    items.slice(0, 4).forEach(function (i) {
      var meta = isCourse ? i.zielgruppe : i.typ;
      h += '<div class="gl-bda-idea">' +
        '<div class="gl-bda-idea-t">' + esc(i.titel) + '</div>' +
        (meta ? '<div class="gl-bda-tag">' + esc(meta) + '</div>' : '') +
        (i.begruendung ? '<div class="gl-bda-sub">' + esc(i.begruendung) + '</div>' : '') +
        '</div>';
    });
    return h + '</div>';
  }

  function renderBody(latest) {
    if (!latest) {
      return '<div class="gl-bda-empty">Noch keine Analyse vorhanden. Starte sie mit einem Klick.</div>';
    }
    if (latest.status !== 'ok' || !latest.result) {
      return '<div class="gl-bda-empty">' + esc(latest.summary || 'Keine Auswertung verfuegbar.') + '</div>';
    }

    var r = latest.result;
    var h = '';

    if (r.zusammenfassung) {
      h += '<div class="gl-bda-sum">' + esc(r.zusammenfassung) + '</div>';
    }
    h += secThemes(r.top_themen);
    h += secList('Offene Fragen', '❓', r.offene_fragen);

    if (r.kaufsignale && r.kaufsignale.length) {
      h += secList('Kaufsignale', '💰', r.kaufsignale);
    } else {
      h += '<div class="gl-bda-note">Keine belegbaren Kaufsignale im Zeitraum.</div>';
    }

    h += secIdeas('Kursideen', '🎓', r.kurs_ideen, true);
    h += secIdeas('Produktideen', '📦', r.produkt_ideen, false);
    h += secList('Naechste Schritte', '✅', r.naechste_schritte);

    var s = latest.sample || {};
    h += '<div class="gl-bda-meta">Basis: ' + (s.posts || 0) + ' Posts, ' +
      (s.comments || 0) + ' Kommentare, ' + (s.questions || 0) + ' Fragen (30 Tage)</div>';

    return h;
  }

  function renderCard(latest) {
    var week = latest ? deWeek(latest.period_start) : '';
    return '<div class="gl-bda">' +
      '<div class="gl-bda-head">' +
        '<span class="gl-bda-icon">📊</span>' +
        '<span class="gl-bda-title">Was deine Community will</span>' +
        (week ? '<span class="gl-bda-week">Woche ab ' + esc(week) + '</span>' : '') +
      '</div>' +
      '<div class="gl-bda-body">' + renderBody(latest) + '</div>' +
      '<button type="button" class="gl-bda-btn" id="gl-bda-run">Neu analysieren</button>' +
    '</div>';
  }

  /* ── Mount ─────────────────────────────────────── */

  function mount(latest) {
    var msgs = document.getElementById('ah-msgs');
    if (!msgs) return;

    var old = document.getElementById('gl-bda-msg');
    if (old) old.remove();

    var div = document.createElement('div');
    div.className = 'ah-msg ah-msg-ai';
    div.id = 'gl-bda-msg';
    div.innerHTML = '<div class="ah-dot" style="background:linear-gradient(135deg,#34d399,#059669)"></div>' +
      '<div class="ah-bub" style="max-width:90%;width:100%">' + renderCard(latest) + '</div>';

    var after = document.getElementById('ali-insights-msg');
    if (after && after.parentNode === msgs) {
      msgs.insertBefore(div, after.nextSibling);
    } else {
      msgs.appendChild(div);
    }

    var btn = document.getElementById('gl-bda-run');
    if (btn) btn.addEventListener('click', runAnalysis);
  }

  /* ── Daten ─────────────────────────────────────── */

  async function load() {
    if (location.pathname !== '/admin/home') return;
    if (LOADED) return;
    LOADED = true;
    try {
      var data = await API.get('/admin/community-insights');
      mount(data && data.latest ? data.latest : null);
    } catch (e) {
      console.warn('[Bedarfsanalyse]', e);
    }
  }

  async function runAnalysis() {
    if (BUSY) return;
    BUSY = true;
    var btn = document.getElementById('gl-bda-run');
    if (btn) { btn.disabled = true; btn.textContent = 'Analysiere ...'; }
    try {
      var res = await API.post('/admin/community-insights/generate', {});
      mount(res && res.latest ? res.latest : null);
      if (window.Toast && Toast.show) Toast.show('Analyse aktualisiert');
    } catch (e) {
      console.warn('[Bedarfsanalyse] generate', e);
      if (btn) { btn.disabled = false; btn.textContent = 'Neu analysieren'; }
      if (window.Toast && Toast.show) Toast.show('Analyse fehlgeschlagen', 'error');
    }
    BUSY = false;
  }

  /* ── CSS ───────────────────────────────────────── */

  var css = document.createElement('style');
  css.id = 'gl-bda-css';
  css.textContent = [
    '.gl-bda{font-size:12px;color:#1e293b}',
    '.gl-bda-head{display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-bottom:8px}',
    '.gl-bda-icon{font-size:16px}',
    '.gl-bda-title{font-size:13px;font-weight:700}',
    '.gl-bda-week{font-size:10px;color:#64748b;margin-left:auto}',
    '.gl-bda-sum{padding:10px;border-radius:10px;background:#ecfdf5;border:1px solid #a7f3d0;line-height:1.5;margin-bottom:10px}',
    '.gl-bda-sec{margin-bottom:10px}',
    '.gl-bda-sec-t{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.4px;color:#059669;margin-bottom:5px}',
    '.gl-bda-ul{margin:0;padding-left:16px}',
    '.gl-bda-ul li{margin-bottom:3px;line-height:1.45;color:#334155}',
    '.gl-bda-theme{padding:7px 9px;border-radius:9px;background:#f8fafc;border:1px solid #e2e8f0;margin-bottom:5px}',
    '.gl-bda-theme-h{display:flex;align-items:center;gap:6px}',
    '.gl-bda-theme-n{font-weight:700}',
    '.gl-bda-dot{width:8px;height:8px;border-radius:50%;flex-shrink:0}',
    '.gl-bda-f-hi{background:#ef4444}',
    '.gl-bda-f-mid{background:#f59e0b}',
    '.gl-bda-f-low{background:#94a3b8}',
    '.gl-bda-sub{font-size:11px;color:#64748b;line-height:1.45;margin-top:3px}',
    '.gl-bda-idea{padding:8px 10px;border-radius:9px;background:#fff;border:1px solid #e2e8f0;margin-bottom:6px}',
    '.gl-bda-idea-t{font-weight:700}',
    '.gl-bda-tag{display:inline-block;margin-top:3px;padding:1px 8px;border-radius:10px;background:#eef2ff;color:#4f46e5;font-size:10px;font-weight:600}',
    '.gl-bda-note{font-size:11px;color:#94a3b8;font-style:italic;margin-bottom:10px}',
    '.gl-bda-empty{font-size:12px;color:#64748b;line-height:1.5;padding:6px 0}',
    '.gl-bda-meta{font-size:10px;color:#94a3b8;border-top:1px solid #e2e8f0;padding-top:6px;margin-top:8px}',
    '.gl-bda-btn{margin-top:10px;width:100%;padding:9px 14px;border-radius:9px;border:1px solid #a7f3d0;background:#ecfdf5;color:#047857;font-size:12px;font-weight:700;cursor:pointer;min-height:44px}',
    '.gl-bda-btn:disabled{opacity:.6;cursor:default}',
    '@media(max-width:640px){',
    '  .gl-bda-week{margin-left:0;width:100%}',
    '  .gl-bda-sum{padding:8px}',
    '  .gl-bda-idea{padding:7px 9px}',
    '}'
  ].join('\n');
  var oldCss = document.getElementById('gl-bda-css');
  if (oldCss) oldCss.remove();
  document.head.appendChild(css);

  /* ── Route-Watch ───────────────────────────────── */

  var lastPath = '';
  setInterval(function () {
    var p = location.pathname;
    if (p !== lastPath) { lastPath = p; LOADED = false; }
    if (p === '/admin/home' && !LOADED) {
      setTimeout(load, 2600);
    }
  }, 500);

  if (location.pathname === '/admin/home') {
    setTimeout(load, 2600);
  }

})();
