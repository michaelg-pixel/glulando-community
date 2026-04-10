/**
 * admin-expert-team.js v1.0
 * Replaces old fake-member generator on /admin/community-autopost
 * Shows 12 KI-Experten as primary view with trigger keywords + frameworks
 */
(function(){
'use strict';

const SC = {
  seo:'#22c55e', copywriting:'#8b5cf6', ads:'#ef4444', analytics:'#3b82f6',
  finance:'#f59e0b', mindset:'#ec4899', tech:'#06b6d4', design:'#a855f7',
  sales:'#f97316', strategy:'#14b8a6', content:'#6366f1', email:'#84cc16'
};
const SI = {
  seo:'\ud83d\udd0d', copywriting:'\u270d\ufe0f', ads:'\ud83d\udce2', analytics:'\ud83d\udcca',
  finance:'\ud83d\udcb0', mindset:'\ud83e\udde0', tech:'\u2699\ufe0f', design:'\ud83c\udfa8',
  sales:'\ud83d\udcbc', strategy:'\ud83c\udfaf', content:'\ud83d\udcf1', email:'\ud83d\udce7'
};
let DATA = null;

function init() {
  if (location.pathname !== '/admin/community-autopost') return;
  setTimeout(tryInject, 600);
  const obs = new MutationObserver(() => { if (location.pathname === '/admin/community-autopost') tryInject(); });
  obs.observe(document.body, { childList: true, subtree: true });
}

function tryInject() {
  if (document.getElementById('expert-team-root')) return;
  const page = document.querySelector('[data-page="community-autopost"], [data-page="fake-members"], .page-content, main .content');
  if (!page) return;
  page.innerHTML = '<div id="expert-team-root"><p style="padding:24px;color:#888">Lade Experten-Team...</p></div>';
  load();
}

async function load() {
  const root = document.getElementById('expert-team-root');
  if (!root) return;
  try {
    const wid = window.fakeMemberSelectedWid || '';
    const qs = wid ? `?webapp_id=${wid}` : '';
    const r = await API.get(`/api/v1/admin/fake-members/agents${qs}`);
    DATA = r;
    render(root, r);
  } catch(e) { root.innerHTML = `<p style="padding:24px;color:#ef4444">Fehler: ${e.message}</p>`; }
}

function render(el, d) {
  const agents = (d.agents || []).filter(a => a.specialty);
  const active = agents.filter(a => +a.is_active).length;
  const stats = d.activity_stats || {};
  const totalActs = Object.values(stats).reduce((s, m) => s + Object.values(m).reduce((a,b) => a+b, 0), 0);

  el.innerHTML = `
  <div style="padding:16px;max-width:800px;margin:0 auto">
    <div style="display:flex;align-items:center;gap:12px;margin-bottom:16px;flex-wrap:wrap">
      <h2 style="margin:0;font-size:20px;color:var(--text,#e2e8f0)">\ud83e\uddd1\u200d\ud83d\udcbb KI-Experten-Team</h2>
      <span style="background:var(--primary,#6366f1)22;color:var(--primary,#6366f1);font-size:12px;padding:4px 10px;border-radius:20px;font-weight:600">${active}/${agents.length} aktiv</span>
    </div>
    <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin-bottom:20px">
      <div style="background:var(--card,#1a1a2e);border-radius:10px;padding:12px;text-align:center">
        <div style="font-size:22px;font-weight:700;color:var(--primary,#6366f1)">${agents.length}</div>
        <div style="font-size:11px;color:#888">Experten</div>
      </div>
      <div style="background:var(--card,#1a1a2e);border-radius:10px;padding:12px;text-align:center">
        <div style="font-size:22px;font-weight:700;color:#22c55e">${active}</div>
        <div style="font-size:11px;color:#888">Aktiv</div>
      </div>
      <div style="background:var(--card,#1a1a2e);border-radius:10px;padding:12px;text-align:center">
        <div style="font-size:22px;font-weight:700;color:#f59e0b">${totalActs}</div>
        <div style="font-size:11px;color:#888">Aktionen 7T</div>
      </div>
    </div>
    <p style="color:#888;font-size:13px;margin:0 0 16px">Deine KI-Experten reagieren automatisch auf Member-Fragen basierend auf Trigger-Keywords. Jeder Experte kennt echte Marketing-Frameworks und antwortet auf Profi-Level.</p>
    <div id="expert-cards" style="display:grid;gap:12px"></div>
  </div>`;
  const grid = document.getElementById('expert-cards');
  agents.forEach(a => grid.appendChild(buildCard(a, stats)));
}

function buildCard(a, stats) {
  const col = SC[a.specialty] || '#6366f1';
  const ico = SI[a.specialty] || '\u2b50';
  const lbl = DATA?.specialties?.[a.specialty] || a.specialty;
  const s = stats[a.id] || {};
  const total = Object.values(s).reduce((x,v) => x+v, 0);
  const kw = a.trigger_keywords || [];
  const inactive = !+a.is_active;

  const card = document.createElement('div');
  card.style.cssText = `background:var(--card,#1a1a2e);border-radius:14px;border-left:3px solid ${col};overflow:hidden;${inactive ? 'opacity:.5;' : ''}`;
  card.innerHTML = `
    <div style="padding:14px;cursor:pointer" data-toggle="${a.id}">
      <div style="display:flex;align-items:center;gap:10px">
        <img src="${esc(a.avatar_url||'')}" style="width:40px;height:40px;border-radius:50%;object-fit:cover;flex-shrink:0" onerror="this.style.display='none'">
        <div style="flex:1;min-width:0">
          <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap">
            <strong style="color:var(--text,#e2e8f0);font-size:14px">${esc(a.display_name)}</strong>
            <span style="background:${col}22;color:${col};font-size:11px;padding:2px 8px;border-radius:20px;font-weight:600">${ico} ${lbl}</span>
          </div>
          <p style="color:#888;font-size:12px;margin:2px 0 0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${esc(a.bio||'Kein Bio')}</p>
        </div>
        <div style="display:flex;flex-direction:column;align-items:flex-end;gap:4px;flex-shrink:0">
          <span style="font-size:11px;color:#666">${total} Aktionen</span>
          <svg width="16" height="16" viewBox="0 0 16 16" fill="none" style="transition:transform .2s" class="chevron-${a.id}"><path d="M4 6l4 4 4-4" stroke="#666" stroke-width="1.5" stroke-linecap="round"/></svg>
        </div>
      </div>
      ${kw.length ? `<div style="display:flex;gap:4px;flex-wrap:wrap;margin-top:8px">${kw.slice(0,6).map(k => `<span style="font-size:10px;padding:2px 6px;border-radius:6px;background:${col}15;color:${col};border:1px solid ${col}33">${esc(k)}</span>`).join('')}${kw.length > 6 ? `<span style="font-size:10px;color:#666">+${kw.length-6}</span>` : ''}</div>` : ''}
    </div>
    <div id="detail-${a.id}" style="display:none;padding:0 14px 14px;border-top:1px solid #ffffff0a">
      <div style="display:grid;gap:10px;margin-top:12px">
        <div>
          <label style="color:#aaa;font-size:11px;font-weight:600">TRIGGER-KEYWORDS</label>
          <input id="kw-${a.id}" value="${esc(kw.join(', '))}" placeholder="seo, ranking, google..." style="width:100%;padding:8px 10px;border-radius:8px;border:1px solid #333;background:var(--bg,#0f0f23);color:var(--text,#e2e8f0);font-size:13px;margin-top:4px;box-sizing:border-box">
          <span style="font-size:10px;color:#666">Kommagetrennt \u2014 Agent reagiert wenn Member diese W\u00f6rter benutzt</span>
        </div>
        <div>
          <label style="color:#aaa;font-size:11px;font-weight:600">EXPERTISE-PROMPT</label>
          <textarea id="ep-${a.id}" rows="4" style="width:100%;padding:8px 10px;border-radius:8px;border:1px solid #333;background:var(--bg,#0f0f23);color:var(--text,#e2e8f0);font-size:12px;resize:vertical;margin-top:4px;box-sizing:border-box;font-family:inherit">${esc(a.expertise_prompt||'')}</textarea>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
          <label style="color:#ccc;font-size:12px;display:flex;align-items:center;gap:4px"><input type="checkbox" id="ca-${a.id}" ${+a.can_analyze?'checked':''}> Analyse</label>
          <label style="color:#ccc;font-size:12px;display:flex;align-items:center;gap:4px"><input type="checkbox" id="cs-${a.id}" ${+a.can_strategize?'checked':''}> Strategie</label>
          <label style="color:#ccc;font-size:12px;display:flex;align-items:center;gap:4px"><input type="checkbox" id="pr-${a.id}" ${+a.peer_review_enabled?'checked':''}> Peer Review</label>
          <div style="margin-left:auto;display:flex;align-items:center;gap:4px">
            <label style="color:#888;font-size:11px">Max Zeichen:</label>
            <input id="mc-${a.id}" type="number" min="100" max="1500" value="${a.max_response_chars||500}" style="width:60px;padding:4px 6px;border-radius:6px;border:1px solid #333;background:var(--bg,#0f0f23);color:var(--text,#e2e8f0);font-size:12px">
          </div>
        </div>
        <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:4px">
          <button onclick="window._saveExpert(${a.id})" style="padding:8px 16px;border-radius:8px;border:none;background:var(--primary,#6366f1);color:#fff;cursor:pointer;font-size:13px;font-weight:600">\ud83d\udcbe Speichern</button>
        </div>
      </div>
    </div>`;

  card.querySelector(`[data-toggle="${a.id}"]`).onclick = () => {
    const det = document.getElementById(`detail-${a.id}`);
    const chev = card.querySelector(`.chevron-${a.id}`);
    const open = det.style.display === 'none';
    det.style.display = open ? 'block' : 'none';
    if (chev) chev.style.transform = open ? 'rotate(180deg)' : '';
  };
  return card;
}

window._saveExpert = async function(id) {
  const kwRaw = document.getElementById(`kw-${id}`)?.value || '';
  const keywords = kwRaw.split(',').map(k => k.trim().toLowerCase()).filter(Boolean);
  const wid = window.fakeMemberSelectedWid || '';
  const qs = wid ? `?webapp_id=${wid}` : '';
  try {
    await API.put(`/api/v1/admin/fake-members/agents/${id}${qs}`, {
      trigger_keywords: keywords,
      expertise_prompt: document.getElementById(`ep-${id}`)?.value || '',
      can_analyze: document.getElementById(`ca-${id}`)?.checked ? 1 : 0,
      can_strategize: document.getElementById(`cs-${id}`)?.checked ? 1 : 0,
      peer_review_enabled: document.getElementById(`pr-${id}`)?.checked ? 1 : 0,
      max_response_chars: +(document.getElementById(`mc-${id}`)?.value || 500),
    });
    if (window.Toast) Toast.success('Experte gespeichert!');
  } catch(e) { if (window.Toast) Toast.error(e.message); }
};

function esc(s) { const d = document.createElement('div'); d.textContent = s||''; return d.innerHTML; }

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
else init();
window.addEventListener('popstate', () => { if (location.pathname === '/admin/community-autopost') setTimeout(tryInject, 300); });
})();
