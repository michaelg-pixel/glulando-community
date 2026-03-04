/**
 * glulando.de — Admin AI Integration Patch v3
 * Integriert KI-Generator-Buttons in die bestehenden Editoren.
 * v3: Kurs-Button = "Nur Struktur" (klar unterschieden vom Videokurs-Button)
 */

(function() {
    'use strict';

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        setTimeout(init, 100);
    }

    function init() { patchEditors(); }

    function patchEditors() {
        const origWebinar = window.openWebinarEditor;
        if (origWebinar) {
            window.openWebinarEditor = function(a, b, c) {
                origWebinar(a, b, c);
                setTimeout(() => injectAIButton('webinar'), 200);
            };
        }
        const origCourse = window.openCourseEditor;
        if (origCourse) {
            window.openCourseEditor = function(a, b, c) {
                origCourse(a, b, c);
                setTimeout(() => injectAIButton('course'), 200);
            };
        }
        const origVsl = window.openVslEditor;
        if (origVsl) {
            window.openVslEditor = function(a, b, c) {
                origVsl(a, b, c);
                setTimeout(() => injectAIButton('vsl'), 200);
            };
        }
        const origLanding = window.openLandingPageEditor;
        if (origLanding) {
            window.openLandingPageEditor = function(a, b, c) {
                origLanding(a, b, c);
                setTimeout(() => injectAIButton('landing'), 200);
            };
        }
    }

    function injectAIButton(type) {
        const modal = document.querySelector('.modal-overlay');
        if (!modal) return;
        const header = modal.querySelector('.modal-header, [style*="border-bottom"]');
        if (!header || header.querySelector('.ai-gen-btn')) return;

        const colors = {
            webinar: { bg: 'linear-gradient(135deg,#667eea,#764ba2)', icon: '⚡', label: 'Webinar mit KI generieren' },
            course:  { bg: 'linear-gradient(135deg,#f59e0b,#d97706)', icon: '📝', label: 'Nur Struktur generieren' },
            vsl:     { bg: 'linear-gradient(135deg,#f59e0b,#ef4444)', icon: '⚡', label: 'VSL mit KI generieren' },
            landing: { bg: 'linear-gradient(135deg,#8b5cf6,#6366f1)', icon: '⚡', label: 'Seite mit KI generieren' }
        };
        const cfg = colors[type];

        const btn = document.createElement('button');
        btn.className = 'ai-gen-btn';
        btn.type = 'button';
        btn.innerHTML = `<span style="font-size:15px">${cfg.icon}</span> ${cfg.label}`;
        btn.style.cssText = `padding:8px 16px;background:${cfg.bg};border:none;border-radius:8px;color:#fff;font-size:13px;font-weight:600;cursor:pointer;display:inline-flex;align-items:center;gap:6px;margin-left:auto;white-space:nowrap`;
        btn.title = type === 'course' ? 'Erstellt nur Titel, Module und Lektionen (ohne Videos/Voice)' : '';

        btn.onclick = () => {
            if (!window.AdminAI) return;
            const fillFn = getFillFunction(type);
            switch (type) {
                case 'webinar': AdminAI.generateWebinar(fillFn); break;
                case 'course': AdminAI.generateCourse(fillFn); break;
                case 'vsl': AdminAI.generateVsl(fillFn); break;
                case 'landing': AdminAI.generateLanding(fillFn); break;
            }
        };

        header.style.display = 'flex';
        header.style.alignItems = 'center';
        header.style.gap = '8px';
        header.appendChild(btn);
    }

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
        setVal('we-title', content.title);
        setVal('we-desc', content.description);
        setVal('we-type', content.type || 'evergreen');
        setVal('we-duration', content.duration_minutes);
        setVal('we-cta-text', content.cta_text);
        setVal('we-cta-btn', content.cta_button_text);
        setVal('we-cta-ts', content.cta_timestamp);
        setVal('we-offer-title', content.offer_title);
        setVal('we-offer-price', content.offer_price);
        setVal('we-exit-text', content.exit_popup_text);
        showFillSuccess('Webinar-Felder gefuellt!');
    }

    function fillCourseFields(content) {
        if (!content) return;
        const state = window._ce2State;
        if (state) {
            if (content.title) state.title = content.title;
            if (content.description) state.description = content.description;
            if (content.category) state.category = content.category;
            if (content.gamification_points) state.gamification_points = content.gamification_points;
            const src = content.modules || content.chapters || [];
            if (src.length) {
                state.modules = src.map((ch, i) => ({
                    title: ch.title || ch.name || `Modul ${i+1}`,
                    description: ch.description || '',
                    sort_order: i,
                    lessons: (ch.lessons || ch.videos || []).map((l, j) => ({
                        title: l.title || l.name || `Lektion ${j+1}`,
                        video_url: '', is_free_preview: j === 0 && i === 0
                    }))
                }));
            }
            if (window._ce2ShowPreview) window._ce2ShowPreview();
            showFillSuccess('Kursstruktur generiert! Videos muessen manuell hinzugefuegt werden.');
        } else {
            setVal('ce-title', content.title);
            setVal('ce-desc', content.description);
            setVal('ce-category', content.category);
            showFillSuccess('Kurs-Felder gefuellt!');
        }
    }

    function fillVslFields(content) {
        if (!content) return;
        setVal('ve-title', content.title);
        setVal('ve-headline', content.headline);
        setVal('ve-sub', content.subheadline);
        setVal('ve-cta-text', content.cta_text);
        setVal('ve-cta-ts', content.cta_timestamp_seconds);
        setVal('ve-cd-min', content.countdown_minutes);
        setVal('ve-exit-text', content.exit_popup_text);
        setVal('ve-bg', content.background_color);
        setVal('ve-text', content.text_color);
        showFillSuccess('VSL-Felder gefuellt!');
    }

    function fillLandingFields(content) {
        if (!content) return;
        setVal('lp-title', content.title);
        setVal('lp-type', content.page_type);
        setVal('lp-headline', content.headline);
        setVal('lp-sub', content.subheadline);
        setVal('lp-body', content.body_html);
        setVal('lp-cta-text', content.cta_text);
        setVal('lp-cta-color', content.cta_color);
        setVal('lp-template', content.template);
        setVal('lp-meta-title', content.meta_title);
        setVal('lp-meta-desc', content.meta_description);
        if (content.title) {
            const slug = content.title.toLowerCase().replace(/[^a-z0-9\s-]/g, '').replace(/\s+/g, '-').substring(0, 60);
            setVal('lp-slug', slug);
        }
        showFillSuccess('Landing Page gefuellt!');
    }

    function setVal(id, value) {
        const el = document.getElementById(id);
        if (el && value !== undefined && value !== null) {
            el.value = value;
            el.dispatchEvent(new Event('input', { bubbles: true }));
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
