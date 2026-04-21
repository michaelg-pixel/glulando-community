<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>FitTrack Pro</title>
<link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<style>
  :root {
    --bg: #0a0a0f;
    --surface: #12121a;
    --card: #1a1a26;
    --border: #2a2a3d;
    --accent: #00e5ff;
    --accent2: #ff4d6d;
    --accent3: #a8ff78;
    --text: #e8e8f0;
    --muted: #6b6b8a;
    --grad: linear-gradient(135deg, #00e5ff 0%, #0052d4 100%);
  }
  *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
  body {
    background: var(--bg);
    color: var(--text);
    font-family: 'DM Sans', sans-serif;
    min-height: 100vh;
    overflow-x: hidden;
  }
  body::before {
    content: '';
    position: fixed;
    top: -200px; left: -200px;
    width: 600px; height: 600px;
    background: radial-gradient(circle, rgba(0,229,255,0.06) 0%, transparent 70%);
    pointer-events: none; z-index: 0;
  }
  body::after {
    content: '';
    position: fixed;
    bottom: -200px; right: -200px;
    width: 500px; height: 500px;
    background: radial-gradient(circle, rgba(255,77,109,0.06) 0%, transparent 70%);
    pointer-events: none; z-index: 0;
  }

  /* NAV */
  nav {
    position: sticky; top: 0; z-index: 100;
    background: rgba(10,10,15,0.95);
    backdrop-filter: blur(16px);
    border-bottom: 1px solid var(--border);
    padding: 0 24px;
    display: flex; align-items: center; justify-content: space-between;
    height: 64px;
  }
  .logo { font-family: 'Bebas Neue', sans-serif; font-size: 28px; letter-spacing: 3px; color: var(--accent); }
  .logo span { color: var(--accent2); }
  .nav-tabs { display: flex; gap: 4px; }
  .nav-tab {
    padding: 8px 18px; border-radius: 8px; border: none; cursor: pointer;
    font-family: 'DM Sans', sans-serif; font-size: 14px; font-weight: 500;
    background: transparent; color: var(--muted); transition: all .2s;
  }
  .nav-tab:hover { color: var(--text); background: var(--card); }
  .nav-tab.active { background: var(--card); color: var(--accent); border: 1px solid rgba(0,229,255,0.3); }

  /* USER SWITCHER */
  .user-bar { display: flex; gap: 8px; align-items: center; }
  .user-btn {
    display: flex; align-items: center; gap: 8px;
    padding: 7px 14px; border-radius: 20px; border: 1px solid var(--border);
    background: var(--card); cursor: pointer; font-size: 13px; color: var(--muted);
    transition: all .2s; font-family: inherit;
  }
  /* FIX #5: separate active colors per user */
  .u1.active { border-color: var(--accent); color: var(--accent); }
  .u2.active { border-color: var(--accent2); color: var(--accent2); }
  .user-avatar {
    width: 26px; height: 26px; border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    font-weight: 700; font-size: 11px; text-transform: uppercase;
  }
  .u1 .user-avatar { background: rgba(0,229,255,0.2); color: var(--accent); }
  .u2 .user-avatar { background: rgba(255,77,109,0.2); color: var(--accent2); }

  /* MAIN */
  main { position: relative; z-index: 1; max-width: 1100px; margin: 0 auto; padding: 32px 24px; }

  h2 { font-family: 'Bebas Neue', sans-serif; font-size: 36px; letter-spacing: 2px; margin-bottom: 8px; }
  h3 { font-size: 15px; font-weight: 500; color: var(--muted); margin-bottom: 24px; }

  .page { display: none; }
  .page.active { display: block; animation: fadeIn .3s ease; }
  @keyframes fadeIn { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: translateY(0); } }

  /* SETTINGS */
  .setup-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
  .card { background: var(--card); border: 1px solid var(--border); border-radius: 16px; padding: 24px; }
  .card-title { font-size: 12px; font-weight: 600; letter-spacing: 1.5px; text-transform: uppercase; color: var(--muted); margin-bottom: 16px; }
  label { display: block; font-size: 13px; color: var(--muted); margin-bottom: 6px; margin-top: 14px; }
  label:first-of-type { margin-top: 0; }
  input[type="text"], input[type="number"] {
    width: 100%; padding: 10px 14px; border-radius: 10px;
    background: var(--surface); border: 1px solid var(--border);
    color: var(--text); font-family: inherit; font-size: 14px;
    outline: none; transition: border .2s;
  }
  input:focus { border-color: var(--accent); }
  .exercise-list { display: flex; flex-direction: column; gap: 10px; }
  .ex-row { display: flex; gap: 10px; align-items: center; }
  .ex-num {
    width: 28px; height: 28px; border-radius: 8px; background: rgba(0,229,255,0.1);
    color: var(--accent); font-size: 12px; font-weight: 700;
    display: flex; align-items: center; justify-content: center; flex-shrink: 0;
  }
  .btn {
    padding: 12px 24px; border-radius: 12px; border: none; cursor: pointer;
    font-family: inherit; font-size: 14px; font-weight: 600; transition: all .2s;
  }
  .btn-primary { background: var(--grad); color: #fff; }
  .btn-primary:hover { opacity: 0.85; transform: translateY(-1px); }
  .btn-ghost { background: transparent; border: 1px solid var(--border); color: var(--muted); }
  .btn-ghost:hover { border-color: var(--accent); color: var(--accent); }
  .save-row { margin-top: 20px; display: flex; justify-content: flex-end; }

  /* TRACKER */
  .tracker-header { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 28px; }
  .current-user-badge {
    display: flex; align-items: center; gap: 10px;
    padding: 10px 18px; border-radius: 12px; background: var(--card); border: 1px solid var(--border);
  }
  .current-user-badge .dot { width: 8px; height: 8px; border-radius: 50%; }
  .dot-1 { background: var(--accent); }
  .dot-2 { background: var(--accent2); }

  .exercise-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; margin-bottom: 28px; }
  .ex-card {
    background: var(--card); border: 1px solid var(--border); border-radius: 16px;
    padding: 20px; cursor: pointer; transition: all .25s; position: relative; overflow: hidden;
  }
  .ex-card::before {
    content: ''; position: absolute; top: 0; left: 0; right: 0; height: 3px;
    background: var(--grad); opacity: 0; transition: opacity .2s;
  }
  .ex-card:hover { border-color: rgba(0,229,255,0.4); transform: translateY(-2px); }
  .ex-card:hover::before { opacity: 1; }
  .ex-card.selected { border-color: var(--accent); }
  .ex-card.selected::before { opacity: 1; }
  .ex-card-name { font-size: 15px; font-weight: 600; margin-bottom: 8px; }
  .ex-card-total { font-size: 12px; color: var(--muted); }
  .ex-card-total span { color: var(--accent); font-weight: 600; }

  /* TIMER */
  .timer-block {
    background: var(--card); border: 1px solid var(--border); border-radius: 20px; padding: 32px;
    text-align: center; position: relative; overflow: hidden;
  }
  .timer-bg {
    position: absolute; inset: 0;
    background: radial-gradient(ellipse at center top, rgba(0,229,255,0.04) 0%, transparent 70%);
    pointer-events: none;
  }
  .selected-ex-name { font-size: 13px; letter-spacing: 2px; text-transform: uppercase; color: var(--muted); margin-bottom: 8px; }
  .timer-display {
    font-family: 'Bebas Neue', sans-serif; font-size: 88px; letter-spacing: 6px;
    color: var(--accent); line-height: 1; margin: 12px 0;
    text-shadow: 0 0 40px rgba(0,229,255,0.3);
    transition: color .3s;
  }
  .timer-display.running { color: var(--accent3); text-shadow: 0 0 40px rgba(168,255,120,0.3); }
  .timer-controls { display: flex; gap: 12px; justify-content: center; margin-top: 20px; flex-wrap: wrap; }
  .btn-timer {
    padding: 14px 32px; border-radius: 50px; border: none; cursor: pointer;
    font-family: inherit; font-size: 15px; font-weight: 700; transition: all .2s; letter-spacing: 0.5px;
  }
  .btn-start { background: linear-gradient(135deg, var(--accent3), #00c853); color: #000; }
  .btn-stop { background: linear-gradient(135deg, var(--accent2), #c62828); color: #fff; }
  .btn-timer:hover { transform: scale(1.04); }
  .btn-timer:disabled { opacity: 0.3; cursor: not-allowed; transform: none; }

  /* VOICE */
  .voice-area {
    margin-top: 20px; padding: 14px 20px; background: var(--surface);
    border: 1px solid var(--border); border-radius: 12px;
    display: flex; align-items: center; gap: 12px;
  }
  .voice-indicator { width: 10px; height: 10px; border-radius: 50%; background: var(--muted); transition: all .3s; flex-shrink: 0; }
  .voice-indicator.listening { background: var(--accent2); animation: pulse 1s infinite; }
  @keyframes pulse { 0%,100% { opacity: 1; transform: scale(1); } 50% { opacity: 0.5; transform: scale(1.4); } }
  .voice-text { font-size: 13px; color: var(--muted); flex: 1; }
  .btn-voice {
    padding: 8px 16px; border-radius: 8px; border: 1px solid var(--border);
    background: transparent; color: var(--muted); font-family: inherit; font-size: 12px;
    cursor: pointer; transition: all .2s;
  }
  .btn-voice:hover, .btn-voice.active { border-color: var(--accent2); color: var(--accent2); }

  /* LOG */
  .log-block { background: var(--card); border: 1px solid var(--border); border-radius: 16px; margin-top: 20px; overflow: hidden; }
  .log-header { padding: 16px 20px; border-bottom: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; }
  .log-title { font-size: 12px; font-weight: 600; letter-spacing: 1.5px; text-transform: uppercase; color: var(--muted); }
  .log-list { max-height: 240px; overflow-y: auto; }
  .log-item { padding: 12px 20px; border-bottom: 1px solid rgba(255,255,255,0.04); display: flex; align-items: center; gap: 12px; font-size: 13px; }
  .log-item:last-child { border-bottom: none; }
  .log-ex { font-weight: 600; flex: 1; }
  .log-dur { color: var(--accent); font-weight: 600; font-size: 14px; }
  .log-date { color: var(--muted); font-size: 12px; }
  .log-empty { padding: 32px; text-align: center; color: var(--muted); font-size: 14px; }

  /* ANALYSIS */
  .analysis-top { display: flex; gap: 16px; margin-bottom: 20px; align-items: center; }
  .filter-row { display: flex; gap: 8px; }
  .filter-btn {
    padding: 8px 16px; border-radius: 8px; border: 1px solid var(--border);
    background: transparent; color: var(--muted); font-family: inherit; font-size: 13px; cursor: pointer;
    transition: all .2s;
  }
  .filter-btn.active { background: var(--card); border-color: var(--accent); color: var(--accent); }
  .chart-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 24px; }
  .chart-card { background: var(--card); border: 1px solid var(--border); border-radius: 16px; padding: 24px; }
  .chart-card.full { grid-column: 1 / -1; }
  .chart-label { font-size: 12px; font-weight: 600; letter-spacing: 1.5px; text-transform: uppercase; color: var(--muted); margin-bottom: 16px; }
  .chart-wrap { position: relative; height: 220px; }
  /* FIX #7: no-data placeholder */
  .no-data {
    height: 220px; display: flex; align-items: center; justify-content: center;
    color: var(--muted); font-size: 14px; flex-direction: column; gap: 8px;
  }
  .no-data span { font-size: 32px; }
  .stats-row { display: grid; grid-template-columns: repeat(4,1fr); gap: 16px; margin-bottom: 24px; }
  .stat-card { background: var(--card); border: 1px solid var(--border); border-radius: 14px; padding: 20px; text-align: center; }
  .stat-val { font-family: 'Bebas Neue', sans-serif; font-size: 40px; color: var(--accent); letter-spacing: 1px; line-height: 1; }
  .stat-label { font-size: 12px; color: var(--muted); margin-top: 6px; }

  /* TOAST */
  .toast {
    position: fixed; bottom: 24px; left: 50%; transform: translateX(-50%) translateY(80px);
    background: var(--card); border: 1px solid var(--border); border-radius: 12px;
    padding: 12px 24px; font-size: 14px; font-weight: 500; z-index: 999;
    transition: transform .3s; white-space: nowrap;
  }
  .toast.show { transform: translateX(-50%) translateY(0); }
  .toast.ok { border-color: var(--accent3); color: var(--accent3); }
  .toast.warn { border-color: var(--accent2); color: var(--accent2); }

  @media(max-width:700px) {
    .setup-grid, .chart-grid, .stats-row { grid-template-columns: 1fr; }
    .chart-card.full { grid-column: 1; }
    .timer-display { font-size: 64px; }
    nav { padding: 0 16px; }
    .nav-tabs .nav-tab { padding: 8px 12px; font-size: 13px; }
    main { padding: 20px 16px; }
  }
</style>
</head>
<body>

<nav>
  <div class="logo">FIT<span>TRACK</span></div>
  <div class="nav-tabs">
    <button class="nav-tab active" onclick="showPage('tracker')">⏱ Training</button>
    <button class="nav-tab" onclick="showPage('analysis')">📊 Analyse</button>
    <button class="nav-tab" onclick="showPage('settings')">⚙️ Setup</button>
  </div>
  <div class="user-bar">
    <button class="user-btn u1" id="btn-u1" onclick="switchUser(0)">
      <div class="user-avatar" id="av1">U1</div>
      <span id="uname1">User 1</span>
    </button>
    <button class="user-btn u2" id="btn-u2" onclick="switchUser(1)">
      <div class="user-avatar" id="av2">U2</div>
      <span id="uname2">User 2</span>
    </button>
  </div>
</nav>

<main>

<!-- TRACKER PAGE -->
<div class="page active" id="page-tracker">
  <div class="tracker-header">
    <div>
      <h2>Training</h2>
      <h3>Wähle eine Übung und starte den Timer</h3>
    </div>
    <div class="current-user-badge" id="current-badge">
      <div class="dot dot-1" id="badge-dot"></div>
      <span id="badge-name">User 1</span>
    </div>
  </div>

  <div class="exercise-grid" id="ex-grid"></div>

  <div class="timer-block">
    <div class="timer-bg"></div>
    <div class="selected-ex-name" id="timer-ex-name">Keine Übung gewählt</div>
    <div class="timer-display" id="timer-display">00:00:00</div>
    <div class="timer-controls">
      <button class="btn-timer btn-start" id="btn-start" onclick="startTimer()" disabled>▶ START</button>
      <button class="btn-timer btn-stop" id="btn-stop" onclick="stopTimer()" disabled>■ STOP</button>
    </div>
    <div class="voice-area">
      <div class="voice-indicator" id="voice-dot"></div>
      <div class="voice-text" id="voice-text">Spracheingabe: Sag "Start" oder "Stop"</div>
      <button class="btn-voice" id="btn-voice" onclick="toggleVoice()">🎤 Aktivieren</button>
    </div>
  </div>

  <div class="log-block">
    <div class="log-header">
      <span class="log-title">Heutige Einheiten</span>
      <span style="font-size:13px;color:var(--muted)" id="log-user-label"></span>
    </div>
    <div class="log-list" id="log-list">
      <div class="log-empty">Noch keine Einträge heute</div>
    </div>
  </div>
</div>

<!-- ANALYSIS PAGE -->
<div class="page" id="page-analysis">
  <h2>Analyse</h2>
  <h3>Fortschritt im Überblick</h3>

  <div class="analysis-top">
    <div class="filter-row">
      <button class="filter-btn active" onclick="setFilter('week',this)">Woche</button>
      <button class="filter-btn" onclick="setFilter('month',this)">Monat</button>
      <button class="filter-btn" onclick="setFilter('all',this)">Gesamt</button>
    </div>
    <!-- FIX #10: beide Buttons ohne initiales 'active' - wird durch updateAnaUserBtns() gesetzt -->
    <div style="margin-left:auto;display:flex;gap:8px;">
      <button class="filter-btn" id="ana-u1" onclick="setAnaUser(0,this)">User 1</button>
      <button class="filter-btn" id="ana-u2" onclick="setAnaUser(1,this)">User 2</button>
    </div>
  </div>

  <div class="stats-row">
    <div class="stat-card"><div class="stat-val" id="s-total">0</div><div class="stat-label">Einheiten gesamt</div></div>
    <div class="stat-card"><div class="stat-val" id="s-time">0m</div><div class="stat-label">Zeit gesamt</div></div>
    <div class="stat-card"><div class="stat-val" id="s-days">0</div><div class="stat-label">Aktive Tage</div></div>
    <div class="stat-card"><div class="stat-val" id="s-avg">0m</div><div class="stat-label">Ø pro Einheit</div></div>
  </div>

  <div class="chart-grid">
    <div class="chart-card full">
      <div class="chart-label">Trainingszeit pro Tag (Minuten)</div>
      <div id="wrap-daily"><div class="chart-wrap"><canvas id="chart-daily"></canvas></div></div>
    </div>
    <div class="chart-card">
      <div class="chart-label">Übungen Verteilung</div>
      <div id="wrap-pie"><div class="chart-wrap"><canvas id="chart-pie"></canvas></div></div>
    </div>
    <div class="chart-card">
      <div class="chart-label">Wöchentliche Zusammenfassung</div>
      <div id="wrap-weekly"><div class="chart-wrap"><canvas id="chart-weekly"></canvas></div></div>
    </div>
  </div>
</div>

<!-- SETTINGS PAGE -->
<div class="page" id="page-settings">
  <h2>Setup</h2>
  <h3>Nutzer & Übungen konfigurieren</h3>
  <div class="setup-grid">
    <div class="card">
      <div class="card-title">👤 Nutzer 1</div>
      <label>Name</label>
      <input type="text" id="cfg-u1-name" placeholder="Vorname eingeben">
    </div>
    <div class="card">
      <div class="card-title">👤 Nutzer 2</div>
      <label>Name</label>
      <input type="text" id="cfg-u2-name" placeholder="Vorname eingeben">
    </div>
    <div class="card" style="grid-column:1/-1;">
      <div class="card-title">🏋️ Übungen (gilt für beide Nutzer)</div>
      <div class="exercise-list" id="cfg-exercises"></div>
      <div class="save-row">
        <button class="btn btn-ghost" style="margin-right:10px" onclick="resetData()">🗑 Alle Daten löschen</button>
        <button class="btn btn-primary" onclick="saveSettings()">💾 Einstellungen speichern</button>
      </div>
    </div>
  </div>
</div>

</main>

<div class="toast" id="toast"></div>

<script>
// ==================== HELPERS ====================
// FIX #3/#4: Safe HTML escaping to prevent XSS
function esc(str) {
  const d = document.createElement('div');
  d.textContent = String(str);
  return d.innerHTML;
}

// ==================== DATA ====================
const STORAGE_KEY = 'fittrack_v2';

function defaultState() {
  return {
    users: [
      { name: 'User 1', log: [] },
      { name: 'User 2', log: [] }
    ],
    exercises: ['Liegestütze', 'Kniebeugen', 'Planke', 'Sit-ups', 'Burpees'],
    activeUser: 0
  };
}

function load() {
  try { return JSON.parse(localStorage.getItem(STORAGE_KEY)) || defaultState(); } catch(e) { return defaultState(); }
}
function save(s) { localStorage.setItem(STORAGE_KEY, JSON.stringify(s)); }

let state = load();
let timerInterval = null;
let timerSeconds = 0;
let timerRunning = false;
let selectedEx = null;
let voiceActive = false;
let recognition = null;
let chartDaily = null, chartPie = null, chartWeekly = null;
let anaFilter = 'week';
let anaUserIdx = null; // null = activeUser

// ==================== INIT ====================
function init() {
  renderSettings();
  renderUserBar();
  renderExerciseGrid();
  renderLog();
  updateAnaUserBtns();
}

function renderUserBar() {
  const s = state;
  document.getElementById('uname1').textContent = s.users[0].name;
  document.getElementById('uname2').textContent = s.users[1].name;
  document.getElementById('av1').textContent = s.users[0].name.substring(0,2).toUpperCase();
  document.getElementById('av2').textContent = s.users[1].name.substring(0,2).toUpperCase();
  // FIX #5: class-based colors, no single .user-btn.active that overrides u2 color
  document.getElementById('btn-u1').classList.toggle('active', s.activeUser === 0);
  document.getElementById('btn-u2').classList.toggle('active', s.activeUser === 1);
  document.getElementById('badge-name').textContent = s.users[s.activeUser].name;
  document.getElementById('badge-dot').className = 'dot dot-' + (s.activeUser + 1);
  document.getElementById('log-user-label').textContent = s.users[s.activeUser].name;
  updateAnaUserBtns();
}

function updateAnaUserBtns() {
  const s = state;
  const b1 = document.getElementById('ana-u1');
  const b2 = document.getElementById('ana-u2');
  b1.textContent = s.users[0].name;
  b2.textContent = s.users[1].name;
  const ai = anaUserIdx !== null ? anaUserIdx : s.activeUser;
  b1.classList.toggle('active', ai === 0);
  b2.classList.toggle('active', ai === 1);
}

function switchUser(idx) {
  if (timerRunning) { showToast('Bitte zuerst den Timer stoppen!', 'warn'); return; }
  state.activeUser = idx;
  // FIX #6: reset analysis user selection so analysis follows active user
  anaUserIdx = null;
  save(state);
  renderUserBar();
  renderExerciseGrid();
  renderLog();
  selectedEx = null;
  resetTimerDisplay();
  document.getElementById('btn-start').disabled = true;
  document.getElementById('btn-stop').disabled = true;
  document.getElementById('timer-ex-name').textContent = 'Keine Übung gewählt';
  showToast('Gewechselt zu ' + state.users[idx].name, 'ok');
}

// ==================== SETTINGS ====================
function renderSettings() {
  const s = state;
  document.getElementById('cfg-u1-name').value = s.users[0].name;
  document.getElementById('cfg-u2-name').value = s.users[1].name;
  const cont = document.getElementById('cfg-exercises');
  cont.innerHTML = '';
  for (let i = 0; i < 5; i++) {
    const row = document.createElement('div');
    row.className = 'ex-row';
    const num = document.createElement('div');
    num.className = 'ex-num';
    num.textContent = i + 1;
    const inp = document.createElement('input');
    inp.type = 'text';
    inp.id = 'ex-' + i;
    inp.placeholder = 'Übung ' + (i + 1);
    // FIX #4: use .value property, not innerHTML attribute — safe from XSS
    inp.value = s.exercises[i] || '';
    row.appendChild(num);
    row.appendChild(inp);
    cont.appendChild(row);
  }
}

function saveSettings() {
  state.users[0].name = document.getElementById('cfg-u1-name').value.trim() || 'User 1';
  state.users[1].name = document.getElementById('cfg-u2-name').value.trim() || 'User 2';
  state.exercises = [];
  for (let i = 0; i < 5; i++) {
    const v = document.getElementById('ex-' + i).value.trim();
    state.exercises.push(v || ('Übung ' + (i + 1)));
  }
  save(state);
  renderUserBar();
  renderExerciseGrid();
  renderLog();
  showToast('Einstellungen gespeichert ✓', 'ok');
}

function resetData() {
  if (!confirm('Wirklich alle Trainingsdaten löschen?')) return;
  state.users[0].log = [];
  state.users[1].log = [];
  save(state);
  renderLog();
  renderExerciseGrid();
  showToast('Daten gelöscht', 'warn');
}

// ==================== EXERCISE GRID ====================
function renderExerciseGrid() {
  const grid = document.getElementById('ex-grid');
  grid.innerHTML = '';
  const u = state.users[state.activeUser];
  state.exercises.forEach((ex, i) => {
    const total = u.log.filter(l => l.ex === i).reduce((a, b) => a + b.dur, 0);
    const card = document.createElement('div');
    card.className = 'ex-card' + (selectedEx === i ? ' selected' : '');
    // FIX #3: use textContent for user-supplied strings, not innerHTML
    const nameDiv = document.createElement('div');
    nameDiv.className = 'ex-card-name';
    nameDiv.textContent = ex || ('Übung ' + (i + 1));
    const totalDiv = document.createElement('div');
    totalDiv.className = 'ex-card-total';
    totalDiv.innerHTML = 'Gesamt: <span>' + esc(fmtDur(total)) + '</span>';
    card.appendChild(nameDiv);
    card.appendChild(totalDiv);
    card.onclick = () => selectExercise(i);
    grid.appendChild(card);
  });
}

function selectExercise(idx) {
  if (timerRunning) return;
  selectedEx = idx;
  renderExerciseGrid();
  document.getElementById('timer-ex-name').textContent = state.exercises[idx];
  document.getElementById('btn-start').disabled = false;
  document.getElementById('btn-stop').disabled = true;
}

// ==================== TIMER ====================
function startTimer() {
  if (selectedEx === null) return;
  // FIX #1: always clear existing interval first to prevent double-interval bug
  clearInterval(timerInterval);
  timerRunning = true;
  timerSeconds = 0;
  document.getElementById('timer-display').classList.add('running');
  document.getElementById('btn-start').disabled = true;
  document.getElementById('btn-stop').disabled = false;
  timerInterval = setInterval(() => {
    timerSeconds++;
    document.getElementById('timer-display').textContent = fmtTime(timerSeconds);
  }, 1000);
}

function stopTimer() {
  if (!timerRunning) return;
  clearInterval(timerInterval);
  timerInterval = null;
  timerRunning = false;
  document.getElementById('timer-display').classList.remove('running');
  document.getElementById('btn-start').disabled = false;
  document.getElementById('btn-stop').disabled = true;
  if (timerSeconds < 2) { showToast('Zu kurz – nicht gespeichert', 'warn'); resetTimerDisplay(); return; }
  const entry = { ex: selectedEx, dur: timerSeconds, ts: Date.now() };
  state.users[state.activeUser].log.push(entry);
  save(state);
  renderLog();
  renderExerciseGrid();
  showToast('✓ ' + fmtTime(timerSeconds) + ' für ' + state.exercises[selectedEx] + ' gespeichert', 'ok');
  resetTimerDisplay();
}

function resetTimerDisplay() {
  timerSeconds = 0;
  document.getElementById('timer-display').textContent = '00:00:00';
}

function fmtTime(s) {
  const h = String(Math.floor(s / 3600)).padStart(2, '0');
  const m = String(Math.floor((s % 3600) / 60)).padStart(2, '0');
  const ss = String(s % 60).padStart(2, '0');
  return `${h}:${m}:${ss}`;
}
function fmtDur(s) {
  if (s === 0) return '0s';
  if (s < 60) return s + 's';
  if (s < 3600) return Math.round(s / 60) + 'min';
  return (s / 3600).toFixed(1) + 'h';
}

// ==================== LOG ====================
function renderLog() {
  const list = document.getElementById('log-list');
  const today = new Date(); today.setHours(0, 0, 0, 0);
  const entries = state.users[state.activeUser].log.filter(e => new Date(e.ts) >= today).slice().reverse();
  if (!entries.length) {
    list.innerHTML = '<div class="log-empty">Noch keine Einträge heute</div>';
    return;
  }
  // FIX #3: build log items safely with DOM methods
  list.innerHTML = '';
  entries.forEach(e => {
    const item = document.createElement('div');
    item.className = 'log-item';

    const exName = document.createElement('div');
    exName.className = 'log-ex';
    exName.textContent = state.exercises[e.ex] || 'Übung';

    const dur = document.createElement('div');
    dur.className = 'log-dur';
    dur.textContent = fmtTime(e.dur);

    const date = document.createElement('div');
    date.className = 'log-date';
    date.textContent = new Date(e.ts).toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' });

    item.appendChild(exName);
    item.appendChild(dur);
    item.appendChild(date);
    list.appendChild(item);
  });
}

// ==================== VOICE ====================
function toggleVoice() {
  if (!('webkitSpeechRecognition' in window) && !('SpeechRecognition' in window)) {
    showToast('Spracheingabe nicht unterstützt (Chrome/Edge)', 'warn');
    return;
  }
  if (voiceActive) { stopVoice(); return; }
  startVoice();
}

function startVoice() {
  const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
  recognition = new SR();
  recognition.lang = 'de-DE';
  recognition.continuous = true;
  recognition.interimResults = false;

  recognition.onresult = (ev) => {
    const t = ev.results[ev.results.length - 1][0].transcript.trim().toLowerCase();
    document.getElementById('voice-text').textContent = '🎙 "' + t + '"';
    if (t.includes('start') || t.includes('starten')) { if (!timerRunning && selectedEx !== null) startTimer(); }
    if (t.includes('stop') || t.includes('stopp')) { if (timerRunning) stopTimer(); }
  };

  // FIX #2: proper error handling — show message and reset UI instead of silently failing
  recognition.onerror = (ev) => {
    const msg = ev.error === 'not-allowed'
      ? '❌ Mikrofon-Zugriff verweigert'
      : ev.error === 'no-speech'
      ? 'Kein Ton erkannt – weiter zuhören ...'
      : '⚠ Fehler: ' + ev.error;
    document.getElementById('voice-text').textContent = msg;
    // For permanent errors: reset voice state completely
    if (['not-allowed', 'service-not-allowed', 'audio-capture'].includes(ev.error)) {
      voiceActive = false;
      recognition.onend = null;
      document.getElementById('voice-dot').classList.remove('listening');
      document.getElementById('btn-voice').classList.remove('active');
      document.getElementById('btn-voice').textContent = '🎤 Aktivieren';
      showToast(msg, 'warn');
    }
  };

  recognition.onend = () => {
    // Only restart if still supposed to be active (not stopped by user or fatal error)
    if (voiceActive) {
      try { recognition.start(); } catch(e) { /* already starting */ }
    }
  };

  try {
    recognition.start();
    voiceActive = true;
    document.getElementById('voice-dot').classList.add('listening');
    document.getElementById('btn-voice').classList.add('active');
    document.getElementById('btn-voice').textContent = '🔴 Aktiv';
    document.getElementById('voice-text').textContent = 'Höre zu ... Sag "Start" oder "Stop"';
  } catch(e) {
    showToast('Spracheingabe konnte nicht gestartet werden', 'warn');
  }
}

function stopVoice() {
  voiceActive = false;
  if (recognition) {
    recognition.onend = null;
    recognition.onerror = null;
    try { recognition.stop(); } catch(e) {}
    recognition = null;
  }
  document.getElementById('voice-dot').classList.remove('listening');
  document.getElementById('btn-voice').classList.remove('active');
  document.getElementById('btn-voice').textContent = '🎤 Aktivieren';
  document.getElementById('voice-text').textContent = 'Spracheingabe: Sag "Start" oder "Stop"';
}

// ==================== ANALYSIS ====================
function setFilter(f, btn) {
  anaFilter = f;
  document.querySelectorAll('.filter-row .filter-btn').forEach(b => b.classList.remove('active'));
  btn.classList.add('active');
  renderAnalysis();
}

function setAnaUser(idx) {
  anaUserIdx = idx;
  updateAnaUserBtns();
  renderAnalysis();
}

function getAnaLog() {
  const idx = anaUserIdx !== null ? anaUserIdx : state.activeUser;
  return state.users[idx].log;
}

function filterLog(log) {
  const now = Date.now();
  if (anaFilter === 'week') return log.filter(e => now - e.ts < 7 * 86400000);
  if (anaFilter === 'month') return log.filter(e => now - e.ts < 30 * 86400000);
  return log;
}

// FIX #7: helper to show "no data" placeholder instead of empty chart
function showNoData(wrapperId, canvasId) {
  const wrap = document.getElementById(wrapperId);
  wrap.innerHTML = '<div class="no-data"><span>📭</span>Keine Daten im gewählten Zeitraum</div>';
}
function ensureCanvas(wrapperId, canvasId) {
  const wrap = document.getElementById(wrapperId);
  if (!wrap.querySelector('canvas')) {
    wrap.innerHTML = '<div class="chart-wrap"><canvas id="' + canvasId + '"></canvas></div>';
  }
}

function renderAnalysis() {
  const log = filterLog(getAnaLog());
  const totalUnits = log.length;
  const totalSec = log.reduce((a, b) => a + b.dur, 0);
  const days = new Set(log.map(e => new Date(e.ts).toDateString())).size;
  const avg = totalUnits ? Math.round(totalSec / totalUnits) : 0;

  document.getElementById('s-total').textContent = totalUnits;
  document.getElementById('s-time').textContent = totalSec < 3600 ? Math.round(totalSec / 60) + 'm' : (totalSec / 3600).toFixed(1) + 'h';
  document.getElementById('s-days').textContent = days;
  document.getElementById('s-avg').textContent = Math.round(avg / 60) + 'm';

  renderDailyChart(log);
  renderPieChart(log);
  renderWeeklyChart(log);
}

function renderDailyChart(log) {
  const map = {};
  log.forEach(e => {
    const d = new Date(e.ts).toDateString();
    map[d] = (map[d] || 0) + e.dur;
  });
  const n = anaFilter === 'week' ? 7 : anaFilter === 'month' ? 30 : Math.max(7, Object.keys(map).length);
  const dates = [], vals = [];
  for (let i = n - 1; i >= 0; i--) {
    const d = new Date(); d.setDate(d.getDate() - i); d.setHours(0, 0, 0, 0);
    dates.push(d.toLocaleDateString('de-DE', { weekday: 'short', day: 'numeric' }));
    vals.push(Math.round((map[d.toDateString()] || 0) / 60));
  }
  const hasData = vals.some(v => v > 0);
  if (!hasData) { if (chartDaily) { chartDaily.destroy(); chartDaily = null; } showNoData('wrap-daily', 'chart-daily'); return; }
  ensureCanvas('wrap-daily', 'chart-daily');
  const ctx = document.getElementById('chart-daily').getContext('2d');
  if (chartDaily) chartDaily.destroy();
  chartDaily = new Chart(ctx, {
    type: 'bar',
    data: { labels: dates, datasets: [{ label: 'Minuten', data: vals, backgroundColor: 'rgba(0,229,255,0.7)', borderRadius: 6, borderSkipped: false }] },
    options: chartOpts('Minuten')
  });
}

function renderPieChart(log) {
  const map = {};
  log.forEach(e => { map[e.ex] = (map[e.ex] || 0) + e.dur; });
  const keys = Object.keys(map);
  // FIX #7: show placeholder if no data
  if (!keys.length) { if (chartPie) { chartPie.destroy(); chartPie = null; } showNoData('wrap-pie', 'chart-pie'); return; }
  ensureCanvas('wrap-pie', 'chart-pie');
  const labels = keys.map(i => state.exercises[i] || ('Übung ' + (+i + 1)));
  const data = keys.map(k => Math.round(map[k] / 60));
  const colors = ['rgba(0,229,255,0.8)', 'rgba(255,77,109,0.8)', 'rgba(168,255,120,0.8)', 'rgba(255,200,0,0.8)', 'rgba(180,100,255,0.8)'];
  const ctx = document.getElementById('chart-pie').getContext('2d');
  if (chartPie) chartPie.destroy();
  chartPie = new Chart(ctx, {
    type: 'doughnut',
    data: { labels, datasets: [{ data, backgroundColor: colors.slice(0, data.length), borderWidth: 0 }] },
    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { labels: { color: '#e8e8f0', font: { family: 'DM Sans' } } } } }
  });
}

function renderWeeklyChart(log) {
  const map = {};
  log.forEach(e => {
    const week = getWeekNum(new Date(e.ts));
    map[week] = (map[week] || 0) + e.dur;
  });
  const weeks = Object.keys(map).sort();
  // FIX #7: show placeholder if no data
  if (!weeks.length) { if (chartWeekly) { chartWeekly.destroy(); chartWeekly = null; } showNoData('wrap-weekly', 'chart-weekly'); return; }
  ensureCanvas('wrap-weekly', 'chart-weekly');
  const labels = weeks.map(w => 'KW ' + w.split('-')[1]);
  const vals = weeks.map(w => Math.round(map[w] / 60));
  const ctx = document.getElementById('chart-weekly').getContext('2d');
  if (chartWeekly) chartWeekly.destroy();
  chartWeekly = new Chart(ctx, {
    type: 'line',
    data: { labels, datasets: [{ label: 'Minuten', data: vals, borderColor: 'rgba(168,255,120,0.9)', backgroundColor: 'rgba(168,255,120,0.1)', pointBackgroundColor: '#a8ff78', tension: 0.4, fill: true, pointRadius: 5 }] },
    options: chartOpts('Minuten')
  });
}

function getWeekNum(d) {
  const date = new Date(Date.UTC(d.getFullYear(), d.getMonth(), d.getDate()));
  date.setUTCDate(date.getUTCDate() + 4 - (date.getUTCDay() || 7));
  const yearStart = new Date(Date.UTC(date.getUTCFullYear(), 0, 1));
  const wk = Math.ceil((((date - yearStart) / 86400000) + 1) / 7);
  return date.getUTCFullYear() + '-' + String(wk).padStart(2, '0');
}

function chartOpts(yLabel) {
  return {
    responsive: true, maintainAspectRatio: false,
    plugins: { legend: { display: false }, tooltip: { backgroundColor: '#1a1a26', titleColor: '#e8e8f0', bodyColor: '#6b6b8a', borderColor: '#2a2a3d', borderWidth: 1 } },
    scales: {
      x: { ticks: { color: '#6b6b8a', font: { family: 'DM Sans', size: 11 } }, grid: { color: 'rgba(255,255,255,0.04)' } },
      y: { ticks: { color: '#6b6b8a', font: { family: 'DM Sans', size: 11 } }, grid: { color: 'rgba(255,255,255,0.06)' }, title: { display: true, text: yLabel, color: '#6b6b8a', font: { family: 'DM Sans', size: 11 } } }
    }
  };
}

// ==================== PAGES ====================
function showPage(name) {
  document.querySelectorAll('.page').forEach(p => p.classList.remove('active'));
  document.querySelectorAll('.nav-tab').forEach(t => t.classList.remove('active'));
  document.getElementById('page-' + name).classList.add('active');
  const tabs = { tracker: 0, analysis: 1, settings: 2 };
  document.querySelectorAll('.nav-tab')[tabs[name]].classList.add('active');
  if (name === 'analysis') renderAnalysis();
  if (name === 'settings') renderSettings();
}

// ==================== TOAST ====================
let toastTimer;
function showToast(msg, type = 'ok') {
  const t = document.getElementById('toast');
  t.textContent = msg;
  t.className = 'toast ' + type + ' show';
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => t.classList.remove('show'), 3200);
}

init();
</script>
</body>
</html>
