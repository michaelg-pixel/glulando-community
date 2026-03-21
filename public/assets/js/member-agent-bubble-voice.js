/**
 * glulando — Bubble Voice Input v1.1
 * v1.1: ba-recording CSS class fuer Mic-Animation
 */
const BubbleVoice = {
    recognition:null,isRecording:false,_final:'',silenceTimer:null,TIMEOUT:5000,

    toggle(){this.isRecording?this.finish():this.start()},

    start(){
        var SR=window.SpeechRecognition||window.webkitSpeechRecognition;
        if(!SR)return;
        this.recognition=new SR();
        this.recognition.lang='de-DE';this.recognition.continuous=true;this.recognition.interimResults=true;
        this._final='';
        var input=document.getElementById('ba-home-input')||document.getElementById('ba-feat-input');
        var mics=document.querySelectorAll('.ba-mic');
        this.recognition.onstart=function(){
            BubbleVoice.isRecording=true;
            mics.forEach(function(m){m.classList.add('ba-recording')});
            if(input)input.placeholder='Sprich... (5s Denkpause erlaubt)';
            BubbleAgent.setState('listening');
            BubbleVoice._resetTimer();
        };
        this.recognition.onresult=function(e){
            var interim='';
            for(var i=e.resultIndex;i<e.results.length;i++){
                var t=e.results[i][0].transcript;
                e.results[i].isFinal?(BubbleVoice._final+=t):(interim=t);
            }
            if(input)input.value=BubbleVoice._final+interim;
            BubbleVoice._resetTimer();
        };
        this.recognition.onerror=function(e){
            if(e.error==='no-speech'){BubbleVoice._resetTimer();return}
            if(e.error==='not-allowed')Toast?.error?.('Mikrofon-Zugriff verweigert');
            BubbleVoice.stop();
        };
        this.recognition.onend=function(){
            if(BubbleVoice.isRecording){try{BubbleVoice.recognition.start()}catch(_){BubbleVoice.finish()}}
        };
        try{this.recognition.start()}catch(_){Toast?.error?.('Mikrofon nicht verfuegbar')}
    },

    _resetTimer(){clearTimeout(this.silenceTimer);this.silenceTimer=setTimeout(function(){BubbleVoice.finish()},this.TIMEOUT)},

    finish(){
        clearTimeout(this.silenceTimer);
        var text=this._final?.trim();
        this.stop();
        if(text)BubbleAgent.send(text);
    },

    stop(){
        this.isRecording=false;clearTimeout(this.silenceTimer);
        try{this.recognition?.stop()}catch(_){}
        this.recognition=null;this._final='';
        document.querySelectorAll('.ba-mic').forEach(function(m){m.classList.remove('ba-recording')});
        var input=document.getElementById('ba-home-input')||document.getElementById('ba-feat-input');
        if(input){input.placeholder='Was soll ich tun?';input.value=''}
        if(BubbleAgent.state==='listening')BubbleAgent.setState('idle');
    }
};
