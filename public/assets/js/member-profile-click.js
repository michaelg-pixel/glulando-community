/**
 * member-profile-click.js v1.3 — Avatar-Klick oeffnet Profil-Popup
 * v1.3: FIX — Feed items: author ID aus raw data statt Post-ID
 * v1.2: Allow fake member IDs (>= 900000)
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

  // v1.3: For feed items, get author ID from the rendered item data
  if(!uid){
   var row=av.closest('.wa-it[data-id]');
   if(row){
    var did=row.dataset.id||'';
    // Feed posts: extract author ID, NOT post ID
    if(did.startsWith('fp-')){
     // Author ID is stored in data-author attribute
     uid=row.dataset.author||null;
    } else {
     uid=did.substring(3);
    }
   }
  }

  if(uid){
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
