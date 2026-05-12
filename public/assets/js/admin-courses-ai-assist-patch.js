/**
 * glulando — admin-courses-ai-assist-patch.js v1.1 (Mai 2026)
 *
 * Fügt ✨ KI-Buttons in die Felder "Beschreibung" und "Was lernt der Kunde?"
 * im Kurs-Grunddaten-Modal ein. MutationObserver detektiert das Modal
 * automatisch sobald es geöffnet wird (egal ob "Neuer Kurs" oder "Edit").
 *
 * v1.1: FIX — `window.API` ist undefined (API ist als const global, nicht auf window).
 *             Direkt `API` und `Toast` nutzen.
 *
 * Backend: POST /admin/courses/ai-generate (CourseAiAssistController)
 * Mobile-optimiert.
 */

(function () {
    if (window.__GL_COURSE_AI_PATCH) return;
    window.__GL_COURSE_AI_PATCH = true;

    const obs = new MutationObserver((muts) => {
        for (const m of muts) {
            for (const node of m.addedNodes) {
                if (node.nodeType !== 1) continue;
                const desc = node.querySelector?.('#cm-desc');
                const bullets = node.querySelector?.('#cm-bullets');
                if (desc && !desc.dataset.aiPatched) {
                    desc.dataset.aiPatched = '1';
                    injectButton(desc, 'description', 'Verkaufstext generieren');
                    if (bullets) injectButton(bullets, 'bullets', 'Bullets generieren');
                }
            }
        }
    });
    obs.observe(document.body, { childList: true, subtree: true });

    function injectButton(textarea, field, label) {
        const group = textarea.closest('.form-group');
        if (!group) return;
        const lbl = group.querySelector('.form-label');
        if (!lbl || lbl.querySelector('.ai-gen-btn')) return;

        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'ai-gen-btn';
        btn.title = label;
        btn.innerHTML = '✨ KI';
        btn.style.cssText = [
            'margin-left:8px',
            'padding:3px 10px',
            'font-size:11px',
            'font-weight:600',
            'border:none',
            'background:linear-gradient(135deg,#8b5cf6,#4f46e5)',
            'color:#fff',
            'border-radius:6px',
            'cursor:pointer',
            'vertical-align:middle',
            'line-height:1.4',
        ].join(';');
        btn.onclick = (e) => {
            e.preventDefault();
            e.stopPropagation();
            runGenerate(field, btn, textarea);
        };
        lbl.appendChild(btn);
    }

    async function runGenerate(field, btn, target) {
        // Modal finden (Wrapper-Div des Course-Modals)
        const modal = btn.closest('div[style*="position:fixed"]') || document;
        const v = (sel) => (modal.querySelector?.(sel)?.value || '').trim();

        const title = v('#cm-title');
        if (!title) {
            (typeof Toast !== 'undefined') && Toast.error?.('Bitte erst einen Titel eingeben');
            return;
        }

        const origLabel = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '⏳ Generiere...';

        try {
            // API ist global (const) — kein window.API
            if (typeof API === 'undefined' || !API?.post) {
                throw new Error('API-Helper nicht verfügbar — Seite neu laden');
            }

            const payload = {
                field: field,
                title: title,
                headline: v('#cm-headline'),
                current_description: v('#cm-desc'),
                current_bullets: v('#cm-bullets').split('\n').map(s => s.trim()).filter(Boolean),
            };
            const res = await API.post('/admin/courses/ai-generate', payload);

            if (!res) {
                throw new Error('KI-Antwort leer');
            }

            const data = res.data || res;
            if (field === 'description' && data.text) {
                target.value = data.text;
                target.dispatchEvent(new Event('input', { bubbles: true }));
                (typeof Toast !== 'undefined') && Toast.success?.('Verkaufstext generiert');
            } else if (field === 'bullets' && Array.isArray(data.bullets) && data.bullets.length) {
                target.value = data.bullets.join('\n');
                target.dispatchEvent(new Event('input', { bubbles: true }));
                (typeof Toast !== 'undefined') && Toast.success?.(data.bullets.length + ' Bullets generiert');
            } else {
                throw new Error('KI hat keinen Inhalt zurückgegeben');
            }
        } catch (err) {
            console.error('[admin-courses-ai-assist]', err);
            (typeof Toast !== 'undefined') && Toast.error?.('KI-Fehler: ' + (err?.message || 'unbekannt'));
        } finally {
            btn.disabled = false;
            btn.innerHTML = origLabel;
        }
    }
})();
