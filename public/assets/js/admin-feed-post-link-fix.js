/**
 * admin-feed-post-link-fix.js v1.0
 * FIX: Community Feed Posts auf /admin/home leiten auf /posts/:id statt /community/post/:id
 */
(function(){
'use strict';

document.addEventListener('click', function(e){
 var post = e.target.closest('.acb-post[data-id]');
 if(!post) return;
 e.stopPropagation();
 e.preventDefault();
 var id = post.dataset.id;
 if(id && typeof Router !== 'undefined'){
  Router.navigate('/posts/' + id);
 }
}, true); /* capture phase — vor bestehenden Handlern */

})();
