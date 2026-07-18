/**
 * admin-spaces.js \u2014 Community Spaces Verwaltung v2.5
 * v2.5: FIX Doppelter Tutorial-Banner. Direkter initAdminTutorialBanner()-Aufruf
 *       entfernt - admin-tutorial-video-all-pages-patch.js injiziert den Banner
 *       bereits generisch auf allen /admin-Seiten (Race erzeugte 2 Banner).
 * v2.4: SPACE_TYPES Icons als Emojis statt Lucide-Keys (Fix: 'calendar'-Text-Bug)
 *       + selIcon-Init behaelt Emoji-Werte (kein Reset auf DEFAULT_ICON mehr)
 * v2.3: + Auto-Detect Type aus Name (Events/Termin -> event, Frage/Hilfe -> qa, etc.)
 * v2.2: + space_type Selector mit smarten Defaults pro Typ (Phase 1)
 * v2.1: Lucide-SVG-Icon-Picker (clean, kein Hintergrund) + backward-compat fuer alte Emoji-Spaces
 * v2.0: DS24 Webhook-Guide + Icon-Buttons im csi-rail-btn-Style
 */
(function(){
const ICON_KEYS = ['chat','users','book','video','calendar','chart','target','heart','comment','robot','zap','globe','dollar','file','list','shield'];
const ACCESS = {free:'Kostenlos',paid:'Bezahlt (Digistore24)',credits:'Punkte-Eintausch',drip:'Drip-Zugang',invite:'Nur Einladung'};
const ABADGE = {free:'badge-success',paid:'badge-warning',credits:'badge-info',drip:'badge-neutral',invite:'badge-neutral'};
// v2.4: Default-Icon ist jetzt Emoji (nicht Lucide-Key) damit Render konsistent ist.
//       User kann \u00FCber Icon-Picker dennoch ein Lucide-Icon w\u00E4hlen.
const SPACE_TYPES = {
    feed:         {label:'\ud83d\udcac Feed (Standard-Diskussion)',     icon:'\ud83d\udcac', ai:0, hint:'Klassischer Feed fuer offene Diskussionen.'},
    announcement: {label:'\ud83d\udce2 Ankuendigungen',                  icon:'\ud83d\udce2', ai:0, hint:'Nur Admin/KI postet, Member lesen mit.'},
    event:        {label:'\ud83d\udcc5 Events & Termine',                icon:'\ud83d\udcc5', ai:0, hint:'Veranstaltungen mit Datum/Uhrzeit + RSVP.'},
    qa:           {label:'\u2753 Fragen & Antworten',                    icon:'\u2753',       ai:1, hint:'Fragen bekommen KI-Antworten. KI-Qualitaetspruefung empfohlen.'},
    poll:         {label:'\ud83d\udcca Umfragen',                        icon:'\ud83d\udcca', ai:0, hint:'Abstimmungen mit Multiple-Choice (Phase 2).'},
    gallery:      {label:'\ud83d\uddbc\ufe0f Galerie / Bilder',          icon:'\ud83d\uddbc\ufe0f', ai:0, hint:'Bilder/Video-Grid statt Listen-Feed (Phase 2).'},
    marketplace:  {label:'\ud83d\udecd\ufe0f Marktplatz / Suche-Biete',  icon:'\ud83d\udecd\ufe0f', ai:0, hint:'Member bieten oder suchen Leistungen (Phase 2).'},
    resources:    {label:'\ud83d\udcda Ressourcen & Tipps',              icon:'\ud83d\udcda', ai:0, hint:'Kuratierte Link- und PDF-Sammlung.'},
    course:       {label:'\ud83c\udf93 Kurs (Module/Lektionen)',         icon:'\ud83c\udf93', ai:0, hint:'Strukturierter Lerninhalt mit Fortschritt.'},
};
const DEFAULT_COLOR = '#6366F1';
const DEFAULT_ICON = '\ud83d\udcac'; // v2.4: Default = chat-Emoji (nicht 'chat'-Lucide-Key)
const DEFAULT_TYPE = 'feed';
const IPN_URL = 'https://glulando.de/api/webhooks/digistore';

const TYPE_KEYWORDS = [
    {type:'event',        re:/event|termin|veranstal|webinar|live[-\s]?session|treffen|meet[-\s]?up|kalender/i},
    {type:'qa',           re:/q[-\s&\/]?a|frage|hilfe|support|fa[qg]/i},
    {type:'announcement', re:/ank(u|\u00fc)nd|news|update|info|mitteilung|broadcast/i},
    {type:'poll',         re:/umfrage|abstimm|poll|voting|feedback/i},
    {type:'gallery',      re:/galerie|gallery|bilder|fotos|media|inspiration/i},
    {type:'marketplace',  re:/markt|marketplace|biete|suche|swap|tausch/i},
    {type:'resources',    re:/ressource|resource|material|download|tool|template|wissen/i},
    {type:'course',       re:/kurs|course|lektion|modul|akademie|lernen|training/i},
];
function detectTypeFromName(name){
    if(!name) return null;
    const n = name.trim();
    if(n.length < 3) return null;
    for(const k of TYPE_KEYWORDS){ if(k.re.test(n)) return k.type; }
    return null;
}

function thanksUrlFor(slug){ return 'https://' + location.host + '/danke/space/' + slug; }
function typeLabel(t){ return (SPACE_TYPES[t]||SPACE_TYPES.feed).label; }

function spIconHtml(val, sizePx){
    sizePx = sizePx || 18;
    if(!val) val = DEFAULT_ICON;
    if(typeof Icons!=='undefined' && Icons[val]){
        return '<span class="icon" style="width:'+sizePx+'px;height:'+sizePx+'px;display:inline-flex;align-items:center;justify-content:center;color:var(--text-muted,#54656f)">'+Icons[val]+'</span>';
    }
    return '<span style="font-size:'+sizePx+'px;line-height:1">'+val+'</span>';
}

window.PageAdminSpaces = async function(_,el){
    Layout.setTitle('Community Spaces');
    el.innerHTML = `<div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">Community Spaces</h1>
        <button class="btn btn-primary" id="add-space-btn">${icon('plus')} Neuer Space</button>
    </div><div id="spaces-list"><div class="skeleton" style="height:200px"></div></div>`;
    document.getElementById('add-space-btn').onclick = ()=> openModal();
    loadList();
};

async function loadList(){
    const data = await API.get('/admin/spaces');
    const list = document.getElementById('spaces-list');
    const spaces = data?.spaces || [];
    if(!spaces.length){ list.innerHTML = '<div class="empty-state"><div class="icon">&#x1F3E0;</div><h3>Noch keine Spaces</h3></div>'; return; }
    list.innerHTML = spaces.map(s => {
        const safeName = H.esc(s.name);
        const thumb = s.image_url
            ? `<img src="${H.esc(s.image_url)}" alt="" title="${safeName}" style="width:48px;height:48px;border-radius:12px;object-fit:cover;flex-shrink:0;">`
            : `<div title="${safeName}" style="width:48px;height:48px;border-radius:14px;display:flex;align-items:center;justify-content:center;flex-shrink:0;">${spIconHtml(s.icon,22)}</div>`;
        const isPremium = s.access_type!=='free';
        const pending = parseInt(s.pending_count||0);
        const stype = s.space_type || 'feed';
        const typeBadge = stype !== 'feed'
            ? `<span class="badge badge-info" title="Space-Typ" style="font-size:10px">${H.esc(typeLabel(stype))}</span>`
            : '';
        return `<div class="card mb-3 space-card" data-id="${s.id}" title="${safeName}"${isPremium?' style="border:1.5px solid #F59E0B40"':''}>
            <div class="card-body" style="display:flex;align-items:center;gap:16px;flex-wrap:wrap;">
                ${thumb}
                <div style="flex:1;min-width:150px;">
                    <div class="font-semibold" style="font-size:16px;">${safeName}${isPremium?' <span style="display:inline-flex;align-items:center;gap:2px;background:linear-gradient(135deg,#F59E0B,#D97706);color:#fff;font-size:9px;font-weight:700;padding:1px 6px;border-radius:8px;vertical-align:middle;">Premium</span>':''}</div>
                    <div class="text-sm text-muted">${H.truncate(s.description,80)}</div>
                    <div class="flex gap-2 mt-2 flex-wrap">
                        ${typeBadge}
                        <span class="badge ${ABADGE[s.access_type]||'badge-neutral'}">${ACCESS[s.access_type]||s.access_type}</span>
                        ${s.access_type==='paid'?`<span class="badge badge-warning">${H.formatEur(s.price_eur)}/${s.price_interval==='monthly'?'Mo':'Jahr'}</span>`:''}
                        ${s.access_type==='paid'&&s.digistore_product_id?`<span class="badge badge-info">DS24: ${H.esc(s.digistore_product_id)}</span>`:''}
                        ${s.access_type==='credits'?`<span class="badge badge-info">${s.credit_cost} Pkt${s.credit_interval==='monthly'?'/Mo':''}</span>`:''}
                        ${pending>0?`<span class="badge badge-danger">${pending} ausstehend</span>`:''}
                        ${s.is_archived?'<span class="badge badge-danger">Archiviert</span>':''}
                        <span class="text-sm text-muted">${s.member_count||0} Mitgl.</span>
                        <span class="text-sm text-muted">${s.post_count||0} Posts</span>
                    </div>
                </div>
                <div class="flex gap-2 flex-shrink-0">
                    <button class="btn btn-secondary btn-sm edit-space" data-id="${s.id}" title="Bearbeiten">${icon('settings')}</button>
                    <button class="btn btn-ghost btn-sm del-space" data-id="${s.id}" title="L\u00F6schen" style="color:var(--danger);">${icon('close')}</button>
                </div>
            </div>
        </div>`;
    }).join('');
    list.querySelectorAll('.edit-space').forEach(b=> b.onclick = ()=> openModal(spaces.find(s=>s.id==b.dataset.id)));
    list.querySelectorAll('.del-space').forEach(b=> b.onclick = async()=>{
        if(!confirm('Space wirklich l\u00F6schen?')) return;
        await API.del('/admin/spaces/'+b.dataset.id); Toast.success('Space gel\u00F6scht'); loadList();
    });
}

function openModal(space){
    const isEdit = !!space;
    const s = space || {name:'',space_type:DEFAULT_TYPE,description:'',teaser_text:'',teaser_benefits:null,icon:DEFAULT_ICON,color:DEFAULT_COLOR,image_url:null,access_type:'free',price_eur:0,price_interval:'monthly',digistore_product_id:'',credit_cost:0,credit_interval:'once',drip_days:0,sort_order:0,quality_min_chars:0,quality_ai_check:0,quality_admin_approval:0,slug:''};
    const benefits = (()=>{try{const b=typeof s.teaser_benefits==='string'?JSON.parse(s.teaser_benefits):s.teaser_benefits;return Array.isArray(b)?b.join('\n'):'';}catch{return '';}})();
    let imageUrl = s.image_url || null;
    const isPaid = s.access_type!=='free';
    const currentType = s.space_type || DEFAULT_TYPE;

    const typeOptionsHtml = Object.entries(SPACE_TYPES).map(([k,v])=>
        `<option value="${k}" ${k===currentType?'selected':''}>${v.label}</option>`
    ).join('');

    const webhookGuideHtml = `<div style="background:rgba(59,130,246,.06);border:1px solid rgba(59,130,246,.2);border-radius:10px;padding:12px;margin-bottom:10px;">
        <div style="font-size:12px;font-weight:700;margin-bottom:8px;">&#128279; Digistore24-Produkt einrichten</div>
        <ol style="font-size:12px;color:var(--text-muted);margin:0 0 8px;padding-left:16px;line-height:1.9;">
            <li>DS24 &#8594; <strong>Produkte</strong> &#8594; Neues Produkt anlegen</li>
            <li>IPN-Webhook-URL eintragen (unten kopieren)</li>
            <li>Produkt-ID kopieren &#8594; oben einf\u00FCgen</li>
            <li>Thank-You-URL (weiter unten) bei DS24 hinterlegen</li>
        </ol>
        <div style="display:flex;gap:6px;align-items:center;">
            <input class="form-input" id="sp-webhook-url" readonly value="${IPN_URL}" style="font-size:11px;font-family:ui-monospace,monospace;flex:1;min-width:0;">
            <button type="button" class="btn btn-secondary btn-sm" id="sp-webhook-copy" style="white-space:nowrap;">Kopieren</button>
        </div>
    </div>`;

    const thanksBoxHtml = (isEdit && s.slug)
        ? `<div class="form-group" style="background:var(--bg-hover,#f8fafc);padding:12px;border-radius:10px;border:1px solid var(--border,#e2e8f0);margin-top:10px">
            <label class="form-label" style="display:flex;align-items:center;gap:6px;margin-bottom:6px">&#128279; Danke-Seite-URL f\u00FCr Digistore24</label>
            <div style="display:flex;gap:6px;align-items:stretch">
                <input class="form-input" id="sp-thanks-url" readonly value="${H.esc(thanksUrlFor(s.slug))}" style="font-size:12px;font-family:ui-monospace,monospace;flex:1">
                <button type="button" class="btn btn-secondary btn-sm" id="sp-thanks-copy" style="white-space:nowrap">Kopieren</button>
            </div>
            <div class="text-sm text-muted" style="margin-top:6px;line-height:1.5">Diese URL bei Digistore24 als <strong>Thank-You-URL</strong> eintragen.</div>
        </div>`
        : `<div class="form-group" style="background:var(--bg-hover,#f8fafc);padding:12px;border-radius:10px;border:1px dashed var(--border,#cbd5e1);margin-top:10px">
            <div class="text-sm text-muted" style="line-height:1.5">&#128279; <strong>Danke-Seite:</strong> URL wird nach dem Erstellen des Spaces angezeigt.</div>
        </div>`;

    // v2.4: Im Picker werden Lucide-Icons als ALTERNATIVE angeboten. Default ist Emoji vom Type.
    const iconBtnsHtml = ICON_KEYS.map(k=>{
        const sel = k===s.icon;
        return `<button type="button" class="sp-icon-btn" data-icon="${k}" title="${k}" style="width:42px;height:42px;border-radius:10px;display:flex;align-items:center;justify-content:center;cursor:pointer;border:1.5px solid ${sel?'var(--primary,#6366F1)':'transparent'};background:${sel?'rgba(99,102,241,.06)':'transparent'};color:${sel?'var(--primary,#6366F1)':'var(--text-muted,#54656f)'};transition:all .15s;padding:0;"><span class="icon" style="width:22px;height:22px;display:inline-flex;align-items:center;justify-content:center">${Icons[k]||''}</span></button>`;
    }).join('');

    const overlay = document.createElement('div');
    overlay.className = 'modal-overlay';
    overlay.innerHTML = `<div class="modal" style="max-width:520px;max-height:90vh;overflow-y:auto;">
        <div class="modal-header"><h3>${isEdit?'Space bearbeiten':'Neuer Space'}</h3><button class="btn btn-ghost btn-sm modal-close">${icon('close')}</button></div>
        <div class="modal-body">
            <div class="form-group">
                <label class="form-label">Name <span style="color:var(--text-muted);font-weight:400;font-size:11px">(z.B. "Events &amp; Termine" \u2192 Typ wird erkannt)</span></label>
                <input class="form-input" id="sp-name" value="${H.esc(s.name)}" placeholder="z.B. Events &amp; Termine, Fragen &amp; Hilfe, Galerie..."></div>
            <div class="form-group">
                <label class="form-label">Space-Typ <span id="sp-type-auto" style="display:none;color:#10B981;font-size:11px;font-weight:600;margin-left:6px">\u2728 automatisch erkannt</span></label>
                <select class="form-input" id="sp-type">${typeOptionsHtml}</select>
                <div class="text-sm text-muted" id="sp-type-hint" style="margin-top:6px;line-height:1.4;">${SPACE_TYPES[currentType].hint}</div>
            </div>
            <div class="form-group"><label class="form-label">Beschreibung</label><textarea class="form-textarea" id="sp-desc" rows="2" placeholder="Worum geht es?">${H.esc(s.description)}</textarea></div>
            <div class="form-group"><label class="form-label">Space-Bild</label>
                <div id="sp-img-area" style="display:flex;align-items:center;gap:12px;">
                    <div id="sp-img-preview" style="width:80px;height:80px;border-radius:14px;border:2px dashed var(--border);display:flex;align-items:center;justify-content:center;overflow:hidden;background:var(--bg-hover);flex-shrink:0;">${imageUrl?`<img src="${H.esc(imageUrl)}" style="width:100%;height:100%;object-fit:cover;">`:'<span class="text-muted" style="font-size:24px;">&#x1F4F7;</span>'}</div>
                    <div><label class="btn btn-secondary btn-sm" style="cursor:pointer;">&#x1F4F7; Bild<input type="file" id="sp-img-input" accept="image/*" style="display:none;"></label>${imageUrl?'<button class="btn btn-ghost btn-sm" id="sp-img-remove" style="color:var(--danger);margin-left:4px;">Entf.</button>':''}</div>
                </div>
            </div>
            <div class="form-group"><label class="form-label">Icon <span style="color:var(--text-muted);font-weight:400;font-size:11px">(optional, ersetzt Standard-Emoji)</span></label><div class="flex flex-wrap" id="sp-icons" style="gap:6px;">${iconBtnsHtml}</div></div>
            <div class="form-group"><label class="form-label">Zugangstyp</label><select class="form-input" id="sp-access">${Object.entries(ACCESS).map(([k,v])=>`<option value="${k}" ${k===s.access_type?'selected':''}>${v}</option>`).join('')}</select></div>
            <div id="sp-paid-opts" class="${s.access_type==='paid'?'':'hidden'}">
                ${webhookGuideHtml}
                <div class="form-row"><div class="form-group"><label class="form-label">Preis (EUR)</label><input class="form-input" id="sp-price" type="number" step="0.01" value="${s.price_eur}"></div>
                <div class="form-group"><label class="form-label">Intervall</label><select class="form-input" id="sp-price-int"><option value="monthly" ${s.price_interval==='monthly'?'selected':''}>Monatlich</option><option value="yearly" ${s.price_interval==='yearly'?'selected':''}>J\u00E4hrlich</option><option value="once" ${s.price_interval==='once'?'selected':''}>Einmalig</option></select></div></div>
                <div class="form-group"><label class="form-label">Digistore24 Produkt-ID <span style="color:var(--danger);">*</span></label><input class="form-input" id="sp-ds24" value="${H.esc(s.digistore_product_id||'')}" placeholder="z.B. 685858" inputmode="numeric"></div>
                ${thanksBoxHtml}
            </div>
            <div id="sp-credit-opts" class="${s.access_type==='credits'?'':'hidden'}">
                <div class="form-row">
                    <div class="form-group"><label class="form-label">Punkte-Kosten</label><input class="form-input" id="sp-credits" type="number" min="0" value="${s.credit_cost}" placeholder="z.B. 500"></div>
                    <div class="form-group"><label class="form-label">Zugang</label><select class="form-input" id="sp-credit-int"><option value="once" ${s.credit_interval==='once'?'selected':''}>Einmalig (dauerhaft)</option><option value="monthly" ${s.credit_interval==='monthly'?'selected':''}>Monatlich (erneuern)</option></select></div>
                </div>
                <div class="text-sm text-muted" style="margin-top:-4px;line-height:1.5">Member l\u00F6sen Punkte aus ihrem Gamification-Konto ein, um diesen Space freizuschalten.</div>
            </div>
            <div id="sp-drip-opts" class="${s.access_type==='drip'?'':'hidden'}"><div class="form-group"><label class="form-label">Freischaltung nach X Tagen</label><input class="form-input" id="sp-drip" type="number" value="${s.drip_days}" min="0"></div></div>
            ${isEdit&&s.access_type==='invite'?`<div class="form-group"><label class="form-label">Einladungscode</label><div class="flex gap-2"><input class="form-input" id="sp-invite" value="${H.esc(s.invite_code||'')}" readonly><button class="btn btn-secondary btn-sm" id="sp-regen">Neu</button></div></div>`:''}

            <div id="sp-teaser-section" style="border-top:1px solid var(--border);padding-top:14px;margin-top:14px;${isPaid?'':'display:none;'}">
                <div style="display:flex;align-items:center;gap:6px;margin-bottom:10px;"><span style="color:#F59E0B;">&#x1F451;</span><span class="form-label" style="margin:0;font-weight:700;">Premium-Einstellungen</span></div>
                <div class="form-group"><label class="form-label">Teaser-Text</label><textarea class="form-textarea" id="sp-teaser" rows="2" placeholder="Was erwartet den Member?">${H.esc(s.teaser_text||'')}</textarea></div>
                <div class="form-group"><label class="form-label">Benefits (eine pro Zeile)</label><textarea class="form-textarea" id="sp-benefits" rows="3" placeholder="W\u00F6chentliche Live-Q&amp;As\nExklusive Templates">${H.esc(benefits)}</textarea></div>
                <div style="display:flex;align-items:center;gap:6px;margin:14px 0 8px;"><span style="color:#10B981;">&#x2705;</span><span class="form-label" style="margin:0;font-weight:700;">Qualit\u00E4tssicherung</span></div>
                <div class="form-group"><label class="form-label">Min. Zeichenl\u00E4nge f\u00FCr Posts</label><input class="form-input" id="sp-qmin" type="number" value="${s.quality_min_chars||0}" min="0" placeholder="0 = kein Minimum"><div class="text-sm text-muted" style="margin-top:2px;">0 = Standard (80 Zeichen f\u00FCr Paid Spaces)</div></div>
                <div class="form-group" style="display:flex;align-items:center;gap:10px;"><input type="checkbox" id="sp-qai" ${parseInt(s.quality_ai_check)?'checked':''}><label for="sp-qai" class="form-label" style="margin:0;cursor:pointer;">KI-Qualit\u00E4tspr\u00FCfung</label></div>
                <div class="text-sm text-muted" style="margin:-8px 0 10px 28px;">KI bewertet jeden Post auf Mehrwert (Score 1-10). Unter 5 wird abgelehnt.</div>
                <div class="form-group" style="display:flex;align-items:center;gap:10px;"><input type="checkbox" id="sp-qapproval" ${parseInt(s.quality_admin_approval)?'checked':''}><label for="sp-qapproval" class="form-label" style="margin:0;cursor:pointer;">Admin-Freigabe erforderlich</label></div>
                <div class="text-sm text-muted" style="margin:-8px 0 10px 28px;">Posts von Members m\u00FCssen erst von dir genehmigt werden.</div>
            </div>

            <div class="form-group"><label class="form-label">Sortierung</label><input class="form-input" id="sp-sort" type="number" value="${s.sort_order}" min="0"></div>
        </div>
        <div class="modal-footer"><button class="btn btn-ghost modal-close">Abbrechen</button><button class="btn btn-primary" id="sp-save">${isEdit?'Speichern':'Erstellen'}</button></div>
    </div>`;
    document.body.appendChild(overlay); setTimeout(()=>overlay.classList.add('visible'),10);

    // v2.4: selIcon kann sowohl Lucide-Key als auch Emoji sein. Default = Type-Emoji.
    let selIcon = s.icon || SPACE_TYPES[currentType]?.icon || DEFAULT_ICON;
    let userChangedType = false;

    const typeSelect = overlay.querySelector('#sp-type');
    const typeHint = overlay.querySelector('#sp-type-hint');
    const typeAuto = overlay.querySelector('#sp-type-auto');

    function applyTypeIcon(forceUpdate){
        const t = typeSelect.value;
        const cfg = SPACE_TYPES[t] || SPACE_TYPES.feed;
        // v2.4: Bei NEU oder wenn User den Lucide-Picker nicht aktiv genutzt hat: Emoji vom Type setzen
        const userPickedLucide = ICON_KEYS.includes(selIcon);
        if(forceUpdate || !isEdit || (!userPickedLucide && !ICON_KEYS.includes(s.icon))){
            selIcon = cfg.icon;
            // Picker-Buttons clearen (Emoji ist nicht in ICON_KEYS, also kein Button hervorheben)
            overlay.querySelectorAll('.sp-icon-btn').forEach(b=>{
                b.style.borderColor='transparent';
                b.style.background='transparent';
                b.style.color='var(--text-muted,#54656f)';
            });
        }
    }

    typeSelect.onchange = () => {
        userChangedType = true;
        if(typeAuto) typeAuto.style.display = 'none';
        const cfg = SPACE_TYPES[typeSelect.value] || SPACE_TYPES.feed;
        typeHint.textContent = cfg.hint;
        applyTypeIcon(true);
        if(!isEdit){
            const qai = overlay.querySelector('#sp-qai');
            if(qai) qai.checked = !!cfg.ai;
        }
    };

    const nameInput = overlay.querySelector('#sp-name');
    if(nameInput) nameInput.addEventListener('input', () => {
        if(userChangedType) return;
        const detected = detectTypeFromName(nameInput.value);
        if(!detected) return;
        if(typeSelect.value === detected) return;
        typeSelect.value = detected;
        const cfg = SPACE_TYPES[detected];
        typeHint.textContent = cfg.hint;
        if(typeAuto) typeAuto.style.display = 'inline';
        applyTypeIcon(true);
        if(!isEdit){
            const qai = overlay.querySelector('#sp-qai');
            if(qai) qai.checked = !!cfg.ai;
        }
    });
    if(!isEdit && nameInput && nameInput.value) nameInput.dispatchEvent(new Event('input'));

    overlay.querySelector('#sp-img-input')?.addEventListener('change', async e => {
        const file=e.target.files[0];if(!file)return;if(file.size>5*1024*1024){Toast.error('Max 5 MB');return;}
        Toast.info('Upload...');const fd=new FormData();fd.append('file',file);fd.append('purpose','space');
        try{const res=await fetch(API.base+'/admin/upload/image',{method:'POST',headers:{'Authorization':'Bearer '+State.token},credentials:'include',body:fd});const d=await res.json();if(res.ok&&d.data?.url){imageUrl=d.data.url;overlay.querySelector('#sp-img-preview').innerHTML=`<img src="${H.esc(imageUrl)}" style="width:100%;height:100%;object-fit:cover;">`;Toast.success('OK!');}else Toast.error('Fehler');}catch{Toast.error('Fehler');}e.target.value='';
    });
    overlay.querySelector('#sp-img-remove')?.addEventListener('click',()=>{imageUrl=null;overlay.querySelector('#sp-img-preview').innerHTML='<span class="text-muted" style="font-size:24px;">&#x1F4F7;</span>';});

    const webhookCopyBtn = overlay.querySelector('#sp-webhook-copy');
    if(webhookCopyBtn) webhookCopyBtn.onclick = async () => {
        try { await navigator.clipboard.writeText(IPN_URL); Toast.success('Webhook-URL kopiert!'); }
        catch { Toast.info(IPN_URL); }
    };
    const copyBtn = overlay.querySelector('#sp-thanks-copy');
    if(copyBtn) copyBtn.onclick = async () => {
        const inp = overlay.querySelector('#sp-thanks-url');
        if(!inp) return;
        try { await navigator.clipboard.writeText(inp.value); Toast.success('URL kopiert!'); }
        catch { inp.select(); document.execCommand('copy'); Toast.success('URL kopiert!'); }
    };

    overlay.querySelectorAll('.sp-icon-btn').forEach(b=>b.onclick=()=>{
        overlay.querySelectorAll('.sp-icon-btn').forEach(x=>{
            x.style.borderColor='transparent';
            x.style.background='transparent';
            x.style.color='var(--text-muted,#54656f)';
        });
        b.style.borderColor='var(--primary,#6366F1)';
        b.style.background='rgba(99,102,241,.06)';
        b.style.color='var(--primary,#6366F1)';
        selIcon=b.dataset.icon; // v2.4: Lucide-Key wird gewaehlt -> ueberschreibt Type-Emoji
    });
    const access=overlay.querySelector('#sp-access');
    access.onchange=()=>{
        overlay.querySelector('#sp-paid-opts').classList.toggle('hidden',access.value!=='paid');
        overlay.querySelector('#sp-credit-opts').classList.toggle('hidden',access.value!=='credits');
        overlay.querySelector('#sp-drip-opts').classList.toggle('hidden',access.value!=='drip');
        overlay.querySelector('#sp-teaser-section').style.display=access.value==='free'?'none':'';
    };
    overlay.querySelectorAll('.modal-close').forEach(b=>b.onclick=close);
    overlay.addEventListener('click',e=>{if(e.target===overlay)close();});
    if(isEdit&&overlay.querySelector('#sp-regen')){overlay.querySelector('#sp-regen').onclick=async()=>{const r=await API.post(`/admin/spaces/${s.id}/regen-invite`);if(r?.invite_code){overlay.querySelector('#sp-invite').value=r.invite_code;Toast.success('Neu!');}};}
    overlay.querySelector('#sp-save').onclick=async()=>{
        const benefitsRaw=(overlay.querySelector('#sp-benefits')?.value||'').split('\n').map(l=>l.trim()).filter(Boolean);
        const accessVal=access.value;
        const ds24=(overlay.querySelector('#sp-ds24')?.value||'').trim();
        const body={
            name:overlay.querySelector('#sp-name').value.trim(),
            space_type:typeSelect.value || DEFAULT_TYPE,
            description:overlay.querySelector('#sp-desc').value.trim(),
            teaser_text:overlay.querySelector('#sp-teaser')?.value.trim()||null,
            teaser_benefits:benefitsRaw.length?benefitsRaw:null,
            quality_min_chars:parseInt(overlay.querySelector('#sp-qmin')?.value||0),
            quality_ai_check:overlay.querySelector('#sp-qai')?.checked?1:0,
            quality_admin_approval:overlay.querySelector('#sp-qapproval')?.checked?1:0,
            icon:selIcon,color:s.color||DEFAULT_COLOR,image_url:imageUrl,access_type:accessVal,
            price_eur:parseFloat(overlay.querySelector('#sp-price')?.value||0),
            price_interval:overlay.querySelector('#sp-price-int')?.value||'monthly',
            digistore_product_id:ds24||null,
            credit_cost:parseInt(overlay.querySelector('#sp-credits')?.value||0),
            credit_interval:overlay.querySelector('#sp-credit-int')?.value||'once',
            drip_days:parseInt(overlay.querySelector('#sp-drip')?.value||0),
            sort_order:parseInt(overlay.querySelector('#sp-sort')?.value||0),
        };
        if(!body.name){Toast.error('Name erforderlich');return;}
        if(accessVal==='paid' && !ds24){Toast.error('Digistore24 Produkt-ID erforderlich');overlay.querySelector('#sp-ds24')?.focus();return;}
        if(accessVal==='credits' && body.credit_cost<=0){Toast.error('Punkte-Kosten m\u00FCssen \u003E 0 sein');overlay.querySelector('#sp-credits')?.focus();return;}
        const res=isEdit?await API.patch(`/admin/spaces/${s.id}`,body):await API.post('/admin/spaces',body);
        if(res){Toast.success(isEdit?'Gespeichert':'Erstellt');close();loadList();}
    };
    function close(){overlay.classList.remove('visible');setTimeout(()=>overlay.remove(),300);}
}

Router.add('/admin/spaces',window.PageAdminSpaces,{auth:true,admin:true});
})();
