/**
 * admin-autopost-restructure.js v1.0
 * Restructures /admin/community-autopost into clean tabs:
 * Tab 1: AutoPost (schedule + campaign + post types)
 * Tab 2: KI-Experten (expert team)
 * Runs AFTER page render, reorganizes DOM without breaking event handlers.
 */
(function(){
'use strict';

const STYLE = document.createElement('style');
STYLE.textContent = `
.ap-tabs{display:flex;gap:0;border-bottom:2px solid var(--border);margin-bottom:16px;overflow-x:auto;-webkit-overflow-scrolling:touch}
.ap-tab{padding:10px 20px;font-size:14px;font-weight:600;cursor:pointer;border:none;background:none;color:var(--text-muted,#888);white-space:nowrap;border-bottom:2px solid transparent;margin-bottom:-2px;transition:all .2s}
.ap-tab.active{color:var(--primary,#6366f1);border-bottom-color:var(--primary,#6366f1)}
.ap-tab-panel{display:none}.ap-tab-panel.active{display:block}
.ap-section{border:1px solid var(--border);border-radius:12px;margin-bottom:12px;overflow:hidden}
.ap-section-head{padding:12px 16px;display:flex;align-items:center;justify-content:space-between;cursor:pointer;user-select:none}
.ap-section-head h3{margin:0;font-size:15px;display:flex;align-items:center;gap:8px}
.ap-section-body{padding:0 16px 16px;display:none}
.ap-section.open .ap-section-body{display:block}
.ap-section .ap-chev{transition:transform .2s;color:var(--text-muted,#888)}
.ap-section.open .ap-chev{transform:rotate(180deg)}
@media(max-width:600px){.ap-tab{padding:8px 14px;font-size:13px}}
`;
document.head.appendChild(STYLE);

let restructured = false;

function tryRestructure() {
  if (location.pathname !== '/admin/community-autopost') { restructured = false; return; }
  if (restructured) return;
  const el = document.querySelector('[data-page="community-autopost"]') ||
             document.querySelector('.page-content') ||
             document.querySelector('main .content');
  if (!el) return;
  const cards = el.querySelectorAll('.card');
  const expertRoot = document.getElementById('expert-team-root');
  if (cards.length < 3 && !expertRoot) return;

  restructured = true;

  // Collect existing elements
  const header = el.querySelector('.page-title')?.closest('div');
  const creditBanner = el.querySelector('[style*="primary-rgb"]');
  const warnDiv = el.querySelector('[style*="rgba(239,68,68"]');
  const challengeActive = el.querySelector('[style*="rgba(245,158,11"]');
  const resultCard = document.getElementById('ap-result');
  const saveBtn = document.getElementById('ap-save');
  const lastRun = Array.from(el.querySelectorAll('.text-sm.text-muted.mb-3')).find(e => e.textContent.includes('Letzter'));

  // Find cards by header text
  const cardMap = {};
  cards.forEach(c => {
    const h = c.querySelector('.card-header h3');
    if (!h) return;
    const t = h.textContent.trim().toLowerCase();
    if (t.includes('kampagne')) cardMap.kampagne = c;
    else if (t.includes('zeitplan')) cardMap.zeitplan = c;
    else if (t.includes('post-typ')) cardMap.typen = c;
    else if (t.includes('challenge')) cardMap.challenge = c;
    else if (t.includes('experten')) cardMap.experten = c;
  });

  // Build tab structure
  const tabBar = document.createElement('div');
  tabBar.className = 'ap-tabs';
  tabBar.innerHTML = `
    <button class="ap-tab active" data-tab="autopost">\u{1f4dd} AutoPost</button>
    <button class="ap-tab" data-tab="experten">\u{1f9d1}\u200d\u{1f4bb} KI-Experten</button>
  `;

  const panelAuto = document.createElement('div');
  panelAuto.className = 'ap-tab-panel active';
  panelAuto.id = 'panel-autopost';

  const panelExperten = document.createElement('div');
  panelExperten.className = 'ap-tab-panel';
  panelExperten.id = 'panel-experten';

  // Move credit banner into autopost panel
  if (creditBanner) panelAuto.appendChild(creditBanner);
  if (warnDiv) panelAuto.appendChild(warnDiv);
  if (challengeActive) panelAuto.appendChild(challengeActive);

  // Wrap autopost cards into collapsible sections
  const sections = [
    { key: 'zeitplan', icon: '\u{23f0}', title: 'Zeitplan & Aktivierung', open: true },
    { key: 'kampagne', icon: '\u{1f3af}', title: 'Kampagnen-Modus', open: false },
    { key: 'typen', icon: '\u{1f4cb}', title: 'Post-Typen & Inhalte', open: false },
    { key: 'challenge', icon: '\u{1f3c6}', title: 'Challenge-Budget', open: false },
  ];

  sections.forEach(s => {
    const card = cardMap[s.key];
    if (!card) return;
    const section = document.createElement('div');
    section.className = 'ap-section' + (s.open ? ' open' : '');
    const body = card.querySelector('.card-body');
    if (!body) return;

    section.innerHTML = `<div class="ap-section-head"><h3>${s.icon} ${s.title}</h3><svg class="ap-chev" width="16" height="16" viewBox="0 0 16 16"><path d="M4 6l4 4 4-4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" fill="none"/></svg></div>`;
    const sBody = document.createElement('div');
    sBody.className = 'ap-section-body';
    if (s.open) sBody.style.display = 'block';

    // Move the actual body content (preserves event handlers)
    while (body.firstChild) sBody.appendChild(body.firstChild);
    section.appendChild(sBody);

    section.querySelector('.ap-section-head').onclick = () => {
      const isOpen = section.classList.contains('open');
      section.classList.toggle('open');
      sBody.style.display = isOpen ? 'none' : 'block';
    };

    panelAuto.appendChild(section);
    card.remove();
  });

  // Add save + last run
  if (lastRun) { panelAuto.appendChild(lastRun); }
  if (saveBtn) {
    const wrap = document.createElement('div');
    wrap.style.cssText = 'margin-top:12px';
    wrap.appendChild(saveBtn);
    panelAuto.appendChild(wrap);
  }
  if (resultCard) panelAuto.appendChild(resultCard);

  // Move expert team to experten panel
  if (expertRoot) {
    panelExperten.appendChild(expertRoot);
  }

  // Clear el and rebuild
  // Keep header + action buttons at top
  const frag = document.createDocumentFragment();
  if (header) frag.appendChild(header);
  frag.appendChild(tabBar);
  frag.appendChild(panelAuto);
  frag.appendChild(panelExperten);

  // Remove old cards that weren't moved
  el.querySelectorAll('.card').forEach(c => {
    if (c.id === 'ap-result') return;
    if (c.closest('#expert-team-root')) return;
    c.remove();
  });

  el.innerHTML = '';
  el.appendChild(frag);

  // Tab switching
  tabBar.querySelectorAll('.ap-tab').forEach(tab => {
    tab.onclick = () => {
      tabBar.querySelectorAll('.ap-tab').forEach(t => t.classList.remove('active'));
      tab.classList.add('active');
      document.getElementById('panel-autopost').classList.toggle('active', tab.dataset.tab === 'autopost');
      document.getElementById('panel-experten').classList.toggle('active', tab.dataset.tab === 'experten');
    };
  });
}

// Run after page render
const obs = new MutationObserver(() => {
  if (location.pathname === '/admin/community-autopost') {
    setTimeout(tryRestructure, 800);
  } else {
    restructured = false;
  }
});
obs.observe(document.body, { childList: true, subtree: true });

window.addEventListener('popstate', () => { restructured = false; });
})();
