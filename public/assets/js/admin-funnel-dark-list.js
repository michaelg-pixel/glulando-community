/**
 * admin-funnel-dark-list.js v1.2
 * v1.2: Dark Mode fuer Entry-URL Row in Funnel-Cards
 * v1.1: Dark Mode fuer Mic-Button + Send-Button im Wizard
 * Dark Mode CSS fuer Funnel-Liste + Wizard + Page Builder Referrer
 */
(function(){
if(!document.getElementById('fc-dark-list-css')){
  const s=document.createElement('style');s.id='fc-dark-list-css';
  s.textContent=`
/* Funnel-Liste Dark */
body.dark #fc-root,body.dark .page-content:has(#fc-root){background:#0d0f14!important}
body.dark #fc-root h1,body.dark #fc-root h2{color:#e8eaf0!important}
body.dark #fc-root p{color:#8892a8!important}
body.dark #fc-root [data-fid]{background:#161922!important;border-color:#2a3040!important}
body.dark #fc-root [data-fid] h3.fc-card-title{color:#e8eaf0!important}
body.dark #fc-root [data-fid] span,body.dark #fc-root [data-fid]>div:last-child{color:#8892a8!important}
body.dark #fc-root [data-fid]:hover{box-shadow:0 8px 25px rgba(0,0,0,.4)!important}
body.dark #fc-root [data-fid] .fc-card-open{background:#1e2330!important;border-color:#2a3040!important;color:#c0c6d4!important}
body.dark #fc-root [data-fid] .fc-card-del{background:#1e2330!important;border-color:#ff5c6c40!important}
body.dark #fc-root #fc-create-form{background:#161922!important;border-color:#6c63ff!important}
body.dark #fc-root #fc-create-form input{background:#1e2330!important;border-color:#2a3040!important;color:#e8eaf0!important}
body.dark #fc-root #fc-create-form h3{color:#e8eaf0!important}
/* URL Row Dark */
body.dark .fc-url-row{background:#0d0f14!important;border-color:#2a3040!important}
body.dark .fc-url-row span{color:#8892a8!important}
body.dark .fc-url-row svg{stroke:#5a6278!important}
body.dark .fc-url-copy,body.dark .fc-url-open{color:#5a6278!important}
body.dark .fc-url-copy:hover,body.dark .fc-url-open:hover{color:#6c63ff!important}
body.dark .fc-url-copy:hover svg,body.dark .fc-url-open:hover svg{stroke:#6c63ff!important}
/* Template Cards Dark */
body.dark .fc-tpl-card{background:#161922!important;border-color:#2a3040!important}
body.dark .fc-tpl-card:hover{box-shadow:0 4px 20px rgba(0,0,0,.3)!important}
body.dark .fc-tpl-card [style*="color:#1e293b"]{color:#e8eaf0!important}
body.dark .fc-tpl-card [style*="color:#64748b"]{color:#8892a8!important}
body.dark .fc-tpl-step{background:#0d0f14!important;border-color:#2a3040!important;color:#8892a8!important}
body.dark .fc-tpl-meta{border-color:#2a3040!important;color:#8892a8!important}
body.dark .fc-tpl-meta strong{color:#c0c6d4!important}
body.dark .fc-tpl-arrow{color:#3a4560!important}
/* Wizard Dark */
body.dark .fw-wrap{background:#161922!important;border-color:#2a3040!important}
body.dark .fw-header{background:#0d0f14!important;border-color:#2a3040!important}
body.dark .fw-title{color:#e8eaf0!important}
body.dark .fw-phase{color:#5a6278!important}
body.dark .fw-bubble-bot{background:#1e2330!important;border-color:#2a3040!important;color:#e8eaf0!important}
body.dark .fw-btn{background:#1e2330!important;border-color:#2a3040!important;color:#c0c6d4!important}
body.dark .fw-btn:hover{border-color:#6c63ff!important;color:#6c63ff!important}
body.dark .fw-btn-primary{background:#6c63ff!important;color:#fff!important;border-color:#6c63ff!important}
body.dark .fw-input-row{background:#0d0f14!important;border-color:#2a3040!important}
body.dark .fw-input{background:#1e2330!important;border-color:#2a3040!important;color:#e8eaf0!important}
body.dark .fw-chat{background:#161922!important}
body.dark .fw-mic{background:#1e2330!important;color:#8892a8!important}
body.dark .fw-mic:hover{background:#2a3040!important;color:#6c63ff!important}
body.dark .fw-mic-active{background:#ef4444!important;color:#fff!important}
body.dark .fw-send{background:#6c63ff!important;color:#fff!important}
body.dark .fw-send:hover{background:#5a54e0!important}
body.dark .fw-back{color:#8892a8!important}
body.dark .fw-back:hover{background:#1e2330!important;color:#e8eaf0!important}
`;
  document.head.appendChild(s);
}

window._funnelBuilderReferrer = {
  set(funnelId) { try { sessionStorage.setItem('gl_pb_from', 'funnel:' + funnelId); } catch(e) {} },
  get() { try { return sessionStorage.getItem('gl_pb_from'); } catch(e) { return null; } },
  clear() { try { sessionStorage.removeItem('gl_pb_from'); } catch(e) {} },
};
})();
