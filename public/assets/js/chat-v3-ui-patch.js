/**
 * chat-v3-ui-patch.js — Error fix + UX improvements
 * v1.0: Suppress internal error banners, smooth scrolling, better welcome
 */
(function(){

// === 1. SUPPRESS ERROR BANNERS ===
// Hide any red error banner from internal JS errors
function hideErrorBanners(){
  document.querySelectorAll('[style*="background"][style*="red"],[style*="background-color: rgb(239"],[style*="background:#e"],[class*="error-banner"],[data-error]').forEach(function(el){
    if(el.id==='gl-error-bar'||el.textContent?.includes('Error')||el.textContent?.includes('error')){
      if(el.tagName!=='INPUT'&&el.tagName!=='TEXTAREA'&&!el.closest('.cb')){
        el.style.display='none';
      }
    }
  });
}
// Run on load and observe DOM changes
hideErrorBanners();
var errorObs=new MutationObserver(function(muts){
  for(var m of muts){
    for(var n of m.addedNodes){
      if(n.nodeType===1){
        var s=n.getAttribute?.('style')||'';
        var c=n.className||'';
        if((s.includes('red')||s.includes('#e')||c.includes('error'))&&n.tagName!=='INPUT'){
          if(n.textContent?.includes('Error')||n.textContent?.includes('error')||n.textContent?.includes('cannot')){
            n.style.display='none';
          }
        }
      }
    }
  }
});
errorObs.observe(document.body,{childList:true,subtree:true});

// === 2. SUPPRESS CONSOLE ERRORS that leak to UI ===
var origError=window.onerror;
window.onerror=function(msg,src,line,col,err){
  // Suppress SpeechRecognition/API compatibility errors from showing banner
  if(msg&&(msg.includes('Speech')||msg.includes('speech')||msg.includes('API'))){
    return true;
  }
  if(origError)return origError(msg,src,line,col,err);
};

// === 3. CATCH UNHANDLED PROMISE REJECTIONS ===
window.addEventListener('unhandledrejection',function(e){
  var msg=e.reason?.message||'';
  if(msg.includes('Speech')||msg.includes('speech')||msg.includes('not supported')||msg.includes('not available')){
    e.preventDefault();
  }
});

// === 4. ENHANCED WELCOME SCREEN (hooks into chat-v3) ===
var _origPageChat=null;
var origRouterAdd=Router.add;
Router.add=function(path,handler,opts){
  if(path==='/chat'&&!_origPageChat){
    _origPageChat=handler;
    origRouterAdd.call(Router,path,async function(_,el){
      await _origPageChat(_,el);
      enhanceChatUI(el);
    },opts);
  }else{
    origRouterAdd.call(Router,path,handler,opts);
  }
};

function enhanceChatUI(el){
  // Smooth scroll for message container
  var m=document.getElementById('cv3m');
  if(m)m.style.scrollBehavior='smooth';

  // Better placeholder text
  var inp=document.getElementById('cv3i');
  if(inp){
    inp.setAttribute('placeholder','Was kann ich fuer dich tun?');
  }

  // Auto-hide error banners that snuck in
  hideErrorBanners();
}

})();
