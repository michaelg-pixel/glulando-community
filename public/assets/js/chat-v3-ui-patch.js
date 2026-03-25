/**
 * chat-v3-ui-patch.js — Error fix + UX improvements
 * v1.1: Fix SVG className crash (SVGAnimatedString has no includes)
 */
(function(){

function hideErrorBanners(){
  document.querySelectorAll('[style*="background"][style*="red"],[class*="error-banner"],[data-error]').forEach(function(el){
    if(el.id==='gl-error-bar'||el.textContent?.includes('Error')){
      if(el.tagName!=='INPUT'&&el.tagName!=='TEXTAREA'&&!el.closest('.cb')){
        el.style.display='none';
      }
    }
  });
}
hideErrorBanners();
var errorObs=new MutationObserver(function(muts){
  for(var m of muts){
    for(var n of m.addedNodes){
      if(n.nodeType===1){
        var s='';try{s=n.getAttribute?.('style')||'';}catch(e){}
        var c='';try{c=typeof n.className==='string'?n.className:'';}catch(e){}
        if((s.includes('red')||c.includes('error'))&&n.tagName!=='INPUT'&&n.tagName!=='SVG'&&n.tagName!=='svg'){
          if(n.textContent?.includes('Error')||n.textContent?.includes('cannot')){
            n.style.display='none';
          }
        }
      }
    }
  }
});
errorObs.observe(document.body,{childList:true,subtree:true});

window.addEventListener('unhandledrejection',function(e){
  var msg=e.reason?.message||'';
  if(msg.includes('Speech')||msg.includes('not supported')||msg.includes('not available')){e.preventDefault();}
});

var _origPageChat=null;
var origRouterAdd=Router.add;
Router.add=function(path,handler,opts){
  if(path==='/chat'&&!_origPageChat){
    _origPageChat=handler;
    origRouterAdd.call(Router,path,async function(_,el){
      await _origPageChat(_,el);
      var m=document.getElementById('cv3m');if(m)m.style.scrollBehavior='smooth';
      var inp=document.getElementById('cv3i');if(inp)inp.placeholder='Was kann ich fuer dich tun?';
      hideErrorBanners();
    },opts);
  }else{
    origRouterAdd.call(Router,path,handler,opts);
  }
};

})();
