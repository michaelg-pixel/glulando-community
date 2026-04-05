/**
 * glulando — WFC Avatar Click Patch v1.0
 * Macht Feed-Card-Avatare (.wfc-av) klickbar → oeffnet Profil-Popup
 * AuthorId aus data-author-id am .wfc-card Element
 */
(function(){
'use strict';

document.addEventListener('click', function(e){
    // Nur .wfc-av oder dessen Kinder (img)
    var av = e.target.closest('.wfc-av');
    if(!av) return;

    var card = av.closest('[data-author-id]');
    if(!card) return;

    var uid = card.dataset.authorId;
    if(!uid) return;

    e.preventDefault();
    e.stopPropagation();

    if(typeof showMemberProfile === 'function'){
        showMemberProfile(uid);
    }
}, true);

// Auch Klick auf Author-Name (.wfc-name)
document.addEventListener('click', function(e){
    var name = e.target.closest('.wfc-name');
    if(!name) return;

    var head = name.closest('.wfc-head');
    if(!head) return;

    var card = head.closest('[data-author-id]');
    if(!card) return;

    var uid = card.dataset.authorId;
    if(!uid) return;

    e.preventDefault();
    e.stopPropagation();

    if(typeof showMemberProfile === 'function'){
        showMemberProfile(uid);
    }
}, true);

// Cursor-Style fuer klickbare Avatare
var sty = document.createElement('style');
sty.textContent = '.wfc-av{cursor:pointer}.wfc-av:hover{opacity:.85;transition:opacity .15s}.wfc-name{cursor:pointer}.wfc-name:hover{text-decoration:underline}';
document.head.appendChild(sty);

})();
