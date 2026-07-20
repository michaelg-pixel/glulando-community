/**
 * member-diary.js v1.6 (20.07.2026)
 * v1.6: Ziel-Gauge als Halbkreis (Tacho) statt Balken. + Zielabschluss:
 *       goal_completed aus /diary/checkin -> grosse Feier + Urkunde
 *       (celebrateGoalComplete) mit KI-Anschlussziel-Vorschlag (/diary/next-goal).
 *       Gewicht wird EINMALIG als Ziel gespeichert (Backend diary_goals) -> Gauge
 *       zeigt es taeglich automatisch, keine Neueingabe noetig.
 * v1.4: + Schlaf-Slider + "Erfolg ohne Waage"-Feld (NSV) im Check-in, im
 *       Verlauf und im Teilen. + Milestone-Feier-Overlay (Streak 7/14/30/50/100
 *       + Ziel 25/50/75/100%) mit Konfetti-CSS. Fuer Frauen 40+: Schlaf sichtbar
 *       machen, Non-Scale-Victories feiern (haelt bei Waage-Plateaus bei Laune).
 * v1.3: BUGFIX Teilen: "Update teilen"-Button fuer bereits geteilte Eintraege.
 * v1.2: + Ziel-Karte + Foto-Opt-in beim Teilen.
 * v1.1: + "Erfolg teilen"-Button + Nischen-Labels aus /diary/status.
 * v1.0: Erfolgs-Tagebuch: Route /diary + window.GlDiary.render(el).
 * Backend: GET /diary/status|/entries|/week-summary,
 *          POST /diary/checkin|/share|/goal
 */
(function () {
  'use strict';

  var esc = function (s) {
    if (typeof H !== 'undefined' && H.esc) return H.esc(s);
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  };

  var DEFAULT_LABELS = {
    title: 'Mein Erfolgs-Tagebuch',
    metric_label: 'Gewicht heute (kg, optional)',
    q1: 'Was lief heute gut?',
    q2: 'Was war schwer?',
    q3: 'Warum, glaubst du?'
  };
  var S = { streak: 0, done: false, photoUrl: '', tab: 'checkin', labels: DEFAULT_LABELS, lastEntryId: 0, lastHasPhoto: false, goal: null };

  // Merkt gefeierte Meilensteine je Sitzung, damit nicht doppelt gefeiert wird
  var CELEBRATED = {};

  function injectStyles() {
    if (document.getElementById('gl-dy-styles')) return;
    var css =
      '.gl-dy-wrap{max-width:640px;margin:0 auto;padding:16px}' +
      '.gl-dy-head{text-align:center;margin-bottom:14px}' +
      '.gl-dy-head p{font-size:13px;color:#64748b;margin-top:4px;line-height:1.5}' +
      '.gl-dy-streak{display:inline-flex;align-items:center;gap:6px;background:#fff7ed;border:1px solid #fed7aa;color:#c2410c;font-size:13px;font-weight:800;padding:6px 14px;border-radius:999px;margin-top:8px}' +
      '.gl-dy-tabs{display:flex;gap:6px;margin-bottom:14px}' +
      '.gl-dy-tab{flex:1;min-height:44px;border:1px solid #e2e8f0;background:#fff;border-radius:12px;font-size:13px;font-weight:700;color:#64748b;cursor:pointer;font-family:inherit}' +
      '.gl-dy-tab.on{background:#00a884;border-color:#00a884;color:#fff}' +
      '.gl-dy-card{background:#fff;border:1px solid #e5e7eb;border-radius:16px;padding:16px;margin-bottom:12px}' +
      '.gl-dy-goal{background:linear-gradient(135deg,#f0fdf6,#ecfeff);border:1px solid #a7f3d0}' +
      '.gl-dy-goal-head{display:flex;justify-content:space-between;align-items:center;gap:8px}' +
      '.gl-dy-goal-txt{font-size:14px;font-weight:800;color:#065f46;line-height:1.4}' +
      '.gl-dy-goal-edit{background:none;border:none;color:#64748b;font-size:15px;cursor:pointer;min-width:44px;min-height:36px}' +
      '.gl-dy-bar{height:10px;background:#e2e8f0;border-radius:5px;overflow:hidden;margin-top:10px}' +
      '.gl-dy-bar-fill{height:100%;background:linear-gradient(90deg,#00a884,#22d3ee);transition:width .3s}' +
      '.gl-dy-goal-pct{font-size:11.5px;color:#0f766e;font-weight:700;margin-top:5px}' +
      '.gl-dy-lbl{display:block;font-size:12.5px;font-weight:700;color:#334155;margin:12px 0 6px}' +
      '.gl-dy-lbl:first-child{margin-top:0}' +
      '.gl-dy-hint{font-size:11px;color:#94a3b8;font-weight:500}' +
      '.gl-dy-in{width:100%;min-height:44px;padding:10px 12px;border:1px solid #e2e8f0;border-radius:12px;font-size:15px;box-sizing:border-box;font-family:inherit;background:#fff;color:#1e293b}' +
      '.gl-dy-in:focus{outline:none;border-color:#00a884}' +
      'textarea.gl-dy-in{min-height:64px;resize:vertical;font-size:14px}' +
      '.gl-dy-nsv{border:1px solid #fde68a;background:#fffbeb}' +
      '.gl-dy-row2{display:flex;gap:8px}' +
      '.gl-dy-row2>div{flex:1}' +
      '.gl-dy-slider-row{display:flex;align-items:center;gap:10px}' +
      '.gl-dy-slider-row input[type=range]{flex:1;height:44px;accent-color:#00a884}' +
      '.gl-dy-slider-val{width:34px;text-align:center;font-weight:800;font-size:16px;color:#00a884}' +
      '.gl-dy-btn{display:flex;align-items:center;justify-content:center;gap:8px;width:100%;min-height:48px;border:0;border-radius:12px;background:#00a884;color:#fff;font-weight:800;font-size:15.5px;cursor:pointer;font-family:inherit;margin-top:14px}' +
      '.gl-dy-btn:disabled{opacity:.55}' +
      '.gl-dy-btn-ghost{background:transparent;color:#475569;border:1px solid #e2e8f0;font-weight:600;min-height:44px}' +
      '.gl-dy-photo{display:flex;align-items:center;gap:10px;min-height:44px;border:2px dashed #cbd5e1;border-radius:12px;padding:10px 12px;cursor:pointer;font-size:13px;color:#64748b}' +
      '.gl-dy-photo img{width:44px;height:44px;border-radius:8px;object-fit:cover}' +
      '.gl-dy-ai{background:#f0fdf6;border:1px solid #bbf7d0;border-radius:14px;padding:14px;margin-top:12px;font-size:13.5px;line-height:1.55;color:#166534}' +
      '.gl-dy-ai-badge{display:inline-block;font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:.4px;background:#dcfce7;color:#15803d;padding:2px 8px;border-radius:6px;margin-bottom:6px}' +
      '.gl-dy-done{background:#f0fdf6;border:1px solid #bbf7d0;border-radius:14px;padding:12px 14px;font-size:13px;color:#166534;font-weight:600;margin-bottom:12px;text-align:center}' +
      '.gl-dy-entry{border-bottom:1px solid #f1f5f9;padding:12px 0}' +
      '.gl-dy-entry:last-child{border-bottom:none}' +
      '.gl-dy-e-head{display:flex;justify-content:space-between;align-items:center;font-size:12.5px;font-weight:800;color:#1e293b}' +
      '.gl-dy-e-meta{font-size:11px;color:#94a3b8;font-weight:600}' +
      '.gl-dy-e-txt{font-size:13px;color:#475569;line-height:1.5;margin-top:6px}' +
      '.gl-dy-e-nsv{font-size:13px;color:#b45309;line-height:1.5;margin-top:6px;font-weight:600}' +
      '.gl-dy-e-photo{width:64px;height:64px;border-radius:10px;object-fit:cover;margin-top:8px}' +
      '.gl-dy-share{margin-top:8px;min-height:36px;padding:0 14px;border:1px solid #bbf7d0;background:#f0fdf6;color:#15803d;border-radius:10px;font-size:12px;font-weight:700;cursor:pointer;font-family:inherit}' +
      '.gl-dy-share:disabled{opacity:.55}' +
      '.gl-dy-shared{display:inline-block;margin-top:8px;font-size:11px;color:#94a3b8;font-weight:600}' +
      '.gl-dy-chart{width:100%;height:auto;margin-bottom:8px}' +
      '.gl-dy-empty{text-align:center;color:#94a3b8;font-size:13px;padding:20px 10px}' +
      '.gl-dy-err{background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;border-radius:12px;padding:12px;font-size:13px;margin-bottom:10px}' +
      // v1.6: Halbkreis-Gauge
      '.gl-dy-gauge{display:flex;flex-direction:column;align-items:center;margin-top:10px}' +
      '.gl-dy-gauge svg{width:180px;max-width:70%;height:auto}' +
      '.gl-dy-gauge-val{font-size:26px;font-weight:900;fill:#065f46}' +
      '.gl-dy-gauge-sub{font-size:11.5px;color:#0f766e;font-weight:700;margin-top:2px;text-align:center}' +
      '.gl-dy-gauge-done{font-size:12.5px;font-weight:800;color:#b45309;margin-top:4px}' +
      // v1.6: Urkunde (Zielabschluss)
      '.gl-dy-cert{background:linear-gradient(135deg,#fffbeb,#fef3c7);border:2px solid #fbbf24;border-radius:16px;padding:20px 16px;text-align:center;margin:6px 0 4px}' +
      '.gl-dy-cert-top{font-size:11px;font-weight:800;letter-spacing:1.5px;text-transform:uppercase;color:#b45309}' +
      '.gl-dy-cert-emoji{font-size:48px;line-height:1;margin:6px 0}' +
      '.gl-dy-cert-h{font-size:19px;font-weight:900;color:#7c2d12;line-height:1.3}' +
      '.gl-dy-cert-goal{font-size:13.5px;color:#92400e;font-weight:700;margin-top:6px;line-height:1.4}' +
      '.gl-dy-cert-bonus{display:inline-block;margin-top:10px;background:#fde68a;color:#7c2d12;font-size:12px;font-weight:800;padding:4px 12px;border-radius:999px}' +
      '.gl-dy-next{background:#f0fdf6;border:1px solid #bbf7d0;border-radius:12px;padding:12px;margin-top:12px;font-size:13px;line-height:1.5;color:#166534;text-align:left}' +
      // Milestone-Overlay
      '.gl-dy-cele{position:fixed;inset:0;z-index:100050;display:flex;align-items:center;justify-content:center;background:rgba(15,23,42,.55);padding:24px}' +
      '.gl-dy-cele-card{background:#fff;border-radius:20px;padding:28px 22px;max-width:340px;width:100%;text-align:center;box-shadow:0 20px 50px rgba(0,0,0,.3);animation:gl-dy-pop .4s ease}' +
      '@keyframes gl-dy-pop{0%{transform:scale(.8);opacity:0}100%{transform:scale(1);opacity:1}}' +
      '.gl-dy-cele-emoji{font-size:56px;line-height:1;margin-bottom:10px}' +
      '.gl-dy-cele-txt{font-size:17px;font-weight:800;color:#0f172a;line-height:1.4;margin-bottom:18px}' +
      '.gl-dy-conf{position:absolute;top:-10px;width:9px;height:14px;border-radius:2px;opacity:.9;animation:gl-dy-fall linear forwards}' +
      '@keyframes gl-dy-fall{to{transform:translateY(105vh) rotate(540deg);opacity:0}}' +
      '@media(max-width:480px){.gl-dy-wrap{padding:12px}}';
    var s = document.createElement('style');
    s.id = 'gl-dy-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  function sliderHtml(id, label, lo, hi) {
    return '<label class="gl-dy-lbl">' + label + '</label>' +
      '<div class="gl-dy-slider-row"><span style="font-size:11px;color:#94a3b8">' + lo + '</span>' +
      '<input type="range" min="1" max="5" value="3" id="' + id + '">' +
      '<span style="font-size:11px;color:#94a3b8">' + hi + '</span>' +
      '<span class="gl-dy-slider-val" id="' + id + '-v">3</span></div>';
  }

  // ── MILESTONE-FEIER ──
  function celebrate(m) {
    if (!m || !m.type) return;
    var key = m.type + ':' + m.value;
    if (CELEBRATED[key]) return;      // in dieser Sitzung schon gefeiert
    CELEBRATED[key] = true;

    var emoji = m.type === 'streak' ? '\uD83D\uDD25' : (m.value >= 100 ? '\uD83C\uDFC6' : '\uD83C\uDF89');
    var ov = document.createElement('div');
    ov.className = 'gl-dy-cele';
    ov.innerHTML =
      '<div class="gl-dy-cele-card">' +
        '<div class="gl-dy-cele-emoji">' + emoji + '</div>' +
        '<div class="gl-dy-cele-txt">' + esc(m.label || 'Meilenstein erreicht!') + '</div>' +
        '<button class="gl-dy-btn" id="gl-dy-cele-close" style="margin-top:0">Weiter so! \uD83D\uDCAA</button>' +
      '</div>';
    // Konfetti
    var colors = ['#00a884', '#22d3ee', '#f59e0b', '#ef4444', '#8b5cf6'];
    for (var i = 0; i < 40; i++) {
      var c = document.createElement('div');
      c.className = 'gl-dy-conf';
      c.style.left = Math.random() * 100 + '%';
      c.style.background = colors[i % colors.length];
      c.style.animationDuration = (1.6 + Math.random() * 1.4) + 's';
      c.style.animationDelay = (Math.random() * 0.4) + 's';
      ov.appendChild(c);
    }
    document.body.appendChild(ov);
    var close = function () { ov.remove(); };
    ov.querySelector('#gl-dy-cele-close').onclick = close;
    ov.addEventListener('click', function (e) { if (e.target === ov) close(); });
    setTimeout(close, 6000);
  }

  // v1.6: Grosse Zielabschluss-Feier mit Urkunde + KI-Anschlussziel.
  function celebrateGoalComplete(goal) {
    var key = 'goal_done';
    if (CELEBRATED[key]) return;
    CELEBRATED[key] = true;
    goal = goal || {};
    var goalText = goal.goal_text || 'Dein Ziel';

    var ov = document.createElement('div');
    ov.className = 'gl-dy-cele';
    ov.innerHTML =
      '<div class="gl-dy-cele-card" style="max-width:360px">' +
        '<div class="gl-dy-cert">' +
          '<div class="gl-dy-cert-top">Urkunde</div>' +
          '<div class="gl-dy-cert-emoji">\uD83C\uDFC6</div>' +
          '<div class="gl-dy-cert-h">Ziel erreicht!</div>' +
          '<div class="gl-dy-cert-goal">' + esc(goalText) + '</div>' +
          '<span class="gl-dy-cert-bonus">+100 Bonus-Punkte</span>' +
        '</div>' +
        '<div id="gl-dy-next-box" class="gl-dy-next"><span class="gl-dy-ai-badge">KI-Coach</span> Dein n\u00e4chstes Ziel wird vorbereitet \u2026</div>' +
        '<button class="gl-dy-btn" id="gl-dy-cele-close" style="margin-top:14px">Weiter geht\u2019s! \uD83D\uDE80</button>' +
      '</div>';

    // Konfetti (mehr + laenger als Standard)
    var colors = ['#f59e0b', '#00a884', '#22d3ee', '#ef4444', '#8b5cf6', '#fbbf24'];
    for (var i = 0; i < 70; i++) {
      var c = document.createElement('div');
      c.className = 'gl-dy-conf';
      c.style.left = Math.random() * 100 + '%';
      c.style.background = colors[i % colors.length];
      c.style.animationDuration = (2 + Math.random() * 1.8) + 's';
      c.style.animationDelay = (Math.random() * 0.6) + 's';
      ov.appendChild(c);
    }
    document.body.appendChild(ov);
    var close = function () { ov.remove(); };
    ov.querySelector('#gl-dy-cele-close').onclick = close;
    ov.addEventListener('click', function (e) { if (e.target === ov) close(); });

    // KI-Anschlussziel lazy nachladen (fail-silent)
    (async function () {
      try {
        var r = await API.get('/diary/next-goal');
        var box = document.getElementById('gl-dy-next-box');
        if (box) {
          box.innerHTML = (r && r.suggestion)
            ? '<span class="gl-dy-ai-badge">Dein n\u00e4chstes Ziel</span>' + esc(r.suggestion)
            : '<span class="gl-dy-ai-badge">Stark!</span> Setz dir als N\u00e4chstes ein neues Ziel \u2014 tippe oben auf den Stift.';
        }
      } catch (e) {
        var box2 = document.getElementById('gl-dy-next-box');
        if (box2) box2.innerHTML = '<span class="gl-dy-ai-badge">Stark!</span> Setz dir als N\u00e4chstes ein neues Ziel \u2014 tippe oben auf den Stift.';
      }
    })();
  }

  async function renderInto(el) {
    injectStyles();
    el.innerHTML =
      '<div class="gl-dy-wrap">' +
        '<div class="gl-dy-head">' +
          '<h1 class="page-title" id="gl-dy-title">\uD83D\uDCD3 ' + esc(S.labels.title) + '</h1>' +
          '<p>2 Minuten am Tag: reflektieren, Muster erkennen, dranbleiben.</p>' +
          '<div id="gl-dy-streak-box"></div>' +
        '</div>' +
        '<div class="gl-dy-tabs">' +
          '<button class="gl-dy-tab on" data-t="checkin">Check-in</button>' +
          '<button class="gl-dy-tab" data-t="verlauf">Verlauf</button>' +
          '<button class="gl-dy-tab" data-t="woche">R\u00fcckblick</button>' +
        '</div>' +
        '<div id="gl-dy-body"></div>' +
      '</div>';
    el.querySelectorAll('.gl-dy-tab').forEach(function (t) {
      t.onclick = function () {
        el.querySelectorAll('.gl-dy-tab').forEach(function (x) { x.classList.remove('on'); });
        t.classList.add('on');
        S.tab = t.dataset.t;
        renderTab();
      };
    });
    try {
      var st = await API.get('/diary/status');
      S.streak = (st && st.streak) || 0;
      S.done = !!(st && st.done_today);
      S.goal = (st && st.goal) || null;
      // Bereits erreichte Meilensteine als "gefeiert" markieren (kein Re-Feuern beim Laden)
      if (st && st.milestones) { CELEBRATED[st.milestones.type + ':' + st.milestones.value] = true; }
      if (st && st.labels) {
        Object.keys(DEFAULT_LABELS).forEach(function (k) {
          if (st.labels[k]) S.labels[k] = st.labels[k];
        });
        var h = document.getElementById('gl-dy-title');
        if (h) h.textContent = '\uD83D\uDCD3 ' + S.labels.title;
      }
    } catch (e) {}
    renderStreak();
    renderTab();
  }

  function renderStreak() {
    var b = document.getElementById('gl-dy-streak-box');
    if (b) b.innerHTML = S.streak > 0
      ? '<span class="gl-dy-streak">\uD83D\uDD25 ' + S.streak + ' Tage in Folge</span>'
      : '<span class="gl-dy-streak" style="background:#f8fafc;border-color:#e2e8f0;color:#64748b">Starte heute deine Serie</span>';
  }

  function renderTab() {
    if (S.tab === 'verlauf') return renderVerlauf();
    if (S.tab === 'woche') return renderWoche();
    renderCheckin();
  }

  // ── ZIEL-KARTE ──
  function goalCardHtml() {
    var g = S.goal;
    if (!g) {
      return '<div class="gl-dy-card gl-dy-goal" id="gl-dy-goal-card">' +
        '<div class="gl-dy-goal-txt">\uD83C\uDFAF Setze dir ein Ziel \u2014 das h\u00e4lt dich auf Kurs!</div>' +
        '<button class="gl-dy-btn gl-dy-btn-ghost" id="gl-dy-goal-open" style="margin-top:10px">Ziel festlegen</button>' +
      '</div>';
    }
    var gauge = '';
    if (g.progress_pct !== null && g.progress_pct !== undefined) {
      gauge = gaugeHtml(g.progress_pct, g.target_date, !!g.completed);
    }
    return '<div class="gl-dy-card gl-dy-goal" id="gl-dy-goal-card">' +
      '<div class="gl-dy-goal-head">' +
        '<div class="gl-dy-goal-txt">\uD83C\uDFAF ' + esc(g.goal_text || 'Zielgewicht erreichen') + '</div>' +
        '<button class="gl-dy-goal-edit" id="gl-dy-goal-open" title="Ziel bearbeiten">\u270E</button>' +
      '</div>' + gauge +
    '</div>';
  }

  // v1.6: Halbkreis-Gauge (Tacho). pct 0-100. Bogen 180 Grad von links nach
  // rechts. r=70, Halbumfang = PI*r ~ 219.9 -> dasharray, offset ueber pct.
  function gaugeHtml(pct, targetDate, completed) {
    pct = Math.max(0, Math.min(100, pct | 0));
    var r = 70, cx = 90, cy = 90;
    var half = Math.PI * r;                 // Bogenlaenge Halbkreis
    var offset = half * (1 - pct / 100);    // sichtbarer Anteil
    var color = completed ? '#f59e0b' : (pct >= 75 ? '#00a884' : (pct >= 40 ? '#22d3ee' : '#38bdf8'));
    var sub = completed
      ? '<div class="gl-dy-gauge-done">\uD83C\uDFC6 Ziel erreicht!</div>'
      : '<div class="gl-dy-gauge-sub">geschafft' + (targetDate ? ' \u00b7 bis ' + esc(String(targetDate).split('-').reverse().join('.')) : '') + '</div>';
    // Halbkreis-Pfad: von (20,90) nach (160,90) oben herum
    var track = 'M20,90 A70,70 0 0 1 160,90';
    return '<div class="gl-dy-gauge">' +
      '<svg viewBox="0 0 180 104" xmlns="http://www.w3.org/2000/svg">' +
        '<path d="' + track + '" fill="none" stroke="#e2e8f0" stroke-width="14" stroke-linecap="round"/>' +
        '<path d="' + track + '" fill="none" stroke="' + color + '" stroke-width="14" stroke-linecap="round" ' +
          'stroke-dasharray="' + half.toFixed(1) + '" stroke-dashoffset="' + offset.toFixed(1) + '" ' +
          'style="transition:stroke-dashoffset .6s ease"/>' +
        '<text x="90" y="86" text-anchor="middle" class="gl-dy-gauge-val">' + pct + '%</text>' +
      '</svg>' + sub +
    '</div>';
  }

  function openGoalForm() {
    var card = document.getElementById('gl-dy-goal-card');
    if (!card) return;
    var g = S.goal || {};
    card.innerHTML =
      '<label class="gl-dy-lbl">Mein Ziel (Text)</label>' +
      '<input class="gl-dy-in" id="gl-dy-g-txt" maxlength="300" placeholder="z.B. 8 kg abnehmen bis zum Sommer" value="' + esc(g.goal_text || '') + '">' +
      '<div class="gl-dy-row2">' +
        '<div><label class="gl-dy-lbl">Startgewicht (kg)</label>' +
        '<input class="gl-dy-in" id="gl-dy-g-start" type="number" step="0.1" inputmode="decimal" value="' + (g.start_weight != null ? g.start_weight : '') + '"></div>' +
        '<div><label class="gl-dy-lbl">Zielgewicht (kg)</label>' +
        '<input class="gl-dy-in" id="gl-dy-g-target" type="number" step="0.1" inputmode="decimal" value="' + (g.target_weight != null ? g.target_weight : '') + '"></div>' +
      '</div>' +
      '<label class="gl-dy-lbl">Bis wann? (optional)</label>' +
      '<input class="gl-dy-in" id="gl-dy-g-date" type="date" value="' + esc(g.target_date || '') + '">' +
      '<button class="gl-dy-btn" id="gl-dy-g-save">Ziel speichern</button>';
    document.getElementById('gl-dy-g-save').onclick = saveGoal;
  }

  async function saveGoal() {
    var btn = document.getElementById('gl-dy-g-save');
    btn.disabled = true; btn.textContent = 'Speichert \u2026';
    try {
      var r = await API.post('/diary/goal', {
        goal_text: document.getElementById('gl-dy-g-txt').value,
        start_weight: document.getElementById('gl-dy-g-start').value.replace(',', '.'),
        target_weight: document.getElementById('gl-dy-g-target').value.replace(',', '.'),
        target_date: document.getElementById('gl-dy-g-date').value || null
      });
      S.goal = (r && r.goal) || S.goal;
      if (typeof Toast !== 'undefined') Toast.success('\uD83C\uDFAF Ziel gespeichert!');
      renderCheckin();
    } catch (e) {
      if (typeof Toast !== 'undefined') Toast.error((e && e.message) || 'Speichern fehlgeschlagen');
      btn.disabled = false; btn.textContent = 'Ziel speichern';
    }
  }

  // ── CHECK-IN ──
  function renderCheckin() {
    var b = document.getElementById('gl-dy-body');
    if (!b) return;
    b.innerHTML =
      goalCardHtml() +
      (S.done ? '<div class="gl-dy-done">\u2705 Heute schon eingecheckt \u2014 du kannst deinen Eintrag noch anpassen.</div>' : '') +
      '<div id="gl-dy-err"></div>' +
      '<div class="gl-dy-card">' +
        '<label class="gl-dy-lbl">' + esc(S.labels.metric_label) + '</label>' +
        '<input class="gl-dy-in" id="gl-dy-w" type="number" step="0.1" min="0" max="500" inputmode="decimal" placeholder="z.B. 78,4">' +
        sliderHtml('gl-dy-mood', 'Stimmung', '\uD83D\uDE14', '\uD83D\uDE04') +
        sliderHtml('gl-dy-energy', 'Energie', '\uD83E\uDEAB', '\u26A1') +
        sliderHtml('gl-dy-hunger', 'Hunger / Gel\u00fcste', 'wenig', 'stark') +
        sliderHtml('gl-dy-sleep', 'Schlaf letzte Nacht', 'schlecht', 'top') +
        '<label class="gl-dy-lbl">' + esc(S.labels.q1) + '</label>' +
        '<textarea class="gl-dy-in" id="gl-dy-good" placeholder="Kleiner Erfolg z\u00e4hlt auch \u2026"></textarea>' +
        '<label class="gl-dy-lbl">\uD83C\uDFC6 Erfolg ohne Waage <span class="gl-dy-hint">(z.B. Hose sitzt lockerer, mehr Energie, 7.000 Schritte)</span></label>' +
        '<textarea class="gl-dy-in gl-dy-nsv" id="gl-dy-nsv" placeholder="Auch ohne Zahl auf der Waage: Was ist dir heute gelungen?"></textarea>' +
        '<label class="gl-dy-lbl">' + esc(S.labels.q2) + '</label>' +
        '<textarea class="gl-dy-in" id="gl-dy-bad" placeholder="Ehrlich sein hilft \u2026"></textarea>' +
        '<label class="gl-dy-lbl">' + esc(S.labels.q3) + '</label>' +
        '<textarea class="gl-dy-in" id="gl-dy-why" placeholder="Stress? Schlaf? Situation? Gewohnheit?"></textarea>' +
        '<label class="gl-dy-lbl">Fortschritts-Foto (optional, nur f\u00fcr dich)</label>' +
        '<div class="gl-dy-photo" id="gl-dy-photo-box"><span id="gl-dy-photo-prev">\uD83D\uDCF7</span><span id="gl-dy-photo-txt">Foto hinzuf\u00fcgen</span></div>' +
        '<input type="file" id="gl-dy-file" accept="image/*" style="display:none">' +
        '<button class="gl-dy-btn" id="gl-dy-save">Check-in speichern</button>' +
      '</div>' +
      '<div id="gl-dy-ai-box"></div>';

    var goalBtn = document.getElementById('gl-dy-goal-open');
    if (goalBtn) goalBtn.onclick = openGoalForm;

    ['mood', 'energy', 'hunger', 'sleep'].forEach(function (k) {
      var r = document.getElementById('gl-dy-' + k);
      r.oninput = function () { document.getElementById('gl-dy-' + k + '-v').textContent = r.value; };
    });
    var box = document.getElementById('gl-dy-photo-box');
    var file = document.getElementById('gl-dy-file');
    box.onclick = function () { file.click(); };
    file.onchange = uploadPhoto;
    document.getElementById('gl-dy-save').onclick = saveCheckin;
  }

  async function uploadPhoto() {
    var file = document.getElementById('gl-dy-file');
    var f = file.files && file.files[0];
    if (!f) return;
    if (f.size > 5 * 1024 * 1024) { if (typeof Toast !== 'undefined') Toast.error('Max 5 MB'); return; }
    var txt = document.getElementById('gl-dy-photo-txt');
    txt.textContent = 'L\u00e4dt hoch \u2026';
    try {
      var fd = new FormData();
      fd.append('file', f);
      var res = await fetch(API.base + '/upload/image', {
        method: 'POST',
        headers: { 'Authorization': 'Bearer ' + State.token },
        credentials: 'include', body: fd
      });
      var data = await res.json();
      var url = (data && data.data && (data.data.url || data.data.image_url)) || (data && data.url) || '';
      if (res.ok && url) {
        S.photoUrl = url;
        document.getElementById('gl-dy-photo-prev').innerHTML = '<img src="' + esc(url) + '">';
        txt.textContent = 'Foto ausgew\u00e4hlt \u2713';
      } else {
        txt.textContent = 'Upload fehlgeschlagen \u2014 nochmal tippen';
      }
    } catch (e) { txt.textContent = 'Upload-Fehler \u2014 nochmal tippen'; }
    file.value = '';
  }

  async function saveCheckin() {
    var btn = document.getElementById('gl-dy-save');
    btn.disabled = true; btn.textContent = 'Speichert \u2026';
    var err = document.getElementById('gl-dy-err'); err.innerHTML = '';
    var w = document.getElementById('gl-dy-w').value.replace(',', '.');
    var qGood = document.getElementById('gl-dy-good').value;
    var nsv = document.getElementById('gl-dy-nsv').value;
    try {
      var r = await API.post('/diary/checkin', {
        weight: w !== '' ? parseFloat(w) : null,
        mood: parseInt(document.getElementById('gl-dy-mood').value, 10),
        energy: parseInt(document.getElementById('gl-dy-energy').value, 10),
        hunger: parseInt(document.getElementById('gl-dy-hunger').value, 10),
        sleep: parseInt(document.getElementById('gl-dy-sleep').value, 10),
        q_good: qGood,
        nsv: nsv,
        q_bad: document.getElementById('gl-dy-bad').value,
        q_why: document.getElementById('gl-dy-why').value,
        photo_url: S.photoUrl || null
      });
      S.done = true;
      S.streak = (r && r.streak) || S.streak;
      S.lastEntryId = (r && r.entry_id) || 0;
      S.lastHasPhoto = !!(r && r.has_photo) || !!S.photoUrl;
      S.photoUrl = '';
      if (r && r.goal) S.goal = r.goal;
      renderStreak();
      if (typeof Toast !== 'undefined') {
        Toast.success(r && r.celebrate ? '\uD83C\uDF89 ' + S.streak + '-Tage-Serie! Stark!' : 'Check-in gespeichert \u2014 +Punkte!');
      }
      // v1.6: Zielabschluss hat Vorrang vor normalem Milestone (grosse Feier)
      if (r && r.goal_completed) {
        setTimeout(function () { celebrateGoalComplete(r.goal || S.goal); }, 500);
      } else if (r && r.milestone) {
        // Milestone-Feier (Streak/Ziel) — nach kurzem Delay, damit Toast zuerst kommt
        setTimeout(function () { celebrate(r.milestone); }, 500);
      }
      var ai = document.getElementById('gl-dy-ai-box');
      if (ai) {
        var html = '';
        if (r && r.ai_feedback) {
          html += '<div class="gl-dy-ai"><span class="gl-dy-ai-badge">KI-Coach</span><div>' + esc(r.ai_feedback) + '</div></div>';
        }
        if (S.lastEntryId && (qGood.trim() !== '' || nsv.trim() !== '')) {
          html += '<button class="gl-dy-btn gl-dy-btn-ghost" id="gl-dy-share-now">\uD83C\uDF89 Erfolg mit der Community teilen</button>';
        }
        ai.innerHTML = html;
        var sb = document.getElementById('gl-dy-share-now');
        if (sb) sb.onclick = function () { shareEntry(S.lastEntryId, sb, S.lastHasPhoto); };
        if (html) ai.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
      btn.textContent = 'Eintrag aktualisieren';
    } catch (e) {
      err.innerHTML = '<div class="gl-dy-err">' + esc((e && e.message) || 'Speichern fehlgeschlagen \u2014 bitte erneut versuchen.') + '</div>';
      btn.textContent = 'Check-in speichern';
    }
    btn.disabled = false;
  }

  async function shareEntry(entryId, btn, hasPhoto) {
    var includePhoto = false;
    if (hasPhoto) {
      includePhoto = confirm('M\u00f6chtest du dein Fortschritts-Foto mit teilen?\n\nOK = mit Foto teilen\nAbbrechen = ohne Foto teilen');
    }
    var prevLabel = btn ? btn.textContent : '';
    if (btn) { btn.disabled = true; btn.textContent = 'Teilt \u2026'; }
    try {
      var r = await API.post('/diary/share', { entry_id: entryId, include_photo: includePhoto });
      if (typeof Toast !== 'undefined') Toast.success((r && r.message) || 'Geteilt!');
      // v1.3: Button bleibt nutzbar (Post kann erneut aktualisiert werden)
      if (btn) { btn.disabled = false; btn.textContent = '\uD83D\uDD04 Update teilen'; }
    } catch (e) {
      if (typeof Toast !== 'undefined') Toast.error((e && e.message) || 'Teilen fehlgeschlagen');
      if (btn) { btn.disabled = false; btn.textContent = prevLabel || 'Teilen'; }
    }
  }

  // ── VERLAUF ──
  async function renderVerlauf() {
    var b = document.getElementById('gl-dy-body');
    if (!b) return;
    b.innerHTML = '<div class="gl-dy-card"><div class="gl-dy-empty">L\u00e4dt \u2026</div></div>';
    var entries = [];
    try {
      var r = await API.get('/diary/entries?limit=30');
      entries = (r && r.entries) || [];
    } catch (e) {}
    if (!entries.length) {
      b.innerHTML = '<div class="gl-dy-card"><div class="gl-dy-empty">Noch keine Eintr\u00e4ge \u2014 starte mit deinem ersten Check-in!</div></div>';
      return;
    }
    var weights = entries.slice().reverse().filter(function (e) { return e.weight != null; });
    var chart = weights.length >= 2 ? sparkline(weights.map(function (e) { return parseFloat(e.weight); })) : '';
    var moods = ['', '\uD83D\uDE14', '\uD83D\uDE15', '\uD83D\uDE10', '\uD83D\uDE42', '\uD83D\uDE04'];
    b.innerHTML = '<div class="gl-dy-card">' + chart +
      entries.map(function (e) {
        var d = new Date(e.entry_date);
        var date = isNaN(d) ? esc(e.entry_date) : d.toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit' });
        var meta = [];
        if (e.weight != null) meta.push(parseFloat(e.weight).toLocaleString('de-DE') + ' kg');
        if (e.mood) meta.push(moods[e.mood] || '');
        if (e.sleep) meta.push('\uD83D\uDE34' + e.sleep);
        // v1.3: geteilte Eintraege koennen erneut geteilt werden (Post-Update)
        var canShare = e.q_good || e.nsv;
        var share = '';
        if (canShare) {
          var label = e.shared_post_id ? '\uD83D\uDD04 Update teilen' : '\uD83C\uDF89 Teilen (+5 P.)';
          share = '<button class="gl-dy-share" data-share="' + e.id + '" data-photo="' + (e.photo_url ? '1' : '0') + '">' + label + '</button>';
        } else if (e.shared_post_id) {
          share = '<span class="gl-dy-shared">\u2713 In der Community geteilt</span>';
        }
        return '<div class="gl-dy-entry">' +
          '<div class="gl-dy-e-head"><span>' + date + '</span><span class="gl-dy-e-meta">' + meta.join(' \u00b7 ') + '</span></div>' +
          (e.q_good ? '<div class="gl-dy-e-txt">\u2705 ' + esc(e.q_good) + '</div>' : '') +
          (e.nsv ? '<div class="gl-dy-e-nsv">\uD83C\uDFC6 ' + esc(e.nsv) + '</div>' : '') +
          (e.q_bad ? '<div class="gl-dy-e-txt">\u26A0\uFE0F ' + esc(e.q_bad) + '</div>' : '') +
          (e.photo_url ? '<img class="gl-dy-e-photo" src="' + esc(e.photo_url) + '" loading="lazy">' : '') +
          share +
        '</div>';
      }).join('') + '</div>';
    b.querySelectorAll('.gl-dy-share[data-share]').forEach(function (btn) {
      btn.onclick = function () { shareEntry(parseInt(btn.dataset.share, 10), btn, btn.dataset.photo === '1'); };
    });
  }

  function sparkline(vals) {
    var w = 560, h = 80, pad = 6;
    var min = Math.min.apply(null, vals), max = Math.max.apply(null, vals);
    var span = (max - min) || 1;
    var pts = vals.map(function (v, i) {
      var x = pad + (i * (w - 2 * pad)) / Math.max(vals.length - 1, 1);
      var y = h - pad - ((v - min) / span) * (h - 2 * pad);
      return x.toFixed(1) + ',' + y.toFixed(1);
    }).join(' ');
    return '<svg class="gl-dy-chart" viewBox="0 0 ' + w + ' ' + h + '" preserveAspectRatio="none">' +
      '<polyline points="' + pts + '" fill="none" stroke="#00a884" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>' +
      '<div style="display:flex;justify-content:space-between;font-size:11px;color:#94a3b8;margin-bottom:10px"><span>' + min.toLocaleString('de-DE') + ' kg</span><span>' + max.toLocaleString('de-DE') + ' kg</span></div>';
  }

  // ── WOCHEN-RUECKBLICK ──
  async function renderWoche() {
    var b = document.getElementById('gl-dy-body');
    if (!b) return;
    b.innerHTML = '<div class="gl-dy-card"><div class="gl-dy-empty"><span class="gl-dy-ai-badge">KI-Coach</span><br>Dein KI-Wochen-R\u00fcckblick wird erstellt \u2026</div></div>';
    try {
      var r = await API.get('/diary/week-summary');
      if (r && r.summary) {
        b.innerHTML = '<div class="gl-dy-card"><span class="gl-dy-ai-badge">KI-Coach \u00b7 Wochen-R\u00fcckblick</span>' +
          '<div style="font-size:14px;line-height:1.6;color:#334155;margin-top:8px;white-space:pre-wrap">' + esc(r.summary) + '</div></div>';
      } else {
        b.innerHTML = '<div class="gl-dy-card"><div class="gl-dy-empty">' + esc((r && r.message) || 'Noch nicht genug Eintr\u00e4ge diese Woche \u2014 check t\u00e4glich ein!') + '</div></div>';
      }
    } catch (e) {
      b.innerHTML = '<div class="gl-dy-card"><div class="gl-dy-empty">R\u00fcckblick konnte nicht geladen werden.</div></div>';
    }
  }

  // ── Global + Route ──
  window.GlDiary = { render: renderInto };

  async function PageDiary(_, el) {
    if (typeof Layout !== 'undefined' && Layout.setTitle) Layout.setTitle('Erfolgs-Tagebuch');
    await renderInto(el);
  }
  if (typeof Router !== 'undefined' && Router.add) {
    Router.add('/diary', PageDiary, { auth: true });
    console.log('[member-diary v1.6] route + global registered');
  }
})();
