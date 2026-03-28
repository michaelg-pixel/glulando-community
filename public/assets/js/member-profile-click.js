/**
 * member-profile-click.js v1.1 — Avatar-Klick auf Dashboard oeffnet Profil-Popup
 * v1.1: Skip virtual fake member IDs (>= 900000)
 */
(function(){
var bound=false;

function bindClicks(){
 if(bound)return;
 var shell=document.getElementById('wa-shell');
 if(!shell)return;
 bound=true;

 shell.addEventListener('click',function(e){
  if(typeof showMemberProfile!=='function')return;

  var av=e.target.closest('.wa-it-av img, .wa-com-av img');
  if(!av)return;

  var item=av.closest('[data-uid]');
  var uid=item?item.dataset.uid:null;

  if(!uid){
   var row=av.closest('.wa-it[data-id]');
   if(row){
    var did=row.dataset.id||'';
    if(did.startsWith('fp-'))uid=did.substring(3);
   }
  }

  if(uid){
   // v1.1: Skip fake member virtual IDs
   if(parseInt(uid)>=900000)return;
   e.preventDefault();
   e.stopPropagation();
   showMemberProfile(uid);
  }
 },true);
}

var iv=setInterval(function(){
 if(location.pathname!=='/dashboard'){bound=false;return;}
 if(!bound&&document.getElementById('wa-shell'))bindClicks();
},800);
})();
