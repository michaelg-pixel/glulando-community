/**
 * admin-funnel-phone-panel.js v2.0
 * KI-Anruf Editor-Panel im Funnel Canvas
 * Provider: Retell, Vapi, Bland
 */
(function(){
'use strict';

function dk(){return window.State?.darkMode||document.body.classList.contains('dark');}
function C(){
  return dk()
    ?{s1:'#222636',s2:'#2a2f45',bd:'#3a4060',tx:'#e8eaf0',mu:'#8a9ab8',bg:'#1b1e2c',acc:'#6c63ff',gr:'#43e5a0',pink:'#ec4899'}
    :{s1:'#fff',s2:'#f8fafc',bd:'#e2e8f0',tx:'#1e293b',mu:'#94a3b8',bg:'#f1f5f9',acc:'#6366f1',gr:'#10b981',pink:'#ec4899'};
}
function fid(){return((location.hash||'')+' '+(location.pathname||'')).match(/\/admin\/funnels\/(\d+)/)?.[1];}
function sel(c,id,val,opts){
  return '<select id="'+id+'" style="width:100%;padding:8px;background:'+c.s2+';border:1px solid '+c.bd+';border-radius:7px;color:'+c.tx+';font-size:12px">'+
    opts.map(function(o){return '<option value="'+o[0]+'"'+(val===o[0]?' selected':'')+'>'+o[1]+'</option>';}).join('')+'</select>';
}
function hint(c,t){return '<div style="background:'+c.bg+';border-radius:8px;padding:8px;font-size:10px;color:'+c.mu+'">'+t+'</div>';}

window.FunnelPhonePanel = {
  async open(funnelId, stepId) {
    var f = funnelId || fid();
    if(!f) return;
    var p = document.getElementById('fc2-panel');
    if(!p) return;
    var c = C();
    var step = {title:'', config:{}};
    try {
      var r = await API.get('/admin/funnels/'+f+'/steps/'+stepId);
      step = r?.step || r?.data?.step || r || step;
    } catch(_){}
    var cfg = typeof step.config === 'string' ? JSON.parse(step.config || '{}') : (step.config || {});

    p.innerHTML = '<h3 style="color:'+c.pink+'">&#128222; KI-Anruf<button class="close" id="fpp-c">&times;</button></h3>'
      +'<div class="fc2-pf">'

      // Name
      +'<div><label>Name</label><input id="fpp-t" value="'+H.esc(step.title||'KI-Anruf')+'" /></div>'

      // Provider
      +'<div><label>Telefonie-Provider</label>'
      +sel(c,'fpp-provider',cfg.provider||'retell',[
        ['retell','Retell AI'],['vapi','Vapi'],['bland','Bland AI'],['manual','Manuell (kein KI)']
      ])+'</div>'

      // Agent / Stimme
      +'<div><label>KI-Agent / Stimme</label>'
      +'<select id="fpp-agent" style="width:100%;padding:8px;background:'+c.s2+';border:1px solid '+c.bd+';border-radius:7px;color:'+c.tx+';font-size:12px">'
      +'<option value="">Laden...</option></select></div>'

      // Anrufziel
      +'<div><label>Anrufziel</label>'
      +sel(c,'fpp-target',cfg.call_target||'lead',[
        ['lead','Lead-Telefonnummer'],['fixed','Feste Nummer'],['agent_transfer','Weiterleitung an Mitarbeiter']
      ])+'</div>'

      // Feste Nummer (conditional)
      +'<div id="fpp-fixedwrap" style="'+(cfg.call_target==='fixed'?'':'display:none')+'">'
      +'<label>Telefonnummer</label><input id="fpp-fixednum" value="'+H.esc(cfg.fixed_number||'')+'" placeholder="+49 170 1234567" /></div>'

      // Trigger
      +'<div><label>Trigger</label>'
      +sel(c,'fpp-trigger',cfg.trigger||'after_optin',[
        ['after_optin','Nach Opt-in'],['after_purchase','Nach Kauf'],['no_purchase','Kein Kauf (Follow-up)'],
        ['manual','Manuell (Admin-Klick)'],['scheduled','Geplanter Zeitpunkt']
      ])+'</div>'

      // Delay
      +'<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">'
      +'<div><label>Verzoegerung</label><input id="fpp-delayval" type="number" min="0" value="'+(cfg.delay_value||0)+'" /></div>'
      +'<div><label>Einheit</label>'
      +sel(c,'fpp-delayunit',cfg.delay_unit||'minutes',[
        ['minutes','Minuten'],['hours','Stunden'],['days','Tage']
      ])+'</div></div>'

      // Gespraechsziel
      +'<div><label>Gespraechsziel</label>'
      +'<textarea id="fpp-goal" rows="3" style="width:100%;padding:8px;background:'+c.s2+';border:1px solid '+c.bd+';border-radius:7px;color:'+c.tx+';font-size:12px;resize:vertical">'
      +H.esc(cfg.call_goal||'Termin vereinbaren und Einwaende behandeln')+'</textarea></div>'

      // Max. Dauer
      +'<div><label>Max. Anrufdauer (Sek.)</label>'
      +'<input id="fpp-maxdur" type="number" min="30" max="600" value="'+(cfg.max_duration||120)+'" /></div>'

      // Wiederholung
      +'<div><label>Wiederholung bei Nicht-Erreichen</label>'
      +sel(c,'fpp-retry',cfg.retry_count||'2',[
        ['0','Kein Retry'],['1','1x wiederholen'],['2','2x wiederholen'],['3','3x wiederholen']
      ])+'</div>'

      // Retry-Abstand
      +'<div><label>Retry-Abstand</label>'
      +sel(c,'fpp-retrydelay',cfg.retry_delay||'60',[
        ['15','15 Min.'],['30','30 Min.'],['60','1 Stunde'],['180','3 Stunden'],['1440','1 Tag']
      ])+'</div>'

      // Nach Anruf
      +'<div><label>Nach erfolgreichem Anruf</label>'
      +sel(c,'fpp-onsuccess',cfg.on_success||'next_step',[
        ['next_step','Naechster Funnel-Step'],['tag','Tag setzen'],['sms','SMS senden'],['nothing','Nichts']
      ])+'</div>'

      // Success-Tag
      +'<div id="fpp-tagwrap" style="'+(cfg.on_success==='tag'?'':'display:none')+'">'
      +'<label>Tag-Name</label><input id="fpp-tagname" value="'+H.esc(cfg.success_tag||'call-done')+'" /></div>'

      // Credits-Hinweis
      +hint(c,'<i class="fas fa-coins" style="margin-right:4px;color:'+c.pink+'"></i> KI-Anrufe verbrauchen Credits je nach Provider und Dauer. <a href="#/admin/telephony" style="color:'+c.acc+'" onclick="document.getElementById(\'fc2\')?.remove();document.body.style.overflow=\'\'">Telephonie-Einstellungen &rarr;</a>')

      // Buttons
      +'<button class="btn-s btn-p" id="fpp-save" style="background:'+c.pink+'">Speichern</button>'
      +'<button class="btn-s btn-d" id="fpp-del">&#128465; Step loeschen</button>'
      +'</div>';

    p.classList.add('open');

    // Events
    p.querySelector('#fpp-c').onclick = function(){ p.classList.remove('open'); };

    // Show/hide fixed number field
    var targetSel = p.querySelector('#fpp-target');
    var fixedWrap = p.querySelector('#fpp-fixedwrap');
    if(targetSel && fixedWrap) {
      targetSel.onchange = function(){ fixedWrap.style.display = this.value==='fixed'?'':'none'; };
    }

    // Show/hide tag field
    var successSel = p.querySelector('#fpp-onsuccess');
    var tagWrap = p.querySelector('#fpp-tagwrap');
    if(successSel && tagWrap) {
      successSel.onchange = function(){ tagWrap.style.display = this.value==='tag'?'':'none'; };
    }

    // Load agents
    loadAgents(p, cfg);

    // Save
    p.querySelector('#fpp-save').onclick = async function(){
      var title = p.querySelector('#fpp-t')?.value.trim() || 'KI-Anruf';
      var config = {};
      p.querySelectorAll('.fc2-pf input, .fc2-pf select, .fc2-pf textarea').forEach(function(el){
        var id = (el.id||'').replace('fpp-','');
        if(id && id !== 't' && id !== 'save' && id !== 'del' && id !== 'c')
          config[id] = el.value;
      });
      try {
        await API.patch('/admin/funnels/'+f+'/steps/'+stepId, {title:title, config:config});
        // Update node label
        var node = document.querySelector('[data-sid="'+stepId+'"]');
        if(node){ var nn = node.querySelector('.fc2-nn'); if(nn) nn.textContent = title; }
        p.classList.remove('open');
        Toast.success('KI-Anruf gespeichert.');
      } catch(e){ Toast.error('Speichern fehlgeschlagen.'); }
    };

    // Delete
    p.querySelector('#fpp-del').onclick = async function(){
      if(!confirm('Step wirklich loeschen?')) return;
      try {
        await API.del('/admin/funnels/'+f+'/steps/'+stepId);
        p.classList.remove('open');
        Toast.success('Geloescht.');
        setTimeout(function(){ Router.navigate('/admin/funnels/'+f); }, 200);
      } catch(e){ Toast.error('Fehler.'); }
    };
  }
};

async function loadAgents(panel, cfg){
  var agentSel = panel.querySelector('#fpp-agent');
  if(!agentSel) return;
  try {
    var res = await API.get('/admin/telephony/agents');
    var agents = res?.agents || res?.data?.agents || res?.data || [];
    if(!agents.length) {
      agentSel.innerHTML = '<option value="">Keine Agenten konfiguriert</option>';
      return;
    }
    agentSel.innerHTML = '<option value="">-- Agent waehlen --</option>'
      + agents.map(function(a){
        return '<option value="'+a.id+'"'+(cfg.agent_id==a.id?' selected':'')+'>'+H.esc(a.name||a.voice_name||'Agent #'+a.id)+'</option>';
      }).join('');
  } catch(_){
    agentSel.innerHTML = '<option value="">Fehler beim Laden</option>';
  }
}

})();
