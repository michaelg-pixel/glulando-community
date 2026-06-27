/**
 * glulando — Admin Home Community Create Modal v1.8
 * v1.8 27.06.2026: + Zahlungsart 'yearly' (Abo jaehrl.) im Step-1-Dropdown.
 *      Backend CommunityListController v2.14 akzeptiert payment_type='yearly'.
 *      Step-3-Payment-Zusammenfassung zeigt jetzt auch "/ Jahr".
 * v1.7 18.05.2026: Step 3 zeigt jetzt 3 URLs bei kostenpflichtigen Communities:
 *      1) Danke-Seite (DS24 -> Danke-URL)
 *      2) IPN-URL (DS24 -> Erweitert -> IPN URL) — NEU
 *      3) Verkaufsseite (an Kunden weitergeben)
 *      Jede mit Copy-Button. IPN-URL wird im Frontend aus der Subdomain
 *      zusammengebaut. Hinweis dass IPN Pflicht ist, sonst keine Auto-
 *      Freischaltung nach Kauf.
 * v1.6: Step 3 zeigt Thank-You-URL + Join-URL aus Backend-Response.
 * v1.5: + Niche-Feld in Step 1.
 * v1.4: + Payment-Felder bei Kostenpflichtig.
 * v1.3: + Visibility selection (public/paid/secret) in Step 1.
 */
(function() {
'use strict';

var SCHEMES = [
    {name:'Modern Blue',  c:['#0d9488','#164e63','#f59e0b']},
    {name:'Warm Sunset',  c:['#ef4444','#7c2d12','#f59e0b']},
    {name:'Dark Elegant', c:['#6b7280','#1f2937','#9ca3af']},
    {name:'Fresh Green',  c:['#10b981','#064e3b','#fbbf24']},
    {name:'Ocean Teal',   c:['#14b8a6','#134e4a','#ec4899']},
    {name:'Royal Purple', c:['#8b5cf6','#4c1d95','#ef4444']}
];
var EMOJIS = ['\uD83C\uDFCB\uFE0F','\uD83E\uDDE0','\uD83D\uDE80','\uD83E\uDDD8','\uD83D\uDCA1','\uD83D\uDCDA','\uD83C\uDFAF','\uD83D\uDC8E','\uD83D\uDD25','\uD83C\uDFA4','\uD83D\uDCAA','\uD83C\uDF1F','\uD83C\uDFA8','\uD83C\uDFC6','\u2764\uFE0F','\uD83C\uDF0D'];
var VIS_OPTS = [
    {key:'public', ico:'\uD83C\uDF0D', title:'\u00D6ffentlich',  desc:'Jeder kann beitreten und die Community entdecken.'},
    {key:'paid',   ico:'\uD83D\uDCB0', title:'Kostenpflichtig',  desc:'Sichtbar, aber Beitritt kostet Geld.'},
    {key:'secret', ico:'\uD83D\uDD12', title:'Geheim',           desc:'Unsichtbar f\u00fcr andere. Nur per Einladung.'}
];
var NICHE_PRESETS = [
    {emo:'\uD83D\uDCAA', label:'Fitness & Abnehmen'},
    {emo:'\uD83C\uDFAF', label:'Online-Marketing'},
    {emo:'\uD83D\uDCC8', label:'Trading & B\u00F6rse'},
    {emo:'\uD83D\uDED2', label:'E-Commerce'},
    {emo:'\uD83E\uDDE0', label:'Coaching & Mindset'},
    {emo:'\uD83E\uDD51', label:'Ern\u00E4hrung'},
    {emo:'\uD83C\uDFE0', label:'Immobilien'},
    {emo:'\uD83D\uDCF1', label:'Social Media'}
];

function toSlug(str) {
    return str.toLowerCase().replace(/[\s_]+/g,'-').replace(/[^a-z0-9-]/g,'').replace(/-+/g,'-').replace(/^-|-$/g,'').substring(0,40);
}
function isValidSub(s) { return /^[a-z0-9][a-z0-9-]{1,38}[a-z0-9]$/.test(s) || /^[a-z0-9]{3,40}$/.test(s); }

function copyToClipboard(text, btn) {
    try {
        navigator.clipboard.writeText(text).then(function(){
            if (btn) {
                var orig = btn.innerHTML;
                btn.innerHTML = '\u2705 Kopiert';
                setTimeout(function(){ btn.innerHTML = orig; }, 1500);
            }
            if (typeof Toast !== 'undefined') Toast.success('In Zwischenablage kopiert');
        });
    } catch(e) {
        if (typeof Toast !== 'undefined') Toast.error('Kopieren fehlgeschlagen');
    }
}

/* v1.7: Compact URL-Row Helper — beide Mobile + Desktop kompatibel */
function urlRow(labelTxt, url, id, btnId) {
    return '<div style="background:#fff;border-radius:8px;padding:8px 10px;border:1px solid #fbbf24;margin-top:8px">' +
        '<div style="font-size:10px;font-weight:700;color:#92400e;text-transform:uppercase;letter-spacing:.5px;margin-bottom:4px">' + labelTxt + '</div>' +
        '<div style="display:flex;gap:6px;align-items:center">' +
        '<code id="' + id + '" style="flex:1;font-size:11px;background:transparent;padding:0;word-break:break-all;color:#1e293b">' + H.esc(url) + '</code>' +
        '<button class="btn btn-secondary btn-sm" id="' + btnId + '" style="font-size:11px;padding:5px 10px;flex-shrink:0">\uD83D\uDCCB Kopieren</button>' +
        '</div></div>';
}

window.__ahcOpenCreate = function(onDone) {
    if (document.getElementById('ahc-create-modal')) return;
    var st = {step:1, emoji:'', name:'', niche:'', sub:'', vis:'public', scheme:null,
        pri:'#0d9488', sec:'#64748b', acc:'#f59e0b', logoUrl:null,
        price:'', stripePriceId:'', digistoreProductId:'', paymentType:'one_time',
        thankYouUrl:'', joinUrl:'', ipnUrl:''};

    var ov = document.createElement('div');
    ov.id = 'ahc-create-modal'; ov.className = 'modal-overlay';
    ov.addEventListener('click', function(e){ if(e.target===ov) ov.remove(); });
    document.body.appendChild(ov);
    render();

    function saveStep1Fields(){
        st.name = document.getElementById('ahcc-name')?.value?.trim() || st.name;
        st.niche = document.getElementById('ahcc-niche')?.value?.trim() || st.niche;
        st.sub = (document.getElementById('ahcc-sub')?.value?.trim() || st.sub).toLowerCase();
        if (st.vis === 'paid') savePaidFields();
    }
    function savePaidFields(){
        st.price = document.getElementById('ahcc-price')?.value || st.price;
        st.stripePriceId = document.getElementById('ahcc-stripe-id')?.value?.trim() || st.stripePriceId;
        st.digistoreProductId = document.getElementById('ahcc-ds-id')?.value?.trim() || st.digistoreProductId;
        st.paymentType = document.getElementById('ahcc-pay-type')?.value || st.paymentType;
    }

    function render() {
        var titles = ['Neue Community','Branding','Fertig'];
        var inner = '<div class="modal" style="max-width:520px;max-height:90vh;overflow-y:auto;">' +
            '<div class="modal-header"><h3>' + titles[st.step-1] + '</h3>' +
            '<button class="btn btn-ghost btn-sm" id="ahcc-close">&#10005;</button></div>' +
            stepBar() + '<div class="modal-body" style="padding:20px 24px;">';
        if (st.step === 1) inner += step1();
        else if (st.step === 2) inner += step2();
        else inner += step3();
        inner += '</div></div>';
        ov.innerHTML = inner;
        bindStep();
    }

    function stepBar() {
        var isDark = document.body.classList.contains('dark');
        var ic = isDark ? 'rgba(255,255,255,0.15)' : '#e2e8f0';
        return '<div style="display:flex;gap:4px;padding:12px 24px 0">' +
            ['Grundinfo','Branding','Fertig'].map(function(l,i){
                var done = st.step > i+1, cur = st.step === i+1;
                return '<div style="flex:1;text-align:center"><div style="height:4px;border-radius:2px;background:' + ((done||cur)?'#22c55e':ic) + ';margin-bottom:4px"></div>' +
                    '<span style="font-size:11px;color:' + (cur?'#22c55e':(isDark?'rgba(255,255,255,0.4)':'#94a3b8')) + ';font-weight:' + (cur?'700':'400') + '">' + l + '</span></div>';
            }).join('') + '</div>';
    }

    function step1() {
        var h = '<div class="form-group"><label class="form-label">Community-Name</label>' +
            '<input class="form-input" id="ahcc-name" value="' + H.esc(st.name) + '" placeholder="z.B. Yoga &amp; Breathwork" maxlength="100" autocomplete="off"></div>';

        h += '<div class="form-group"><label class="form-label">Nische <span style="color:#ef4444">*</span></label>' +
            '<div style="display:flex;flex-wrap:wrap;gap:6px;margin-bottom:8px">' +
            NICHE_PRESETS.map(function(p){
                var sel = st.niche === p.label;
                return '<button type="button" class="ahcc-niche-preset" data-n="' + H.esc(p.label) + '" style="font-size:12px;padding:6px 10px;border-radius:999px;cursor:pointer;border:1px solid ' + (sel?'#22c55e':'var(--border,#e2e8f0)') + ';background:' + (sel?'rgba(34,197,94,0.1)':'transparent') + ';color:var(--text,#1e293b);font-weight:' + (sel?'600':'400') + '">' +
                    p.emo + ' ' + H.esc(p.label) + '</button>';
            }).join('') + '</div>' +
            '<input class="form-input" id="ahcc-niche" value="' + H.esc(st.niche) + '" placeholder="oder eigene Nische eingeben (z.B. Yoga, Hundetraining)" maxlength="200" autocomplete="off">' +
            '<div style="font-size:11px;color:var(--text-muted,#94a3b8);margin-top:4px">Bestimmt, welche KI-Experten und Auto-Posts erstellt werden. Mind. 3 Zeichen.</div></div>';

        h += '<div class="form-group"><label class="form-label">Emoji / Icon</label>' +
            '<div style="display:flex;gap:6px;flex-wrap:wrap">' + EMOJIS.map(function(e){
                var sel = st.emoji === e;
                return '<button class="btn btn-secondary btn-sm ahcc-em" data-e="' + e + '" style="font-size:18px;padding:6px 10px;' +
                    (sel ? 'outline:2px solid #22c55e;outline-offset:1px;' : '') + '">' + e + '</button>';
            }).join('') + '</div></div>' +
            '<div class="form-group"><label class="form-label">Subdomain</label>' +
            '<div style="display:flex"><input class="form-input" id="ahcc-sub" value="' + H.esc(st.sub) + '" placeholder="yoga-breathwork" maxlength="40" style="border-radius:8px 0 0 8px;flex:1" autocomplete="off">' +
            '<span style="padding:10px 12px;background:var(--bg-hover,#f1f5f9);border:1px solid var(--border,#e2e8f0);border-left:0;border-radius:0 8px 8px 0;font-size:13px;color:var(--text-muted);white-space:nowrap">.glulando.de</span></div>' +
            '<div style="font-size:11px;color:#94a3b8;margin-top:4px">Nur Kleinbuchstaben, Zahlen und Bindestriche</div></div>';

        h += '<div class="form-group"><label class="form-label">Sichtbarkeit</label>' +
            '<div style="display:flex;flex-direction:column;gap:8px">' +
            VIS_OPTS.map(function(v){
                var sel = st.vis === v.key;
                var border = sel ? '2px solid #22c55e' : '1px solid var(--border,#e2e8f0)';
                return '<div class="ahcc-vis" data-v="' + v.key + '" style="display:flex;align-items:center;gap:12px;padding:12px 14px;border-radius:12px;border:' + border + ';background:' + (sel?'rgba(34,197,94,0.06)':'transparent') + ';cursor:pointer;transition:all .15s">' +
                    '<span style="font-size:24px;flex-shrink:0">' + v.ico + '</span>' +
                    '<div style="flex:1;min-width:0"><div style="font-weight:600;font-size:14px;color:var(--text,#1e293b)">' + v.title + '</div>' +
                    '<div style="font-size:12px;color:var(--text-muted);margin-top:2px">' + v.desc + '</div></div>' +
                    (sel ? '<svg style="width:20px;height:20px;flex-shrink:0;color:#22c55e" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z"/></svg>' : '<div style="width:20px;height:20px;border-radius:50%;border:2px solid var(--border,#d1d5db);flex-shrink:0"></div>') +
                    '</div>';
            }).join('') + '</div></div>';

        if (st.vis === 'paid') {
            h += '<div style="padding:14px;border-radius:12px;border:1px solid #f59e0b44;background:#f59e0b0a;margin-bottom:8px">' +
                '<div style="font-weight:700;font-size:13px;margin-bottom:10px">\uD83D\uDCB3 Zahlungs-Einstellungen</div>' +
                '<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">' +
                '<div><label style="font-size:12px;font-weight:600;display:block;margin-bottom:4px">Preis (\u20AC)</label>' +
                '<input class="form-input" id="ahcc-price" type="number" min="1" step="0.01" placeholder="z.B. 29.00" value="' + H.esc(st.price) + '" style="font-size:13px"></div>' +
                '<div><label style="font-size:12px;font-weight:600;display:block;margin-bottom:4px">Zahlungsart</label>' +
                '<select class="form-select" id="ahcc-pay-type" style="font-size:13px">' +
                '<option value="one_time"' + (st.paymentType==='one_time'?' selected':'') + '>Einmalig</option>' +
                '<option value="recurring"' + (st.paymentType==='recurring'?' selected':'') + '>Abo (monatl.)</option>' +
                '<option value="yearly"' + (st.paymentType==='yearly'?' selected':'') + '>Abo (j\u00E4hrl.)</option></select></div></div>' +
                '<div style="margin-top:10px"><label style="font-size:12px;font-weight:600;display:block;margin-bottom:4px">Digistore24 Produkt-ID <span style="color:#ef4444">*</span></label>' +
                '<input class="form-input" id="ahcc-ds-id" placeholder="z.B. 123456" value="' + H.esc(st.digistoreProductId) + '" style="font-size:13px"></div>' +
                '<div style="margin-top:8px"><label style="font-size:12px;font-weight:600;display:block;margin-bottom:4px">Stripe Price ID <span style="font-weight:400;color:var(--text-muted)">(alternativ)</span></label>' +
                '<input class="form-input" id="ahcc-stripe-id" placeholder="price_..." value="' + H.esc(st.stripePriceId) + '" style="font-size:13px"></div>' +
                '<div style="font-size:11px;color:var(--text-muted);margin-top:8px">\uD83D\uDD11 Mind. eine Produkt-ID ist Pflicht — sonst k\u00F6nnen sich Member ohne Bezahlung registrieren.</div></div>';
        }

        h += '<button class="btn btn-primary" id="ahcc-next1" style="width:100%;margin-top:8px">Weiter &rarr; Branding</button>';
        return h;
    }

    function step2() {
        var h = '<div class="form-group"><label class="form-label">Logo / Community-Bild</label>' +
            '<div style="display:flex;gap:14px;align-items:center">' +
            '<div id="ahcc-logo-box" style="width:80px;height:80px;border-radius:16px;background:var(--bg-hover,#f1f5f9);border:2px dashed var(--border,#e2e8f0);display:flex;align-items:center;justify-content:center;cursor:pointer;overflow:hidden;flex-shrink:0">' +
            (st.logoUrl ? '<img src="' + H.esc(st.logoUrl) + '" style="width:100%;height:100%;object-fit:cover">' : '<span style="font-size:28px;opacity:.4">&#x1F4F7;</span>') + '</div>' +
            '<div><label class="btn btn-secondary btn-sm" style="cursor:pointer">&#x1F4C1; Bild hochladen<input type="file" accept="image/*" id="ahcc-logo-file" style="display:none"></label>' +
            '<div style="font-size:11px;color:var(--text-muted);margin-top:4px">PNG, JPG &middot; max 2 MB</div></div></div></div>';

        h += '<div class="form-group"><label class="form-label">Farbschema</label>' +
            '<div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px">' + SCHEMES.map(function(s,i){
                var sel = st.scheme === i;
                return '<div class="ahcc-scheme" data-i="' + i + '" style="padding:12px 8px;border-radius:10px;text-align:center;cursor:pointer;border:' + (sel?'2px solid '+s.c[0]:'1px solid var(--border,#e2e8f0)') + ';background:' + (sel?s.c[0]+'18':'transparent') + '">' +
                    '<div style="display:flex;justify-content:center;gap:4px;margin-bottom:5px">' +
                    s.c.map(function(c){ return '<div style="width:18px;height:18px;border-radius:9px;background:'+c+'"></div>'; }).join('') +
                    '</div><div style="font-size:11px;color:' + (sel?s.c[0]:'var(--text-muted)') + '">' + s.name + '</div></div>';
            }).join('') + '</div></div>';

        h += '<div class="form-group"><label class="form-label">Farben manuell</label>' +
            '<div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px">' +
            [['Prim\u00E4r','pri'],['Sekund\u00E4r','sec'],['Akzent','acc']].map(function(p){
                return '<div><div style="font-size:11px;color:var(--text-muted);margin-bottom:4px">' + p[0] + '</div>' +
                    '<div style="display:flex;align-items:center;gap:6px;background:var(--bg-hover,#f1f5f9);border-radius:8px;padding:6px 8px;border:1px solid var(--border,#e2e8f0)">' +
                    '<input type="color" class="ahcc-color" data-key="' + p[1] + '" value="' + st[p[1]] + '" style="width:24px;height:24px;border:none;border-radius:6px;cursor:pointer;padding:0">' +
                    '<span style="font-size:12px;font-family:monospace;color:var(--text-muted)" id="ahcc-hex-' + p[1] + '">' + st[p[1]] + '</span></div></div>';
            }).join('') + '</div></div>';

        h += '<div class="form-group"><label class="form-label">Live-Vorschau</label>' +
            '<div style="border-radius:12px;overflow:hidden;border:1px solid var(--border,#e2e8f0)">' +
            '<div style="background:' + st.pri + ';padding:12px 16px;display:flex;align-items:center;gap:8px">' +
            (st.logoUrl ? '<img src="' + H.esc(st.logoUrl) + '" style="width:24px;height:24px;border-radius:6px;object-fit:cover">' : '<span style="font-size:16px">' + (st.emoji||'\uD83D\uDE80') + '</span>') +
            '<span style="font-weight:700;font-size:14px;color:#fff">' + H.esc(st.name||'Community') + '</span>' +
            visibilityBadge(st.vis) + '</div>' +
            '<div style="background:' + st.sec + ';padding:14px 16px">' +
            '<div style="background:rgba(255,255,255,.08);border-radius:8px;padding:12px;margin-bottom:8px">' +
            '<div style="font-weight:600;font-size:13px;color:#fff">Willkommen!</div>' +
            '<div style="font-size:12px;color:rgba(255,255,255,.6);margin-top:3px">Dein Bereich mit eigenem Branding.</div>' +
            '<div style="margin-top:8px"><span style="background:' + st.acc + ';color:#fff;padding:4px 12px;border-radius:6px;font-size:12px;font-weight:600">Jetzt starten</span></div></div>' +
            '<div style="font-size:10px;color:rgba(255,255,255,.3);text-align:center;margin-top:6px">Powered by Glulando</div></div></div></div>';

        h += '<div style="display:flex;gap:10px;margin-top:8px">' +
            '<button class="btn btn-secondary" id="ahcc-back2" style="flex:1">&larr; Zur\u00FCck</button>' +
            '<button class="btn btn-primary" id="ahcc-create" style="flex:2">Community erstellen &#x2713;</button></div>';
        return h;
    }

    function step3() {
        var visLabel = {public:'\u00D6ffentlich',paid:'Kostenpflichtig',secret:'Geheim'}[st.vis]||st.vis;
        var h = '<div style="text-align:center;padding:8px 0 4px">' +
            '<div style="font-size:48px;margin-bottom:8px">&#x1F389;</div>' +
            '<div style="font-size:18px;font-weight:800;margin-bottom:4px">Community erstellt!</div>' +
            '<div style="font-size:13px;color:var(--text-muted);margin-bottom:6px"><strong>' + H.esc(st.sub) + '.glulando.de</strong> ist live.</div>' +
            '<div style="display:inline-flex;align-items:center;gap:6px;padding:4px 12px;border-radius:20px;font-size:12px;font-weight:600;background:rgba(34,197,94,0.1);color:#16a34a;margin-bottom:10px">' + visLabel + '</div></div>';

        if (st.niche) {
            h += '<div style="text-align:left;padding:10px 14px;border-radius:10px;background:rgba(139,92,246,0.08);border:1px solid rgba(139,92,246,0.2);margin-bottom:10px;font-size:12px;line-height:1.5">' +
                '<div style="font-weight:700;margin-bottom:2px">\u2728 Nische: ' + H.esc(st.niche) + '</div>' +
                '<div style="color:var(--text-muted)">10 KI-Experten und 30 Tage Auto-Posts werden im Hintergrund erstellt (~1\u20132 Min).</div></div>';
        }

        /* v1.7: Bei Paid alle 3 URLs als Pflicht-Setup zeigen */
        if (st.vis === 'paid' && st.thankYouUrl) {
            h += '<div style="text-align:left;padding:12px 14px;border-radius:10px;background:#fef3c7;border:2px solid #f59e0b;margin-bottom:10px">' +
                '<div style="font-weight:700;font-size:13px;margin-bottom:6px;color:#92400e">\u26A0\uFE0F DS24-Setup: 2 URLs eintragen</div>' +
                '<div style="font-size:12px;color:#78350f;line-height:1.5;margin-bottom:4px">Hinterlege diese 2 URLs in deinem DS24-Produkt. <strong>Ohne IPN-URL wird nach dem Kauf NICHTS automatisch freigeschaltet.</strong></div>' +

                urlRow('1. Danke-Seite (DS24: \u201EDanke-Seite\u201C)', st.thankYouUrl, 'ahcc-thx-url', 'ahcc-copy-thx') +
                urlRow('2. IPN-URL (DS24: \u201EErweitert \u2192 IPN URL\u201C)', st.ipnUrl, 'ahcc-ipn-url', 'ahcc-copy-ipn') +

                '<div style="margin-top:10px;padding-top:8px;border-top:1px dashed #fbbf24">' +
                '<div style="font-size:12px;color:#78350f;line-height:1.5;margin-bottom:4px"><strong>Verkaufsseite</strong> \u2014 diese URL gibst du an Kunden weiter (Werbung, Social Media):</div>' +
                urlRow('Verkaufsseite (an Kunden)', st.joinUrl, 'ahcc-join-url', 'ahcc-copy-join') +
                '</div>' +

                '</div>';

            var parts = [];
            if (st.price) {
                var period = st.paymentType==='recurring' ? '/ Monat' : (st.paymentType==='yearly' ? '/ Jahr' : 'einmalig');
                parts.push(parseFloat(st.price).toFixed(2) + ' \u20AC ' + period);
            }
            if (st.digistoreProductId) parts.push('DS24: ' + st.digistoreProductId);
            if (st.stripePriceId) parts.push('Stripe: ' + st.stripePriceId);
            if (parts.length) {
                h += '<div style="text-align:left;padding:8px 12px;border-radius:8px;background:rgba(16,185,129,0.08);border:1px solid rgba(16,185,129,0.25);margin-bottom:10px;font-size:11.5px;line-height:1.5">' +
                    '<div style="font-weight:700;margin-bottom:2px;color:#047857">\u2705 Payment konfiguriert</div>' +
                    '<div style="color:var(--text-muted)">' + parts.map(H.esc).join(' \u00B7 ') + '</div></div>';
            }
        } else if (st.vis === 'paid') {
            h += '<div style="padding:10px 14px;border-radius:10px;background:#fef2f2;border:1px solid #fecaca;margin-bottom:10px;font-size:12px;color:#b91c1c">' +
                '\u26A0\uFE0F Keine Payment-Daten vom Server erhalten. Konfiguriere unter <a href="/admin/settings#payment" data-link style="color:#b91c1c;font-weight:600">Einstellungen \u2192 Payment</a>.</div>';
        }

        h += '<div style="font-size:11.5px;color:var(--text-muted);line-height:1.5;margin-bottom:14px;text-align:center">URLs findest du sp\u00E4ter unter <strong>Einstellungen \u2192 Payment</strong>.</div>' +
            '<button class="btn btn-primary" id="ahcc-done" style="width:100%">Los geht\'s &rarr;</button>';
        return h;
    }

    function visibilityBadge(vis) {
        var m = {public:['#22c55e','\uD83C\uDF0D'],paid:['#f59e0b','\uD83D\uDCB0'],secret:['#ef4444','\uD83D\uDD12']};
        var d = m[vis]||m.public;
        return '<span style="margin-left:auto;font-size:11px;padding:2px 8px;border-radius:10px;background:' + d[0] + '22;color:' + d[0] + ';font-weight:600">' + d[1] + '</span>';
    }

    function bindStep() {
        document.getElementById('ahcc-close')?.addEventListener('click', function(){ ov.remove(); });

        if (st.step === 1) {
            var nameInp = document.getElementById('ahcc-name');
            var subInp  = document.getElementById('ahcc-sub');
            nameInp?.addEventListener('input', function(){ if (!subInp._userEdited) subInp.value = toSlug(nameInp.value); });
            subInp?.addEventListener('input', function(){
                subInp._userEdited = subInp.value.length > 0;
                var v = subInp.value.replace(/[^a-z0-9-]/g,'').replace(/-+/g,'-');
                if (v !== subInp.value) subInp.value = v;
            });
            ov.querySelectorAll('.ahcc-niche-preset').forEach(function(b){
                b.addEventListener('click', function(){
                    saveStep1Fields();
                    st.niche = b.dataset.n;
                    render();
                });
            });
            ov.querySelectorAll('.ahcc-em').forEach(function(b){
                b.addEventListener('click', function(){
                    saveStep1Fields();
                    st.emoji = b.dataset.e;
                    render();
                });
            });
            ov.querySelectorAll('.ahcc-vis').forEach(function(c){
                c.addEventListener('click', function(){
                    saveStep1Fields();
                    st.vis = c.dataset.v;
                    render();
                });
            });
            document.getElementById('ahcc-next1')?.addEventListener('click', function(){
                saveStep1Fields();
                if (!st.name) { Toast.error('Community-Name eingeben'); return; }
                if (!st.niche || st.niche.length < 3) { Toast.error('Nische eingeben (mind. 3 Zeichen)'); return; }
                if (!st.sub || st.sub.length < 3) { Toast.error('Subdomain mind. 3 Zeichen'); return; }
                if (!isValidSub(st.sub)) { Toast.error('Nur a-z, 0-9 und Bindestriche erlaubt'); return; }
                if (st.vis === 'paid') {
                    if (!st.price) { Toast.error('Bei Kostenpflichtig: Preis eingeben'); return; }
                    if (!st.stripePriceId && !st.digistoreProductId) {
                        Toast.error('Bei Kostenpflichtig: DS24-Produkt-ID oder Stripe-Price-ID Pflicht'); return;
                    }
                }
                st.step = 2; render();
            });
        }

        if (st.step === 2) {
            document.getElementById('ahcc-logo-file')?.addEventListener('change', async function(ev){
                var file = ev.target.files[0]; if (!file) return;
                if (file.size > 2*1024*1024) { Toast.error('Max 2 MB'); return; }
                Toast.info('Upload...');
                var fd = new FormData(); fd.append('file', file);
                try {
                    var token = (typeof State!=='undefined'&&State?.token) || localStorage.getItem('gl_token');
                    var res = await fetch('/api/v1/admin/upload/image', {method:'POST',headers:{'Authorization':'Bearer '+token},body:fd});
                    var d = await res.json();
                    if (d.data?.url) { st.logoUrl = d.data.url; Toast.success('Hochgeladen!'); render(); }
                    else Toast.error(d.message || 'Upload fehlgeschlagen');
                } catch(e) { Toast.error('Upload-Fehler'); }
            });
            document.getElementById('ahcc-logo-box')?.addEventListener('click', function(){ document.getElementById('ahcc-logo-file')?.click(); });
            ov.querySelectorAll('.ahcc-scheme').forEach(function(b){ b.addEventListener('click', function(){
                var i = parseInt(b.dataset.i); st.scheme = i;
                st.pri = SCHEMES[i].c[0]; st.sec = SCHEMES[i].c[1]; st.acc = SCHEMES[i].c[2];
                render();
            }); });
            ov.querySelectorAll('.ahcc-color').forEach(function(inp){ inp.addEventListener('input', function(){
                st[inp.dataset.key] = inp.value;
                var hex = document.getElementById('ahcc-hex-' + inp.dataset.key);
                if (hex) hex.textContent = inp.value;
            }); });
            document.getElementById('ahcc-back2')?.addEventListener('click', function(){ st.step = 1; render(); });
            document.getElementById('ahcc-create')?.addEventListener('click', async function(){
                var btn = document.getElementById('ahcc-create');
                btn.disabled = true; btn.textContent = 'Wird erstellt...';
                try {
                    var payload = {
                        name: st.name, subdomain: st.sub, emoji: st.emoji, niche: st.niche,
                        primary_color: st.pri, secondary_color: st.sec, accent_color: st.acc,
                        logo_url: st.logoUrl, visibility: st.vis
                    };
                    if (st.vis === 'paid') {
                        if (st.price) payload.join_price_eur = parseFloat(st.price);
                        if (st.stripePriceId) payload.stripe_price_id = st.stripePriceId;
                        if (st.digistoreProductId) payload.digistore_product_id = st.digistoreProductId;
                        payload.payment_type = st.paymentType;
                    }
                    var res = await API.post('/admin/communities', payload);
                    if (res?.webapp_id || res?.id) {
                        if (res.payment) {
                            st.thankYouUrl = res.payment.thank_you_url || '';
                            st.joinUrl = res.payment.join_url || '';
                        }
                        /* v1.7: IPN-URL aus Subdomain bauen (kein extra Backend-Call) */
                        st.ipnUrl = 'https://' + st.sub + '.glulando.de/api/v1/webhooks/digistore24/member';
                        st.step = 3; render();
                    }
                    else { Toast.error(res?.message || 'Erstellen fehlgeschlagen'); btn.disabled = false; btn.textContent = 'Community erstellen \u2713'; }
                } catch(e) { Toast.error(e?.message || 'Server-Fehler'); btn.disabled = false; btn.textContent = 'Community erstellen \u2713'; }
            });
        }

        if (st.step === 3) {
            document.getElementById('ahcc-copy-thx')?.addEventListener('click', function(){
                copyToClipboard(st.thankYouUrl, this);
            });
            document.getElementById('ahcc-copy-ipn')?.addEventListener('click', function(){
                copyToClipboard(st.ipnUrl, this);
            });
            document.getElementById('ahcc-copy-join')?.addEventListener('click', function(){
                copyToClipboard(st.joinUrl, this);
            });
            document.getElementById('ahcc-done')?.addEventListener('click', function(){
                ov.remove();
                if (typeof onDone === 'function') onDone();
            });
        }
    }
};
})();
