/**
 * member-wa-feed-avatar-fix.js v1.1
 * Fix: renderFeed() in member-dashboard-wa.js liest p.avatar_url,
 * die API gibt aber p.author.avatar zurueck.
 * Loesung: API.get patchen um /feed Antworten zu normalisieren.
 */
(function(){
'use strict';

var _tries=0,_iv=setInterval(function(){
 _tries++;
 if(_tries>60){clearInterval(_iv);return;}
 if(typeof API==='undefined'||typeof API.get!=='function')return;
 clearInterval(_iv);

 var _origGet=API.get.bind(API);
 API.get=function(url,opts){
  var p=_origGet(url,opts);
  if(typeof url==='string'&&url.indexOf('/feed')===0){
   return p.then(function(r){
    if(r&&Array.isArray(r.posts)){
     r.posts=r.posts.map(function(post){
      // Normalisierung: avatar_url aus author.avatar befuellen
      if(!post.avatar_url&&post.author&&post.author.avatar){
       post.avatar_url=post.author.avatar;
      }
      // name-Feld fuer H.fullName befuellen
      if(!post.name&&post.author&&post.author.name){
       post.name=post.author.name;
      }
      return post;
     });
    }
    return r;
   });
  }
  return p;
 };

},150);
})();
