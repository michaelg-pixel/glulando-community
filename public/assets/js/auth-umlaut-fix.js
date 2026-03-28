/**
 * auth-umlaut-fix.js — Korrigiert ASCII-Umlaut-Ersetzungen auf Auth-Seiten
 * Ersetzt "zurueck" → "zurück", "Kuerze" → "Kürze" etc.
 * 20260328-v001
 */
(function(){

const UMLAUT_MAP = [
  ['Willkommen zurueck', 'Willkommen zur\u00fcck'],
  ['Zuruecksetzen', 'Zur\u00fccksetzen'],
  ['zurueckgesetzt', 'zur\u00fcckgesetzt'],
  ['Zurueck zum Login', 'Zur\u00fcck zum Login'],
  ['erhaeltst du in Kuerze', 'erh\u00e4ltst du in K\u00fcrze'],
  ['Pruefe deinen Spam-Ordner', 'Pr\u00fcfe deinen Spam-Ordner'],
  ['versuche es erneut', 'versuche es erneut'],
  ['Ungueltiger Link', 'Ung\u00fcltiger Link'],
  ['ungueltig oder abgelaufen', 'ung\u00fcltig oder abgelaufen'],
  ['Neues Passwort waehlen', 'Neues Passwort w\u00e4hlen'],
  ['Passwort bestaetigen', 'Passwort best\u00e4tigen'],
  ['Passwort geaendert', 'Passwort ge\u00e4ndert'],
  ['erfolgreich zurueckgesetzt', 'erfolgreich zur\u00fcckgesetzt'],
  ['Passwoerter stimmen nicht ueberein', 'Passw\u00f6rter stimmen nicht \u00fcberein'],
  ['Zugriff nur fuer SuperAdmin', 'Zugriff nur f\u00fcr SuperAdmin'],
  ['Menue schliessen', 'Men\u00fc schlie\u00dfen'],
  ['Menue oeffnen', 'Men\u00fc \u00f6ffnen'],
  ['Nochmal eingeben', 'Nochmal eingeben'],
  ['Beitraege', 'Beitr\u00e4ge'],
  ['Letzte Aktivitaet', 'Letzte Aktivit\u00e4t'],
  ['persoenlicher', 'pers\u00f6nlicher'],
  ['Noch keine Beitraege', 'Noch keine Beitr\u00e4ge'],
  ['beschaeftigt', 'besch\u00e4ftigt'],
  ['Vertraege', 'Vertr\u00e4ge'],
  ['30-Tage Uebersicht', '30-Tage \u00dcbersicht'],
];

function fixUmlautsInElement(el) {
  if (!el) return;
  const walker = document.createTreeWalker(el, NodeFilter.SHOW_TEXT);
  const nodes = [];
  let node;
  while (node = walker.nextNode()) nodes.push(node);
  for (const n of nodes) {
    let t = n.nodeValue;
    let changed = false;
    for (const [from, to] of UMLAUT_MAP) {
      if (t.includes(from)) {
        t = t.split(from).join(to);
        changed = true;
      }
    }
    if (changed) n.nodeValue = t;
  }
  // Fix aria-labels und title-Attribute
  el.querySelectorAll('[aria-label],[title]').forEach(function(node) {
    ['aria-label', 'title'].forEach(function(attr) {
      let val = node.getAttribute(attr);
      if (!val) return;
      let changed = false;
      for (const [from, to] of UMLAUT_MAP) {
        if (val.includes(from)) {
          val = val.split(from).join(to);
          changed = true;
        }
      }
      if (changed) node.setAttribute(attr, val);
    });
  });
}

// MutationObserver auf #app — greift bei jedem Seitenwechsel
const obs = new MutationObserver(function(mutations) {
  for (const m of mutations) {
    if (m.type === 'childList' && m.addedNodes.length) {
      const app = document.getElementById('app');
      if (app) fixUmlautsInElement(app);
    }
  }
});

function startObserver() {
  const app = document.getElementById('app');
  if (app) {
    fixUmlautsInElement(app);
    obs.observe(app, { childList: true, subtree: true });
  }
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', startObserver);
} else {
  startObserver();
}

// Auch Layout.shell Umlaute fixen (Sidebar-Text)
if (typeof Layout !== 'undefined') {
  const origShell = Layout.shell;
  Layout.shell = function() {
    let html = origShell.call(this);
    for (const [from, to] of UMLAUT_MAP) {
      if (html.includes(from)) html = html.split(from).join(to);
    }
    return html;
  };
}

// Toast.error Umlaute fixen
if (typeof Toast !== 'undefined') {
  const origError = Toast.error.bind(Toast);
  const origSuccess = Toast.success.bind(Toast);
  Toast.error = function(msg) {
    for (const [from, to] of UMLAUT_MAP) {
      if (msg && msg.includes(from)) msg = msg.split(from).join(to);
    }
    origError(msg);
  };
  Toast.success = function(msg) {
    for (const [from, to] of UMLAUT_MAP) {
      if (msg && msg.includes(from)) msg = msg.split(from).join(to);
    }
    origSuccess(msg);
  };
}

})();
