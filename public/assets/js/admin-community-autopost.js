/**
 * admin-community-autopost.js v1.1
 * v1.1: + "Jetzt testen" Button (postet sofort), Stunden-Dropdown statt time-input
 */
(function(){
'use strict';

var DAYS = {1:'Mo',2:'Di',3:'Mi',4:'Do',5:'Fr',6:'Sa',7:'So'};
var HOURS = ['06:00','07:00','08:00','09:00','10:00','11:00','12:00','13:00','14:00','15:00','16:00','17:00','18:00','19:00','20:00','21:00'];

Router.add('/admin/community-autopost', async function(_,el){
 Layout.setTitle('Community AutoPost');
 el.innerHTML = '<div class="skeleton" style="height:300px"></div>';
 var cfg = await API.get('/admin/community-autopost/config');
 var c = cfg?.config || {};
 var days = (c.autopost_days||'1,3,5').split(',').map(Number);
 var savedHour = (c.autopost_time||'09:00').substring(0,5);

 el.innerHTML =
  '<div class="flex justify-between items-center mb-4 flex-wrap gap-2">'+
   '<h1 class="page-title" style="margin:0">Community AutoPost</h1>'+
   '<div class="flex gap-2 flex-wrap">'+
    '<button class="btn btn-ghost btn-sm" id="ap-preview">Vorschau</button>'+
    '<button class="btn btn-secondary btn-sm" id="ap-test" style="background:#f59e0b;color:#fff;border-color:#f59e0b">Jetzt testen</button>'+
    '<button class="btn btn-primary btn-sm" id="ap-generate">Posts generieren</button>'+
   '</div>'+
  '</div>'+

  '<div class="card mb-4"><div class="card-header"><h3>AutoPilot Einstellungen</h3></div><div class="card-body">'+
   '<div class="flex items-center justify-between mb-4" style="padding:12px 0;border-bottom:1px solid var(--border)">'+
    '<div><div class="font-semibold">AutoPost aktivieren</div>'+
    '<div class="text-sm text-muted">KI postet automatisch in deine Community</div></div>'+
    '<label style="position:relative;width:48px;height:26px;cursor:pointer">'+
     '<input type="checkbox" id="ap-enabled" style="opacity:0;width:0;height:0"'+(c.autopost_enabled?' checked':'')+'>'+
     '<span style="position:absolute;inset:0;background:'+(c.autopost_enabled?'var(--primary)':'#ccc')+';border-radius:13px;transition:.3s"></span>'+
     '<span style="position:absolute;top:3px;left:'+(c.autopost_enabled?'24px':'3px')+';width:20px;height:20px;background:#fff;border-radius:50%;transition:.3s;box-shadow:0 1px 3px rgba(0,0,0,.2)"></span>'+
    '</label>'+
   '</div>'+

   '<div class="form-group mb-3">'+
    '<label class="form-label">Posts pro Woche</label>'+
    '<select class="form-input" id="ap-freq" style="max-width:200px">'+
     [1,2,3,4,5,6,7].map(function(n){return '<option value="'+n+'"'+(n==(c.autopost_frequency||3)?' selected':'')+'>'+n+'x pro Woche</option>';}).join('')+
    '</select>'+
   '</div>'+

   '<div class="form-group mb-3">'+
    '<label class="form-label">Posting-Tage</label>'+
    '<div class="flex gap-2 flex-wrap" id="ap-days">'+
     Object.entries(DAYS).map(function(e){
      var n=parseInt(e[0]),l=e[1],on=days.indexOf(n)!==-1;
      return '<button class="btn btn-sm '+(on?'btn-primary':'btn-ghost')+' ap-day" data-d="'+n+'" style="min-width:42px">'+l+'</button>';
     }).join('')+
    '</div>'+
   '</div>'+

   '<div class="form-group mb-3">'+
    '<label class="form-label">Uhrzeit (volle Stunde)</label>'+
    '<select class="form-input" id="ap-time" style="max-width:200px">'+
     HOURS.map(function(h){return '<option value="'+h+'"'+(h===savedHour?' selected':'')+'>'+h+' Uhr</option>';}).join('')+
    '</select>'+
    '<div class="text-sm text-muted" style="margin-top:4px">Der Cron pr\u00fcft st\u00fcndlich — Post erscheint zur vollen Stunde</div>'+
   '</div>'+

   '<div class="form-group mb-3">'+
    '<label class="form-label">Tonalit\u00e4t / Stil</label>'+
    '<input class="form-input" id="ap-tone" placeholder="z.B. motivierend, locker, fachlich" value="'+H.esc(c.autopost_tone||'')+'">'+
   '</div>'+

   '<div class="form-group mb-3">'+
    '<label class="form-label">Themen (kommagetrennt)</label>'+
    '<input class="form-input" id="ap-topics" placeholder="z.B. Mindset, Produktivit\u00e4t, Marketing, Erfolg" value="'+H.esc(c.autopost_topics||'')+'">'+
    '<div class="text-sm text-muted" style="margin-top:4px">Die KI w\u00e4hlt abwechselnd aus diesen Themen</div>'+
   '</div>'+

   '<div class="flex gap-4 mb-3">'+
    '<label style="display:flex;align-items:center;gap:8px;cursor:pointer">'+
     '<input type="checkbox" id="ap-courses"'+(c.autopost_use_courses!==0?' checked':'')+'>'+
     '<span class="text-sm">Kurs-Inhalte als Inspiration</span></label>'+
    '<label style="display:flex;align-items:center;gap:8px;cursor:pointer">'+
     '<input type="checkbox" id="ap-products"'+(c.autopost_use_products!==0?' checked':'')+'>'+
     '<span class="text-sm">Produkte erw\u00e4hnen</span></label>'+
   '</div>'+

   (c.autopost_last_run?'<div class="text-sm text-muted mb-3">Letzter AutoPost: '+H.ago(c.autopost_last_run)+'</div>':'')+

   '<button class="btn btn-primary mt-3" id="ap-save">Einstellungen speichern</button>'+
  '</div></div>'+

  '<div class="card" id="ap-result" style="display:none"><div class="card-header"><h3 id="ap-result-title">Vorschau</h3></div><div class="card-body" id="ap-result-body"></div></div>';

 // Toggle switch
 el.querySelector('#ap-enabled').onchange = function(){
  var s = this.parentElement.querySelectorAll('span');
  s[0].style.background = this.checked ? 'var(--primary)' : '#ccc';
  s[1].style.left = this.checked ? '24px' : '3px';
 };

 // Day buttons
 el.querySelectorAll('.ap-day').forEach(function(b){
  b.onclick = function(){ b.classList.toggle('btn-primary'); b.classList.toggle('btn-ghost'); };
 });

 // Save
 el.querySelector('#ap-save').onclick = async function(){
  var btn = this; btn.disabled = true; btn.textContent = 'Speichern...';
  var selDays = [];
  el.querySelectorAll('.ap-day.btn-primary').forEach(function(b){selDays.push(b.dataset.d);});
  if(!selDays.length){Toast.error('W\u00e4hle mindestens einen Tag');btn.disabled=false;btn.textContent='Einstellungen speichern';return;}
  await API.post('/admin/community-autopost/config', {
   autopost_enabled: el.querySelector('#ap-enabled').checked?1:0,
   autopost_frequency: parseInt(el.querySelector('#ap-freq').value),
   autopost_days: selDays.join(','),
   autopost_time: el.querySelector('#ap-time').value,
   autopost_tone: el.querySelector('#ap-tone').value.trim(),
   autopost_topics: el.querySelector('#ap-topics').value.trim(),
   autopost_use_courses: el.querySelector('#ap-courses').checked?1:0,
   autopost_use_products: el.querySelector('#ap-products').checked?1:0
  });
  Toast.success('Gespeichert!');
  btn.disabled = false; btn.textContent = 'Einstellungen speichern';
 };

 // Jetzt testen — generiert Post und postet SOFORT
 el.querySelector('#ap-test').onclick = async function(){
  var btn = this; btn.disabled = true; btn.textContent = 'KI generiert...';
  var res = await API.post('/admin/community-autopost/test-now');
  btn.disabled = false; btn.textContent = 'Jetzt testen';
  if(res?.content){
   Toast.success('KI-Post ver\u00f6ffentlicht!');
   var box = el.querySelector('#ap-result'); box.style.display = 'block';
   el.querySelector('#ap-result-title').textContent = 'Soeben gepostet';
   el.querySelector('#ap-result-body').innerHTML =
    '<div style="white-space:pre-wrap;line-height:1.6;padding:12px;background:rgba(34,197,94,.08);border:1px solid rgba(34,197,94,.2);border-radius:8px;font-size:14px">'+H.esc(res.content)+'</div>'+
    '<div class="text-sm text-muted mt-2">Post-ID: #'+res.post_id+' &mdash; Push an '+(res.push_sent||0)+' Members gesendet</div>';
   box.scrollIntoView({behavior:'smooth'});
  }
 };

 // Preview
 el.querySelector('#ap-preview').onclick = async function(){
  var btn = this; btn.disabled = true; btn.textContent = 'KI denkt...';
  var topic = el.querySelector('#ap-topics').value.split(',')[0]?.trim()||'';
  var res = await API.post('/admin/community-autopost/preview', {topic:topic});
  btn.disabled = false; btn.textContent = 'Vorschau';
  if(res?.content){
   var box = el.querySelector('#ap-result'); box.style.display = 'block';
   el.querySelector('#ap-result-title').textContent = 'Vorschau';
   el.querySelector('#ap-result-body').innerHTML =
    '<div style="white-space:pre-wrap;line-height:1.6;padding:12px;background:var(--bg);border-radius:8px;font-size:14px">'+H.esc(res.content)+'</div>'+
    '<div class="flex gap-2 mt-3">'+
     '<button class="btn btn-ghost btn-sm" id="ap-retry">Nochmal</button>'+
     '<button class="btn btn-primary btn-sm" id="ap-post-now">Jetzt posten</button>'+
    '</div>';
   el.querySelector('#ap-retry').onclick = function(){el.querySelector('#ap-preview').click();};
   el.querySelector('#ap-post-now').onclick = async function(){
    var r = await API.post('/posts',{content:res.content});
    if(r){Toast.success('Gepostet!');box.style.display='none';}
   };
   box.scrollIntoView({behavior:'smooth'});
  }
 };

 // Generate batch
 el.querySelector('#ap-generate').onclick = async function(){
  var count = parseInt(el.querySelector('#ap-freq').value)||3;
  if(!confirm('Die KI generiert '+count+' Posts und plant sie im Kalender. Weiter?'))return;
  var btn = this; btn.disabled = true; btn.textContent = 'Generiert '+count+' Posts...';
  var res = await API.post('/admin/community-autopost/generate',{count:count});
  btn.disabled = false; btn.textContent = 'Posts generieren';
  if(res?.posts?.length){
   var box = el.querySelector('#ap-result'); box.style.display = 'block';
   el.querySelector('#ap-result-title').textContent = res.count+' Posts geplant';
   el.querySelector('#ap-result-body').innerHTML =
    res.posts.map(function(p){
     return '<div style="padding:10px 12px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center;gap:12px">'+
      '<div style="flex:1;min-width:0"><div class="text-sm" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis">'+H.esc(p.content)+'</div></div>'+
      '<div class="text-sm text-muted" style="flex-shrink:0">'+H.esc(p.scheduled_at?.substring(0,16)||'-')+'</div>'+
     '</div>';
    }).join('')+
    '<div class="text-sm text-muted mt-3" style="padding:0 12px">Die Posts erscheinen im <a href="/admin/community-calendar" data-link style="color:var(--primary)">Post-Kalender</a></div>';
   box.scrollIntoView({behavior:'smooth'});
  }
 };
},{auth:true, admin:true});

})();
