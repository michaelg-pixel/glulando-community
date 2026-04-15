/**
 * member-agent-bubble-css.js v1.1
 * Fehlende CSS fuer den KI-Bubble (gl-bubble-*) + Dashboard sichtbar machen
 * Fix: Mobile bottom-offset erhoeht damit Bottom-Nav nicht ueberdeckt wird
 */
(function(){
'use strict';
if(document.getElementById('gl-bubble-main-css')) return;
var s=document.createElement('style');
s.id='gl-bubble-main-css';
s.textContent=`
#gl-agent-bubble-wrap{position:fixed;bottom:20px;right:20px;z-index:9999;font-family:Inter,-apple-system,sans-serif}
.gl-bubble-btn{width:54px;height:54px;border-radius:50%;border:none;background:var(--primary,#1E40AF);color:#fff;font-size:24px;cursor:pointer;position:relative;box-shadow:0 4px 16px rgba(0,0,0,.25);transition:transform .2s,box-shadow .2s;display:flex;align-items:center;justify-content:center}
.gl-bubble-btn:hover{transform:scale(1.08);box-shadow:0 6px 24px rgba(0,0,0,.3)}
.gl-bubble-btn.gl-bubble-active{background:var(--primary-dark,#1E3A8A)}
.gl-bubble-icon{font-size:26px;line-height:1}
.gl-bubble-pulse{position:absolute;inset:-4px;border-radius:50%;border:2px solid var(--primary,#1E40AF);opacity:0;animation:gl-bp 2s ease-out infinite}
@keyframes gl-bp{0%{transform:scale(.8);opacity:.6}100%{transform:scale(1.6);opacity:0}}
.gl-bubble-panel{position:absolute;bottom:64px;right:0;width:340px;max-height:460px;background:var(--bg-card,#fff);border:1px solid var(--border,#E5E7EB);border-radius:16px;box-shadow:0 12px 40px rgba(0,0,0,.18);display:flex;flex-direction:column;overflow:hidden;animation:gl-panel-in .2s ease}
.gl-bubble-panel.hidden{display:none!important}
@keyframes gl-panel-in{from{opacity:0;transform:translateY(8px) scale(.95)}to{opacity:1;transform:none}}
.gl-bubble-header{display:flex;align-items:center;justify-content:space-between;padding:12px 16px;border-bottom:1px solid var(--border,#E5E7EB);font-weight:600;font-size:14px;color:var(--text,#111827)}
.gl-bubble-close{background:none;border:none;font-size:18px;cursor:pointer;color:var(--text-muted,#9CA3AF);padding:4px;border-radius:6px}
.gl-bubble-close:hover{background:var(--bg-input,#F3F4F6)}
.gl-bubble-actions{display:flex;flex-wrap:wrap;gap:6px;padding:8px 12px;border-bottom:1px solid var(--border,#E5E7EB)}
.gl-quick-chip{padding:5px 12px;border-radius:20px;font-size:12px;background:var(--bg-input,#F3F4F6);border:1px solid var(--border,#E5E7EB);cursor:pointer;color:var(--text,#111827);white-space:nowrap;transition:all .15s}
.gl-quick-chip:hover{background:var(--primary-50,#EFF6FF);border-color:var(--primary-light,#3B82F6);color:var(--primary,#1E40AF)}
.gl-bubble-messages{flex:1;overflow-y:auto;padding:12px;display:flex;flex-direction:column;gap:8px;max-height:280px;min-height:80px}
.gl-bmsg{padding:10px 14px;border-radius:12px;font-size:13px;line-height:1.55;max-width:88%;word-break:break-word}
.gl-bmsg-user{align-self:flex-end;background:var(--primary,#1E40AF);color:#fff;border-bottom-right-radius:4px}
.gl-bmsg-ai{align-self:flex-start;background:var(--bg-input,#F3F4F6);color:var(--text,#111827);border-bottom-left-radius:4px}
.gl-bubble-input-row{display:flex;gap:6px;padding:10px 12px;border-top:1px solid var(--border,#E5E7EB);align-items:center}
.gl-bubble-input-row input{flex:1;border:1px solid var(--border,#E5E7EB);border-radius:20px;padding:8px 14px;font-size:14px;background:var(--bg-input,#F3F4F6);color:var(--text,#111827);outline:none}
.gl-bubble-input-row input:focus{border-color:var(--primary-light,#3B82F6)}
.gl-bubble-input-row input::placeholder{color:var(--text-muted,#9CA3AF)}
#gl-bubble-send{background:var(--primary,#1E40AF);border:none;color:#fff;width:36px;height:36px;border-radius:50%;cursor:pointer;font-size:16px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
body.dark .gl-bubble-panel{background:var(--bg-card,#1E293B);border-color:var(--border,#475569)}
body.dark .gl-bmsg-ai{background:rgba(255,255,255,.08);color:var(--text,#E2E8F0)}
body.dark .gl-bubble-input-row input{background:rgba(255,255,255,.06);border-color:var(--border,#475569);color:var(--text,#E2E8F0)}
body.dark .gl-quick-chip{background:rgba(255,255,255,.06);border-color:var(--border,#475569);color:var(--text,#E2E8F0)}
@media(max-width:640px){
  #gl-agent-bubble-wrap{bottom:74px;right:12px}
  .gl-bubble-btn{width:48px;height:48px}
  .gl-bubble-icon{font-size:22px}
  .gl-bubble-panel{width:calc(100vw - 24px);right:-4px;bottom:56px;max-height:55vh;border-radius:14px}
  .gl-bubble-messages{max-height:200px}
}
`;
document.head.appendChild(s);

/* Dashboard + Spaces: Bubble jetzt erlaubt */
if(typeof AgentBubble!=='undefined'){
 var _origRes=Router.resolve;
 Router.resolve=async function(){
  await _origRes.apply(this,arguments);
  var p=location.pathname;
  var isAuth=!!State?.token;
  var isAdm=p.startsWith('/admin')||p.startsWith('/superadmin');
  var isImm=document.body.classList.contains('gl-immersive');
  var isPub=['/login','/register','/signup','/forgot-password','/reset-password','/guest'].includes(p);
  var isHidden=['/onboarding','/chat'].includes(p);
  var isMember=State?.user?.role==='member'||(!isAdm&&isAuth);
  if(isAuth&&isMember&&!isImm&&!isPub&&!isAdm&&!isHidden){
   if(!AgentBubble.initialized)AgentBubble.render();
   else AgentBubble.updateQuickActions();
  }
 };
}
})();
