/**
 * bubble-learning-path-card.js v1.0
 * Rendert Lernpfad-Vorschl\u00e4ge als interaktive Cards direkt im AI-Chat.
 *
 * Erkennt [LEARNING_PATH:id] Tags in Agent-Antworten und
 * rendert sie als visuelle Preview-Cards mit Thumbnails + Kaufbutton.
 */
(function(){
'use strict';
if(typeof API==='undefined')return;

/* CSS */
var sty=document.createElement('style');
sty.textContent=`
.lp-chat-card{background:var(--bg-card,#fff);border:1px solid var(--border);border-radius:12px;padding:14px;margin:8px 0;max-width:320px}
.lp-chat-card-title{font-size:14px;font-weight:700;margin-bottom:6px}
.lp-chat-card-desc{font-size:12px;color:var(--text-muted);margin-bottom:10px;line-height:1.4}
.lp-chat-thumbs{display:flex;gap:4px;margin-bottom:10px;overflow:hidden;border-radius:8px}
.lp-chat-thumbs img{width:33.3%;height:56px;object-fit:cover;background:#f3f4f6}
.lp-chat-card-footer{display:flex;align-items:center;justify-content:space-between}
.lp-chat-card-price{font-size:15px;font-weight:800;color:var(--primary)}
.lp-chat-card-vids{font-size:11px;color:var(--text-muted)}
.lp-chat-btn{padding:8px 16px;background:var(--primary);color:#fff;border:0;border-radius:8px;font-size:12px;font-weight:600;cursor:pointer}
.lp-chat-btn:disabled{opacity:.5}
`;
document.head.appendChild(sty);

/**
 * Ersetzt [LEARNING_PATH:id] Marker in Chat-Nachrichten durch Cards
 */
function processLpMarkers(){
    var msgs=document.querySelectorAll('.gl-msg-agent:not([data-lp-processed]),.bubble-message--agent:not([data-lp-processed]),.chat-msg-agent:not([data-lp-processed])');
    msgs.forEach(function(msg){
        var text=msg.innerHTML;
        var match=text.match(/\[LEARNING_PATH:(\d+)\]/);
        if(!match)return;
        msg.setAttribute('data-lp-processed','1');
        var pathId=match[1];
        // Marker entfernen
        msg.innerHTML=text.replace(match[0],'');
        // Card laden und einf\u00fcgen
        loadPathCard(pathId,msg);
    });
}

async function loadPathCard(pathId,container){
    var data=await API.get('/learning-paths/'+pathId);
    if(!data||!data.path)return;

    var p=data.path,videos=data.videos||[];
    var price=p.price_cents>0?(p.price_cents/100).toFixed(2).replace('.',',')+' \u20ac':'Kostenlos';
    var thumbs=videos.slice(0,3).map(function(v){
        return v.thumbnail_url?'<img src="'+H.esc(v.thumbnail_url)+'" alt="'+H.esc(v.title)+'">':'<div style="width:33.3%;height:56px;background:linear-gradient(135deg,#667eea,#764ba2);display:flex;align-items:center;justify-content:center;color:#fff;font-size:18px">\ud83c\udfac</div>';
    }).join('');

    var card=document.createElement('div');
    card.className='lp-chat-card';
    card.innerHTML=`
        <div class="lp-chat-card-title">\ud83c\udfaf ${H.esc(p.title)}</div>
        ${p.description?'<div class="lp-chat-card-desc">'+H.esc(p.description)+'</div>':''}
        ${thumbs?'<div class="lp-chat-thumbs">'+thumbs+'</div>':''}
        <div class="lp-chat-card-vids">${p.video_count} Videos aus verschiedenen Kursen</div>
        <div class="lp-chat-card-footer">
            <span class="lp-chat-card-price">${price}</span>
            ${p.status==='proposed'?'<button class="lp-chat-btn" data-path-id="'+pathId+'">Freischalten</button>':'<button class="lp-chat-btn" onclick="Router.navigate(\'/learning-path/'+pathId+'\')">\u25b6 Starten</button>'}
        </div>`;
    container.appendChild(card);

    // Kauf-Button
    var btn=card.querySelector('[data-path-id]');
    if(btn){
        btn.addEventListener('click',async function(){
            btn.disabled=true;
            btn.textContent='\u23f3...';
            var res=await API.post('/learning-paths/'+pathId+'/purchase');
            if(res&&res.purchased){
                Toast.success('Lernpfad freigeschaltet! \ud83c\udf89');
                btn.textContent='\u2705 Freigeschaltet';
                btn.onclick=function(){Router.navigate('/learning-path/'+pathId);};
            } else if(res&&res.requires_payment){
                Toast.info('Weiterleitung zur Zahlung...');
                btn.disabled=false;
                btn.textContent='Freischalten';
            } else {
                Toast.error('Fehler.');
                btn.disabled=false;
                btn.textContent='Freischalten';
            }
        });
    }
}

/* MutationObserver f\u00fcr dynamische Chat-Nachrichten */
var _obs=new MutationObserver(function(){processLpMarkers();});
function startObserving(){
    var targets=document.querySelectorAll('.gl-messages,.bubble-messages,.chat-messages,#glMessages');
    targets.forEach(function(t){
        if(t.dataset.lpObs)return;
        t.dataset.lpObs='1';
        _obs.observe(t,{childList:true,subtree:true});
    });
}

// Poll f\u00fcr Chat-Container
setInterval(function(){
    startObserving();
    processLpMarkers();
},1500);

})();
