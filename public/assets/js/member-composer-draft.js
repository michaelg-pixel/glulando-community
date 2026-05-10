/**
 * member-composer-draft.js v1.0
 * Auto-Draft: Composer-Inhalt bei Eingabe speichern (localStorage)
 * Wiederherstellung beim nächsten Öffnen + Verwerfen-Option
 */
(function () {
'use strict';

var DRAFT_KEY = 'gl_post_draft';

/* Textarea-IDs die wir beobachten */
var TA_IDS = ['cf-post-ta', 'wa-post-ta', 'post-content'];

function saveDraft(text) {
    if (!text || !text.trim()) { clearDraft(); return; }
    try { localStorage.setItem(DRAFT_KEY, JSON.stringify({ text: text, ts: Date.now() })); } catch (e) {}
}

function loadDraft() {
    try { var d = localStorage.getItem(DRAFT_KEY); return d ? JSON.parse(d) : null; } catch (e) { return null; }
}

function clearDraft() {
    try { localStorage.removeItem(DRAFT_KEY); } catch (e) {}
}

/* Banner "Entwurf vorhanden" über dem Composer */
function showDraftBanner(ta, draft) {
    var existing = document.getElementById('gl-draft-banner');
    if (existing) return;

    var banner = document.createElement('div');
    banner.id = 'gl-draft-banner';
    banner.style.cssText = [
        'display:flex;align-items:center;justify-content:space-between;gap:8px',
        'background:rgba(26,158,122,.08);border:1px solid rgba(26,158,122,.25)',
        'border-radius:10px;padding:9px 13px;margin-bottom:8px;font-size:13px'
    ].join(';');

    var age = Math.round((Date.now() - draft.ts) / 60000);
    var ageText = age < 2 ? 'gerade eben' : age < 60 ? 'vor ' + age + ' Min.' : 'vor ' + Math.round(age / 60) + ' Std.';

    banner.innerHTML =
        '<span>✏️ Entwurf vom <b>' + ageText + '</b> vorhanden</span>' +
        '<div style="display:flex;gap:6px;flex-shrink:0">' +
            '<button id="gl-draft-restore" style="background:var(--primary,#1a9e7a);color:#fff;border:none;border-radius:7px;padding:4px 11px;font-size:12px;font-weight:600;cursor:pointer">Wiederherstellen</button>' +
            '<button id="gl-draft-discard" style="background:none;border:1px solid var(--border);border-radius:7px;padding:4px 10px;font-size:12px;cursor:pointer;color:var(--text-muted)">Verwerfen</button>' +
        '</div>';

    ta.parentNode.insertBefore(banner, ta);

    banner.querySelector('#gl-draft-restore').onclick = function () {
        ta.value = draft.text;
        ta.dispatchEvent(new Event('input'));
        ta.focus();
        banner.remove();
        Toast.info('Entwurf wiederhergestellt');
    };
    banner.querySelector('#gl-draft-discard').onclick = function () {
        clearDraft();
        banner.remove();
    };
}

/* Textarea binden */
function bindTextarea(ta) {
    if (ta.dataset.draftBound) return;
    ta.dataset.draftBound = '1';

    var saveTimer;
    ta.addEventListener('input', function () {
        clearTimeout(saveTimer);
        saveTimer = setTimeout(function () { saveDraft(ta.value); }, 800);
    });

    /* Beim Fokus: Entwurf anbieten wenn leer */
    ta.addEventListener('focus', function () {
        if (ta.value.trim()) return; // schon was drin
        var draft = loadDraft();
        if (draft && draft.text && draft.text.trim()) showDraftBanner(ta, draft);
    });

    /* Nach erfolgreichem Post: Draft löschen */
    ta.closest('form, [id$="-composer-full"], #post-composer, .wa-ct')
        ?.addEventListener('gl:post-success', clearDraft);
}

/* Nach Post Draft löschen – globales Event */
document.addEventListener('gl:post-success', clearDraft);

/* Auch nach API.post('/posts', ...) hooken: API-Wrapper patchen */
var _apiPostOrig = null;
function hookApiPost() {
    if (typeof API === 'undefined' || !API.post || _apiPostOrig) return;
    _apiPostOrig = API.post;
    API.post = function (path) {
        var result = _apiPostOrig.apply(this, arguments);
        if (path === '/posts') {
            result && result.then && result.then(function (r) {
                if (r) clearDraft();
            });
        }
        return result;
    };
}

/* Observer: Textareas binden sobald im DOM */
var obs = new MutationObserver(function () {
    TA_IDS.forEach(function (id) {
        var ta = document.getElementById(id);
        if (ta) bindTextarea(ta);
    });
    hookApiPost();
});
obs.observe(document.body, { childList: true, subtree: true });

/* Tab-Wechsel: sofort speichern */
document.addEventListener('visibilitychange', function () {
    if (document.hidden) {
        TA_IDS.forEach(function (id) {
            var ta = document.getElementById(id);
            if (ta && ta.value.trim()) saveDraft(ta.value);
        });
    }
});

setTimeout(hookApiPost, 500);

})();
