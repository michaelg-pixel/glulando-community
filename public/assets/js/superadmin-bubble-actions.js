/**
 * glulando — SuperAdmin Bubble Actions v1.0
 * SuperAdmin kann ueber die Bubble: Tenants anzeigen, Credits pruefen.
 */
(function(){
if(typeof IntentRouter==='undefined') return;

IntentRouter.register('superadmin_actions', 110,
    function(text, role){
        if(role !== 'superadmin') return null;
        var lower = text.toLowerCase().replace(/[?!.,]/g,'').trim();
        var hasShow = /\b(zeig|list|show|welche|alle)\b/.test(lower);
        var hasAdmin = /\b(admin|admins|kunde|kunden|tenant|tenants)\b/.test(lower);
        var hasCredit = /\b(credit|credits|guthaben|wenig)\b/.test(lower);
        var hasDeactivate = /\b(deaktiv|sperr|block|disable)\b/.test(lower);
        var hasWebapp = /\b(webapp|plattform|community)\b/.test(lower);

        if(hasShow && hasAdmin && hasCredit) return {type:'sa_action', fn:'lowCreditAdmins'};
        if(hasShow && hasAdmin) return {type:'sa_action', fn:'listAdmins'};
        if(hasDeactivate && (hasWebapp||hasAdmin)) return {type:'sa_action', fn:'deactivateHint'};
        return null;
    },
    async function(intent){
        var msgs = BubbleAgent._getMsgs();
        BubbleAgent.setState('thinking');

        if(intent.fn === 'listAdmins'){
            var res = await API.get('/superadmin/tenants?limit=10');
            BubbleAgent.setState('idle');
            if(!res?.tenants?.length){
                showSaMsg('Keine Tenants gefunden.');
                return true;
            }
            var html = '<div style="font-size:13px;margin-bottom:8px">Letzte 10 Admins:</div>';
            res.tenants.forEach(function(t){
                html += '<div style="padding:6px 0;border-bottom:1px solid rgba(255,255,255,.08);font-size:12px">';
                html += '<b>'+(t.admin_name||t.name||'?')+'</b> — '+(t.webapp_name||'?');
                html += ' <span style="opacity:.5">('+((t.member_count||0))+' Members)</span>';
                html += '</div>';
            });
            showSaMsg(html);
            return true;
        }

        if(intent.fn === 'lowCreditAdmins'){
            var res = await API.get('/superadmin/tenants?limit=50');
            BubbleAgent.setState('idle');
            var low = (res?.tenants||[]).filter(function(t){return(t.credits||0)<100;});
            if(!low.length){ showSaMsg('Alle Admins haben genug Credits.'); return true; }
            var html = '<div style="font-size:13px;margin-bottom:8px;color:#eab308">Admins mit wenig Credits (&lt;100):</div>';
            low.forEach(function(t){
                html += '<div style="padding:4px 0;font-size:12px">';
                html += (t.admin_name||'?')+' — <b style="color:#ef4444">'+(t.credits||0)+' Credits</b>';
                html += '</div>';
            });
            showSaMsg(html);
            return true;
        }

        if(intent.fn === 'deactivateHint'){
            BubbleAgent.setState('idle');
            showSaMsg('Um eine WebApp zu deaktivieren, geh zu <b>/superadmin/tenants</b> und klicke auf den Tenant.');
            return true;
        }

        BubbleAgent.setState('idle');
        return false;
    }
);

function showSaMsg(html){
    var msgs = BubbleAgent._getMsgs(); if(!msgs) return;
    var div = document.createElement('div');
    div.className = 'ba-msg ba-msg-ai';
    div.innerHTML = html;
    msgs.appendChild(div);
    BubbleAgent._scrollToBottom(msgs);
}

// SuperAdmin Capabilities inject
if(typeof BubbleAgent._getPageContent === 'function'){
    var _origPC2 = BubbleAgent._getPageContent;
    BubbleAgent._getPageContent = function(){
        var content = _origPC2.call(this);
        if(State.user?.role === 'superadmin'){
            content += '\n\nSUPERADMIN-FAEHIGKEITEN:\n';
            content += '- Alle Admins/Tenants auflisten\n';
            content += '- Admins mit wenig Credits finden\n';
            content += '- Plattform-Statistiken anzeigen\n';
        }
        return content;
    };
}

console.log('[SuperAdminActions] geladen');
})();
