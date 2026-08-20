/**
 * admin-community-calendar-campaign-patch.js v1.5 (20.08.2026)
 *
 * Button "🚀 Kampagne" auf /admin/community-calendar. Modal:
 *   - ZIEL waehlen: Videokurs ODER Affiliate-Produkt (v1.5)
 *   - Bogen-Typ (Launch 7 / Mehrwert 6 / Schnell 5)
 *   - Startdatum, Uhrzeit, Abstand in Tagen
 *   - Countdown-Dauer (Stunden) -> Button wird nach Ablauf deaktiviert
 *   - Begrenzte Plaetze (nur Kurs) / Gutschein-Code (nur Kurs)
 *   - "Vorschau" (dry_run) / "Kampagne planen"
 *
 * v1.5: + AFFILIATE-PRODUKTE als Kampagnen-Ziel.
 *       GET  /admin/community-autopost/campaign/products
 *       POST /admin/community-autopost/campaign-product
 *       Im Produkt-Modus entfallen Gutschein-Code (fremdes Produkt) und
 *       Platzbegrenzung (kein Kauf-Zaehler). Der CTA laeuft ueber den
 *       getrackten Affiliate-Redirect, Verkaufs-Posts bekommen automatisch
 *       die Provisions-Offenlegung.
 * v1.4: + Gutschein-Code. v1.3: Entwurfs-Kurse. v1.2: Countdown + Plaetze.
 *
 * Nicht-destruktiv. Mobil optimiert, gl-cmp-Prefix.
 */
(function(){
'use strict';
var _last='',_injected=false,_courses=[],_products=[];

function isPage(){return location.pathname==='/admin/community-calendar';}

function injectStyle(){
 if(document.getElementById('gl-cmp-style'))return;
 var st=document.createElement('style');st.id='gl-cmp-style';
 st.textContent=
 '.gl-cmp-overlay{position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:1000;display:flex;align-items:center;justify-content:center;padding:16px;backdrop-filter:blur(4px)}'+
 '.gl-cmp-box{max-width:540px;width:100%;max-height:92dvh;overflow-y:auto;background:var(--bg-card,#fff);border-radius:16px;box-shadow:0 20px 60px rgba(0,0,0,.25)}'+
 '.gl-cmp-head{padding:18px 22px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center}'+
 '.gl-cmp-head h3{margin:0;font-size:18px;font-weight:700}'+
 '.gl-cmp-body{padding:18px 22px}'+
 '.gl-cmp-row{display:flex;gap:10px;flex-wrap:wrap;margin-top:12px}'+
 '.gl-cmp-row>div{flex:1;min-width:130px}'+
 '.gl-cmp-body label{font-size:12px;color:var(--text-muted);display:block;margin-bottom:4px}'+
 '.gl-cmp-post{border:1px solid var(--border);border-radius:12px;padding:12px 14px;margin-top:10px;background:var(--bg-hover,#fafafa)}'+
 '.gl-cmp-post .b{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.03em;color:var(--primary);margin-bottom:6px;display:flex;justify-content:space-between}'+
 '.gl-cmp-post .t{white-space:pre-wrap;line-height:1.55;font-size:13px}'+
 '.gl-cmp-sell{border-color:rgba(34,197,94,.4);background:rgba(34,197,94,.06)}'+
 '.gl-cmp-img{margin-top:8px;font-size:11px;color:#0369a1;background:rgba(14,165,233,.1);border-radius:6px;padding:4px 8px;display:inline-block}'+
 '.gl-cmp-scar{margin-top:8px;font-size:11px;color:#b45309;background:rgba(245,158,11,.12);border-radius:6px;padding:4px 8px;display:inline-block}'+
 '.gl-cmp-code{margin-top:8px;font-size:11px;color:#166534;background:rgba(34,197,94,.14);border-radius:6px;padding:4px 8px;display:inline-block;font-weight:600}'+
 '.gl-cmp-cd{margin-top:8px;font-size:11px;color:#dc2626;font-weight:600}'+
 '.gl-cmp-live{margin-top:12px;font-size:12px;color:#5b21b6;background:rgba(139,92,246,.12);border-radius:8px;padding:8px 10px;line-height:1.5}'+
 '.gl-cmp-cta{margin-top:10px;display:block;text-align:center;background:linear-gradient(135deg,#f97316,#ef4444);color:#fff;font-weight:700;font-size:13px;padding:10px;border-radius:10px;text-decoration:none}'+
 '.gl-cmp-cta small{display:block;font-weight:400;font-size:10px;opacity:.85;margin-top:2px;word-break:break-all}'+
 '.gl-cmp-foot{display:flex;justify-content:flex-end;gap:8px;flex-wrap:wrap;margin-top:18px}'+
 '@media(max-width:768px){.gl-cmp-overlay{align-items:flex-end;padding:0}.gl-cmp-box{max-width:100%;border-radius:16px 16px 0 0;max-height:95dvh}.gl-cmp-foot .btn{flex:1;justify-content:center}}';
 document.head.appendChild(st);
}

function fmtDate(d){return d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0')+'-'+String(d.getDate()).padStart(2,'0');}
function fmtDT(s){return String(s||'').replace('T',' ').slice(0,16);}

var BEATS={hook:'Hook / Pain',value:'Mehrwert',story:'Story',objection:'Einwand',proof:'Social Proof',offer:'Angebot',lastcall:'Last Call'};

function openModal(){
 injectStyle();
 var tomorrow=new Date();tomorrow.setDate(tomorrow.getDate()+1);
 var ov=document.createElement('div');ov.className='gl-cmp-overlay';
 ov.innerHTML=
 '<div class="gl-cmp-box">'+
  '<div class="gl-cmp-head"><h3>🚀 Kampagne planen</h3>'+
   '<button class="btn btn-ghost btn-sm" id="gl-cmp-x" style="width:32px;height:32px;padding:0;border-radius:50%;font-size:18px">✕</button></div>'+
  '<div class="gl-cmp-body">'+
   '<p class="text-sm text-muted" style="margin:0 0 4px">Die KI erstellt eine verkaufsstarke Post-Serie — von der Neugier bis zum Verkauf.</p>'+
   '<div class="gl-cmp-row"><div>'+
     '<label>Ziel der Kampagne</label>'+
     '<select class="form-input" id="gl-cmp-target">'+
       '<option value="course">🎓 Eigener Videokurs</option>'+
       '<option value="product">🤝 Affiliate-Produkt</option>'+
     '</select>'+
   '</div></div>'+
   '<div class="gl-cmp-row" id="gl-cmp-wrap-course"><div>'+
     '<label>Videokurs</label>'+
     '<select class="form-input" id="gl-cmp-course"><option value="">Lade Kurse…</option></select>'+
     '<div class="text-sm text-muted" id="gl-cmp-course-hint" style="margin-top:5px;font-size:11px"></div>'+
   '</div></div>'+
   '<div class="gl-cmp-row" id="gl-cmp-wrap-product" style="display:none"><div>'+
     '<label>Affiliate-Produkt</label>'+
     '<select class="form-input" id="gl-cmp-product"><option value="">Lade Produkte…</option></select>'+
     '<div class="text-sm text-muted" id="gl-cmp-product-hint" style="margin-top:5px;font-size:11px"></div>'+
   '</div></div>'+
   '<div class="gl-cmp-row"><div>'+
     '<label>Kampagnen-Typ</label>'+
     '<select class="form-input" id="gl-cmp-arc">'+
       '<option value="launch">Launch (7 Posts, kompletter Bogen)</option>'+
       '<option value="value">Mehrwert-fokus (6 Posts)</option>'+
       '<option value="fast">Schnell (5 Posts)</option>'+
     '</select>'+
   '</div></div>'+
   '<div class="gl-cmp-row">'+
     '<div><label>Startdatum</label><input type="date" class="form-input" id="gl-cmp-start" value="'+fmtDate(tomorrow)+'"></div>'+
     '<div><label>Uhrzeit</label><input type="time" class="form-input" id="gl-cmp-time" value="09:00"></div>'+
     '<div><label>Abstand (Tage)</label><input type="number" class="form-input" id="gl-cmp-int" value="1" min="1" max="7"></div>'+
   '</div>'+
   '<div class="gl-cmp-row">'+
     '<div><label>⏱️ Countdown-Dauer (Std., 0=aus)</label><input type="number" class="form-input" id="gl-cmp-cd" value="48" min="0" max="720" placeholder="z.B. 48"></div>'+
     '<div id="gl-cmp-slots-wrap"><label>🪑 Begrenzte Plätze (0=aus)</label><input type="number" class="form-input" id="gl-cmp-slots" value="0" min="0" max="100000" placeholder="z.B. 20"></div>'+
   '</div>'+
   '<div class="text-sm text-muted" id="gl-cmp-cd-hint" style="margin-top:6px;font-size:11px">Der CTA-Button der Verkaufs-Posts wird nach Ablauf des Countdowns automatisch deaktiviert. Plätze erscheinen als Verknappungs-Hinweis.</div>'+
   '<div class="gl-cmp-row" id="gl-cmp-row-coupon">'+
     '<div><label>🎟️ Gutschein-Code (optional)</label><input type="text" class="form-input" id="gl-cmp-coupon" maxlength="20" autocapitalize="characters" autocomplete="off" spellcheck="false" placeholder="z.B. LAUNCH20" style="text-transform:uppercase"></div>'+
     '<div><label>Rabatt-Text (optional)</label><input type="text" class="form-input" id="gl-cmp-coupon-label" maxlength="40" placeholder="z.B. 20 % Rabatt"></div>'+
   '</div>'+
   '<div class="text-sm text-muted" id="gl-cmp-coupon-hint" style="margin-top:6px;font-size:11px">Wichtig: Den Code vorher bei <strong>Digistore24 → Gutscheine</strong> anlegen (gleiche Gültigkeit wie der Countdown). Er wird dann im Checkout vorausgefüllt und unter Angebot + Last Call eingeblendet.</div>'+
   '<div class="gl-cmp-row"><div>'+
     '<label>Tonalität (optional)</label>'+
     '<input type="text" class="form-input" id="gl-cmp-tone" placeholder="z.B. locker, motivierend, ehrlich">'+
   '</div></div>'+
   '<div id="gl-cmp-preview"></div>'+
   '<div class="gl-cmp-foot">'+
     '<button class="btn btn-ghost btn-sm" id="gl-cmp-prev">👁️ Vorschau</button>'+
     '<button class="btn btn-primary btn-sm" id="gl-cmp-plan">📅 Kampagne planen</button>'+
   '</div>'+
  '</div>'+
 '</div>';
 document.body.appendChild(ov);

 var close=function(){ov.remove();};
 ov.querySelector('#gl-cmp-x').onclick=close;
 ov.addEventListener('click',function(e){if(e.target===ov)close();});

 function mode(){return ov.querySelector('#gl-cmp-target').value;}
 function isProduct(){return mode()==='product';}

 function selectedCourse(){
  var v=ov.querySelector('#gl-cmp-course').value;
  return _courses.find(function(x){return String(x.id)===String(v);});
 }
 function selectedProduct(){
  var v=ov.querySelector('#gl-cmp-product').value;
  return _products.find(function(x){return String(x.id)===String(v);});
 }

 // v1.4: Code normalisieren (Uppercase, nur A-Z 0-9 _ -), damit Backend + DS24 matchen.
 var couponEl=ov.querySelector('#gl-cmp-coupon');
 couponEl.oninput=function(){
  var v=this.value.toUpperCase().replace(/[^A-Z0-9_-]/g,'');
  if(v!==this.value)this.value=v;
  updateCouponHint();
 };

 function updateCouponHint(){
  var hint=ov.querySelector('#gl-cmp-coupon-hint');
  var code=couponEl.value.trim();
  if(!code){
   hint.innerHTML='Wichtig: Den Code vorher bei <strong>Digistore24 → Gutscheine</strong> anlegen (gleiche Gültigkeit wie der Countdown). Er wird dann im Checkout vorausgefüllt und unter Angebot + Last Call eingeblendet.';
   return;
  }
  if(code.length<3){hint.innerHTML='⚠️ Der Code braucht mindestens 3 Zeichen — sonst wird er ignoriert.';return;}
  var c=selectedCourse();
  hint.innerHTML=(c&&c.has_checkout)
   ? '✅ Code <strong>'+H.esc(code)+'</strong> wird im Digistore24-Checkout <strong>vorausgefüllt</strong> und steht im Post. Muss bei DS24 existieren.'
   : '⚠️ Kein DS24-Produkt beim Kurs — der Code steht nur im Post-Text, wird aber nicht vorausgefüllt.';
 }

 function updateCourseHint(){
  var hint=ov.querySelector('#gl-cmp-course-hint');
  var c=selectedCourse();
  if(!c){hint.textContent='';return;}
  var parts=[];
  if(c.is_draft){
   parts.push('📝 <strong>Entwurf</strong> — der Kurs bleibt unsichtbar und geht automatisch kurz vor dem Angebots-Post live.');
  }
  parts.push(c.has_checkout
   ? '🛒 CTA führt <strong>direkt zum Digistore24-Checkout</strong> (schnellster Kaufweg).'
   : '🔗 CTA führt zur <strong>Kursseite</strong>. Tipp: DS24-Produkt-ID beim Kurs für Direkt-Checkout.');
  parts.push(c.has_thumb
   ? '🖼️ Kurs-Bild wird auf die Verkaufs-Posts gesetzt.'
   : '🖼️ Kein Kurs-Bild hinterlegt — Verkaufs-Posts bleiben ohne Bild.');
  hint.innerHTML=parts.join('<br>');
 }

 function updateProductHint(){
  var hint=ov.querySelector('#gl-cmp-product-hint');
  var p=selectedProduct();
  if(!p){hint.textContent='';return;}
  var parts=['🔗 CTA läuft über den <strong>getrackten Affiliate-Link</strong> (Klicks landen in der Statistik).'];
  parts.push(p.has_thumb?'🖼️ Produkt-Bild wird auf die Verkaufs-Posts gesetzt.':'🖼️ Kein Produkt-Bild hinterlegt — Posts bleiben ohne Bild.');
  parts.push(p.has_price
   ? '💶 Preis laut Katalog: '+H.esc(String(p.price_eur))+' €.'
   : '💶 Kein Preis hinterlegt — die KI nennt keinen Preis (kein „kostenlos“-Versprechen).');
  parts.push('📢 Verkaufs-Posts bekommen automatisch die <strong>Provisions-Kennzeichnung</strong>.');
  if(p.expired)parts.push('⚠️ Produkt-Gültigkeit ist abgelaufen — bitte im Katalog prüfen.');
  hint.innerHTML=parts.join('<br>');
 }

 function applyMode(){
  var prod=isProduct();
  ov.querySelector('#gl-cmp-wrap-course').style.display=prod?'none':'';
  ov.querySelector('#gl-cmp-wrap-product').style.display=prod?'':'none';
  ov.querySelector('#gl-cmp-row-coupon').style.display=prod?'none':'';
  ov.querySelector('#gl-cmp-coupon-hint').style.display=prod?'none':'';
  ov.querySelector('#gl-cmp-slots-wrap').style.display=prod?'none':'';
  ov.querySelector('#gl-cmp-cd-hint').innerHTML=prod
   ? 'Der CTA-Button wird nach Ablauf des Countdowns automatisch deaktiviert. Gutschein und Plätze gibt es nur bei eigenen Kursen.'
   : 'Der CTA-Button der Verkaufs-Posts wird nach Ablauf des Countdowns automatisch deaktiviert. Plätze erscheinen als Verknappungs-Hinweis.';
  if(prod)loadProducts();
 }

 var _prodFetching=false;
 function renderProducts(){
  var sel=ov.querySelector('#gl-cmp-product');
  if(!_products.length){sel.innerHTML='<option value="">Keine Affiliate-Produkte gefunden</option>';return;}
  sel.innerHTML=_products.map(function(p){
   return '<option value="'+p.id+'">'+H.esc(p.name||('Produkt #'+p.id))+'</option>';
  }).join('');
  updateProductHint();
 }

 function loadProducts(){
  if(_products.length){renderProducts();return;}
  if(_prodFetching)return;
  _prodFetching=true;
  API.get('/admin/community-autopost/campaign/products').then(function(r){
   _prodFetching=false;
   _products=(r&&r.products)||[];
   renderProducts();
  }).catch(function(){
   _prodFetching=false;
   ov.querySelector('#gl-cmp-product').innerHTML='<option value="">Fehler beim Laden</option>';
  });
 }

 // Kurse laden
 API.get('/admin/community-autopost/campaign/courses').then(function(r){
  var sel=ov.querySelector('#gl-cmp-course');
  _courses=(r&&r.courses)||[];
  if(!_courses.length){sel.innerHTML='<option value="">Keine Kurse gefunden</option>';return;}
  sel.innerHTML=_courses.map(function(c){
   var t=(c.title||('Kurs #'+c.id))+(c.is_draft?'  📝 Entwurf':'');
   return '<option value="'+c.id+'">'+H.esc(t)+'</option>';
  }).join('');
  updateCourseHint();updateCouponHint();
 }).catch(function(){
  ov.querySelector('#gl-cmp-course').innerHTML='<option value="">Fehler beim Laden</option>';
 });

 ov.querySelector('#gl-cmp-course').onchange=function(){updateCourseHint();updateCouponHint();};
 ov.querySelector('#gl-cmp-product').onchange=updateProductHint;
 ov.querySelector('#gl-cmp-target').onchange=function(){ov.querySelector('#gl-cmp-preview').innerHTML='';applyMode();};

 function payload(dry){
  var base={
   arc:ov.querySelector('#gl-cmp-arc').value,
   start_date:ov.querySelector('#gl-cmp-start').value,
   daily_time:ov.querySelector('#gl-cmp-time').value,
   interval_days:parseInt(ov.querySelector('#gl-cmp-int').value)||1,
   countdown_hours:parseInt(ov.querySelector('#gl-cmp-cd').value)||0,
   tone:ov.querySelector('#gl-cmp-tone').value.trim(),
   dry_run:!!dry
  };
  if(isProduct()){
   base.product_id=parseInt(ov.querySelector('#gl-cmp-product').value)||0;
  }else{
   base.course_id=parseInt(ov.querySelector('#gl-cmp-course').value)||0;
   base.limit_slots=parseInt(ov.querySelector('#gl-cmp-slots').value)||0;
   base.coupon_code=couponEl.value.trim();
   base.coupon_label=ov.querySelector('#gl-cmp-coupon-label').value.trim();
  }
  return base;
 }

 function endpoint(){return isProduct()?'/admin/community-autopost/campaign-product':'/admin/community-autopost/campaign';}

 function validate(pl){
  if(isProduct()){
   if(!pl.product_id){Toast.error('Bitte ein Affiliate-Produkt wählen');return false;}
   return true;
  }
  if(!pl.course_id){Toast.error('Bitte einen Kurs wählen');return false;}
  if(pl.coupon_code&&pl.coupon_code.length<3){Toast.error('Gutschein-Code braucht mindestens 3 Zeichen');return false;}
  return true;
 }

 function renderPreview(posts,publishAt){
  var box=ov.querySelector('#gl-cmp-preview');
  var live=publishAt
   ? '<div class="gl-cmp-live">📝 Der Kurs ist ein <strong>Entwurf</strong> und geht automatisch am <strong>'+H.esc(fmtDT(publishAt))+'</strong> Uhr live — kurz bevor der Angebots-Post erscheint.</div>'
   : '';
  box.innerHTML='<div class="text-sm" style="margin-top:14px;font-weight:600">📋 '+posts.length+' Posts:</div>'+live+
   posts.map(function(p){
    var label=BEATS[p.beat]||p.beat||'Post';
    var d=fmtDT(p.scheduled_at);
    var extra='';
    if(p.image_url){extra+='<div class="gl-cmp-img">🖼️ Bild wird angehängt</div>';}
    if(p.scarcity_text){extra+='<div class="gl-cmp-scar">⏳ '+H.esc(p.scarcity_text)+'</div>';}
    if(p.coupon_code){
     extra+='<div class="gl-cmp-code">🎟️ Code '+H.esc(p.coupon_code)+
      (p.coupon_prefilled?' · im Checkout vorausgefüllt':' · nur im Text')+'</div>';
    }
    if(p.countdown_until){extra+='<div class="gl-cmp-cd">🔥 Countdown bis '+H.esc(fmtDT(p.countdown_until))+' — Button wird danach deaktiviert</div>';}
    if(p.cta_url){
     var badge=p.cta_checkout?'Direkt zum Checkout':(isProduct()?'Getrackter Affiliate-Link':'Zur Kursseite');
     extra+='<a class="gl-cmp-cta" href="'+H.esc(p.cta_url)+'" target="_blank" rel="noopener">'+
      H.esc(p.cta_text||'Jetzt sichern')+'<small>'+badge+' → '+H.esc(p.cta_url)+'</small></a>';
    }
    return '<div class="gl-cmp-post'+(p.is_sell?' gl-cmp-sell':'')+'">'+
     '<div class="b"><span>'+label+(p.is_sell?' · 🛒 Verkauf':'')+'</span><span style="color:var(--text-muted);font-weight:400">'+H.esc(d)+'</span></div>'+
     '<div class="t">'+H.esc(p.content)+'</div>'+extra+'</div>';
   }).join('');
  box.scrollIntoView({behavior:'smooth',block:'nearest'});
 }

 ov.querySelector('#gl-cmp-prev').onclick=async function(){
  var pl=payload(true);
  if(!validate(pl))return;
  var btn=this;btn.disabled=true;btn.innerHTML='⏳ KI schreibt…';
  try{
   var r=await API.post(endpoint(),pl);
   if(r&&r.posts&&r.posts.length){renderPreview(r.posts,r.course_publish_at);Toast.success('Vorschau bereit');}
   else Toast.error((r&&r.message)||'Keine Vorschau erhalten');
  }catch(e){Toast.error(e&&e.message?e.message:'KI-Fehler');}
  btn.disabled=false;btn.innerHTML='👁️ Vorschau';
 };

 ov.querySelector('#gl-cmp-plan').onclick=async function(){
  var pl=payload(false);
  if(!validate(pl))return;
  var btn=this;btn.disabled=true;btn.innerHTML='⏳ Plane…';
  try{
   var r=await API.post(endpoint(),pl);
   if(r&&r.count){
    Toast.success('✅ '+r.count+' Posts geplant!');
    if(r.course_publish_at){
     setTimeout(function(){Toast.success('📝 Kurs geht am '+fmtDT(r.course_publish_at)+' Uhr live');},600);
    }
    close();
    if(window.Router&&Router.navigate){Router.navigate('/admin/community-calendar');}
   }else Toast.error((r&&r.message)||'Konnte nicht planen');
  }catch(e){Toast.error(e&&e.message?e.message:'Fehler beim Planen');}
  btn.disabled=false;btn.innerHTML='📅 Kampagne planen';
 };

 applyMode();
}

function inject(){
 if(!isPage()||_injected)return;
 var btns=document.querySelector('.cal-header-btns');
 if(!btns)return;
 if(document.getElementById('gl-cmp-btn')){_injected=true;return;}
 var b=document.createElement('button');
 b.className='btn btn-ghost btn-sm';b.id='gl-cmp-btn';
 b.innerHTML='🚀 Kampagne';
 b.style.cssText='border-radius:8px;background:linear-gradient(135deg,rgba(139,92,246,.12),rgba(59,130,246,.12));font-weight:600';
 b.onclick=openModal;
 var newPost=btns.querySelector('#cal-new-post');
 if(newPost)btns.insertBefore(b,newPost);else btns.appendChild(b);
 _injected=true;
}

setInterval(function(){
 if(location.pathname!==_last){_last=location.pathname;_injected=false;}
 if(isPage()&&!_injected){setTimeout(inject,250);}
},400);
})();
