/**
 * glulando — Admin Home Community Create Modal v1.0
 * 3-Step Flow: Grundinfo → Branding (Avatar, Farben, Preview) → Fertig
 * Max 300 Zeilen. Abhaengig von: admin-home-communities.js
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

window.__ahcOpenCreate = function(onDone) {
    if (document.getElementById('ahc-create-modal')) return;
    var st = {step:1, emoji:'', name:'', sub:'', scheme:null, pri:'#0d9488', sec:'#64748b', acc:'#f59e0b', logoUrl:null};

    var ov = document.createElement('div');
    ov.id = 'ahc-create-modal'; ov.className = 'modal-overlay';
    ov.addEventListener('click', function(e){ if(e.target===ov) ov.remove(); });
    document.body.appendChild(ov);
    render();

    function render() {
        var inner = '<div class="modal" style="max-width:520px;max-height:90vh;overflow-y:auto;">' +
            '<div class="modal-header"><h3>' + ['Neue Community','Branding','Fertig'][st.step-1] + '</h3>' +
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
        return '<div style="display:flex;gap:4px;padding:12px 24px 0">' +
            ['Grundinfo','Branding','Fertig'].map(function(l,i){
                var done = st.step > i+1, cur = st.step === i+1;
                return '<div style="flex:1;text-align:center">' +
                    '<div style="height:4px;border-radius:2px;background:' + (done||cur?'#22c55e':'var(--bg-hover,#2a3942)') + ';margin-bottom:4px"></div>' +
                    '<span style="font-size:11px;color:' + (cur?'#22c55e':'var(--text-muted)') + ';font-weight:' + (cur?'700':'400') + '">' + l + '</span></div>';
            }).join('') + '</div>';
    }

    // ── Step 1: Grundinfo ──
    function step1() {
        return '<div class="form-group"><label class="form-label">Community-Name</label>' +
            '<input class="form-input" id="ahcc-name" value="' + H.esc(st.name) + '" placeholder="z.B. Yoga &amp; Breathwork" maxlength="100"></div>' +
            '<div class="form-group"><label class="form-label">Emoji / Icon</label>' +
            '<div style="display:flex;gap:6px;flex-wrap:wrap">' + EMOJIS.map(function(e){
                var sel = st.emoji === e;
                return '<button class="btn btn-secondary btn-sm ahcc-em" data-e="' + e + '" style="font-size:18px;padding:6px 10px;' + (sel?'outline:2px solid var(--primary)':'') + '">' + e + '</button>';
            }).join('') + '</div></div>' +
            '<div class="form-group"><label class="form-label">Subdomain</label>' +
            '<div style="display:flex"><input class="form-input" id="ahcc-sub" value="' + H.esc(st.sub) + '" placeholder="yoga-breathwork" style="border-radius:8px 0 0 8px">' +
            '<span style="padding:10px 12px;background:var(--bg-hover);border:1px solid var(--border);border-left:0;border-radius:0 8px 8px 0;font-size:13px;color:var(--text-muted);white-space:nowrap">.glulando.de</span></div></div>' +
            '<button class="btn btn-primary" id="ahcc-next1" style="width:100%;margin-top:8px">Weiter &rarr; Branding</button>';
    }

    // ── Step 2: Branding ──
    function step2() {
        var h = '';
        // Avatar/Logo Upload
        h += '<div class="form-group"><label class="form-label">Logo / Community-Bild</label>' +
            '<div style="display:flex;gap:14px;align-items:center">' +
            '<div id="ahcc-logo-box" style="width:80px;height:80px;border-radius:16px;background:var(--bg-hover);border:2px dashed var(--border);display:flex;align-items:center;justify-content:center;cursor:pointer;overflow:hidden;flex-shrink:0">' +
            (st.logoUrl ? '<img src="' + H.esc(st.logoUrl) + '" style="width:100%;height:100%;object-fit:cover">' : '<span style="font-size:28px;opacity:.4">&#x1F4F7;</span>') + '</div>' +
            '<div><label class="btn btn-secondary btn-sm" style="cursor:pointer">&#x1F4C1; Bild hochladen<input type="file" accept="image/*" id="ahcc-logo-file" style="display:none"></label>' +
            '<div style="font-size:11px;color:var(--text-muted);margin-top:4px">PNG, JPG &middot; max 2 MB</div></div></div></div>';

        // Farbschema-Vorlagen
        h += '<div class="form-group"><label class="form-label">Farbschema-Vorlage</label>' +
            '<div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px">' + SCHEMES.map(function(s,i){
                var sel = st.scheme === i;
                return '<div class="ahcc-scheme" data-i="' + i + '" style="padding:12px 8px;border-radius:10px;text-align:center;cursor:pointer;border:' + (sel?'2px solid '+s.c[0]:'1px solid var(--border)') + ';background:' + (sel?s.c[0]+'12':'transparent') + '">' +
                    '<div style="display:flex;justify-content:center;gap:4px;margin-bottom:5px">' +
                    s.c.map(function(c){ return '<div style="width:18px;height:18px;border-radius:9px;background:'+c+'"></div>'; }).join('') +
                    '</div><div style="font-size:11px;color:' + (sel?s.c[0]:'var(--text-muted)') + '">' + s.name + '</div></div>';
            }).join('') + '</div></div>';

        // Manuelle Farben
        h += '<div class="form-group"><label class="form-label">Farben manuell</label>' +
            '<div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px">' +
            [['Prim\u00E4r','pri'],['Sekund\u00E4r','sec'],['Akzent','acc']].map(function(p){
                return '<div><div style="font-size:11px;color:var(--text-muted);margin-bottom:4px">' + p[0] + '</div>' +
                    '<div style="display:flex;align-items:center;gap:6px;background:var(--bg-hover);border-radius:8px;padding:6px 8px;border:1px solid var(--border)">' +
                    '<input type="color" class="ahcc-color" data-key="' + p[1] + '" value="' + st[p[1]] + '" style="width:24px;height:24px;border:none;border-radius:6px;cursor:pointer;padding:0">' +
                    '<span style="font-size:12px;font-family:monospace;color:var(--text-muted)" id="ahcc-hex-' + p[1] + '">' + st[p[1]] + '</span></div></div>';
            }).join('') + '</div></div>';

        // Live-Vorschau
        h += '<div class="form-group"><label class="form-label">Live-Vorschau</label>' +
            '<div style="border-radius:12px;overflow:hidden;border:1px solid var(--border)">' +
            '<div style="background:' + st.pri + ';padding:12px 16px;display:flex;align-items:center;gap:8px">' +
            (st.logoUrl ? '<img src="' + H.esc(st.logoUrl) + '" style="width:24px;height:24px;border-radius:6px;object-fit:cover">' : '<span style="font-size:16px">' + (st.emoji||'\uD83D\uDE80') + '</span>') +
            '<span style="font-weight:700;font-size:14px;color:#fff">' + H.esc(st.name||'Community') + '</span></div>' +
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

    // ── Step 3: Fertig ──
    function step3() {
        return '<div style="text-align:center;padding:16px 0">' +
            '<div style="font-size:48px;margin-bottom:12px">&#x1F389;</div>' +
            '<div style="font-size:18px;font-weight:800;margin-bottom:6px">Community erstellt!</div>' +
            '<div style="font-size:14px;color:var(--text-muted);margin-bottom:6px"><strong>' + H.esc(st.sub) + '.glulando.de</strong> ist live.</div>' +
            '<div style="font-size:13px;color:var(--text-muted);line-height:1.6;margin-bottom:16px">Die KI erkennt ab jetzt den Kontext dieser Community. Kurse, Webinare, Funnels und Landing Pages werden automatisch diesem Branding zugeordnet.</div>' +
            '<div style="background:var(--bg-hover);border-radius:10px;padding:14px;text-align:left;margin-bottom:16px">' +
            '<div style="font-size:12px;color:var(--text-muted);font-weight:600;text-transform:uppercase;margin-bottom:8px">KI weiss jetzt:</div>' +
            [['Kurse','werden f\u00FCr diese Community erstellt'],['Webinare','nutzen dieses Farbschema'],['VSLs','landen auf dieser Subdomain'],['Funnels','verwenden dieses Branding'],['E-Mails','tragen dieses Logo']].map(function(t){
                return '<div style="display:flex;align-items:center;gap:6px;padding:4px 0;font-size:13px"><span style="color:#22c55e">&#x2713;</span>' + t[0] + ' &rarr; ' + t[1] + '</div>';
            }).join('') + '</div>' +
            '<button class="btn btn-primary" id="ahcc-done" style="width:100%">Los geht\'s &rarr;</button></div>';
    }

    // ── Bindings ──
    function bindStep() {
        document.getElementById('ahcc-close')?.addEventListener('click', function(){ ov.remove(); });

        if (st.step === 1) {
            ov.querySelectorAll('.ahcc-em').forEach(function(b){ b.addEventListener('click', function(){ st.emoji = b.dataset.e; render(); }); });
            document.getElementById('ahcc-next1')?.addEventListener('click', function(){
                st.name = document.getElementById('ahcc-name')?.value?.trim() || '';
                st.sub = document.getElementById('ahcc-sub')?.value?.trim() || '';
                if (!st.name) { Toast.error('Name eingeben'); return; }
                if (!st.sub || st.sub.length < 3) { Toast.error('Subdomain min. 3 Zeichen'); return; }
                st.step = 2; render();
            });
        }

        if (st.step === 2) {
            // Logo Upload
            document.getElementById('ahcc-logo-file')?.addEventListener('change', async function(ev){
                var file = ev.target.files[0]; if (!file) return;
                if (file.size > 2*1024*1024) { Toast.error('Max 2 MB'); return; }
                Toast.info('Upload...');
                var fd = new FormData(); fd.append('file', file);
                try {
                    var token = State?.token || localStorage.getItem('gl_token');
                    var res = await fetch('/api/v1/admin/upload/image', {method:'POST',headers:{'Authorization':'Bearer '+token},body:fd});
                    var d = await res.json();
                    if (d.data?.url) { st.logoUrl = d.data.url; Toast.success('Hochgeladen!'); render(); }
                    else Toast.error(d.message||'Upload fehlgeschlagen');
                } catch(e) { Toast.error('Upload-Fehler'); }
            });
            document.getElementById('ahcc-logo-box')?.addEventListener('click', function(){ document.getElementById('ahcc-logo-file')?.click(); });

            // Farbschema
            ov.querySelectorAll('.ahcc-scheme').forEach(function(b){ b.addEventListener('click', function(){
                var i = parseInt(b.dataset.i); st.scheme = i;
                st.pri = SCHEMES[i].c[0]; st.sec = SCHEMES[i].c[1]; st.acc = SCHEMES[i].c[2];
                render();
            }); });

            // Manuelle Farben
            ov.querySelectorAll('.ahcc-color').forEach(function(inp){ inp.addEventListener('input', function(){
                st[inp.dataset.key] = inp.value;
                var hex = document.getElementById('ahcc-hex-' + inp.dataset.key);
                if (hex) hex.textContent = inp.value;
            }); });

            document.getElementById('ahcc-back2')?.addEventListener('click', function(){ st.step = 1; render(); });
            document.getElementById('ahcc-create')?.addEventListener('click', async function(){
                var btn = document.getElementById('ahcc-create');
                btn.disabled = true; btn.textContent = 'Wird erstellt...';
                var res = await API.post('/admin/communities', {
                    name: st.name, subdomain: st.sub, emoji: st.emoji,
                    primary_color: st.pri, secondary_color: st.sec, accent_color: st.acc,
                    logo_url: st.logoUrl
                });
                if (res?.webapp_id) {
                    st.step = 3; render();
                } else { btn.disabled = false; btn.textContent = 'Community erstellen'; }
            });
        }

        if (st.step === 3) {
            document.getElementById('ahcc-done')?.addEventListener('click', function(){
                ov.remove();
                if (typeof onDone === 'function') onDone();
            });
        }
    }
};
})();
