/**
 * glulando.de — Member Habits UI v1.0
 * Habit-Tracker Seite: Habits anzeigen, Check-in, Streaks, Stats.
 * Route: /member/habits
 */
(function() {
  'use strict';

  if (typeof Router === 'undefined') return;

  Router.add('/member/habits', async function() {
    const container = document.getElementById('app') || document.querySelector('.gl-content');
    if (!container) return;

    container.innerHTML = renderLoading();

    try {
      const resp = await API.get('/api/v1/member/habits');
      const habits = resp?.data?.habits || [];
      container.innerHTML = renderHabitsPage(habits);
      bindEvents(container);
    } catch (e) {
      container.innerHTML = '<div class="gl-empty">Fehler beim Laden der Habits.</div>';
    }
  });

  function renderLoading() {
    return '<div style="text-align:center;padding:60px 20px;color:var(--text-muted)">Lade Habits...</div>';
  }

  function renderHabitsPage(habits) {
    const header = `
      <div class="gl-page-header" style="display:flex;justify-content:space-between;align-items:center;padding:20px;flex-wrap:wrap;gap:12px">
        <div>
          <h2 style="margin:0;font-size:20px">Meine Habits</h2>
          <p style="margin:4px 0 0;color:var(--text-muted);font-size:13px">Dranbleiben. Jeden Tag ein Schritt.</p>
        </div>
        <button class="gl-btn gl-btn-primary gl-habit-add" style="padding:8px 18px;border-radius:10px;font-size:13px">+ Neuer Habit</button>
      </div>`;

    if (!habits.length) {
      return header + `
        <div style="text-align:center;padding:60px 20px">
          <div style="font-size:48px;margin-bottom:16px">🎯</div>
          <h3 style="margin:0 0 8px">Noch keine Habits</h3>
          <p style="color:var(--text-muted);font-size:14px;max-width:300px;margin:0 auto">
            Definiere dein erstes Ziel — die KI erinnert dich und trackt deinen Fortschritt.
          </p>
        </div>`;
    }

    const cards = habits.map(h => renderHabitCard(h)).join('');
    return header + `<div class="gl-habits-list" style="display:flex;flex-direction:column;gap:12px;padding:0 20px 20px">${cards}</div>`;
  }

  function renderHabitCard(h) {
    const checked = h.checked_today;
    const streak = parseInt(h.streak_current) || 0;
    const best = parseInt(h.streak_best) || 0;
    const freq = { daily: 'Taeglich', weekly_2: '2x/Woche', weekly_3: '3x/Woche', weekly_5: '5x/Woche', custom: 'Individuell' };

    const streakEmoji = streak >= 21 ? '🔥' : streak >= 7 ? '⚡' : streak >= 3 ? '💪' : '🌱';

    return `
      <div class="gl-habit-card" data-id="${h.id}" style="
        background:var(--surface, #1a1a2e);border:1px solid var(--border, #2a2a4a);
        border-radius:16px;padding:16px;display:flex;align-items:center;gap:14px;
        transition:transform 0.15s;cursor:pointer
      ">
        <button class="gl-habit-check" data-id="${h.id}" style="
          width:44px;height:44px;border-radius:50%;border:2px solid ${checked ? 'var(--success, #22c55e)' : 'var(--border, #444)'};
          background:${checked ? 'var(--success, #22c55e)' : 'transparent'};
          color:white;font-size:20px;cursor:pointer;flex-shrink:0;
          display:flex;align-items:center;justify-content:center;transition:all 0.3s
        ">${checked ? '✓' : ''}</button>

        <div style="flex:1;min-width:0">
          <div style="font-weight:600;font-size:15px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">${h.title}</div>
          <div style="font-size:12px;color:var(--text-muted);margin-top:2px">${freq[h.frequency] || h.frequency}</div>
        </div>

        <div style="text-align:center;flex-shrink:0">
          <div style="font-size:22px">${streakEmoji}</div>
          <div style="font-size:13px;font-weight:700;color:${streak > 0 ? 'var(--accent, #6366f1)' : 'var(--text-muted)'}">${streak}</div>
          <div style="font-size:10px;color:var(--text-muted)">Streak</div>
        </div>

        <button class="gl-habit-stats-btn" data-id="${h.id}" style="
          background:none;border:none;color:var(--text-muted);cursor:pointer;font-size:18px;padding:4px
        ">📊</button>
      </div>`;
  }

  function bindEvents(container) {
    // Check-in
    container.querySelectorAll('.gl-habit-check').forEach(btn => {
      btn.addEventListener('click', async (e) => {
        e.stopPropagation();
        const id = btn.dataset.id;
        if (btn.textContent === '✓') return; // Schon gecheckt

        try {
          const resp = await API.post(`/api/v1/member/habits/${id}/checkin`, { mood: 'good' });
          if (resp?.data?.success) {
            btn.textContent = '✓';
            btn.style.background = 'var(--success, #22c55e)';
            btn.style.borderColor = 'var(--success, #22c55e)';

            if (resp.data.celebrate) triggerCelebration(btn);
            if (typeof Toast !== 'undefined') {
              const streak = resp.data.streak || 0;
              Toast.success(streak > 1 ? `Check-in! Streak: ${streak} Tage 🔥` : 'Eingecheckt! 👍');
            }
          }
        } catch (e) {
          if (typeof Toast !== 'undefined') Toast.error('Check-in fehlgeschlagen.');
        }
      });
    });

    // Neuer Habit
    container.querySelector('.gl-habit-add')?.addEventListener('click', () => showCreateModal());

    // Stats
    container.querySelectorAll('.gl-habit-stats-btn').forEach(btn => {
      btn.addEventListener('click', (e) => {
        e.stopPropagation();
        showStatsModal(btn.dataset.id);
      });
    });
  }

  function triggerCelebration(el) {
    // Konfetti-Burst am Button
    const rect = el.getBoundingClientRect();
    for (let i = 0; i < 12; i++) {
      const dot = document.createElement('div');
      dot.style.cssText = `
        position:fixed;left:${rect.left + 20}px;top:${rect.top + 20}px;
        width:6px;height:6px;border-radius:50%;pointer-events:none;z-index:9999;
        background:hsl(${Math.random()*360},80%,60%);
        transition:all 0.6s cubic-bezier(0.25,0.46,0.45,0.94);
      `;
      document.body.appendChild(dot);
      requestAnimationFrame(() => {
        dot.style.transform = `translate(${(Math.random()-0.5)*120}px, ${(Math.random()-0.5)*120}px)`;
        dot.style.opacity = '0';
      });
      setTimeout(() => dot.remove(), 700);
    }
  }

  async function showCreateModal() {
    const html = `
      <div class="gl-modal-overlay" style="position:fixed;inset:0;background:rgba(0,0,0,0.6);z-index:9998;display:flex;align-items:center;justify-content:center;padding:20px">
        <div style="background:var(--surface, #1a1a2e);border-radius:20px;padding:24px;width:100%;max-width:380px;border:1px solid var(--border, #2a2a4a)">
          <h3 style="margin:0 0 16px;font-size:18px">Neuer Habit</h3>
          <input class="gl-habit-title-input" placeholder="z.B. 30 Min Sport" style="width:100%;padding:10px 14px;border-radius:10px;border:1px solid var(--border);background:var(--bg, #0d0d1a);color:var(--text);font-size:14px;margin-bottom:12px;box-sizing:border-box">
          <select class="gl-habit-freq" style="width:100%;padding:10px 14px;border-radius:10px;border:1px solid var(--border);background:var(--bg);color:var(--text);font-size:14px;margin-bottom:12px;box-sizing:border-box">
            <option value="daily">Taeglich</option>
            <option value="weekly_3" selected>3x pro Woche</option>
            <option value="weekly_2">2x pro Woche</option>
            <option value="weekly_5">5x pro Woche</option>
          </select>
          <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:8px">
            <button class="gl-modal-cancel" style="padding:8px 18px;border-radius:10px;border:1px solid var(--border);background:none;color:var(--text);cursor:pointer">Abbrechen</button>
            <button class="gl-modal-save" style="padding:8px 18px;border-radius:10px;border:none;background:var(--accent, #6366f1);color:white;cursor:pointer;font-weight:600">Erstellen</button>
          </div>
        </div>
      </div>`;

    document.body.insertAdjacentHTML('beforeend', html);
    const overlay = document.querySelector('.gl-modal-overlay');
    const titleInput = overlay.querySelector('.gl-habit-title-input');
    titleInput.focus();

    overlay.querySelector('.gl-modal-cancel').addEventListener('click', () => overlay.remove());
    overlay.addEventListener('click', (e) => { if (e.target === overlay) overlay.remove(); });

    overlay.querySelector('.gl-modal-save').addEventListener('click', async () => {
      const title = titleInput.value.trim();
      const freq = overlay.querySelector('.gl-habit-freq').value;
      if (!title) { titleInput.style.borderColor = 'red'; return; }

      try {
        await API.post('/api/v1/member/habits', { title, frequency: freq });
        overlay.remove();
        if (typeof Toast !== 'undefined') Toast.success('Habit erstellt! 🎯');
        Router.navigate('/member/habits'); // Reload
      } catch (e) {
        if (typeof Toast !== 'undefined') Toast.error('Fehler beim Erstellen.');
      }
    });
  }

  async function showStatsModal(id) {
    try {
      const resp = await API.get(`/api/v1/member/habits/${id}/stats`);
      const s = resp?.data || {};

      const html = `
        <div class="gl-modal-overlay" style="position:fixed;inset:0;background:rgba(0,0,0,0.6);z-index:9998;display:flex;align-items:center;justify-content:center;padding:20px">
          <div style="background:var(--surface, #1a1a2e);border-radius:20px;padding:24px;width:100%;max-width:340px;border:1px solid var(--border)">
            <h3 style="margin:0 0 16px;font-size:18px">Statistiken</h3>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
              <div style="text-align:center;padding:12px;background:var(--bg);border-radius:12px">
                <div style="font-size:28px;font-weight:700;color:var(--accent)">${s.streak_current || 0}</div>
                <div style="font-size:11px;color:var(--text-muted)">Aktueller Streak</div>
              </div>
              <div style="text-align:center;padding:12px;background:var(--bg);border-radius:12px">
                <div style="font-size:28px;font-weight:700;color:var(--warning, #f59e0b)">${s.streak_best || 0}</div>
                <div style="font-size:11px;color:var(--text-muted)">Bester Streak</div>
              </div>
              <div style="text-align:center;padding:12px;background:var(--bg);border-radius:12px">
                <div style="font-size:28px;font-weight:700">${s.completion_30d || 0}%</div>
                <div style="font-size:11px;color:var(--text-muted)">Quote (30 Tage)</div>
              </div>
              <div style="text-align:center;padding:12px;background:var(--bg);border-radius:12px">
                <div style="font-size:28px;font-weight:700">${s.total_checkins || 0}</div>
                <div style="font-size:11px;color:var(--text-muted)">Gesamt Check-ins</div>
              </div>
            </div>
            <button class="gl-modal-close" style="width:100%;margin-top:16px;padding:10px;border-radius:10px;border:1px solid var(--border);background:none;color:var(--text);cursor:pointer">Schliessen</button>
          </div>
        </div>`;

      document.body.insertAdjacentHTML('beforeend', html);
      const overlay = document.querySelector('.gl-modal-overlay');
      overlay.querySelector('.gl-modal-close').addEventListener('click', () => overlay.remove());
      overlay.addEventListener('click', (e) => { if (e.target === overlay) overlay.remove(); });
    } catch (e) {
      if (typeof Toast !== 'undefined') Toast.error('Stats nicht verfuegbar.');
    }
  }

  console.log('[Habits] Member Habits UI geladen');
})();
