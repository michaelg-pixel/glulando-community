/**
 * admin-funnel-email-panel.js v2.0
 * Vollständiger Email-Sequenz Editor im Funnel Canvas
 * - Autoresponder-Status aus Admin-Settings
 * - Einzelmail-Editor (Betreff, Body, Delay, Trigger)
 * - KI-Generierung + Betreff-Optimierung
 * - Stats pro Mail
 * - Mobile-optimiert
 */
(function () {
'use strict';
const dk=()=>window.State?.darkMode||document.body.classList.contains('dark');
const C=()=>dk()
  ?{bg:'#1b1e2c',s1:'#222636',s2:'#2a2f45',bd:'#3a4060',acc:'#6c63ff',gr:'#43e5a0',tx:'#e8eaf0',mu:'#8a9ab8',err:'#ff5c6c',warn:'#f59e0b'}
  :{bg:'#f1f5f9',s1:'#ffffff',s2:'#f8fafc',bd:'#e2e8f0',acc:'#6366f1',gr:'#10b981',tx:'#1e293b',mu:'#94a3b8',err:'#ef4444',warn:'#f59e0b'};

let _funnelId=0,_stepId=0,_emails=[],_arStatus=null;

window.FunnelEmailPanel={
  async open(funnelId,stepId){
    _funnelId=funnelId;_stepId=stepId;
    document.getElementById('fep-overlay')?.remove();
    const c=C();
    const ov=document.createElement('div');ov.id='fep-overlay';
    ov.style.cssText=`position:fixed;right:0;top:0;height:100%;width:420px;max-width:100vw;background:${c.s1};box-shadow:-4px 0 30px ${dk()?'rgba(0,0,0,.5)':'rgba(0,0,0,.12)'};z-index:9999;display:flex;flex-direction:column;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',sans-serif;color:${c.tx}`;
    ov.innerHTML=`
      <div style="display:flex;align-items:center;gap:10px;padding:14px 16px;border-bottom:1px solid ${c.bd};flex-shrink:0">
        <span style="font-size:20px">&#9993;</span>
        <div style="flex:1;min-width:0"><div style="font-size:14px;font-weight:700">E-Mail Sequenz</div>
          <div id="fep-ar-badge" style="font-size:11px;color:${c.mu}">Lade...</div></div>
        