/**
 * admin-home-actions-strip v2.0
 * ---------------------------------------------------------------------------
 * ZWECK: Alte KI-Chat-Antworten auf /admin/home enthalten manchmal noch
 *        ##ACTIONS##[{...}]##ACTIONS## Bloecke (z.B. aus Session-History
 *        oder Streaming-Edge-Cases). Dieser Patch entfernt sie sauber
 *        aus dem Text, OHNE Chips zu rendern.
 *
 * WICHTIG:
 *   - Wirkt NUR auf /admin/home (Pfad-Scope)
 *   - Ueberschreibt window.parseAndRenderActions nur dort
 *   - Member-Bubble bleibt unberuehrt
 *
 * Ersetzt: v1.0 (Parser, der Chips rendern wollte und bei fehlerhaftem
 *          JSON den Rohtext im Chat stehen liess)
 * ---------------------------------------------------------------------------
 */
(function(){

function isAdminHome(){
    return location.pathname === '/admin/home';
}

function decodeEntities(s){
    return (s||'')
        .replace(/&quot;/g,'"')
        .replace(/&#34;/g,'"')
        .replace(/&#039;/g,"'")
        .replace(/&apos;/g,"'")
        .replace(/&amp;/g,'&')
        .replace(/&lt;/g,'<')
        .replace(/&gt;/g,'>')
        .replace(/&nbsp;/g,' ');
}

/**
 * Entfernt ##ACTIONS## Bloecke aus HTML/Text — inklusive aller
 * verirrten [{...}]-Arrays dahinter (auch wenn die KI mehrere
 * Arrays oder kein schliessendes ##ACTIONS## liefert).
 */
function stripActions(html){
    if(!html) return html;
    var s = html;

    // 1. Kompletten Tail ab erstem ##ACTIONS## entfernen
    s = s.replace(/##ACTIONS##[\s\S]*$/i, '');

    // 2. Falls KI nur "ACTIONS##" ohne fuehrende ## liefert
    s = s.replace(/\bACTIONS##[\s\S]*$/i, '');

    // 3. Verirrte <h1-6>ACTIONS</h1-6> Bloecke
    s = s.replace(/<h[1-6][^>]*>\s*ACTIONS\s*<\/h[1-6]>[\s\S]*$/i, '');

    // 4. Verirrte <p>[{...}]</p> am Ende (Actions ohne Marker)
    s = s.replace(/(<p[^>]*>\s*\[\s*\{[\s\S]*?\}\s*\]\s*<\/p>\s*)+$/i, '');

    // 5. Umschlossene Entitaeten: &quot;label&quot;...
    s = s.replace(/\[\s*\{\s*(?:&quot;|")label[\s\S]*$/i, '');

    // 6. Hanging ACTIONS## Label ohne alles dahinter
    s = s.replace(/\bACTIONS##\s*$/i, '');

    return s.trim();
}

/**
 * Globaler Renderer — wird von admin-home.js aufgerufen.
 * Auf /admin/home: nur strippen, nichts rendern.
 * Anderswo: falls existierende Impl vorhanden, delegieren (Member-Bubble!).
 */
var _origParse = typeof window.parseAndRenderActions === 'function'
    ? window.parseAndRenderActions : null;

window.parseAndRenderActions = function(html){
    if(!html) return html;
    if(isAdminHome()){
        return stripActions(html);
    }
    // Anderswo: nicht eingreifen
    if(_origParse) return _origParse(html);
    return html;
};

/**
 * Gleiches Prinzip fuer extractBubbleActions (wird im Streaming
 * und von anderen Bubble-Patches genutzt). Auf /admin/home: keine Chips.
 */
var _origExtract = typeof window.extractBubbleActions === 'function'
    ? window.extractBubbleActions : null;

window.extractBubbleActions = function(rawText){
    if(isAdminHome()){
        return { cleanText: stripActions(rawText || ''), chipsHtml: '' };
    }
    if(_origExtract) return _origExtract(rawText);
    return { cleanText: rawText || '', chipsHtml: '' };
};

/**
 * DOM-Cleaner: Falls eine ah-bub bereits mit Rohtext gerendert wurde
 * (z.B. aus Session-History beim Seitenaufruf), nachtraeglich saeubern.
 * Nur auf /admin/home, geringe Frequenz.
 */
function cleanRenderedBubbles(){
    if(!isAdminHome()) return;
    var bubs = document.querySelectorAll('#ah-msgs .ah-bub');
    for(var i=0; i<bubs.length; i++){
        var bub = bubs[i];
        if(bub.dataset.ahStripped === '1') continue;
        var raw = bub.innerHTML;
        if(raw.indexOf('ACTIONS') === -1) continue;
        var decoded = decodeEntities(raw);
        if(decoded.indexOf('ACTIONS') === -1) continue;
        var cleaned = stripActions(raw);
        if(cleaned !== raw){
            bub.innerHTML = cleaned;
            bub.dataset.ahStripped = '1';
        }
    }
}

// Sanfte Frequenz — reicht fuer Streaming-Nachzuegler
setInterval(cleanRenderedBubbles, 1200);
setTimeout(cleanRenderedBubbles, 300);

console.log('[admin-home-actions-strip] v2.0 geladen — Actions werden auf /admin/home entfernt');
})();
