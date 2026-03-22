/**
 * glulando — Bubble Command Executor v1.2
 * v1.2: + Chat loeschen Command (Text oder Button)
 * v1.1: Umlaut-Fix (HTML entities)
 * Erkennt und fuehrt Befehle direkt aus: Farbe, Name, Dark Mode, Chat loeschen
 */
(function(){
    if(typeof BubbleAgent==='undefined')return;

    var COLORS={
        rot:'#EF4444',red:'#EF4444',
        blau:'#3B82F6',blue:'#3B82F6',
        gruen:'#22C55E',green:'#22C55E',
        lila:'#8B5CF6',purple:'#8B5CF6',violett:'#8B5CF6',
        orange:'#F97316',
        gelb:'#EAB308',yellow:'#EAB308',
        pink:'#EC4899',rosa:'#EC4899',
        cyan:'#06B6D4',tuerkis:'#06B6D4',
        weiss:'#FFFFFF',white:'#FFFFFF',
        schwarz:'#111827',black:'#111827',
        gold:'#D4A017',
        indigo:'#6366F1',
        teal:'#14B8A6',
    };

    function extractHex(t){var m=t.match(/#([0-9a-fA-F]{6}|[0-9a-fA-F]{3})\b/);if(!m)return null;var h=m[0];if(h.length===4)h='#'+h[1]+h[1]+h[2]+h[2]+h[3]+h[3];return h}

    function detectColor(t){
        var hex=extractHex(t);if(hex)return hex;
        var lower=t.toLowerCase();
        for(var name in COLORS){if(lower.indexOf(name)!==-1)return COLORS[name]}
        return null;
    }

    function detectName(t){
        var patterns=[
            /(?:nenn|nenne)\s+(?:dich|die bubble)\s+(.+)/i,
            /(?:heiss|heisse)\s+(?:ab jetzt|jetzt)?\s*(.+)/i,
            /(?:bubble[- ]?name|coach[- ]?name|dein name)\s+(?:ist|soll|zu|auf|:)?\s*(.+)/i,
            /(?:aender|ander|change)\s+(?:den\s+)?(?:namen?|name)\s+(?:zu|auf|in|to)\s+(.+)/i,
        ];
        for(var i=0;i<patterns.length;i++){var m=t.match(patterns[i]);if(m&&m[1]){var n=m[1].trim().replace(/[.!?"']+$/,'');if(n.length>1&&n.length<50)return n}}
        return null;
    }

    function isColorCommand(t){
        var lower=t.toLowerCase();
        var triggers=['farbe','color','bubble farbe','chat farbe','design','theme'];
        return triggers.some(function(tr){return lower.indexOf(tr)!==-1})&&detectColor(t);
    }

    function isNameCommand(t){return !!detectName(t)}

    function isDarkModeCommand(t){
        var lower=t.toLowerCase();
        if(lower.indexOf('dark mode')!==-1||lower.indexOf('dunkel')!==-1||lower.indexOf('nachtmodus')!==-1)return'dark';
        if(lower.indexOf('light mode')!==-1||lower.indexOf('hell')!==-1||lower.indexOf('tagmodus')!==-1)return'light';
        return null;
    }

    function isClearChatCommand(t){
        var lower=t.toLowerCase().replace(/[?!.,]/g,'').trim();
        var patterns=[
            /chat\s*(loeschen|l[oö]schen|leeren|clearen|clear|reset|zur[uü]cksetzen)/,
            /verlauf\s*(loeschen|l[oö]schen|leeren|clearen|clear|reset)/,
            /(loesch|l[oö]sch)\s*(den\s+)?chat/,
            /(leer|clear)\s*(den\s+)?chat/,
            /clear\s*chat/,
            /reset\s*chat/,
            /chat\s*neu\s*starten/,
            /neuer?\s*chat/,
            /alles\s*(loeschen|l[oö]schen|leeren)/,
            /nachrichten\s*(loeschen|l[oö]schen|leeren)/,
            /gespra?e?ch\s*(loeschen|l[oö]schen|leeren|neu)/,
        ];
        return patterns.some(function(p){return p.test(lower)});
    }

    function applyColorLive(hex){
        var r=parseInt(hex.slice(1,3),16),g=parseInt(hex.slice(3,5),16),b=parseInt(hex.slice(5,7),16);
        document.documentElement.style.setProperty('--ba-accent',hex);
        document.querySelectorAll('.ba-wave').forEach(function(w){
            w.style.setProperty('--ba-wc',hex);
            w.style.setProperty('--ba-wg','rgba('+r+','+g+','+b+',0.25)');
        });
        document.querySelectorAll('.ba-inner').forEach(function(i){
            i.style.setProperty('--ba-ring',hex);
            i.style.setProperty('--ba-glow','rgba('+r+','+g+','+b+',0.4)');
        });
        document.querySelectorAll('.ba-chip').forEach(function(c){
            c.style.borderColor='rgba('+r+','+g+','+b+',0.3)';
        });
    }

    async function saveColor(hex){
        try{await API.patch('/admin/bubble/settings',{bubble_color:hex});return true}catch(_){return false}
    }
    async function saveName(name){
        try{await API.patch('/admin/bubble/settings',{coach_name:name});return true}catch(_){return false}
    }

    /** Chat loeschen: API + UI */
    async function executeClearChat(withMemory){
        try{
            await API.request('DELETE','/bubble/chat',{clear_memory:!!withMemory});
            var msgs=BubbleAgent._getMsgs();
            if(msgs)msgs.innerHTML='';
            var top=document.querySelector('.ba-home-top');
            if(top)top.classList.remove('ba-top-compact');
            return true;
        }catch(_){return false}
    }

    // Global verfuegbar fuer andere Scripts
    window.clearBubbleChat=executeClearChat;

    function showMsg(text){
        var msgs=BubbleAgent._getMsgs();if(!msgs)return;
        var div=document.createElement('div');
        div.className='ba-msg ba-msg-ai';
        div.innerHTML=text;
        msgs.appendChild(div);
        BubbleAgent._scrollToBottom(msgs);
    }

    function colorPreview(hex,name){
        return '<div style="display:flex;align-items:center;gap:10px;margin-top:6px">'+
            '<div style="width:32px;height:32px;border-radius:8px;background:'+hex+';border:2px solid rgba(255,255,255,0.15)"></div>'+
            '<span>'+H.esc(name||hex)+'</span></div>';
    }

    // Hook detectIntent
    var _origDetect=BubbleAgent.detectIntent.bind(BubbleAgent);
    BubbleAgent.detectIntent=function(text){
        if(!text)return null;
        var isAdmin=State.user?.role==='admin'||State.user?.role==='superadmin';
        // Chat loeschen (fuer alle Rollen)
        if(isClearChatCommand(text))return{type:'command',fn:'clearChat',data:{}};
        if(isAdmin&&isColorCommand(text)){var hex=detectColor(text);if(hex)return{type:'command',fn:'changeColor',data:{hex:hex}}}
        if(isAdmin&&isNameCommand(text)){var name=detectName(text);if(name)return{type:'command',fn:'changeName',data:{name:name}}}
        var dm=isDarkModeCommand(text);
        if(dm)return{type:'command',fn:'toggleDarkMode',data:{mode:dm}};
        return _origDetect(text);
    };

    // Hook send — command ausfuehren
    var _origSendCmd=BubbleAgent.send;
    BubbleAgent.send=async function(text){
        if(!text?.trim()||this._sending)return;
        var intent=this.detectIntent(text);
        if(intent&&intent.type==='command'){
            var msgs=this._getMsgs();
            var top=document.querySelector('.ba-home-top');
            if(top&&this.mode==='home')top.classList.add('ba-top-compact');
            if(msgs)msgs.innerHTML+='<div class="ba-msg ba-msg-user">'+H.esc(text)+'</div>';
            this._scrollToBottom(msgs);

            if(intent.fn==='clearChat'){
                showMsg('M&ouml;chtest du auch mein Ged&auml;chtnis l&ouml;schen?<div style="display:flex;gap:8px;margin-top:10px"><button class="ba-chip ba-clr-yes" style="background:rgba(239,68,68,.2);border-color:rgba(239,68,68,.5)">&#128293; Alles l&ouml;schen</button><button class="ba-chip ba-clr-no" style="background:rgba(59,130,246,.2);border-color:rgba(59,130,246,.5)">&#128172; Nur Chat</button></div>');
                // Bind buttons
                setTimeout(function(){
                    document.querySelector('.ba-clr-yes')?.addEventListener('click',async function(){
                        var ok=await executeClearChat(true);
                        showMsg(ok?'&#9989; Chat + Ged&auml;chtnis gel&ouml;scht!':'&#9888; Fehler beim L&ouml;schen');
                        BubbleAgent.setState(ok?'success':'idle');
                        if(ok)setTimeout(function(){BubbleAgent.setState('idle')},1500);
                    });
                    document.querySelector('.ba-clr-no')?.addEventListener('click',async function(){
                        var ok=await executeClearChat(false);
                        showMsg(ok?'&#9989; Chat gel&ouml;scht! Ged&auml;chtnis bleibt.':'&#9888; Fehler beim L&ouml;schen');
                        BubbleAgent.setState(ok?'success':'idle');
                        if(ok)setTimeout(function(){BubbleAgent.setState('idle')},1500);
                    });
                },50);
                return;
            }

            if(intent.fn==='changeColor'){
                var hex=intent.data.hex;
                applyColorLive(hex);
                var saved=await saveColor(hex);
                var cn=Object.keys(COLORS).find(function(k){return COLORS[k]===hex})||hex;
                showMsg((saved?'&#9989;':'&#9888;')+' Farbe ge&auml;ndert!'+colorPreview(hex,cn));
                BubbleAgent.setState('success');
                setTimeout(function(){BubbleAgent.setState('idle')},1500);
                return;
            }
            if(intent.fn==='changeName'){
                var nm=intent.data.name;
                var saved=await saveName(nm);
                if(saved){
                    BubbleAgent.coach.name=nm;
                    var sub=document.querySelector('.ba-sub');
                    if(sub)sub.innerHTML='Ich bin '+H.esc(nm)+'. Was m&ouml;chtest du tun?';
                    var pn=document.querySelector('.ba-panel-name');
                    if(pn)pn.textContent=nm;
                }
                showMsg((saved?'&#9989;':'&#9888;')+' Name ge&auml;ndert zu <strong>'+H.esc(nm)+'</strong>');
                BubbleAgent.setState('success');
                setTimeout(function(){BubbleAgent.setState('idle')},1500);
                return;
            }
            if(intent.fn==='toggleDarkMode'){
                var dark=intent.data.mode==='dark';
                document.body.classList.toggle('dark',dark);
                document.documentElement.classList.toggle('dark',dark);
                localStorage.setItem('gl_dark',dark?'1':'0');
                var tog=document.getElementById('ba-theme-toggle');
                if(tog)tog.textContent=dark?'\u2600':'\uD83C\uDF19';
                showMsg('&#9989; '+(dark?'Dark Mode':'Light Mode')+' aktiviert');
                BubbleAgent.setState('success');
                setTimeout(function(){BubbleAgent.setState('idle')},1000);
                return;
            }
        }
        return _origSendCmd.call(this,text);
    };
})();
