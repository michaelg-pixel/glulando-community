/**
 * glulando — Bubble Voice Input v2.0
 * v2.0: KEIN continuous mode — single-shot + auto-send nach Stille
 *       Behebt Duplikation auf Mobile (Chrome Android)
 */
const BubbleVoice = {
    recognition:null,isRecording:false,_final:'',_interim:'',
    silenceTimer:null,TIMEOUT:3000,_stopping:false,

    toggle(){this.isRecording?this.finish():this.start()},

    _getInput(){return document.getElementById('ba-home-input')||document.getElementById('ba-feat-input')},

    start(){
        var SR=window.SpeechRecognition||window.webkitSpeechRecognition;
        if(!SR){Toast?.error?.('Spracherkennung nicht verfuegbar');return}
        if(this.recognition){try{this.recognition.abort()}catch(_){}}

        this.recognition=new SR();
        this.recognition.lang='de-DE';
        this.recognition.continuous=false;
        this.recognition.interimResults=true;
        this.recognition.maxAlternatives=1;
        this._final='';this._interim='';this._stopping=false;

        var input=this._getInput();
        var mics=document.querySelectorAll('.ba-mic');
        var self=this;

        this.recognition.onstart=function(){
            self.isRecording=true;
            mics.forEach(function(m){m.classList.add('ba-recording')});
            if(input)input.placeholder='Sprich jetzt...';
            BubbleAgent.setState('listening');
        };

        this.recognition.onresult=function(e){
            // Nur das letzte Result nehmen
            var last=e.results[e.results.length-1];
            var text=last[0].transcript||'';

            if(last.isFinal){
                // Final-Result: an _final anhaengen
                if(self._final.length>0)self._final+=' ';
                self._final+=text.trim();
                self._interim='';
            } else {
                self._interim=text;
            }

            if(input)input.value=(self._final+(self._interim?' '+self._interim:'')).trim();

            // Timer: nach 3s Stille auto-senden
            clearTimeout(self.silenceTimer);
            self.silenceTimer=setTimeout(function(){self.finish()},self.TIMEOUT);
        };

        this.recognition.onerror=function(e){
            if(e.error==='no-speech'||e.error==='aborted')return;
            if(e.error==='not-allowed')Toast?.error?.('Mikrofon-Zugriff verweigert');
            self.stop();
        };

        // Single-shot: onend feuert nach jedem Satz
        // -> Wenn noch Recording, neue Session starten (fuer naechsten Satz)
        this.recognition.onend=function(){
            if(!self.isRecording||self._stopping)return;
            // Warte kurz, dann neue Session (falls User weiterspricht)
            setTimeout(function(){
                if(!self.isRecording||self._stopping)return;
                try{
                    self.recognition.start();
                }catch(_){
                    // Wenn Start fehlschlaegt, mit aktuellem Text abschliessen
                    self.finish();
                }
            },200);
        };

        try{this.recognition.start()}catch(_){Toast?.error?.('Mikrofon nicht verfuegbar')}
    },

    finish(){
        clearTimeout(this.silenceTimer);
        this._stopping=true;
        var text=(this._final+' '+this._interim).trim();
        this.stop();
        if(text)BubbleAgent.send(text);
    },

    stop(){
        this.isRecording=false;this._stopping=true;
        clearTimeout(this.silenceTimer);
        try{this.recognition?.abort()}catch(_){}
        this.recognition=null;
        this._final='';this._interim='';
        document.querySelectorAll('.ba-mic').forEach(function(m){m.classList.remove('ba-recording')});
        var input=this._getInput();
        if(input){input.placeholder='Was soll ich tun?';input.value=''}
        if(BubbleAgent.state==='listening')BubbleAgent.setState('idle');
    }
};
