/**
 * course-sales-conversion-patch.js v1.0 (19.07.2026)
 *
 * Conversion-Upgrade fuer die Kurs-Sales-Seite (/courses/{slug}, Nicht-Kaeufer).
 * Additiv — haengt sich nach dem Render von member-course-detail-redesign.js
 * (renderSales, body.gl-course-sales) ein und injiziert:
 *
 *  1. BENEFITS-Block ("Das bekommst du") — rendert endlich die im Editor
 *     gepflegten sales_bullets (bisher NIE angezeigt!). Fallback: automatisch
 *     generierte Nutzen-Punkte aus Modul-/Lektions-Zahlen.
 *  2. KURSINHALT-Block — Module als Curriculum-Liste mit Lektions-Anzahl
 *     (zeigt den Wert hinter der Paywall/Punkte-Wall).
 *  3. TRUST-Leiste unter dem CTA (Sofort-Zugang, alle Geraete, Einmalzahlung).
 *  4. STICKY-CTA-Bar (mobil ≤768px): Preis + Button immer sichtbar, Klick
 *     triggert den echten CTA (Kauf-Link / Gratis-Start / Punkte-Redeem).
 *
 * Keine Aenderung an bestehenden Dateien. Vertraeglich mit
 * member-course-preview-lessons-patch.js (Gratis-Vorschau-Block bleibt).
 * Mobile-first, 44px-Touch-Targets. Kein MutationObserver auf subtree:true
 * mit Patch-Arbeit im Callback ohne Debounce (CPU-Regel beachtet: debounced).
 */
(function () {
    'use strict';

    var FLAG = 'data-gl-conv-injected';
    var STICKY_ID = 'gl-conv-sticky';

    function esc(s) {
        if (typeof H !== 'undefined' && H.esc) return H.esc(s || '');
        return String(s || '').replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function isSalesPage() {
        return document.body.classList.contains('gl-course-sales');
    }

    function curSlug() {
        var m = (location.pathname || '').match(/^\/courses\/([^\/]+)\/?$/);
        return m ? decodeURIComponent(m[1]) : '';
    }

    function parseBullets(raw) {
        if (!raw) return [];
        if (Array.isArray(raw)) return raw;
        try {
            var d = JSON.parse(raw);
            return Array.isArray(d) ? d : [];
        } catch (e) { return []; }
    }

    function benefitRow(text) {
        return '<div style="display:flex;align-items:flex-start;gap:10px;padding:7px 0">'
            + '<span style="display:flex;align-items:center;justify-content:center;width:22px;height:22px;border-radius:50%;background:#ecfdf5;color:#10b981;font-size:12px;font-weight:800;flex-shrink:0;margin-top:1px">✓</span>'
            + '<span style="font-size:14px;line-height:1.5;color:#111827">' + esc(text) + '</span>'
            + '</div>';
    }

    function buildBenefits(course, mods, lessonTotal) {
        var bullets = parseBullets(course.sales_bullets)
            .map(function (b) { return typeof b === 'string' ? b : (b && (b.text || b.label) || ''); })
            .filter(function (b) { return b && b.trim() !== ''; })
            .slice(0, 8);

        if (!bullets.length) {
            // Fallback: automatisch generierte Nutzen-Punkte
            if (mods.length && lessonTotal) {
                bullets.push(mods.length + ' Module mit ' + lessonTotal + ' Video-Lektionen — Schritt fuer Schritt aufgebaut');
            }
            bullets.push('Lerne in deinem Tempo — jederzeit pausieren und fortsetzen');
            bullets.push('Funktioniert auf allen Geraeten: Smartphone, Tablet & Desktop');
            bullets.push('Sofortiger Zugang direkt nach der Freischaltung');
        }

        var box = document.createElement('div');
        box.setAttribute(FLAG, 'benefits');
        box.style.cssText = 'padding:4px 22px 18px';
        box.innerHTML =
            '<div style="font-size:12px;font-weight:800;color:#10b981;text-transform:uppercase;letter-spacing:.6px;margin-bottom:6px">Das bekommst du</div>'
            + bullets.map(benefitRow).join('');
        return box;
    }

    function buildCurriculum(mods, lessonTotal) {
        if (!mods.length) return null;
        var rows = mods.map(function (m, i) {
            var lc = parseInt(m.lesson_count, 10) || 0;
            return '<div style="display:flex;align-items:center;gap:12px;padding:11px 13px;background:#fff;border:1px solid #e5e7eb;border-radius:10px;margin-bottom:8px">'
                + '<span style="display:flex;align-items:center;justify-content:center;width:30px;height:30px;border-radius:8px;background:#f3f4f6;color:#6b7280;font-size:12px;font-weight:800;flex-shrink:0">' + (i + 1) + '</span>'
                + '<div style="flex:1;min-width:0">'
                + '<div style="font-size:14px;font-weight:600;color:#111827;line-height:1.3;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">' + esc(m.title) + '</div>'
                + (lc ? '<div style="font-size:11px;color:#9ca3af">' + lc + ' ' + (lc === 1 ? 'Lektion' : 'Lektionen') + '</div>' : '')
                + '</div>'
                + '<span style="color:#d1d5db;font-size:13px;flex-shrink:0">🔒</span>'
                + '</div>';
        }).join('');

        var box = document.createElement('div');
        box.setAttribute(FLAG, 'curriculum');
        box.style.cssText = 'padding:18px 22px;border-top:1px solid #e5e7eb;background:#f9fafb';
        box.innerHTML =
            '<div style="display:flex;align-items:baseline;justify-content:space-between;gap:8px;margin-bottom:12px;flex-wrap:wrap">'
            + '<span style="font-size:12px;font-weight:800;color:#111827;text-transform:uppercase;letter-spacing:.6px">Kursinhalt</span>'
            + '<span style="font-size:12px;color:#6b7280">' + mods.length + ' Module' + (lessonTotal ? ' · ' + lessonTotal + ' Lektionen' : '') + '</span>'
            + '</div>' + rows;
        return box;
    }

    function buildTrust(hasDs24, isFree, pointsOnly) {
        var items = [];
        items.push('⚡ Sofort-Zugang');
        items.push('📱 Alle Geraete');
        if (hasDs24) items.push('🔒 Sicherer Checkout');
        if (hasDs24 && !isFree) items.push('💳 Einmalzahlung');
        if (pointsOnly) items.push('⭐ Ohne Geld — nur Punkte');
        var box = document.createElement('div');
        box.setAttribute(FLAG, 'trust');
        box.style.cssText = 'display:flex;justify-content:center;gap:14px;flex-wrap:wrap;padding:0 22px 16px;font-size:12px;color:#6b7280';
        box.innerHTML = items.map(function (t) { return '<span style="white-space:nowrap">' + t + '</span>'; }).join('');
        return box;
    }

    function findCtaTarget() {
        return document.getElementById('cr-enroll')
            || document.getElementById('cr-redeem')
            || document.querySelector('body.gl-course-sales a[href*="digistore24.com"]');
    }

    function buildSticky(priceTxt) {
        if (document.getElementById(STICKY_ID)) return;
        if (window.innerWidth > 768) return;
        var target = findCtaTarget();
        if (!target) return;

        var label = target.id === 'cr-redeem' ? '⭐ Freischalten'
            : (target.id === 'cr-enroll' ? '🚀 Gratis starten' : '🎁 Jetzt kaufen');

        var bar = document.createElement('div');
        bar.id = STICKY_ID;
        bar.style.cssText = 'position:fixed;left:0;right:0;bottom:0;z-index:9998;background:#fff;border-top:1px solid #e5e7eb;box-shadow:0 -4px 16px rgba(0,0,0,.08);padding:10px 14px calc(10px + env(safe-area-inset-bottom));display:flex;align-items:center;gap:12px';
        bar.innerHTML =
            '<div style="font-size:16px;font-weight:800;color:#111827;flex-shrink:0">' + esc(priceTxt) + '</div>'
            + '<button id="gl-conv-sticky-btn" style="flex:1;min-height:44px;padding:11px 16px;background:#10b981;color:#fff;border:0;border-radius:10px;font-weight:700;font-size:14px;cursor:pointer;font-family:inherit">' + label + '</button>';
        document.body.appendChild(bar);

        var btn = document.getElementById('gl-conv-sticky-btn');
        if (btn) btn.onclick = function () {
            var t = findCtaTarget();
            if (t) t.click();
        };
        // Sticky verstecken, wenn der echte CTA sichtbar ist (kein Doppel-CTA)
        if ('IntersectionObserver' in window) {
            var io = new IntersectionObserver(function (entries) {
                bar.style.display = (entries[0] && entries[0].isIntersecting) ? 'none' : 'flex';
            }, { threshold: 0.2 });
            io.observe(target);
        }
    }

    function removeSticky() {
        var b = document.getElementById(STICKY_ID);
        if (b) b.remove();
    }

    async function inject() {
        if (!isSalesPage()) { removeSticky(); return; }
        if (document.querySelector('[' + FLAG + '="benefits"]')) return;

        var slug = curSlug();
        if (!slug || typeof API === 'undefined' || !API.get) return;

        var anchor = document.getElementById('cr-back');
        if (!anchor) return;
        var card = anchor.nextElementSibling;
        if (!card) return;

        var headerH1 = card.querySelector('h1');
        if (!headerH1) return;
        var headerDiv = headerH1.parentElement; // padding-Block mit Titel/Headline/Stats
        var ctaBox = headerDiv ? headerDiv.nextElementSibling : null;

        var data = null;
        try { data = await API.get('/courses/' + encodeURIComponent(slug)); } catch (e) { return; }
        if (!data || !data.course) return;
        if (!isSalesPage() || document.querySelector('[' + FLAG + '="benefits"]')) return;

        var c = data.course;
        var mods = data.modules || [];
        var lessonTotal = mods.reduce(function (s, m) { return s + (parseInt(m.lesson_count, 10) || 0); }, 0);
        var price = parseFloat(c.price) || 0;
        var hasDs24 = !!(c.digistore_product_id && String(c.digistore_product_id).trim() !== '');
        var pointsCost = parseInt(c.points_unlock_cost, 10) || 0;
        var isFree = price <= 0 && !hasDs24 && pointsCost <= 0;
        var pointsOnly = pointsCost > 0 && price <= 0 && !hasDs24;
        var priceTxt = price > 0
            ? price.toLocaleString('de-DE', { style: 'currency', currency: 'EUR' })
            : (pointsCost > 0 ? pointsCost + ' Punkte' : 'Kostenlos');

        // 1) Benefits direkt unter Titel/Headline (vor dem CTA)
        var benefits = buildBenefits(c, mods, lessonTotal);
        if (ctaBox) card.insertBefore(benefits, ctaBox);
        else if (headerDiv) headerDiv.appendChild(benefits);

        // 2) Trust-Leiste direkt NACH dem CTA-Block
        if (ctaBox) {
            var trust = buildTrust(hasDs24, isFree, pointsOnly);
            ctaBox.parentNode.insertBefore(trust, ctaBox.nextSibling);
        }

        // 3) Kursinhalt ans Ende der Card (nach Beschreibung, vor/neben
        //    Gratis-Vorschau-Block — Reihenfolge egal, beide additiv)
        var curriculum = buildCurriculum(mods, lessonTotal);
        if (curriculum) card.appendChild(curriculum);

        // 4) Sticky-CTA (nur mobil)
        buildSticky(priceTxt);
    }

    function observe() {
        if (!('MutationObserver' in window) || !document.body) return;
        var t = null;
        var obs = new MutationObserver(function () {
            clearTimeout(t);
            t = setTimeout(function () {
                if (isSalesPage()) inject();
                else removeSticky();
            }, 300);
        });
        obs.observe(document.body, { childList: true, subtree: true });
    }

    function boot() {
        observe();
        window.addEventListener('popstate', removeSticky);
        if (isSalesPage()) {
            setTimeout(inject, 700);
            setTimeout(inject, 1800);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
