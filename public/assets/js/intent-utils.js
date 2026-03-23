/**
 * glulando — Intent Utils v1.0
 * Shared Utilities fuer robuste Intent-Erkennung.
 *
 * Strategie: Normalize → Tokenize → Wortgruppen-Match
 * "lösche mir bitte den gesamten Chat" →
 *   norm: "loesche mir bitte den gesamten chat"
 *   tokens: ["loesche","mir","bitte","den","gesamten","chat"]
 *   matchAll([DELETE_VERBS, CHAT_WORDS]) → true (egal welche Fuellwoerter)
 */
(function(){

var IU = {
    /** Normalisiert Text: lowercase, Umlaute→Digraphen, Satzzeichen weg */
    norm: function(t){
        return (t||'').toLowerCase()
            .replace(/ü/g,'ue').replace(/ö/g,'oe').replace(/ä/g,'ae').replace(/ß/g,'ss')
            .replace(/[^a-z0-9\s]/g,'').replace(/\s+/g,' ').trim();
    },

    /** Tokenize */
    tok: function(t){ return this.norm(t).split(' ').filter(Boolean); },

    /** Prueft ob irgendein Token einen der Stems ENTHAELT (Substring-Match) */
    hasAny: function(tokens, stems){
        for(var i=0;i<stems.length;i++){
            for(var j=0;j<tokens.length;j++){
                if(tokens[j].indexOf(stems[i])!==-1) return true;
            }
        }
        return false;
    },

    /** ALLE Wortgruppen muessen matchen (AND) */
    matchAll: function(text, groups){
        var toks = this.tok(text);
        for(var i=0;i<groups.length;i++){
            if(!this.hasAny(toks, groups[i])) return false;
        }
        return true;
    },

    /** MINDESTENS EINE Wortgruppe matcht (OR) */
    matchAny: function(text, groups){
        var toks = this.tok(text);
        for(var i=0;i<groups.length;i++){
            if(this.hasAny(toks, groups[i])) return true;
        }
        return false;
    },

    /** Ist der Text eine Frage? (→ dann NICHT als Action/Navigation matchen) */
    isQ: function(text){
        var n = this.norm(text);
        if((text||'').trim().endsWith('?')) return true;
        return /^(warum|wieso|weshalb|wie |was |wer |wann|welche|wo |wozu|woher|erklaer|sag mir|kannst du|was bedeutet|was ist|was sind|was macht|was bringt|wie kommt|wie meinst|inwiefern)/.test(n);
    },

    /* ══ Gemeinsame Wortgruppen ══ */
    V_DELETE: ['loesch','losch','entfern','delete','remove','wegmach','beseitig','vernicht','wisch','kill'],
    V_CLEAR:  ['leere','clear','reset','zuruecksetz','resett','neustart','bereinig','aufraeum','sauber'],
    V_CREATE: ['erstell','anlegen','anleg','mach','bau','create','schreib','generier','produzier','poste','post ','veroef','publizier','send','setz ab','teil ','share'],
    V_SHOW:   ['oeffne','zeig','geh zu','navigier','go to','open','show','bring mich','wechsel zu','ich moechte','ich will','ich brauche'],

    O_CHAT:    ['chat','verlauf','konversation','unterhaltung','gespraech','nachrichten','history','messages','dialog','kommunikation'],
    O_ALL:     ['alles','alle','gesamt','komplett','saemtlich','vollstaendig','everything','all '],
    O_LAST:    ['letzte','vorige','vorherige','last','previous','eben','gerade','letzten'],
    O_POST:    ['beitrag','beitraeg','post','nachricht','ankuend','news','update','meldung','inhalt'],
    O_COMMENT: ['kommentar','comment','antwort'],
    O_PIN:     ['pin','anpinn','anhefte','fixier','oben halten','nach oben'],
    O_UNPIN:   ['unpin','entpin','abhefte','abpinn','nicht mehr oben'],
};

window.IU = IU;
})();
