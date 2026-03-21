/**
 * glulando — Bubble Command Executor v1.0
 * Erkennt und fuehrt Befehle direkt aus: Farbe, Name, Dark Mode, Navigation
 * Kein Chat-API-Call noetig — sofortige Ausfuehrung
 */
(function(){
    if(typeof BubbleAgent==='undefined')return;

    // Farb-Map: Wort -> Hex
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

    // Hex aus Text extrahieren (#abc123)
    function extractHex(t){var m=t.match(/#([0-9a-fA-F]{6}|[0-9a-fA-F]{3})\b/);if(!m)return null;var h=m[0];if(h.length===4)h='#'+h[1]+h[1]+h[2]+h[2]+h[3]+h[3];return h}

    // Farbe aus Text erkennen
    function detectColor(t){
        var hex=extractHex(t);if(hex)return hex;
        var lower=t.toLowerCase();
        for(var name in COLORS){if(lower.indexOf(name)!==-1)return COLORS[name]}
        return null;
    }

    // Name aus "nenn dich X" / "heiss X" / "name X" extrahieren
    function detectName(t){
        var lower=t.toLowerCase();
        var patterns=[
            /(?:nenn|nenne)\s+(?:dich|die bubble)\s+(.+)/i,
            /(?:heiss|heisse)\s+(?:ab jetzt|jetzt)?\s*(.+)/i,
            /(?:bubble[- ]?name|coach[- ]?name|dein name)\s+(?:ist|soll|zu|auf|:)?\s*(.+)/i,
            /(?:aender|ander|change)\s+(?:den\s+)?(?:namen?|name)\s+(?:zu|auf|in|to)\s+(.+)/i,
        ];
        for(var i=0;i<patterns.length;i++){var m=t.match(patterns[i]);if(m&&m[1]){var n=m[1].trim().replace(/[.!?"']+$/,'');if(n.length>1&&n.length<50)return n}}
        return null;
    }

    // Ist es ein Farb-Kommando?
    function isColorCommand(t){
        var lower=t.toLowerCase();
        var triggers=['farbe','color','bubble farbe','chat farbe','design','theme'];
        return triggers.some(function(tr){return lower.indexOf(tr)!==-1})&&detectColor(t);
    }

    // Ist es ein Name-Kommando?
    function isNameCommand(t){return !!detectName(t)}

    // Ist es ein Dark/Light Mode Kommando?
    function isDarkModeCommand(t){
        var lower=t.toLowerCase();
        if(lower.indexOf('dark mode')!==-1||lower.indexOf('dunkel')!==-1||lower.indexOf('nachtmodus')!==-1)return'dark';
        if(lower.indexOf('light mode')!==-1||lower.indexOf('hell')!==-1||lower.indexOf('tagmodus')!==-1)return'light';
        return null;
    }

    // Farbe live anwenden (CSS Custom Properties)
    function applyColorLive(hex){
        var r=parseInt(hex.slice(1,3),16),g=parseInt(hex.slice(3,5),16),b=parseInt(hex.slice(5,7),16);
        document.documentElement.style.setProperty('--ba-accent',hex);
        // Bubble-Wellen updaten
        document.querySelectorAll('.ba-wave').forEach(function(w){
            w.style.setProperty('--ba-wc',hex);
            w.style.setProperty('--ba-wg','rgba('+r+','+g+','+b+',0.25)');
        });
        document.querySelectorAll('.ba-inner').forEach(function(i){
            i.style.setProperty('--ba-ring',hex);
            i.style.setProperty('--ba-glow','rgba('+r+','+g+','+b+',0.4)');
        });
        // Chips updaten
        document.querySelectorAll('.ba-chip').forEach(function(c){
            c.style.borderColor='rgba('+r+','+g+','+b+',0.3)';
        });
    }

    // API: Farbe speichern
    async function saveColor(hex){
        try{await API.patch('/admin/bubble/settings',{bubble_color:hex});return true}catch(_){return false}
    }

    // API: Name speichern
    async function saveName(name){
        try{await API.patch('/admin/bubble/settings',{coach_name:name});return true}catch(_){return false}
    }

    // Nachricht im Chat anzeigen
    function showMsg(text,type){
        var msgs=BubbleAgent._getMsgs();if(!msgs)return;
        var div=document.createElement('div');
        div.className='ba-msg ba-msg-'+(type||'ai');
        div.innerHTML=text;
        msgs.appendChild(div);
        BubbleAgent._scrollToBottom(msgs);
    }

    // Farb-Preview Box
    function showColorPreview(hex,name){
        return '<div style="display:flex;align-items:center;gap:10px;margin-top:6px">'+
            '<div style="width:32px;height:32px;border-radius:8px;background:'+hex+';border:2px solid rgba(255,255,255,0.15)"></div>'+
            '<span>'+H.esc(name||hex)+'</span></div>';
    }

    // Hook: detectIntent erweitern
    var _origDetect=BubbleAgent.detectIntent.bind(BubbleAgent);
    BubbleAgent.detectIntent=function(text){
        if(!text)return null;
        var isAdmin=State.user?.role==='admin'||State.user?.role==='superadmin';

        // Farbe aendern (nur Admin)
        if(isAdmin&&isColorCommand(text)){
            var hex=detectColor(text);
            if(hex)return{type:'command',fn:'changeColor',data:{hex:hex,text:text}};
        }

        // Name aendern (nur Admin)
        if(isAdmin&&isNameCommand(text)){
            var name=detectName(text);
            if(name)return{type:'command',fn:'changeName',data:{name:name}};
        }

        // Dark/Light Mode (alle)
        var dm=isDarkModeCommand(text);
        if(dm)return{type:'command',fn:'toggleDarkMode',data:{mode:dm}};

        return _origDetect(text);
    };

    // Hook: send() — command-Typ ausfuehren
    var _origSend=BubbleAgent.send;
    BubbleAgent.send=async function(text){
        if(!text?.trim()||this._sending)return;
        var intent=this.detectIntent(text);
        if(intent&&intent.type==='command'){
            var msgs=this._getMsgs();
            var top=document.querySelector('.ba-home-top');
            if(top&&this.mode==='home')top.classList.add('ba-top-compact');
            if(msgs)msgs.innerHTML+='<div class="ba-msg ba-msg-user">'+H.esc(text)+'</div>';
            this._scrollToBottom(msgs);

            if(intent.fn==='changeColor'){
                var hex=intent.data.hex;
                applyColorLive(hex);
                var saved=await saveColor(hex);
                var colorName=Object.keys(COLORS).find(function(k){return COLORS[k]===hex})||hex;
                showMsg((saved?'&#9989;':'&#9888;')+' Farbe geaendert!'+showColorPreview(hex,colorName));
                BubbleAgent.setState('success');
                setTimeout(function(){BubbleAgent.setState('idle')},1500);
                return;
            }

            if(intent.fn==='changeName'){
                var name=intent.data.name;
                var saved=await saveName(name);
                if(saved){
                    BubbleAgent.coach.name=name;
                    var greet=document.querySelector('.ba-greet');
                    var sub=document.querySelector('.ba-sub');
                    if(sub)sub.textContent='Ich bin '+name+'. Was moechtest du tun?';
                    var pname=document.querySelector('.ba-panel-name');
                    if(pname)pname.textContent=name;
                }
                showMsg((saved?'&#9989;':'&#9888;')+' Name geaendert zu <strong>'+H.esc(name)+'</strong>');
                BubbleAgent.setState('success');
                setTimeout(function(){BubbleAgent.setState('idle')},1500);
                return;
            }

            if(intent.fn==='toggleDarkMode'){
                var dark=intent.data.mode==='dark';
                document.body.classList.toggle('dark',dark);
                document.documentElement.classList.toggle('dark',dark);
                localStorage.setItem('gl_dark',dark?'1':'0');
                var toggle=document.getElementById('ba-theme-toggle');
                if(toggle)toggle.textContent=dark?'\u2600':'\uD83C\uDF19';
                showMsg('&#9989; '+(dark?'Dark Mode':'Light Mode')+' aktiviert');
                BubbleAgent.setState('success');
                setTimeout(function(){BubbleAgent.setState('idle')},1000);
                return;
            }
        }
        return _origSend.call(this,text);
    };
})();
