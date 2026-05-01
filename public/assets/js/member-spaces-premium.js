/**
 * member-spaces-premium.js — Premium Spaces UI v1.2
 * v1.2: DS24 Checkout (statt Stripe) + Affiliate-Ref-Tracking via ?ref= URL-Param
 * v1.1: Stripe Checkout Redirect
 * v1.0: Badge, Teaser-Seite, Blurred Posts, Social Proof, Teaser-Text
 * Abhaengig von: member-spaces.js
 */
(function(){
const SVG_LOCK='<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>';
const SVG_CROWN='<svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><path d="M2.5 19h19v2h-19zM22 7l-5 5-5-7-5 7-5-5 2.5 12h15z"/></svg>';
const SVG_BACK='<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 18 9 12 15 6"/></svg>';
const SVG_CHECK='<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>';

function spaceThumb(s,sz){
    sz=sz||36;
    if(s.image_url) return `<img src="${H.esc(s.image_url)}" style="width:${sz}px;height:${sz}px;border-radius:8px;object-fit:cover;flex-shrink:0;">`;
    return `<div style="flex-shrink:0;width:${sz}px;height:${sz}px;border-radius:8px;background:${H.esc(s.color||'#6366F1')}18;display:flex;align-items:center;justify-content:center;font-size:${Math.round(sz*0.5)}px;">${H.esc(s.icon||'\u{1F4AC}')}</div>`;
}
function miniAv(url,name,sz){
    sz=sz||22;
    if(url) return `<img src="${H.esc(url)}" style="width:${sz}px;height:${sz}px;border-radius:50%;object-fit:cover;border:2px solid var(--bg);margin-left:-6px;" title="${H.esc(name||'')}">`;
    return `<div class="avatar" style="width:${sz}px;height:${sz}px;font-size:${sz*.4}px;border:2px solid var(--bg);margin-left:-6px;" title="${H.esc(name||'')}">${(name||'?')[0].toUpperCase()}</div>`;
}
function priceLabel(s){
    if(s.access_type==='paid'){
        const iv={monthly:'/ Monat',yearly:'/ Jahr',once:'einmalig'};
        return `${parseFloat(s.price_eur).toFixed(2).replace('.',',')} \u20AC ${iv[s.price_interval]||''}`;
    }
    if(s.access_type==='credits') return `${s.credit_cost} Credits${s.credit_interval==='monthly'?' / Monat':''}`;
    if(s.access_type==='drip') return `Ab Tag ${s.drip_days}`;
    if(s.access_type==='invite') return 'Nur mit Einladung';
    return '';
}

// v1.2: Ref aus URL oder LocalStorage holen (fuer Affiliate-Tracking)
function getRefId(){
    try {
        const url = new URL(location.href);
        const ref = (url.searchParams.get('ref') || '').trim();
        if (ref) {
            try { localStorage.setItem('gl_aff_ref', ref); } catch(e){}
            return ref;
        }
        return (localStorage.getItem('gl_aff_ref') || '').trim();
    } catch(e) { return ''; }
}

// ═══ Checkout-Success Detection ═══
function checkCheckoutSuccess(){
    const url = new URL(location.href);
    if(url.searchParams.get('checkout')==='success'){
        setTimeout(()=>Toast.success('Zahlung erfolgreich! Willkommen im Space.'),500);
        url.searchParams.delete('checkout');
        history.replaceState(null,'',url.pathname);
        try { localStorage.removeItem('gl_aff_ref'); } catch(e){}
    } else if(url.searchParams.get('checkout')==='cancelled'){
        setTimeout(()=>Toast.info('Zahlung abgebrochen.'),500);
        url.searchParams.delete('checkout');
        history.replaceState(null,'',url.pathname);
    }
}

// ═══ Override: Space-Liste mit Premium-Features ═══
window.PageSpaces = async function(_,el){
    Layout.setTitle('Spaces');
    el.innerHTML='<div class="skeleton" style="height:200px"></div>';
    const data = await API.get('/spaces');
    const spaces = data?.spaces||[];
    if(!spaces.length){el.innerHTML='<div class="empty-state" style="padding:60px 20px;"><div style="font-size:48px;margin-bottom:12px;">\u{1F4AC}</div><h3>Noch keine Kan\u00E4le</h3></div>';return;}
    const open=spaces.filter(s=>s.has_access||s.access_type==='free');
    const locked=spaces.filter(s=>!s.has_access&&s.access_type!=='free');
    el.innerHTML=`<h1 class="page-title" style="margin-bottom:4px;">Spaces</h1>
        <p class="text-muted text-sm" style="margin-bottom:20px;">Themenkan\u00E4le deiner Community</p>
        <div id="sp-channels">${renderOpenList(open)}${locked.length?`<div style="margin:20px 0 10px;display:flex;align-items:center;gap:8px;"><span style="color:#F59E0B;">${SVG_CROWN}</span><span class="text-sm" style="font-weight:700;text-transform:uppercase;letter-spacing:.5px;color:#F59E0B;">Premium Spaces</span></div>${renderLockedList(locked)}`:''}</div>`;
    el.querySelectorAll('.ch-row[data-locked="0"]').forEach(r=>{r.onclick=()=>Router.navigate('/spaces/'+r.dataset.id);});
    el.querySelectorAll('.ch-row[data-locked="1"]').forEach(r=>{r.onclick=()=>Router.navigate('/spaces/'+r.dataset.id+'/preview');});
    checkCheckoutSuccess();
};

function renderOpenList(list){
    return list.map(s=>`<div class="ch-row" data-id="${s.id}" data-locked="0" style="display:flex;align-items:center;gap:12px;padding:10px 14px;border-radius:8px;cursor:pointer;transition:background .15s;margin-bottom:2px;">
        ${spaceThumb(s,36)}
        <div style="flex:1;min-width:0;"><div style="display:flex;align-items:center;gap:6px;">
            <span style="font-weight:${s.post_count>0?'700':'500'};font-size:14px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${H.esc(s.name)}</span>
        </div>${s.description?`<div class="text-sm text-muted" style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;margin-top:1px;">${H.truncate(s.description,50)}</div>`:''}</div>
        <div class="text-sm text-muted" style="flex-shrink:0;text-align:right;"><div>${s.member_count||0} Mitgl.</div><div>${s.post_count||0} Posts</div></div>
    </div>`).join('');
}

function renderLockedList(list){
    return list.map(s=>{
        const pMembers=(s.preview_members||[]).slice(0,4);
        const socialRing=pMembers.map(m=>miniAv(m.avatar_url,m.first_name,20)).join('');
        const activity=s.recent_posts>0?`<span class="text-sm" style="color:#10B981;">\u{1F525} ${s.recent_posts} neu</span>`:'';
        return `<div class="ch-row sp-premium-row" data-id="${s.id}" data-locked="1" style="display:flex;align-items:center;gap:12px;padding:12px 14px;border-radius:12px;cursor:pointer;transition:all .2s;margin-bottom:6px;border:1.5px solid #F59E0B40;background:linear-gradient(135deg,#FEF9C320,#FDE68A10);">
        ${spaceThumb(s,40)}
        <div style="flex:1;min-width:0;">
            <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                <span style="font-weight:700;font-size:14px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${H.esc(s.name)}</span>
                <span style="display:inline-flex;align-items:center;gap:3px;background:linear-gradient(135deg,#F59E0B,#D97706);color:#fff;font-size:10px;font-weight:700;padding:2px 7px;border-radius:10px;">${SVG_LOCK} Premium</span>
            </div>
            <div class="text-sm text-muted" style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;margin-top:2px;">${H.esc(s.teaser_text||s.description||'')}</div>
            <div style="display:flex;align-items:center;gap:8px;margin-top:4px;flex-wrap:wrap;">
                ${socialRing?`<div style="display:flex;align-items:center;padding-left:6px;">${socialRing}<span class="text-sm text-muted" style="margin-left:8px;">${s.member_count||0} Mitgl.</span></div>`:`<span class="text-sm text-muted">${s.member_count||0} Mitgl.</span>`}
                ${activity}
            </div>
        </div>
        <div style="flex-shrink:0;text-align:right;"><div class="text-sm" style="font-weight:700;color:#D97706;">${priceLabel(s)}</div></div>
    </div>`}).join('');
}

// ═══ Teaser / Preview Seite ═══
window.PageSpacePreview = async function(params,el){
    const sid=params.id;
    el.innerHTML='<div class="skeleton" style="height:400px"></div>';
    const data=await API.get(`/spaces/${sid}/preview`);
    if(!data||!data.space){el.innerHTML='<div class="empty-state"><h3>Space nicht gefunden</h3></div>';return;}
    const sp=data.space, posts=data.preview_posts||[], members=data.members||[];
    Layout.setTitle(sp.name);
    const benefits=(sp.teaser_benefits||[]);
    const memberRing=members.slice(0,6).map(m=>miniAv(m.avatar_url,m.first_name||m.name,28)).join('');
    const isSub=sp.price_interval==='monthly'||sp.price_interval==='yearly';
    const ctaText=sp.access_type==='paid'?(isSub?'Jetzt abonnieren':'Jetzt kaufen'):'Jetzt freischalten';
    const blurredPosts=posts.map(p=>`<div style="position:relative;padding:12px;border-radius:8px;border:1px solid var(--border);margin-bottom:8px;overflow:hidden;">
        <div style="filter:blur(5px);pointer-events:none;user-select:none;">
            <div style="display:flex;align-items:center;gap:8px;margin-bottom:6px;">
                ${miniAv(p.author_avatar,p.author_name,28)}
                <span style="font-weight:600;font-size:13px;">${H.esc(p.author_name||'Member')}</span>
                <span class="text-sm text-muted">\u00B7 ${H.ago(p.created_at)}</span>
            </div>
            <div style="font-size:14px;line-height:1.5;">${H.esc(p.content_preview||'')}...</div>
        </div>
    </div>`).join('');

    el.innerHTML=`
        <div style="margin-bottom:16px;">
            <a href="/spaces" data-link style="display:inline-flex;align-items:center;gap:4px;color:var(--text-muted);font-size:14px;margin-bottom:12px;">${SVG_BACK} Zur\u00FCck</a>
            ${sp.image_url?`<div style="width:100%;height:140px;border-radius:12px;overflow:hidden;margin-bottom:14px;"><img src="${H.esc(sp.image_url)}" style="width:100%;height:100%;object-fit:cover;"></div>`:''}
            <div style="display:flex;align-items:center;gap:10px;margin-bottom:6px;">
                ${spaceThumb(sp,44)}
                <div>
                    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                        <h2 style="margin:0;font-size:20px;">${H.esc(sp.name)}</h2>
                        <span style="display:inline-flex;align-items:center;gap:3px;background:linear-gradient(135deg,#F59E0B,#D97706);color:#fff;font-size:11px;font-weight:700;padding:3px 10px;border-radius:12px;">${SVG_CROWN} Premium</span>
                    </div>
                    <div class="text-sm text-muted">${sp.post_count||0} Posts \u00B7 ${sp.member_count||0} Mitglieder${sp.recent_posts>0?` \u00B7 <span style="color:#10B981;">${sp.recent_posts} neu diese Woche</span>`:''}</div>
                </div>
            </div>
        </div>
        <div class="card mb-4" style="border:1.5px solid #F59E0B40;background:linear-gradient(135deg,#FEF9C310,#FDE68A08);">
            <div class="card-body" style="padding:16px;">
                <p style="font-size:14px;line-height:1.6;margin:0 0 12px;">${H.esc(sp.teaser_text||sp.description||'Exklusiver Zugang zu Premium-Inhalten.')}</p>
                ${benefits.length?`<div style="margin-bottom:14px;">${benefits.map(b=>`<div style="display:flex;align-items:flex-start;gap:8px;margin-bottom:6px;"><span style="color:#10B981;flex-shrink:0;margin-top:2px;">${SVG_CHECK}</span><span style="font-size:14px;">${H.esc(b)}</span></div>`).join('')}</div>`:''}
                ${memberRing?`<div style="display:flex;align-items:center;margin-bottom:14px;padding-left:6px;">${memberRing}${parseInt(sp.member_count)>6?`<span class="text-sm text-muted" style="margin-left:8px;">+${sp.member_count-6} weitere</span>`:''}</div>`:''}
                <div style="display:flex;align-items:center;justify-content:space-between;padding-top:12px;border-top:1px solid var(--border);flex-wrap:wrap;gap:8px;">
                    <div><div style="font-size:20px;font-weight:800;color:#D97706;">${priceLabel(sp)}</div>${isSub?'<div class="text-sm text-muted">Jederzeit k\u00FCndbar</div>':''}</div>
                    <button class="btn btn-primary" id="sp-preview-cta" style="background:linear-gradient(135deg,#F59E0B,#D97706);border:none;font-weight:700;padding:10px 24px;border-radius:10px;">${ctaText}</button>
                </div>
            </div>
        </div>
        ${posts.length?`<div style="margin-bottom:16px;"><div class="text-sm" style="font-weight:600;margin-bottom:8px;color:var(--text-muted);">Vorschau</div><div style="position:relative;">${blurredPosts}<div style="position:absolute;bottom:0;left:0;right:0;height:60px;background:linear-gradient(transparent,var(--bg));pointer-events:none;"></div></div></div>`:''}`;

    document.getElementById('sp-preview-cta')?.addEventListener('click', async function(){
        const btn=this;
        if(sp.access_type==='paid'){
            btn.disabled=true; btn.textContent='Wird geladen...';
            try {
                const ref = getRefId();
                const body = ref ? { ref } : {};
                const r=await API.post('/spaces/'+sid+'/checkout', body);
                if(r?.checkout_url){ window.location.href=r.checkout_url; }
                else { Toast.error(r?.message||'Checkout nicht verf\u00FCgbar'); btn.disabled=false; btn.textContent=ctaText; }
            } catch(e){ Toast.error(e?.message||'Fehler beim Checkout'); btn.disabled=false; btn.textContent=ctaText; }
        } else if(sp.access_type==='credits'){
            if(!confirm('Dieser Space kostet '+sp.credit_cost+' Credits. Beitreten?')) return;
            const r=await API.post('/spaces/'+sid+'/join');
            if(r){Toast.success('Willkommen!');Router.navigate('/spaces/'+sid);}
        } else if(sp.access_type==='invite'){
            const code=prompt('Einladungscode:');
            if(code){const r=await API.post('/spaces/'+sid+'/join',{invite_code:code});if(r){Toast.success('Willkommen!');Router.navigate('/spaces/'+sid);}}
        } else if(sp.access_type==='drip'){
            Toast.info('Wird nach '+sp.drip_days+' Tagen freigeschaltet.');
        }
    });
    checkCheckoutSuccess();
};

// ═══ CSS ═══
if(!document.getElementById('sp-premium-css')){
    const st=document.createElement('style');st.id='sp-premium-css';
    st.textContent=`.sp-premium-row:hover{border-color:#F59E0B80!important;background:linear-gradient(135deg,#FEF9C340,#FDE68A20)!important;transform:translateY(-1px);box-shadow:0 4px 12px rgba(245,158,11,.12);}`;
    document.head.appendChild(st);
}

Router.add('/spaces/:id/preview', window.PageSpacePreview, {auth:true});
})();
