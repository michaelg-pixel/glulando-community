/**
 * glulando.de — Page Builder Wizard Apply + Preview Fix v1.0
 * Liest sessionStorage pb-wizard und erzeugt Blueprint-Sections
 * Fixt Vorschau-Overlay Zurueck-Button
 */
(function() {
if (typeof LPBuilder === 'undefined') return;

// Section-Templates fuer Blueprints
var SEC_TEMPLATES = {
    hero: function(c) { return { bg: c.bg, padding: '80px 0', columns: [{ width: '1', elements: [
        { type: 'headline', content: { text: 'Deine Ueberschrift hier', tag: 'h1' }, styles: { fontSize: '48px', fontWeight: '800', textAlign: 'center', color: c.text } },
        { type: 'text', content: { text: 'Beschreibe hier kurz, was du anbietest und warum es wichtig ist.' }, styles: { fontSize: '18px', textAlign: 'center', color: c.text + 'cc', maxWidth: '600px', margin: '16px auto 24px' } },
        { type: 'button', content: { text: 'Jetzt starten', url: '#' }, styles: { bgColor: c.primary, color: '#fff', padding: '16px 40px', borderRadius: '12px', fontSize: '18px' } }
    ]}]};},
    problem: function(c) { return { bg: c.bg === '#ffffff' ? '#f8fafc' : c.bg, padding: '60px 0', columns: [{ width: '1', elements: [
        { type: 'headline', content: { text: 'Das Problem', tag: 'h2' }, styles: { fontSize: '32px', fontWeight: '700', textAlign: 'center', color: c.text } },
        { type: 'text', content: { text: 'Beschreibe das Problem deiner Zielgruppe — und warum bisherige Loesungen nicht funktionieren.' }, styles: { fontSize: '16px', textAlign: 'center', color: c.text + 'aa', maxWidth: '600px', margin: '12px auto' } }
    ]}]};},
    video: function(c) { return { bg: c.bg, padding: '60px 0', columns: [{ width: '1', elements: [
        { type: 'headline', content: { text: 'Schau dir das an', tag: 'h2' }, styles: { fontSize: '28px', fontWeight: '700', textAlign: 'center', color: c.text, margin: '0 0 24px' } },
        { type: 'video', content: { embedUrl: '' }, styles: { maxWidth: '800px', margin: '0 auto' } }
    ]}]};},
    benefits: function(c) { return { bg: c.bg === '#ffffff' ? '#f8fafc' : c.bg, padding: '60px 0', columns: [{ width: '1', elements: [
        { type: 'headline', content: { text: 'Deine Vorteile', tag: 'h2' }, styles: { fontSize: '32px', fontWeight: '700', textAlign: 'center', color: c.text, margin: '0 0 24px' } },
        { type: 'list', content: { items: ['Vorteil 1 — Beschreibung', 'Vorteil 2 — Beschreibung', 'Vorteil 3 — Beschreibung'], icon: '✓' }, styles: { fontSize: '16px', maxWidth: '600px', margin: '0 auto' } }
    ]}]};},
    testimonials: function(c) { return { bg: c.bg, padding: '60px 0', columns: [{ width: '1', elements: [
        { type: 'headline', content: { text: 'Das sagen unsere Kunden', tag: 'h2' }, styles: { fontSize: '28px', fontWeight: '700', textAlign: 'center', color: c.text, margin: '0 0 24px' } },
        { type: 'testimonial', content: { quote: 'Hier steht ein Testimonial...', author: 'Max Mustermann', rating: 5 }, styles: { maxWidth: '600px', margin: '0 auto' } }
    ]}]};},
    price_box: function(c) { return { bg: c.bg === '#ffffff' ? '#f8fafc' : c.bg, padding: '60px 0', columns: [{ width: '1', elements: [
        { type: 'price_box', content: { title: 'Premium Paket', price: '€97', features: ['Feature 1', 'Feature 2', 'Feature 3'], buttonText: 'Jetzt kaufen', buttonUrl: '#' }, styles: { maxWidth: '400px', margin: '0 auto' } }
    ]}]};},
    faq: function(c) { return { bg: c.bg, padding: '60px 0', columns: [{ width: '1', elements: [
        { type: 'headline', content: { text: 'Haeufige Fragen', tag: 'h2' }, styles: { fontSize: '28px', fontWeight: '700', textAlign: 'center', color: c.text, margin: '0 0 24px' } },
        { type: 'faq', content: { items: [{ q: 'Frage 1?', a: 'Antwort hier...' }, { q: 'Frage 2?', a: 'Antwort hier...' }] }, styles: { maxWidth: '700px', margin: '0 auto' } }
    ]}]};},
    cta: function(c) { return { bg: c.primary, padding: '60px 0', columns: [{ width: '1', elements: [
        { type: 'headline', content: { text: 'Bereit loszulegen?', tag: 'h2' }, styles: { fontSize: '32px', fontWeight: '800', textAlign: 'center', color: '#ffffff' } },
        { type: 'button', content: { text: 'Jetzt starten', url: '#' }, styles: { bgColor: '#ffffff', color: c.primary, padding: '16px 40px', borderRadius: '12px', fontSize: '18px' } }
    ]}]};},
    about: function(c) { return { bg: c.bg, padding: '60px 0', columns: [{ width: '1', elements: [
        { type: 'headline', content: { text: 'Ueber mich', tag: 'h2' }, styles: { fontSize: '28px', fontWeight: '700', textAlign: 'center', color: c.text } },
        { type: 'text', content: { text: 'Erzaehle deine Geschichte — warum tust du, was du tust?' }, styles: { fontSize: '16px', textAlign: 'center', color: c.text + 'aa', maxWidth: '600px', margin: '12px auto' } }
    ]}]};},
    booking: function(c) { return { bg: c.bg === '#ffffff' ? '#f8fafc' : c.bg, padding: '60px 0', columns: [{ width: '1', elements: [
        { type: 'headline', content: { text: 'Termin buchen', tag: 'h2' }, styles: { fontSize: '28px', fontWeight: '700', textAlign: 'center', color: c.text } },
        { type: 'button', content: { text: 'Kostenloses Erstgespraech', url: '#' }, styles: { bgColor: c.primary, color: '#fff', padding: '16px 40px', borderRadius: '12px', fontSize: '18px' } }
    ]}];}}
};
// Fallback fuer unbekannte Sections
function fallbackSec(name, c) {
    return { bg: c.bg, padding: '60px 0', columns: [{ width: '1', elements: [
        { type: 'headline', content: { text: name.charAt(0).toUpperCase() + name.slice(1), tag: 'h2' }, styles: { fontSize: '28px', fontWeight: '700', textAlign: 'center', color: c.text } },
        { type: 'text', content: { text: 'Inhalt fuer ' + name + ' hier einfuegen...' }, styles: { textAlign: 'center', color: c.text + 'aa' } }
    ]}]};
}

function rnd() { return Math.random().toString(36).substr(2, 6); }

// Wizard-Config anwenden nach Builder-Load
var origInit = LPBuilder.init;
LPBuilder.init = function(id) {
    origInit(id);
    // Kurz warten bis load() fertig
    setTimeout(applyWizard, 800);
};

function applyWizard() {
    var raw = sessionStorage.getItem('pb-wizard');
    if (!raw) return;
    sessionStorage.removeItem('pb-wizard');
    try { var wiz = JSON.parse(raw); } catch(e) { return; }

    var currentData = LPBuilder.getData();
    // Nur anwenden wenn Seite noch leer
    if (currentData.sections && currentData.sections.length > 0) return;

    var c = wiz.colors || { primary: '#8b5cf6', bg: '#ffffff', text: '#1f2937' };
    // globalStyles setzen
    currentData.globalStyles = { primaryColor: c.primary, bgColor: c.bg, textColor: c.text, fontFamily: 'Inter' };

    // Blueprint-Sections generieren
    var secNames = wiz.blueprintSections;
    if (!secNames || !secNames.length) {
        // Kein Blueprint — Goal-basierte Default-Sections
        var goalSecs = { leads: ['hero','benefits','faq','cta'], sales: ['hero','benefits','price_box','faq','cta'], webinar: ['hero','video','benefits','cta'], brand: ['hero','about','benefits','cta'] };
        secNames = goalSecs[wiz.goal] || ['hero','cta'];
    }
    currentData.sections = secNames.map(function(name) {
        var tmpl = SEC_TEMPLATES[name] ? SEC_TEMPLATES[name](c) : fallbackSec(name, c);
        var sec = { id: 's_' + rnd(), bg: tmpl.bg, padding: tmpl.padding, bgImage: '' };
        sec.columns = (tmpl.columns || []).map(function(col) {
            return { id: 'c_' + rnd(), width: col.width || '1', elements: (col.elements || []).map(function(el) {
                return { id: 'e_' + rnd(), type: el.type, content: el.content || {}, styles: el.styles || {} };
            })};
        });
        return sec;
    });
    LPBuilder.setData(currentData);
    Toast.success(secNames.length + ' Sections aus Vorlage geladen');
}

// ─── Preview Close Button verbessern ───
var origPreview = LPBuilder.openPreview;
LPBuilder.openPreview = function() {
    origPreview();
    // Overlay-Buttons verbessern
    var overlay = document.getElementById('builder-preview-overlay');
    if (!overlay || overlay.style.display === 'none') return;
    var btnWrap = overlay.querySelector('div[style*="position:absolute"]');
    if (btnWrap && !btnWrap.dataset.enhanced) {
        btnWrap.dataset.enhanced = '1';
        btnWrap.innerHTML = '<button onclick="document.getElementById(\'builder-preview-overlay\').style.display=\'none\'" '
            + 'style="background:#fff;border:none;border-radius:10px;padding:10px 24px;cursor:pointer;font-size:15px;font-weight:700;'
            + 'box-shadow:0 4px 16px rgba(0,0,0,.3);display:flex;align-items:center;gap:8px;color:#1f2937;transition:transform .15s"'
            + 'onmouseover="this.style.transform=\'scale(1.05)\'" onmouseout="this.style.transform=\'scale(1)\'">'
            + '<i class="fas fa-arrow-left"></i> Zurueck zum Editor</button>';
    }
};

})();
