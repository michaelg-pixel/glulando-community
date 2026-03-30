/**
 * member-course-player-enhance.js v1.0
 * Erweitert den Kurs-Video-Player um 4 Features:
 *
 * 1. 🔍 "Frag den Kurs" — Kursinhalt durchsuchen
 * 2. 📑 Auto-Kapitelmarken aus Transkripten
 * 3. 📝 Quiz pro Lektion generieren
 * 4. 💬 Community-Diskussion pro Lektion
 *
 * Laedt NACH member-video-player.js
 */
(function() {
'use strict';

const COURSE_ID = parseInt(document.getElementById('gl-course-player')?.dataset.courseId || 0);
const VIDEO_ID = document.getElementById('gl-course-player')?.dataset.videoId || '';
const VIDEO_TITLE = document.getElementById('gl-course-player')?.dataset.title || '';
if (!COURSE_ID) return;

const token = () => localStorage.getItem('gl_token');
const headers = () => ({ 'Content-Type': 'application/json', Authorization: 'Bearer ' + token() });
const api = async (url, method = 'GET', body = null) => {
    const opts = { method, headers: headers() };
    if (body) opts.body = JSON.stringify(body);
    const res = await fetch('/api/v1' + url, opts);
    return res.json();
};

// ═══════════════════════════════════════════════════
// TOOLBAR — Action-Buttons unter dem Video
// ═══════════════════════════════════════════════════
function injectToolbar() {
    const player = document.getElementById('gl-course-player');
    if (!player || document.getElementById('gl-enhance-toolbar')) return;

    const bar = document.createElement('div');
    bar.id = 'gl-enhance-toolbar';
    bar.style.cssText = 'display:flex;gap:8px;flex-wrap:wrap;padding:12px 0;';
    bar.innerHTML = `
        <button class="gl-enh-btn" id="gl-btn-search" title="Kursinhalt durchsuchen">🔍 Frag den Kurs</button>
        <button class="gl-enh-btn" id="gl-btn-chapters" title="Kapitelmarken anzeigen">📑 Kapitel</button>
        <button class="gl-enh-btn" id="gl-btn-quiz" title="Quiz zu dieser Lektion">📝 Quiz</button>
        <button class="gl-enh-btn" id="gl-btn-discuss" title="Community-Diskussion">💬 Diskussion <span id="gl-discuss-count" class="gl-enh-badge" style="display:none">0</span></button>`;

    // Insert after player
    player.insertAdjacentElement('afterend', bar);

    // Panel-Container
    const panel = document.createElement('div');
    panel.id = 'gl-enhance-panel';
    panel.style.cssText = 'display:none;background:var(--bg-secondary,#f8f9fa);border:1px solid var(--border,#e2e8f0);border-radius:12px;padding:16px;margin-top:8px;max-height:400px;overflow-y:auto;';
    bar.insertAdjacentElement('afterend', panel);

    // Events
    document.getElementById('gl-btn-search')?.addEventListener('click', toggleSearch);
    document.getElementById('gl-btn-chapters')?.addEventListener('click', toggleChapters);
    document.getElementById('gl-btn-quiz')?.addEventListener('click', toggleQuiz);
    document.getElementById('gl-btn-discuss')?.addEventListener('click', toggleDiscussion);

    injectStyles();
    loadDiscussionCount();
}

let activePanel = null;
function showPanel(name, html) {
    const panel = document.getElementById('gl-enhance-panel');
    if (!panel) return;
    if (activePanel === name) { panel.style.display = 'none'; activePanel = null; return; }
    panel.innerHTML = html;
    panel.style.display = 'block';
    activePanel = name;
    // Highlight active button
    document.querySelectorAll('.gl-enh-btn').forEach(b => b.classList.remove('gl-enh-active'));
    document.getElementById('gl-btn-' + name)?.classList.add('gl-enh-active');
}

// ═══════════════════════════════════════════════════
// 1. 🔍 FRAG DEN KURS
// ═══════════════════════════════════════════════════
function toggleSearch() {
    showPanel('search', `
        <div style="font-weight:600;font-size:15px;margin-bottom:10px;">🔍 Kursinhalt durchsuchen</div>
        <div style="display:flex;gap:8px;margin-bottom:12px;">
            <input id="gl-search-input" class="form-input" placeholder="z.B. Facebook Ads, Zielgruppe, Funnel..." style="flex:1;font-size:14px;" autofocus>
            <button id="gl-search-go" class="gl-enh-btn gl-enh-primary">Suchen</button>
        </div>
        <div id="gl-search-results" style="font-size:13px;color:var(--text-secondary,#64748b);">Gib ein Thema ein, um alle Kurse zu durchsuchen.</div>
    `);
    document.getElementById('gl-search-go')?.addEventListener('click', doSearch);
    document.getElementById('gl-search-input')?.addEventListener('keydown', e => { if (e.key === 'Enter') doSearch(); });
    setTimeout(() => document.getElementById('gl-search-input')?.focus(), 100);
}

async function doSearch() {
    const q = document.getElementById('gl-search-input')?.value?.trim();
    if (!q || q.length < 2) return;
    const out = document.getElementById('gl-search-results');
    out.innerHTML = '<div style="text-align:center;padding:12px;">⏳ Durchsuche Transkripte...</div>';
    try {
        const res = await api('/courses/search-content', 'POST', { query: q, limit: 5 });
        const results = res?.data?.results || [];
        if (!results.length) { out.innerHTML = '<div style="text-align:center;padding:12px;color:var(--text-secondary);">Keine Treffer zu "' + q + '" gefunden.</div>'; return; }
        out.innerHTML = results.map(r => `
            <div class="gl-search-hit" onclick="window._glSeekTo && window._glSeekTo(${r.timestamp_seconds})" style="cursor:pointer;">
                <div style="display:flex;align-items:center;gap:8px;">
                    <span style="font-size:18px;">📹</span>
                    <div style="flex:1;">
                        <div style="font-weight:600;font-size:13px;">${r.module_title} — ${r.lesson_title}</div>
                        <div style="font-size:12px;color:var(--primary,#3b82f6);">⏱ ab ${r.timestamp_display}</div>
                    </div>
                    <span style="font-size:11px;background:var(--primary,#3b82f6);color:#fff;padding:2px 8px;border-radius:6px;cursor:pointer;" onclick="event.stopPropagation();Router?.navigate('${r.deep_link}')">▶️ Ansehen</span>
                </div>
                <div style="font-size:12px;color:var(--text-secondary);margin-top:4px;font-style:italic;line-height:1.4;">"...${r.snippet?.substring(0, 150)}..."</div>
            </div>`).join('');
    } catch (e) { out.innerHTML = '<div style="color:var(--danger);">Fehler: ' + e.message + '</div>'; }
}

// Seek-to Helper fuer den Player
window._glSeekTo = function(seconds) {
    const player = document.getElementById('glVideoPlayer');
    if (player?.tagName === 'VIDEO') { player.currentTime = seconds; player.play(); }
};

// ═══════════════════════════════════════════════════
// 2. 📑 KAPITELMARKEN
// ═══════════════════════════════════════════════════
let chaptersCache = null;
async function toggleChapters() {
    showPanel('chapters', '<div style="text-align:center;padding:12px;">⏳ Kapitel werden geladen...</div>');
    try {
        if (!chaptersCache) {
            const res = await api(`/courses/${COURSE_ID}/chapters/${VIDEO_ID}`);
            chaptersCache = res?.data?.chapters || [];
        }
        const panel = document.getElementById('gl-enhance-panel');
        if (!chaptersCache.length) { panel.innerHTML = '<div style="text-align:center;padding:12px;color:var(--text-secondary);">📑 Kein Transkript vorhanden — Kapitel können nicht generiert werden.</div>'; return; }
        panel.innerHTML = `
            <div style="font-weight:600;font-size:15px;margin-bottom:10px;">📑 Kapitelmarken</div>
            ${chaptersCache.map((ch, i) => `
                <div class="gl-chapter-item" onclick="window._glSeekTo(${ch.timestamp_seconds})" style="cursor:pointer;">
                    <div style="display:flex;align-items:center;gap:10px;">
                        <span style="font-size:12px;font-weight:700;color:var(--primary,#3b82f6);min-width:40px;">${ch.timestamp_display}</span>
                        <div style="flex:1;">
                            <div style="font-weight:600;font-size:13px;">${ch.title}</div>
                            ${ch.summary ? `<div style="font-size:12px;color:var(--text-secondary);margin-top:2px;">${ch.summary.substring(0, 100)}${ch.summary.length > 100 ? '...' : ''}</div>` : ''}
                        </div>
                    </div>
                </div>`).join('')}`;
    } catch (e) {
        document.getElementById('gl-enhance-panel').innerHTML = '<div style="color:var(--danger);">Fehler beim Laden der Kapitel.</div>';
    }
}

// ═══════════════════════════════════════════════════
// 3. 📝 QUIZ
// ═══════════════════════════════════════════════════
async function toggleQuiz() {
    showPanel('quiz', '<div style="text-align:center;padding:12px;">⏳ Quiz wird geladen...</div>');
    try {
        // Erst pruefen ob Quiz existiert
        const existing = await api(`/quizzes/course/${COURSE_ID}`);
        const quizzes = existing?.data?.quizzes || [];
        const videoQuiz = quizzes.find(q => q.video_id === VIDEO_ID);

        if (videoQuiz) {
            showQuizStart(videoQuiz);
        } else {
            document.getElementById('gl-enhance-panel').innerHTML = `
                <div style="text-align:center;padding:20px;">
                    <div style="font-size:32px;margin-bottom:8px;">📝</div>
                    <div style="font-weight:600;font-size:15px;">Quiz zu dieser Lektion</div>
                    <div style="font-size:13px;color:var(--text-secondary);margin:8px 0 16px;">
                        Noch kein Quiz vorhanden. Lass die KI automatisch Fragen aus dem Video generieren!
                    </div>
                    <button id="gl-quiz-generate" class="gl-enh-btn gl-enh-primary" style="font-size:14px;padding:10px 20px;">
                        🤖 Quiz generieren (5 Fragen)
                    </button>
                    <div id="gl-quiz-status" style="margin-top:12px;font-size:12px;"></div>
                </div>`;
            document.getElementById('gl-quiz-generate')?.addEventListener('click', generateQuiz);
        }
    } catch (e) {
        document.getElementById('gl-enhance-panel').innerHTML = '<div style="color:var(--danger);">Fehler: ' + e.message + '</div>';
    }
}

async function generateQuiz() {
    const btn = document.getElementById('gl-quiz-generate');
    const status = document.getElementById('gl-quiz-status');
    btn.disabled = true; btn.innerHTML = '⏳ KI generiert Fragen...';
    status.innerHTML = '<span style="color:var(--primary);">Dies kann 10-20 Sekunden dauern...</span>';
    try {
        const res = await api(`/courses/${COURSE_ID}/generate-quiz`, 'POST', { video_id: VIDEO_ID, question_count: 5 });
        if (res?.data?.quiz_id) {
            status.innerHTML = '<span style="color:var(--success);">✅ ' + res.data.question_count + ' Fragen generiert!</span>';
            setTimeout(() => toggleQuiz(), 1000);
        } else {
            status.innerHTML = '<span style="color:var(--danger);">❌ ' + (res?.message || 'Fehler') + '</span>';
            btn.disabled = false; btn.innerHTML = '🤖 Nochmal versuchen';
        }
    } catch (e) {
        status.innerHTML = '<span style="color:var(--danger);">❌ ' + e.message + '</span>';
        btn.disabled = false; btn.innerHTML = '🤖 Nochmal versuchen';
    }
}

function showQuizStart(quiz) {
    document.getElementById('gl-enhance-panel').innerHTML = `
        <div style="text-align:center;padding:16px;">
            <div style="font-size:28px;margin-bottom:8px;">📝</div>
            <div style="font-weight:600;font-size:16px;">${quiz.title}</div>
            <div style="font-size:13px;color:var(--text-secondary);margin:8px 0;">
                ${quiz.question_count || '?'} Fragen · ${quiz.pass_percentage || 70}% zum Bestehen
            </div>
            <button class="gl-enh-btn gl-enh-primary" style="font-size:14px;padding:10px 24px;" onclick="Router?.navigate('/quizzes/${quiz.id}')">
                🚀 Quiz starten
            </button>
        </div>`;
}

// ═══════════════════════════════════════════════════
// 4. 💬 DISKUSSION
// ═══════════════════════════════════════════════════
async function loadDiscussionCount() {
    try {
        const res = await api(`/lessons/${COURSE_ID}/${VIDEO_ID}/discussions`);
        const count = res?.data?.count || 0;
        const badge = document.getElementById('gl-discuss-count');
        if (badge && count > 0) { badge.textContent = count; badge.style.display = 'inline'; }
    } catch (_) {}
}

async function toggleDiscussion() {
    showPanel('discuss', '<div style="text-align:center;padding:12px;">⏳ Lade Diskussion...</div>');
    try {
        const res = await api(`/lessons/${COURSE_ID}/${VIDEO_ID}/discussions`);
        const posts = res?.data?.discussions || [];
        renderDiscussions(posts);
    } catch (e) {
        document.getElementById('gl-enhance-panel').innerHTML = '<div style="color:var(--danger);">Fehler: ' + e.message + '</div>';
    }
}

function renderDiscussions(posts) {
    const player = document.getElementById('glVideoPlayer');
    const currentTime = player?.tagName === 'VIDEO' ? Math.round(player.currentTime || 0) : null;
    const timeStr = currentTime ? ` · ⏱ ${Math.floor(currentTime/60)}:${String(currentTime%60).padStart(2,'0')}` : '';

    const panel = document.getElementById('gl-enhance-panel');
    panel.innerHTML = `
        <div style="font-weight:600;font-size:15px;margin-bottom:10px;">💬 Diskussion${timeStr}</div>
        <div style="display:flex;gap:8px;margin-bottom:12px;">
            <input id="gl-discuss-input" class="form-input" placeholder="Frage stellen oder Kommentar schreiben..." style="flex:1;font-size:13px;">
            <button id="gl-discuss-send" class="gl-enh-btn gl-enh-primary" style="font-size:13px;">Posten</button>
        </div>
        <div id="gl-discuss-list">
            ${posts.length ? posts.map(p => renderPost(p)).join('') : '<div style="text-align:center;padding:16px;color:var(--text-secondary);font-size:13px;">Noch keine Beiträge. Sei der Erste! 🚀</div>'}
        </div>`;

    document.getElementById('gl-discuss-send')?.addEventListener('click', submitPost);
    document.getElementById('gl-discuss-input')?.addEventListener('keydown', e => { if (e.key === 'Enter') submitPost(); });

    // Like + Reply events
    panel.querySelectorAll('.gl-discuss-like').forEach(b => b.addEventListener('click', async () => {
        const id = b.dataset.id;
        await api(`/lessons/discussions/${id}/like`, 'POST');
        toggleDiscussion(); // Refresh
    }));
    panel.querySelectorAll('.gl-discuss-reply-btn').forEach(b => b.addEventListener('click', () => {
        const inp = document.getElementById('gl-discuss-input');
        if (inp) { inp.dataset.parentId = b.dataset.id; inp.placeholder = 'Antwort schreiben...'; inp.focus(); }
    }));
}

function renderPost(p) {
    return `
        <div class="gl-discuss-post" style="margin-bottom:10px;${p.parent_id ? 'margin-left:24px;' : ''}">
            <div style="display:flex;gap:8px;align-items:flex-start;">
                <div style="width:28px;height:28px;border-radius:50%;background:var(--primary,#3b82f6);color:#fff;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;flex-shrink:0;">${p.user_initials}</div>
                <div style="flex:1;min-width:0;">
                    <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                        <span style="font-weight:600;font-size:13px;">${p.user_name}</span>
                        ${p.video_timestamp ? `<span style="font-size:11px;color:var(--primary);cursor:pointer;" onclick="window._glSeekTo(${p.video_timestamp})">⏱ ${p.timestamp_display}</span>` : ''}
                        ${p.is_ai_answer ? '<span style="font-size:10px;background:#8b5cf622;color:#8b5cf6;padding:1px 6px;border-radius:4px;">🤖 KI</span>' : ''}
                        <span style="font-size:11px;color:var(--text-secondary);">${timeAgo(p.created_at)}</span>
                    </div>
                    <div style="font-size:13px;margin-top:2px;line-height:1.5;">${escHtml(p.content)}</div>
                    <div style="display:flex;gap:12px;margin-top:4px;">
                        <button class="gl-discuss-like" data-id="${p.id}" style="background:none;border:none;font-size:12px;color:${p.user_liked ? 'var(--primary)' : 'var(--text-secondary)'};cursor:pointer;">
                            ${p.user_liked ? '❤️' : '🤍'} ${p.likes_count || ''}
                        </button>
                        ${!p.parent_id ? `<button class="gl-discuss-reply-btn" data-id="${p.id}" style="background:none;border:none;font-size:12px;color:var(--text-secondary);cursor:pointer;">↩️ Antworten</button>` : ''}
                    </div>
                </div>
            </div>
            ${(p.replies || []).map(r => renderPost(r)).join('')}
        </div>`;
}

async function submitPost() {
    const inp = document.getElementById('gl-discuss-input');
    const text = inp?.value?.trim();
    if (!text || text.length < 3) return;
    const parentId = inp.dataset.parentId ? parseInt(inp.dataset.parentId) : null;
    const player = document.getElementById('glVideoPlayer');
    const ts = player?.tagName === 'VIDEO' ? Math.round(player.currentTime || 0) : null;

    inp.value = '';
    delete inp.dataset.parentId;
    inp.placeholder = 'Frage stellen oder Kommentar schreiben...';

    try {
        await api(`/lessons/${COURSE_ID}/${VIDEO_ID}/discussions`, 'POST', {
            content: text, parent_id: parentId, video_timestamp: ts
        });
        toggleDiscussion(); // Refresh
    } catch (e) { Toast?.error?.('Fehler: ' + e.message); }
}

// ═══════════════════════════════════════════════════
// HELPERS
// ═══════════════════════════════════════════════════
function escHtml(s) { const d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
function timeAgo(date) {
    if (!date) return '';
    const s = Math.floor((Date.now() - new Date(date)) / 1000);
    if (s < 60) return 'gerade';
    if (s < 3600) return Math.floor(s/60) + ' Min.';
    if (s < 86400) return Math.floor(s/3600) + ' Std.';
    if (s < 604800) return Math.floor(s/86400) + ' T.';
    return new Date(date).toLocaleDateString('de-DE');
}

function injectStyles() {
    if (document.getElementById('gl-enh-css')) return;
    const s = document.createElement('style');
    s.id = 'gl-enh-css';
    s.textContent = `
        .gl-enh-btn{background:var(--bg-input,#f1f5f9);border:1px solid var(--border,#e2e8f0);border-radius:8px;padding:8px 14px;font-size:13px;cursor:pointer;transition:all .15s;font-weight:500;color:var(--text,#1e293b);white-space:nowrap}
        .gl-enh-btn:hover{background:var(--bg-secondary,#e2e8f0)}
        .gl-enh-btn.gl-enh-active{background:var(--primary,#3b82f6);color:#fff;border-color:var(--primary,#3b82f6)}
        .gl-enh-btn.gl-enh-primary{background:var(--primary,#3b82f6);color:#fff;border-color:var(--primary,#3b82f6)}
        .gl-enh-btn.gl-enh-primary:hover{opacity:.9}
        .gl-enh-badge{background:var(--danger,#ef4444);color:#fff;font-size:10px;padding:1px 6px;border-radius:10px;margin-left:4px}
        .gl-search-hit{padding:10px 12px;border-radius:8px;margin-bottom:6px;border:1px solid var(--border,#e2e8f0);transition:all .15s}
        .gl-search-hit:hover{background:var(--bg-input,#f1f5f9);border-color:var(--primary,#3b82f6)}
        .gl-chapter-item{padding:10px 12px;border-radius:8px;margin-bottom:4px;transition:all .15s;border-left:3px solid transparent}
        .gl-chapter-item:hover{background:var(--bg-input,#f1f5f9);border-left-color:var(--primary,#3b82f6)}
        .gl-discuss-post{padding:8px 0;border-bottom:1px solid var(--border,#e2e8f0)}
        .gl-discuss-post:last-child{border-bottom:none}
    `;
    document.head.appendChild(s);
}

// ═══════════════════════════════════════════════════
// BOOT — auf Kurs-Seite warten
// ═══════════════════════════════════════════════════
const _poll = setInterval(() => {
    if (document.getElementById('gl-course-player') && !document.getElementById('gl-enhance-toolbar')) {
        injectToolbar();
    }
}, 500);

// Cleanup bei Navigation
if (typeof Router !== 'undefined') {
    const _origResolve = Router.resolve?.bind(Router);
    if (_origResolve) {
        Router.resolve = async function() {
            await _origResolve();
            chaptersCache = null;
            activePanel = null;
            setTimeout(() => {
                if (document.getElementById('gl-course-player') && !document.getElementById('gl-enhance-toolbar')) {
                    injectToolbar();
                }
            }, 300);
        };
    }
}

})();
