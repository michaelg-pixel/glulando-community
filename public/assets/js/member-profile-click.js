/**
 * member-profile-click.js v1.0 — Avatar-Klick auf Dashboard oeffnet Profil-Popup
 * Event Delegation auf #wa-shell: Klick auf Avatar-Bilder in Listen
 * Braucht: showMemberProfile() aus member-profile.js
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

  // Klick auf Avatar-Bild in Feed, Chat-Liste, Community
  var av=e.target.closest('.wa-it-av img, .wa-com-av img');
  if(!av)return;

  // UserId aus data-uid Attribut oder aus dem umgebenden Item
  var item=av.closest('[data-uid]');
  var uid=item?item.dataset.uid:null;

  // Fallback: aus data-id extrahieren (z.B. fp-19 -> 19)
  if(!uid){
   var row=av.closest('.wa-it[data-id]');
   if(row){
    var did=row.dataset.id||'';
    // Feed-Posts: fp-{userId}
    if(did.startsWith('fp-'))uid=did.substring(3);
   }
  }

  if(uid){
   e.preventDefault();
   e.stopPropagation();
   showMemberProfile(uid);
  }
 },true); // capture phase to intercept before item click
}

// Poll fuer Dashboard-Existenz
var iv=setInterval(function(){
 if(location.pathname!=='/dashboard'){bound=false;return;}
 if(!bound&&document.getElementById('wa-shell'))bindClicks();
},800);
})();
