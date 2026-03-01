/**
 * glulando.de — Admin AI Integration Patch
 * Integriert KI-Generator-Buttons in die bestehenden Editoren.
 * Fuellt generierte Inhalte automatisch in die Formular-Felder.
 * 
 * Wird NACH admin-editors.js und admin-ai-generator.js geladen.
 */

(function() {
    'use strict';

    // Warte bis DOM und alle Scripts geladen
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        setTimeout(init, 100);
    }

    function init() {
        // Patch die Editor-Oeffnungs-Funktionen
        patchEditors();
    }

    function patchEditors() {
        // ─── WEBINAR EDITOR AI BUTTON ─────────────────────────
        const origWebinar = window.openWebinarEditor;
        if (origWebinar) {
            window.openWebinarEditor = function(webinar, webinarId, onSave) {
                origWebinar(webinar, webinarId, onSave);
                // AI-Button einfuegen nach Modal offen
                setTimeout(() => injectAIButton('webinar', webinar), 200);
            };
        }

        // ─── KURS EDITOR AI BUTTON ────────────────────────────
        const origCourse = window.openCourseEditor;
        if (origCourse) {
            window.openCourseEditor = function(course, courseId, onSave) {
                origCourse(course, courseId, onSave);
                setTimeout(() => injectAIButton('course', course), 200);
            };
        }

        // ─── VSL EDITOR AI BUTTON ─────────────────────────────
        const origVsl = window.openVslEditor;
        if (origVsl) {
            window.openVslEditor = function(vsl, vslId, onSave) {
                origVsl(vsl, vslId, onSave);
                setTimeout(() => injectAIButton('vsl', vsl), 200);
            };
        }

        // ─── LANDING PAGE EDITOR AI BUTTON ────────────────────
        const origLanding = window.openLandingPageEditor;
        if (origLanding) {
            window.openLandingPageEditor = function(page, pageId, onSave) {
                origLanding(page, pageId, onSave);
                setTimeout(() => injectAIButton('landing', page), 200);
            };
        }
    }

    function injectAIButton(type, existingData) {
        // Nur bei NEUEN Eintraegen den AI-Button anzeigen (oder immer)
        const modal = document.querySelector('.modal-overlay');
        if (!modal) return;

        const header = modal.querySelector('.modal-header, [style*="border-bottom"]');
        if (!header) return;

        // Pruefen ob Button schon existiert
        if (header.querySelector('.ai-gen-btn')) return;

        const colors = {
            webinar: { bg: 'linear-gradient(135deg,#667eea,#764ba2)', label: 'Webinar mit KI generieren' },
            course: { bg: 'linear-gradient(135deg,#10b981,#059e69)', label: 'Kurs mit KI generieren' },
            vsl: { bg: 'linear-gradient(135deg,#f59e0b,#ef4444)', label: 'VSL mit KI generieren' },
            landing: { bg: 'linear-gradient(135deg,#8b5cf6,#6366f1)', label: 'Seite mit KI generieren' }
        };
        const cfg = colors[type] || colors.webinar;

        const btn = document.createElement('button');
        btn.className = 'ai-gen-btn';
        btn.type = 'button';
        btn.innerHTML = `<span style="font-size:15px">&#9889;</span> ${cfg.label}`;
        btn.style.cssText = `padding:8px 16px;background:${cfg.bg};border:none;border-radius:8px;color:#fff;font-size:13px;font-weight:600;cursor:pointer;display:inline-flex;align-items:center;gap:6px;margin-left:auto;transition:transform .15s,box-shadow .15s;white-space:nowrap`;

        btn.onmouseover = () => { btn.style.transform = 'translateY(-1px)'; btn.style.boxShadow = '0 4px 12px rgba(102,126,234,.4)'; };
        btn.onmouseout = () => { btn.style.transform = ''; btn.style.boxShadow = ''; };

        btn.onclick = () => {
            if (!window.AdminAI) { alert('KI-Generator nicht geladen'); return; }

            // Callback registrieren der Formular-Felder fuellt
            const fillFn = getFillFunction(type);

            switch (type) {
                case 'webinar': AdminAI.generateWebinar(fillFn); break;
                case 'course': AdminAI.generateCourse(fillFn); break;
                case 'vsl': AdminAI.generateVsl(fillFn); break;
                case 'landing': AdminAI.generateLanding(fillFn); break;
            }
        };

        // Button in Header einfuegen
        header.style.display = 'flex';
        header.style.alignItems = 'center';
        header.style.justifyContent = 'space-between';
        header.style.flexWrap = 'wrap';
        header.style.gap = '8px';
        header.appendChild(btn);
    }

    // ═══════════════════════════════════════════════════════════
    // FILL FUNCTIONS — Fuellen die Editor-Felder mit KI-Inhalten
    // ═══════════════════════════════════════════════════════════

    function getFillFunction(type) {
        switch (type) {
            case 'webinar': return fillWebinarFields;
            case 'course': return fillCourseFields;
            case 'vsl': return fillVslFields;
            case 'landing': return fillLandingFields;
            default: return () => {};
        }
    }

    function fillWebinarFields(content) {
        if (!content) return;
        setVal('webinar-title', content.title);
        setVal('webinar-description', content.description);
        setVal('webinar-type', content.type || 'evergreen');
        setVal('webinar-duration', content.duration_minutes);
        setVal('webinar-cta-text', content.cta_text);
        setVal('webinar-cta-button', content.cta_button_text);
        setVal('webinar-cta-timestamp', content.cta_timestamp);
        setVal('webinar-offer-title', content.offer_title);
        setVal('webinar-offer-price', content.offer_price);
        setVal('webinar-exit-text', content.exit_popup_text);
        if (content.exit_popup_text) setCheck('webinar-exit-enabled', true);
        if (content.chat_messages) setCheck('webinar-chat-enabled', true);
        if (content.fake_viewer_count) setVal('webinar-viewer-count', content.fake_viewer_count);

        // Struktur als Info anzeigen
        if (content.structure && Array.isArray(content.structure)) {
            const structText = content.structure.map(s =>
                `[${s.minute} Min] ${s.section}: ${s.content}`
            ).join('\n\n');
            
            // In Description anhaengen wenn vorhanden
            const descEl = document.getElementById('webinar-description');
            if (descEl && descEl.value && content.description) {
                descEl.value = content.description + '\n\n--- STRUKTUR ---\n' + structText;
            }
        }

        showFillSuccess('Webinar-Felder gefuellt! Pruefe und passe an.');
    }

    function fillCourseFields(content) {
        if (!content) return;
        setVal('course-title', content.title);
        setVal('course-description', content.description);
        setVal('course-category', content.category);
        setVal('course-access', content.access_level || 'member');

        // Kapitel als Video-Lektionen einfuegen
        if (content.chapters && Array.isArray(content.chapters)) {
            // Versuche die Video-Liste im Editor zu fuellen
            // Die Kapitel werden als Lektionen eingefuegt
            const addVideoBtn = document.querySelector('[onclick*="addVideo"]') ||
                               document.querySelector('button[data-action="add-video"]');

            // Alternative: Direkt ins videoList Array schreiben wenn verfuegbar
            if (window._courseVideoList !== undefined) {
                window._courseVideoList = content.chapters.map((ch, i) => ({
                    title: ch.title,
                    video_url: '',
                    description: ch.description || ch.script_outline || '',
                    is_free_preview: ch.is_free_preview || i === 0,
                    sort_order: i
                }));
            }

            // Info in Description
            const descEl = document.getElementById('course-description');
            if (descEl) {
                const chapterList = content.chapters.map((ch, i) =>
                    `${i + 1}. ${ch.title} (${ch.duration_minutes || 10} Min)`
                ).join('\n');
                descEl.value = (content.description || '') + '\n\n--- KAPITEL ---\n' + chapterList;
            }
        }

        showFillSuccess('Kurs-Felder gefuellt! Kapitel in der Beschreibung.');
    }

    function fillVslFields(content) {
        if (!content) return;
        setVal('vsl-title', content.title);
        setVal('vsl-headline', content.headline);
        setVal('vsl-subheadline', content.subheadline);
        setVal('vsl-cta-text', content.cta_text);
        setVal('vsl-cta-timestamp', content.cta_timestamp_seconds);
        setVal('vsl-countdown-minutes', content.countdown_minutes);
        setVal('vsl-exit-text', content.exit_popup_text);
        setVal('vsl-bg-color', content.background_color);
        setVal('vsl-text-color', content.text_color);

        if (content.countdown_minutes) setCheck('vsl-countdown-enabled', true);
        if (content.exit_popup_text) setCheck('vsl-exit-enabled', true);
        if (content.cta_text) setCheck('vsl-cta-enabled', true);

        // Skript als Info
        if (content.script) {
            const scriptText = Object.entries(content.script)
                .map(([k, v]) => `[${k.toUpperCase()}]\n${v}`)
                .join('\n\n');
            
            const descEl = document.getElementById('vsl-title');
            if (descEl) {
                // Skript in die Beschreibung / als Notiz
                console.log('VSL Skript generiert:', scriptText);
            }
        }

        // Live-Vorschau triggern wenn vorhanden
        const previewFn = document.querySelector('[data-preview-update]');
        if (typeof window.updateVslPreview === 'function') window.updateVslPreview();

        showFillSuccess('VSL-Felder gefuellt! Skript in der Konsole.');
    }

    function fillLandingFields(content) {
        if (!content) return;
        setVal('lp-title', content.title);
        setVal('lp-page-type', content.page_type);
        setVal('lp-headline', content.headline);
        setVal('lp-subheadline', content.subheadline);
        setVal('lp-body', content.body_html);
        setVal('lp-cta-text', content.cta_text);
        setVal('lp-cta-color', content.cta_color);
        setVal('lp-template', content.template);
        setVal('lp-primary-color', content.primary_color);
        setVal('lp-meta-title', content.meta_title);
        setVal('lp-meta-description', content.meta_description);
        
        if (content.optin_enabled) setCheck('lp-optin-enabled', true);
        setVal('lp-optin-headline', content.optin_headline);
        setVal('lp-optin-button', content.optin_button_text);

        // Slug auto-generieren
        if (content.title) {
            const slug = content.title.toLowerCase()
                .replace(/[^a-z0-9\s-]/g, '')
                .replace(/\s+/g, '-')
                .substring(0, 60);
            setVal('lp-slug', slug);
        }

        showFillSuccess('Landing Page gefuellt! Pruefe Texte und Design.');
    }

    // ═══════════════════════════════════════════════════════════
    // HELPERS
    // ═══════════════════════════════════════════════════════════

    function setVal(id, value) {
        const el = document.getElementById(id);
        if (el && value !== undefined && value !== null) {
            el.value = value;
            // Input-Event triggern fuer Live-Vorschau etc.
            el.dispatchEvent(new Event('input', { bubbles: true }));
            el.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }

    function setCheck(id, checked) {
        const el = document.getElementById(id);
        if (el) {
            el.checked = !!checked;
            el.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }

    function showFillSuccess(msg) {
        const banner = document.createElement('div');
        banner.style.cssText = 'position:fixed;bottom:20px;left:50%;transform:translateX(-50%);padding:12px 24px;background:linear-gradient(135deg,#667eea,#764ba2);color:#fff;border-radius:12px;font-size:14px;font-weight:500;z-index:10003;box-shadow:0 8px 24px rgba(102,126,234,.4);display:flex;align-items:center;gap:8px;white-space:nowrap';
        banner.innerHTML = `<span style="font-size:18px">&#9989;</span> ${msg}`;
        document.body.appendChild(banner);
        setTimeout(() => { banner.style.opacity = '0'; banner.style.transition = 'opacity .5s'; setTimeout(() => banner.remove(), 500); }, 4000);
    }

})();
