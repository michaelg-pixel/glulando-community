/**
 * glulando — Admin Bulk Community Generator v2.1
 * v2.1: Englisch-Länderauswahl (USA, UK, Canada, Australia, India, Ireland)
 * v2.0: Coach-Preview, Avatar-Toggle, Full Branding, Language-Persistenz
 */
(function(){
'use strict';

var COUNTRIES = [
    {code:'us',flag:'\uD83C\uDDFA\uD83C\uDDF8',label:'USA'},
    {code:'gb',flag:'\uD83C\uDDEC\uD83C\uDDE7',label:'England'},
    {code:'ca',flag:'\uD83C\uDDE8\uD83C\uDDE6',label:'Canada'},
    {code:'au',flag:'\uD83C\uDDE6\uD83C\uDDFA',label:'Australia'},
    {code:'in',flag:'\uD83C\uDDEE\uD83C\uDDF3',label:'India'},
    {code:'ie',flag:'\uD83C\uDDEE\uD83C\uDDEA',label:'Ireland'}
];

function openBulkModal(){
    if(document.getElementById('ahcb-modal')) return;
    var st = {step:1,niche:'',count:10,lang:'en',country:'us',list:[],selected:[],result:null,genAvatars:true};
    var ov = document.createElement('div');
    ov.id = 'ahcb-modal';
    ov.className = 'modal-overlay';
    ov.style.zIndex = '9999';
    ov.addEventListener('click',function(e){if(e.target===ov)ov.remove();});
    document.body.appendChild(ov);
    render();

    function render(){
        ov.innerHTML = '<div class="modal" style="max-width:580px;max-height:92vh;overflow-y:auto;">' +
            '<div class="modal-header"><h3>\uD83E\uDD16 KI Community-Generator</h3>' +
            '<button id="ahcb-x" class="btn btn-ghost btn-sm">\u2715</button></div>' +
            stepBar() +
            '<div class="modal-body" style="padding:16px 20px;">' +
            (st.step===1?s1():st.step===2?s2():st.step===3?s3():s4()) +
            '</div></div>';
        bind();
    }

    function stepBar(){
        var steps=['\uD83C\uDFAF Nische','\u2728 KI denkt','\u2714\uFE0F Auswahl','\uD83D\uDE80 Fertig'];
        var cols=['#8b5cf6','#6366f1','#0d9488','#22c55e'];
        return '<div style="display:flex;gap:3px;padding:12px 16px 0">' +
            steps.map(function(l,i){
                var a=st.step>i+1,c=st.step===i+1;
                return '<div style="flex:1;text-align:center">' +
                    '<div style="height:3px;border-radius:2px;margin-bottom:4px;background:'+(a||c?cols[i]:'var(--border,#e2e8f0)')+'"></div>' +
                    '<span style="font-size:10px;color:'+(c?cols[i]:'var(--text-muted)')+';font-weight:'+(c?700:400)+'">' + l + '</span></div>';
            }).join('') + '</div>';
    }

    function countryGrid(){
        return '<div id="ahcb-countries" style="display:flex;flex-wrap:wrap;gap:6px;margin-top:8px">' +
            COUNTRIES.map(function(c){
                var sel = st.country===c.code;
                return '<div class="ahcb-country" data-code="'+c.code+'" style="flex:0 0 calc(33.33% - 4px);display:flex;align-items:center;gap:6px;padding:8px 10px;border-radius:10px;border:'+(sel?'2px solid #8b5cf6':'1px solid var(--border,#e2e8f0)')+';cursor:pointer;background:'+(sel?'#8b5cf60a':'transparent')+';-webkit-tap-highlight-color:transparent">' +
                    '<span style="font-size:18px">'+c.flag+'</span>' +
                    '<span style="font-weight:600;font-size:12px">'+c.label+'</span></div>';
            }).join('') + '</div>';
    }

    function s1(){
        var isEn = st.lang === 'en';
        return '<div class="form-group"><label class="form-label">Nische / Thema</label>' +
            '<input class="form-input" id="ahcb-niche" placeholder="z.B. Fitness, Marketing, Kochen..." value="' + H.esc(st.niche) + '" maxlength="100" autocomplete="off"></div>' +
            '<div class="form-group"><label class="form-label">Anzahl: <strong id="ahcb-clbl">' + st.count + '</strong></label>' +
            '<input type="range" id="ahcb-range" min="3" max="100" value="' + st.count + '" style="width:100%;accent-color:#8b5cf6"></div>' +
            '<div class="form-group"><label class="form-label">Sprache</label><div style="display:flex;gap:8px">' +
            ['de','en'].map(function(l){
                var s=st.lang===l;
                return '<label style="flex:1;display:flex;align-items:center;gap:8px;padding:10px 12px;border-radius:10px;border:'+(s?'2px solid #8b5cf6':'1px solid var(--border,#e2e8f0)')+';cursor:pointer;background:'+(s?'#8b5cf60a':'transparent')+'">' +
                    '<input type="radio" name="ahcb-lang" value="'+l+'"'+(s?' checked':'')+' style="accent-color:#8b5cf6"><span style="font-weight:600;font-size:13px">'+(l==='de'?'\uD83C\uDDE9\uD83C\uDDEA Deutsch':'\uD83C\uDDEC\uD83C\uDDE7 English')+'</span></label>';
            }).join('') + '</div>' +
            (isEn ? '<label class="form-label" style="margin-top:10px">\uD83C\uDF0D Zielmarkt</label>' + countryGrid() : '') +
            '</div>' +
            '<label style="display:flex;align-items:center;gap:8px;padding:10px 12px;border-radius:10px;border:1px solid var(--border,#e2e8f0);cursor:pointer;margin-bottom:12px">' +
            '<input type="checkbox" id="ahcb-avatars"'+(st.genAvatars?' checked':'')+' style="accent-color:#8b5cf6;width:16px;height:16px">' +
            '<div><span style="font-weight:600;font-size:13px">\uD83C\uDFA8 KI-Avatare generieren</span>' +
            '<div style="font-size:11px;color:var(--text-muted)">Fotorealistische Coach-Portraits (~1 Credit/Avatar)</div></div></label>' +
            '<div style="padding:10px 12px;border-radius:10px;background:#8b5cf608;border:1px solid #8b5cf622;margin-bottom:14px;font-size:12px;color:var(--text-muted)">' +
            '\uD83D\uDCA1 Pro Community: Name, Subdomain, Coach-Persona, Farbpalette &amp; Welcome Message</div>' +
            '<button class="btn btn-primary" id="ahcb-go" style="width:100%;background:#8b5cf6;border-color:#8b5cf6">\u2728 Communities generieren</button>';
    }

    function s2(){
        var countryLabel = '';
        if(st.lang==='en'){ var c = COUNTRIES.find(function(x){return x.code===st.country;}); countryLabel = c ? ' ('+c.flag+' '+c.label+')' : ''; }
        return '<div style="text-align:center;padding:40px 20px">' +
            '<div style="font-size:48px;margin-bottom:14px;display:inline-block;animation:ahcb-spin 1.5s linear infinite">\u2699\uFE0F</div>' +
            '<div style="font-size:16px;font-weight:700;margin-bottom:6px">KI erstellt '+st.count+' Communities'+countryLabel+'...</div>' +
            '<div style="font-size:13px;color:var(--text-muted)">Coach-Personas, Branding &amp; Content</div>' +
            '</div><style>@keyframes ahcb-spin{0%{transform:rotate(0)}100%{transform:rotate(360deg)}}</style>';
    }

    function s3(){
        var selSet=new Set(st.selected);
        var rows=st.list.map(function(c,i){
            var s=selSet.has(i),col=c.primary_color||'#8b5cf6';
            var tb=c.taken?'<span style="font-size:9px;padding:2px 5px;border-radius:6px;background:#fef2f2;color:#ef4444;margin-left:4px">vergeben</span>':'';
            var coach=c.coach_name?'<div style="font-size:10px;color:var(--text-muted);margin-top:1px">\uD83D\uDC64 '+H.esc(c.coach_name)+'</div>':'';
            var colors='<div style="display:flex;gap:2px;margin-top:2px">' +
                '<div style="width:10px;height:10px;border-radius:3px;background:'+(c.primary_color||'#0d9488')+'"></div>' +
                '<div style="width:10px;height:10px;border-radius:3px;background:'+(c.secondary_color||'#64748b')+'"></div>' +
                '<div style="width:10px;height:10px;border-radius:3px;background:'+(c.accent_color||'#f59e0b')+'"></div></div>';
            return '<div class="ahcb-row" data-i="'+i+'" style="display:flex;align-items:center;gap:8px;padding:8px 10px;border-radius:10px;border:'+(s?'2px solid #8b5cf6':'1px solid var(--border,#e2e8f0)')+';cursor:pointer;background:'+(s?'#8b5cf608':'transparent')+';margin-bottom:4px">' +
                '<input type="checkbox" data-i="'+i+'"'+(s?' checked':'')+(c.taken?' disabled':'')+' style="accent-color:#8b5cf6;width:14px;height:14px;flex-shrink:0">' +
                '<div style="width:28px;height:28px;border-radius:8px;background:'+col+'22;display:flex;align-items:center;justify-content:center;font-size:15px;flex-shrink:0">'+(c.emoji||'\uD83C\uDF0D')+'</div>' +
                '<div style="flex:1;min-width:0">' +
                '<div style="font-weight:600;font-size:12px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">'+H.esc(c.name)+tb+'</div>' +
                '<div style="font-size:10px;color:var(--text-muted)">'+H.esc(c.subdomain)+'.glulando.de</div>' +
                coach + '</div>' + colors + '</div>';
        }).join('');
        var expandBtn='<button class="btn btn-secondary btn-sm" id="ahcb-preview" style="font-size:11px">\uD83D\uDC41 Preview</button>';
        return '<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px">' +
            '<div style="font-size:13px;font-weight:700"><span id="ahcb-scnt">'+st.selected.length+'</span> / '+st.list.length+'</div>' +
            '<div style="display:flex;gap:4px">'+expandBtn+'<button class="btn btn-secondary btn-sm" id="ahcb-all">Alle</button><button class="btn btn-secondary btn-sm" id="ahcb-none">Keine</button></div></div>' +
            '<div id="ahcb-detail" style="display:none;margin-bottom:10px"></div>' +
            '<div style="max-height:320px;overflow-y:auto;padding-right:2px">'+rows+'</div>' +
            '<button class="btn btn-primary" id="ahcb-create" style="width:100%;background:#8b5cf6;border-color:#8b5cf6;margin-top:10px"'+(st.selected.length===0?' disabled':'')+'>'+
            '\uD83D\uDE80 '+st.selected.length+' Communities erstellen</button>';
    }

    function s4(){
        var ok=st.result||{created:0,failed:0,errors:[],avatars_queued:false};
        var avInfo=ok.avatars_queued?'<div style="padding:8px 10px;border-radius:8px;background:#eff6ff;border:1px solid #bfdbfe;font-size:12px;color:#1e40af;margin-bottom:10px">\uD83C\uDFA8 Avatare werden im Hintergrund generiert (~2/Min)</div>':'';
        var errHtml=ok.errors&&ok.errors.length?'<div style="text-align:left;padding:8px 10px;border-radius:8px;background:#fef2f2;border:1px solid #fecaca;font-size:11px;color:#b91c1c;margin-bottom:10px"><strong>Fehler:</strong><br>'+ok.errors.slice(0,5).map(function(e){return '\u2022 '+H.esc(e.name||'?')+': '+H.esc(e.reason||'');}).join('<br>')+'</div>':'';
        return '<div style="text-align:center;padding:16px 0">' +
            '<div style="font-size:48px;margin-bottom:10px">'+(ok.created>0?'\uD83C\uDF89':'\u26A0\uFE0F')+'</div>' +
            '<div style="font-size:18px;font-weight:800;margin-bottom:6px">'+(ok.created>0?'Fertig!':'Teilweise erstellt')+'</div>' +
            '<div style="font-size:14px;color:var(--text-muted);margin-bottom:14px">'+(ok.created>0?'<strong style="color:#22c55e">'+ok.created+' Communities</strong> erstellt':'')+(ok.failed>0?' \u00B7 <strong style="color:#ef4444">'+ok.failed+' fehlgeschlagen</strong>':'')+'</div>'+
            avInfo+errHtml+
            '<button class="btn btn-primary" id="ahcb-done" style="width:100%">Dashboard aktualisieren \u2192</button></div>';
    }

    function showPreview(){
        var d=document.getElementById('ahcb-detail'); if(!d) return;
        if(d.style.display!=='none'){d.style.display='none';return;}
        var first=st.selected.length?st.list[st.selected[0]]:st.list[0];
        if(!first){d.style.display='none';return;}
        var col=first.primary_color||'#0d9488';
        d.style.display='block';
        d.innerHTML='<div style="padding:12px;border-radius:10px;border:1px solid '+col+'33;background:'+col+'08">' +
            '<div style="display:flex;align-items:center;gap:10px;margin-bottom:8px">' +
            '<div style="width:40px;height:40px;border-radius:50%;background:'+col+'22;display:flex;align-items:center;justify-content:center;font-size:20px">'+(first.emoji||'\uD83C\uDF0D')+'</div>' +
            '<div><div style="font-weight:700;font-size:14px">'+H.esc(first.name)+'</div>' +
            '<div style="font-size:11px;color:var(--text-muted)">'+H.esc(first.subdomain)+'.glulando.de</div></div></div>' +
            (first.description?'<div style="font-size:12px;margin-bottom:8px;color:var(--text-secondary)">'+H.esc(first.description)+'</div>':'')+
            '<div style="padding:8px 10px;border-radius:8px;background:var(--bg,#fff);border:1px solid var(--border,#e2e8f0)">' +
            '<div style="font-size:11px;font-weight:700;color:var(--text-muted);margin-bottom:4px">\uD83D\uDC64 KI-Coach</div>' +
            '<div style="font-weight:600;font-size:13px">'+H.esc(first.coach_name||'\u2014')+'</div>' +
            (first.coach_headline?'<div style="font-size:11px;color:var(--text-muted)">'+H.esc(first.coach_headline)+'</div>':'')+
            (first.coach_bio?'<div style="font-size:11px;color:var(--text-secondary);margin-top:4px">'+H.esc(first.coach_bio)+'</div>':'')+
            '</div></div>';
    }

    function refreshSel(){
        var cnt=document.getElementById('ahcb-scnt'); if(cnt) cnt.textContent=st.selected.length;
        var btn=document.getElementById('ahcb-create');
        if(btn){btn.disabled=st.selected.length===0;btn.textContent='\uD83D\uDE80 '+st.selected.length+' Communities erstellen';}
    }

    function bind(){
        document.getElementById('ahcb-x')?.addEventListener('click',function(){ov.remove();});
        if(st.step===1){
            document.getElementById('ahcb-range')?.addEventListener('input',function(e){
                st.count=parseInt(e.target.value);
                var l=document.getElementById('ahcb-clbl'); if(l)l.textContent=st.count;
            });
            /* Sprache wechseln → Country-Grid ein/ausblenden */
            document.querySelectorAll('input[name="ahcb-lang"]').forEach(function(r){
                r.addEventListener('change',function(){ st.lang=r.value; render(); });
            });
            /* Country-Auswahl */
            document.querySelectorAll('.ahcb-country').forEach(function(el){
                el.addEventListener('click',function(){
                    st.country = el.dataset.code;
                    document.querySelectorAll('.ahcb-country').forEach(function(c){
                        var sel = c.dataset.code === st.country;
                        c.style.border = sel ? '2px solid #8b5cf6' : '1px solid var(--border,#e2e8f0)';
                        c.style.background = sel ? '#8b5cf60a' : 'transparent';
                    });
                });
            });
            document.getElementById('ahcb-go')?.addEventListener('click',async function(){
                st.niche=(document.getElementById('ahcb-niche')?.value||'').trim();
                if(!st.niche){Toast.error('Bitte Nische eingeben');return;}
                st.lang=document.querySelector('input[name="ahcb-lang"]:checked')?.value||'en';
                st.count=parseInt(document.getElementById('ahcb-range')?.value||'10');
                st.genAvatars=document.getElementById('ahcb-avatars')?.checked??true;
                st.step=2; render();
                try{
                    var payload = {niche:st.niche,count:st.count,language:st.lang};
                    if(st.lang==='en') payload.country = st.country;
                    var r=await API.post('/admin/communities/bulk-generate',payload);
                    st.list=r?.communities||[];
                    st.selected=st.list.map(function(c,i){return c.taken?-1:i;}).filter(function(i){return i>=0;});
                    st.step=3; render();
                }catch(e){ Toast.error(e?.message||'Generierung fehlgeschlagen'); st.step=1; render(); }
            });
        }
        if(st.step===3){
            document.getElementById('ahcb-preview')?.addEventListener('click',showPreview);
            ov.querySelectorAll('.ahcb-row').forEach(function(row){
                row.addEventListener('click',function(e){
                    if(e.target.tagName==='INPUT') return;
                    var i=parseInt(row.dataset.i),item=st.list[i];
                    if(item?.taken) return;
                    var idx=st.selected.indexOf(i);
                    if(idx>-1) st.selected.splice(idx,1); else st.selected.push(i);
                    var sel=st.selected.includes(i);
                    row.querySelector('input[type=checkbox]').checked=sel;
                    row.style.border=sel?'2px solid #8b5cf6':'1px solid var(--border,#e2e8f0)';
                    row.style.background=sel?'#8b5cf608':'transparent';
                    refreshSel();
                });
                row.querySelector('input[type=checkbox]')?.addEventListener('change',function(e){
                    var i=parseInt(row.dataset.i),idx=st.selected.indexOf(i);
                    if(e.target.checked&&idx===-1) st.selected.push(i);
                    else if(!e.target.checked&&idx>-1) st.selected.splice(idx,1);
                    refreshSel();
                });
            });
            document.getElementById('ahcb-all')?.addEventListener('click',function(){
                st.selected=st.list.map(function(c,i){return c.taken?-1:i;}).filter(function(i){return i>=0;});
                render();
            });
            document.getElementById('ahcb-none')?.addEventListener('click',function(){st.selected=[];render();});
            document.getElementById('ahcb-create')?.addEventListener('click',async function(){
                if(!st.selected.length) return;
                var btn=document.getElementById('ahcb-create');
                btn.disabled=true; btn.textContent='\u23F3 Erstellt...';
                try{
                    var payload={communities:st.selected.map(function(i){return st.list[i];}),language:st.lang,generate_avatars:st.genAvatars};
                    if(st.lang==='en') payload.country = st.country;
                    var r=await API.post('/admin/communities/bulk-create',payload);
                    st.result=r; st.step=4; render();
                }catch(e){
                    Toast.error(e?.message||'Erstellung fehlgeschlagen');
                    btn.disabled=false; btn.textContent='\uD83D\uDE80 '+st.selected.length+' Communities erstellen';
                }
            });
        }
        if(st.step===4){
            document.getElementById('ahcb-done')?.addEventListener('click',function(){
                ov.remove();
                if(typeof window.__ahcReload==='function') window.__ahcReload();
                else location.reload();
            });
        }
    }
}

window.__ahcOpenBulk = openBulkModal;
})();
