/**
 * glulando — Admin Bulk Community Generator v1.2
 * v1.2: Robusteres Inject — polling statt MutationObserver, keine Role-Guard im JS
 * v1.1: Selector-Fix #ah-community-panel .ahc-header
 * v1.0: KI generiert SEO-Communities auf Knopfdruck
 */
(function(){
'use strict';

// ─── 🤖 Button neben + Button ─────────────────────────────────────

var _injected = false;

function injectBulkBtn(){
    if(location.pathname !== '/admin/home') return;
    if(_injected && document.querySelector('.ahcb-ki-btn')) return;

    // Ziel: #ahc-add Button (der + Button im Community-Panel)
    var plusBtn = document.getElementById('ahc-add');
    if(!plusBtn) return;

    // Vermeide Doppel-Inject
    if(plusBtn.parentNode && plusBtn.parentNode.querySelector('.ahcb-ki-btn')) return;

    var btn = document.createElement('button');
    btn.className = 'ahcb-ki-btn';
    btn.title = 'KI Community-Generator';
    btn.innerHTML = '\uD83E\uDD16';
    btn.style.cssText = [
        'width:26px;height:26px;border-radius:50%;border:none',
        'background:#8b5cf6;color:#fff;font-size:14px;line-height:1',
        'cursor:pointer;display:inline-flex;align-items:center;justify-content:center',
        'transition:transform .15s;margin-right:4px;vertical-align:middle',
        'flex-shrink:0;-webkit-tap-highlight-color:transparent'
    ].join(';');

    btn.addEventListener('mouseenter',function(){btn.style.transform='scale(1.15)';});
    btn.addEventListener('mouseleave',function(){btn.style.transform='scale(1)';});
    btn.addEventListener('click',function(e){ e.stopPropagation(); openBulkModal(); });

    plusBtn.parentNode.insertBefore(btn, plusBtn);
    _injected = true;
}

// Polling — Panel wird dynamisch gerendert, Timing unvorhersehbar
var _pollCount = 0;
var _pollTimer = setInterval(function(){
    if(location.pathname === '/admin/home'){
        injectBulkBtn();
    } else {
        // Andere Seite → Reset
        _injected = false;
        var old = document.querySelector('.ahcb-ki-btn');
        if(old) old.remove();
    }
    if(++_pollCount > 60) clearInterval(_pollTimer); // 30s max
}, 500);

// Bei Route-Wechsel zurück zu /admin/home erneut starten
var _lastPath = location.pathname;
setInterval(function(){
    var cur = location.pathname;
    if(cur !== _lastPath){
        _lastPath = cur;
        _injected = false;
        _pollCount = 0;
        clearInterval(_pollTimer);
        if(cur === '/admin/home'){
            _pollTimer = setInterval(function(){
                injectBulkBtn();
                if(++_pollCount > 60) clearInterval(_pollTimer);
            }, 500);
        }
    }
}, 300);

// ─── Modal ────────────────────────────────────────────────────────

function openBulkModal(){
    if(document.getElementById('ahcb-modal')) return;
    var st = {step:1, niche:'', count:10, lang:'de', list:[], selected:[], result:null};
    var ov = document.createElement('div');
    ov.id = 'ahcb-modal';
    ov.className = 'modal-overlay';
    ov.style.zIndex = '9999';
    ov.addEventListener('click',function(e){if(e.target===ov)ov.remove();});
    document.body.appendChild(ov);
    render();

    function render(){
        ov.innerHTML = '<div class="modal" style="max-width:560px;max-height:92vh;overflow-y:auto;">' +
            '<div class="modal-header"><h3>\uD83E\uDD16 KI Community-Generator</h3>' +
            '<button id="ahcb-x" class="btn btn-ghost btn-sm">\u2715</button></div>' +
            stepBar() +
            '<div class="modal-body" style="padding:20px 24px;">' +
            (st.step===1?s1():st.step===2?s2():st.step===3?s3():s4()) +
            '</div></div>';
        bind();
    }

    function stepBar(){
        var steps=['\uD83C\uDFAF Nische','\u2728 KI denkt','\u2714\uFE0F Auswahl','\uD83D\uDE80 Fertig'];
        var cols=['#8b5cf6','#6366f1','#0d9488','#22c55e'];
        return '<div style="display:flex;gap:3px;padding:12px 20px 0">' +
            steps.map(function(l,i){
                var a=st.step>i+1,c=st.step===i+1;
                return '<div style="flex:1;text-align:center">' +
                    '<div style="height:3px;border-radius:2px;margin-bottom:4px;background:'+(a||c?cols[i]:'var(--border,#e2e8f0)')+'"></div>' +
                    '<span style="font-size:10px;color:'+(c?cols[i]:'var(--text-muted)')+';font-weight:'+(c?700:400)+'">' + l + '</span></div>';
            }).join('') + '</div>';
    }

    function s1(){
        return '<div class="form-group"><label class="form-label">Nische / Thema der Communities</label>' +
            '<input class="form-input" id="ahcb-niche" placeholder="z.B. Fitness, Online Marketing, Kochen..." value="' + H.esc(st.niche) + '" maxlength="100" autocomplete="off">' +
            '<div style="font-size:12px;color:var(--text-muted);margin-top:4px">Die KI erstellt Sub-Nischen mit SEO-optimierten Subdomains</div></div>' +
            '<div class="form-group"><label class="form-label">Anzahl: <strong id="ahcb-clbl">' + st.count + '</strong> Communities</label>' +
            '<input type="range" id="ahcb-range" min="1" max="100" value="' + st.count + '" style="width:100%;margin:8px 0 2px;accent-color:#8b5cf6">' +
            '<div style="display:flex;justify-content:space-between;font-size:11px;color:var(--text-muted)"><span>1</span><span>25</span><span>50</span><span>75</span><span>100</span></div></div>' +
            '<div class="form-group"><label class="form-label">Sprache der Community-Namen</label><div style="display:flex;gap:10px">' +
            ['de','en'].map(function(l){
                var s=st.lang===l;
                return '<label style="flex:1;display:flex;align-items:center;gap:8px;padding:11px 14px;border-radius:10px;border:'+(s?'2px solid #8b5cf6':'1px solid var(--border,#e2e8f0)')+';cursor:pointer;background:'+(s?'#8b5cf60a':'transparent')+'">' +
                    '<input type="radio" name="ahcb-lang" value="'+l+'"'+(s?' checked':'')+' style="accent-color:#8b5cf6"><span style="font-weight:600;font-size:14px">'+(l==='de'?'\uD83C\uDDE9\uD83C\uDDEA Deutsch':'\uD83C\uDDEC\uD83C\uDDE7 English')+'</span></label>';
            }).join('') + '</div></div>' +
            '<div style="padding:12px 14px;border-radius:10px;background:#8b5cf608;border:1px solid #8b5cf622;margin-bottom:16px;font-size:12px;color:var(--text-muted)">' +
            '\uD83D\uDCA1 KI generiert: Namen, SEO-Subdomains, Emoji, Farben &amp; Beschreibungen</div>' +
            '<button class="btn btn-primary" id="ahcb-go" style="width:100%;background:#8b5cf6;border-color:#8b5cf6">\u2728 Communities generieren</button>';
    }

    function s2(){
        return '<div style="text-align:center;padding:48px 20px">' +
            '<div style="font-size:52px;margin-bottom:16px;display:inline-block;animation:ahcb-spin 1.5s linear infinite">\u2699\uFE0F</div>' +
            '<div style="font-size:16px;font-weight:700;margin-bottom:8px">KI generiert...</div>' +
            '<div style="font-size:13px;color:var(--text-muted)">'+st.count+' Communities f\u00fcr &bdquo;'+H.esc(st.niche)+'&ldquo;</div>' +
            '</div><style>@keyframes ahcb-spin{0%{transform:rotate(0)}100%{transform:rotate(360deg)}}</style>';
    }

    function s3(){
        var selSet=new Set(st.selected);
        var rows=st.list.map(function(c,i){
            var s=selSet.has(i),col=c.primary_color||'#8b5cf6';
            var tb=c.taken?'<span style="font-size:10px;padding:2px 6px;border-radius:8px;background:#fef2f2;color:#ef4444;margin-left:5px">vergeben</span>':'';
            return '<div class="ahcb-row" data-i="'+i+'" style="display:flex;align-items:center;gap:9px;padding:9px 11px;border-radius:10px;border:'+(s?'2px solid #8b5cf6':'1px solid var(--border,#e2e8f0)')+';cursor:pointer;background:'+(s?'#8b5cf608':'transparent')+';margin-bottom:5px">' +
                '<input type="checkbox" data-i="'+i+'"'+(s?' checked':'')+(c.taken?' disabled':'')+' style="accent-color:#8b5cf6;width:15px;height:15px;flex-shrink:0">' +
                '<div style="width:30px;height:30px;border-radius:8px;background:'+col+'22;display:flex;align-items:center;justify-content:center;font-size:17px;flex-shrink:0">'+(c.emoji||'\uD83C\uDF0D')+'</div>' +
                '<div style="flex:1;min-width:0"><div style="font-weight:600;font-size:13px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">'+H.esc(c.name)+tb+'</div>' +
                '<div style="font-size:11px;color:var(--text-muted)">'+H.esc(c.subdomain)+'.glulando.de</div></div>' +
                '<div style="width:12px;height:12px;border-radius:50%;background:'+col+';flex-shrink:0"></div></div>';
        }).join('');
        return '<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px">' +
            '<div style="font-size:13px;font-weight:700"><span id="ahcb-scnt">'+st.selected.length+'</span> / '+st.list.length+' ausgew\u00e4hlt</div>' +
            '<div style="display:flex;gap:6px"><button class="btn btn-secondary btn-sm" id="ahcb-all">Alle</button><button class="btn btn-secondary btn-sm" id="ahcb-none">Keine</button></div></div>' +
            '<div style="max-height:360px;overflow-y:auto;padding-right:2px">'+rows+'</div>' +
            '<button class="btn btn-primary" id="ahcb-create" style="width:100%;background:#8b5cf6;border-color:#8b5cf6;margin-top:12px"'+(st.selected.length===0?' disabled':'')+'>'+
            '\uD83D\uDE80 '+st.selected.length+' Communities erstellen</button>';
    }

    function s4(){
        var ok=st.result||{created:0,failed:0,errors:[]};
        var errHtml=ok.errors&&ok.errors.length?'<div style="text-align:left;padding:10px 12px;border-radius:10px;background:#fef2f2;border:1px solid #fecaca;margin-bottom:12px;font-size:12px;color:#b91c1c"><strong>Fehler:</strong><br>'+ok.errors.slice(0,5).map(function(e){return '\u2022 '+H.esc(e.name||'?')+': '+H.esc(e.reason||'');}).join('<br>')+'</div>':'';
        return '<div style="text-align:center;padding:20px 0">' +
            '<div style="font-size:52px;margin-bottom:12px">'+(ok.created>0?'\uD83C\uDF89':'\u26A0\uFE0F')+'</div>' +
            '<div style="font-size:18px;font-weight:800;margin-bottom:8px">'+(ok.created>0?'Fertig!':'Erstellt mit Problemen')+'</div>' +
            '<div style="font-size:14px;color:var(--text-muted);margin-bottom:16px">'+(ok.created>0?'<strong style="color:#22c55e">'+ok.created+' Communities</strong> erstellt!':'')+(ok.failed>0?' &middot; <strong style="color:#ef4444">'+ok.failed+' fehlgeschlagen</strong>':'')+'</div>'+errHtml+
            '<button class="btn btn-primary" id="ahcb-done" style="width:100%">Dashboard aktualisieren \u2192</button></div>';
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
            document.getElementById('ahcb-go')?.addEventListener('click',async function(){
                st.niche=(document.getElementById('ahcb-niche')?.value||'').trim();
                if(!st.niche){Toast.error('Bitte Nische eingeben');return;}
                st.lang=document.querySelector('input[name="ahcb-lang"]:checked')?.value||'de';
                st.count=parseInt(document.getElementById('ahcb-range')?.value||'10');
                st.step=2; render();
                try{
                    var r=await API.post('/admin/communities/bulk-generate',{niche:st.niche,count:st.count,language:st.lang});
                    st.list=r?.communities||[];
                    st.selected=st.list.map(function(c,i){return c.taken?-1:i;}).filter(function(i){return i>=0;});
                    st.step=3; render();
                }catch(e){ Toast.error(e?.message||'Generierung fehlgeschlagen'); st.step=1; render(); }
            });
        }
        if(st.step===3){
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
                    var r=await API.post('/admin/communities/bulk-create',{communities:st.selected.map(function(i){return st.list[i];})});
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

})();
