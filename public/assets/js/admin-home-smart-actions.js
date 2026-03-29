/**
 * admin-home-smart-actions.js v2.1
 * Jeder KI-Chat Action-Button auf /admin/home = enriched KI-Followup (Credits).
 * Laedt echte Dashboard-Daten und gibt sie als Kontext an die KI.
 * Keine Auto-Navigation — der User entscheidet selbst.
 * Capture-Phase Handler — faengt BEIDE Chip-Klassen ab.
 * Laedt NACH admin-home-actions-fix.js + bubble-actions-global.js
 */
(function(){

/* ── Dashboard-Daten laden fuer KI-Kontext ── */
async function loadContext(){
    var ctx = {};
    try {
        var d = await API.get('/admin/dashboard');
        if(d){
            var m = d.members || {}, c = d.credits || {};
            ctx.members = 'Members gesamt: '+(m.total||0)+', heute neu: '+(m.new_today||0)+
                ', aktiv (7d): '+(m.active_7d||0)+', heute online: '+(m.active_today||0);
            ctx.credits = 'Credits: '+(c.balance||0)+', verbraucht (30d): '+(c.usage_30d||0);
            ctx.revenue = 'Umsatz (30d): '+((c.usage_30d||0)*0.09).toFixed(2)+'\u20AC';
        }
    } catch(_){}
    try {
        var posts = await API.get('/admin/bubble/actions/posts?limit=3');
        if(posts?.posts?.length){
            ctx.posts = 'Letzte Posts: ' + posts.posts.map(function(p,i){
                return (i+1)+'. "'+(p.preview||'').substring(0,30)+'..." ('+
                    (p.likes||0)+' Likes, '+(p.comments||0)+' Kommentare)';
            }).join('; ');
        }
    } catch(_){}
    return ctx;
}

function buildPrompt(label, ctx){
    var parts = ['Der Admin hat auf den Button "'+label+'" geklickt.'];
    parts.push('ECHTE PLATTFORM-DATEN:');
    if(ctx.members) parts.push('- '+ctx.members);
    if(ctx.credits) parts.push('- '+ctx.credits);
    if(ctx.revenue) parts.push('- '+ctx.revenue);
    if(ctx.posts) parts.push('- '+ctx.posts);
    parts.push('');
    parts.push('Antworte konkret und datenbasiert auf "'+label+'". '+
        'Nutze die echten Zahlen. Keine generischen Tipps. '+
        'Wenn eine Aktion sinnvoll ist, schlage sie mit konkreten Schritten vor.');
    return parts.join('\n');
}

/* ── Enriched Message senden ── */
var _busy = false;
async function sendEnriched(label){
    if(_busy) return;
    _busy = true;
    var msgs = document.getElementById('ah-msgs');
    if(!msgs){ _busy = false; return; }

    /* User-Bubble */
    var uDiv = document.createElement('div');
    uDiv.className = 'ah-msg ah-msg-u';
    uDiv.innerHTML = '<div class="ah-bub">' + H.esc(label) + '</div>';
    msgs.appendChild(uDiv);

    /* Typing */
    var typDiv = document.createElement('div');
    typDiv.className = 'ah-msg ah-msg-ai';
    typDiv.id = 'ah-smart-typ';
    typDiv.innerHTML = '<div class="ah-dot"></div><div class="ah-bub">' +
        '<span class="ah-typing"><span></span><span></span><span></span></span></div>';
    msgs.appendChild(typDiv);
    msgs.scrollTop = msgs.scrollHeight;

    var ctx = await loadContext();
    var prompt = buildPrompt(label, ctx);

    try {
        var res = await API.post('/bubble/message', {
            message: prompt,
            context: {
                type: 'admin_analysis',
                page: '/admin/home',
                page_title: label,
                page_content: prompt
            }
        });
        document.getElementById('ah-smart-typ')?.remove();
        if(res?.message){
            var html = typeof renderMarkdown === 'function'
                ? renderMarkdown(res.message) : H.esc(res.message);
            if(typeof window.parseAndRenderActions === 'function'){
                html = window.parseAndRenderActions(html);
            }
            var d = document.createElement('div');
            d.className = 'ah-msg ah-msg-ai';
            d.innerHTML = '<div class="ah-dot"></div><div class="ah-bub">' + html + '</div>';
            msgs.appendChild(d);
            if(res.credits?.used > 0){
                var ce = document.createElement('div');
                ce.className = 'ba-credit-cost';
                ce.innerHTML = '-' + res.credits.used + ' &#128142;';
                d.querySelector('.ah-bub')?.appendChild(ce);
            }
        }
    } catch(e){
        document.getElementById('ah-smart-typ')?.remove();
        if(e?.status === 402){
            msgs.innerHTML += '<div class="ah-msg ah-msg-ai"><div class="ah-dot"></div>' +
                '<div class="ah-bub">&#9888; Nicht genug Credits. ' +
                '<a href="#" onclick="Router.navigate(\'/admin/credits\');return false;">Aufladen</a></div></div>';
        } else {
            msgs.innerHTML += '<div class="ah-msg ah-msg-ai"><div class="ah-dot"></div>' +
                '<div class="ah-bub" style="opacity:.5">Fehler bei der Analyse.</div></div>';
        }
    }
    msgs.scrollTop = msgs.scrollHeight;
    _busy = false;
}

/* ── Capture-Phase Click Handler — MUSS vor allen anderen feuern ── */
document.addEventListener('click', function(e){
    if(location.pathname !== '/admin/home') return;

    /* Beide Chip-Klassen abfangen */
    var chip = e.target.closest('.ba-action-chip, .ah-action-chip');
    if(!chip) return;

    /* Nur innerhalb des KI-Chat-Bereichs */
    var inChat = chip.closest('#ah-msgs, .ah-bub, .ah-msg');
    if(!inChat) return;

    var action = chip.dataset.action || 'followup';
    var target = chip.dataset.target || '';
    var label = chip.textContent?.trim() || target;

    /* Navigate-Actions durchlassen → route-guard handelt das */
    if(action === 'navigate') return;

    /* ALLES andere: enriched KI-Call */
    e.stopImmediatePropagation();
    e.preventDefault();
    sendEnriched(label);
}, true); /* capture: true — laeuft VOR bubble-phase handlers */

console.log('[SmartActions] v2.1 — enriched KI-Followups aktiv');
})();
