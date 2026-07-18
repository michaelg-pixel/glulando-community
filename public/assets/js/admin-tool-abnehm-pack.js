/**
 * admin-tool-abnehm-pack.js v1.0
 * Fuegt der /admin/tools Seite einen Button hinzu, der 14 Abnehm-Tools
 * sequenziell ueber den echten KI-Generator (/admin/tools/generate) erstellt.
 * category=abnehmen -> erscheinen automatisch im Tool-Space "tools-abnehmen".
 * Keto & Ballaststoffe sind als eigene Tools enthalten.
 *
 * Additiv: patcht AdminToolGenerator.render (kein Eingriff in Basisdatei).
 */
(function () {
'use strict';

var PROMPTS = [
  { p: 'Erstelle einen Kalorienbedarf-Rechner. Eingaben: Geschlecht, Alter, Groesse (cm), Gewicht (kg), Aktivitaetslevel (1-5), Ziel (abnehmen/halten/zunehmen). Berechne BMR nach Mifflin-St-Jeor und TDEE. Zeige empfohlene Tageskalorien inkl. Defizit und geschaetzte Abnehmrate pro Woche mit Farbskala.' },
  { p: 'Erstelle einen Makronaehrstoff-Rechner. Eingabe: Tageskalorien und Ziel (abnehmen/muskelaufbau/ausgewogen). Berechne Protein, Kohlenhydrate und Fett in Gramm und zeige die Verteilung als farbige Balken mit Prozentangaben.' },
  { p: 'Erstelle einen Gewichts-Tracker mit Speicherung (localStorage). Nutzer traegt Datum und Gewicht ein. Zeige den Verlauf als Liniendiagramm auf einem Canvas, die Differenz zum Startgewicht und den Trend der letzten 7 Eintraege.' },
  { p: 'Erstelle einen 7-Tage-Essensplaner. Nutzer waehlt ein Kalorienziel. Das Tool schlaegt fuer jeden Tag Fruehstueck, Mittag und Abendessen vor und erzeugt daraus eine Einkaufsliste zum Kopieren.' },
  { p: 'Erstelle einen Abnehm-Timeline-Rechner. Eingaben: aktuelles Gewicht, Zielgewicht, woechentliches Defizit in kg. Berechne das voraussichtliche Zieldatum und zeige Meilensteine (25/50/75/100 Prozent) mit Fortschrittsbalken.' },
  { p: 'Erstelle einen Tages-Tracker fuer Wasser (Glaeser) und Schritte mit Zielvorgabe. Nutzer erhoeht Zaehler per Button. Zeige Fortschrittsbalken pro Ziel und speichere den Tageswert (localStorage) inklusive Streak.' },
  { p: 'Erstelle einen Portionsgroessen-Rechner nach der Hand-Methode. Nutzer waehlt eine Lebensmittelgruppe (Protein, Kohlenhydrate, Gemuese, Fette). Das Tool zeigt die empfohlene Portion visuell mit Hand-Symbol und Gramm-Richtwert.' },
  { p: 'Erstelle ein Quiz mit 8 Fragen, das Heisshunger- und Rueckfall-Muster erkennt. Jede Frage hat 3-4 Antworten. Am Ende: Punktzahl, Muster-Typ und 3 personalisierte Tipps gegen Heisshunger.' },
  { p: 'Erstelle einen Snack-Alternativen-Generator. Nutzer waehlt einen ungesunden Snack aus einer Liste. Das Tool zeigt 3 gesunde kalorienaermere Alternativen mit direktem Kalorienvergleich und Ersparnis.' },
  { p: 'Erstelle ein Abnehm-Fortschritts-Dashboard mit Speicherung (localStorage). Pro Eintrag: Gewicht, Bauchumfang (cm) und Notiz. Zeige Gewicht und Umfang je als eigenes Verlaufsdiagramm auf Canvas plus aktuelle Bestwerte.' },
  { p: 'Erstelle einen Keto-Makro-Rechner. Eingaben: Geschlecht, Gewicht, Groesse, Aktivitaetslevel, Ziel. Berechne die ketogene Verteilung (ca. 70 Prozent Fett, 25 Prozent Protein, 5 Prozent Kohlenhydrate) in Gramm und zeige das Netto-Kohlenhydrat-Limit pro Tag.' },
  { p: 'Erstelle einen Keto-Lebensmittel-Checker. Nutzer gibt Kohlenhydrate und Ballaststoffe (g pro 100g) ein. Das Tool berechnet die Netto-Kohlenhydrate, bewertet ob das Lebensmittel keto-tauglich ist (Ampel gruen/gelb/rot) und erklaert das Ergebnis.' },
  { p: 'Erstelle einen Ballaststoff-Rechner. Nutzer traegt gegessene Lebensmittel mit Ballaststoff-Gehalt (g) ueber den Tag ein. Zeige die Tagessumme, den Abstand zum Richtwert von 30g und einen Fortschrittsbalken plus Tipps fuer mehr Ballaststoffe.' },
  { p: 'Erstelle einen Ballaststoff-Ideen-Generator. Nutzer waehlt eine Mahlzeit (Fruehstueck, Mittag, Abend, Snack). Das Tool zeigt 3 ballaststoffreiche Lebensmittel-Ideen mit Gramm-Angabe der enthaltenen Ballaststoffe.' }
];

var running = false;

function injectButton() {
  if (document.getElementById('gl-abnehm-pack-btn')) return;
  // Anker: der "Neues Tool" Header-Button-Bereich
  var header = document.querySelector('#page-content h2');
  if (!header) return;
  var wrap = header.closest('div');
  if (!wrap || !wrap.parentElement) return;
  var bar = document.createElement('div');
  bar.style.cssText = 'max-width:900px;margin:0 auto 0.75rem;padding:0 1rem;';
  bar.innerHTML =
    '<button id="gl-abnehm-pack-btn" style="width:100%;padding:.7rem 1rem;border-radius:12px;border:1px dashed #10b981;background:#ecfdf5;color:#047857;font-weight:600;cursor:pointer;font-size:.9rem">' +
    '\uD83C\uDF4F Abnehm-Paket erstellen (14 Tools inkl. Keto &amp; Ballaststoffe)</button>' +
    '<div id="gl-abnehm-pack-status" style="display:none;margin-top:.5rem;font-size:.82rem;color:#374151"></div>';
  wrap.parentElement.insertBefore(bar, wrap.nextSibling);
  document.getElementById('gl-abnehm-pack-btn').addEventListener('click', startBatch);
}

async function startBatch() {
  if (running) return;
  if (!confirm('14 Tools werden per KI erstellt (14 Generierungen, kostet Credits). Fortfahren?')) return;
  running = true;
  var btn = document.getElementById('gl-abnehm-pack-btn');
  var status = document.getElementById('gl-abnehm-pack-status');
  if (btn) { btn.disabled = true; btn.style.opacity = '.6'; }
  if (status) status.style.display = 'block';

  var ok = 0, fail = 0;
  for (var i = 0; i < PROMPTS.length; i++) {
    if (status) status.textContent = '\u23F3 Erstelle Tool ' + (i + 1) + ' / ' + PROMPTS.length + ' ... (' + ok + ' fertig' + (fail ? ', ' + fail + ' fehlgeschlagen' : '') + ')';
    try {
      var data = await API.post('/admin/tools/generate', {
        prompt: PROMPTS[i].p,
        category: 'abnehmen',
        linked_course_id: null,
        tool_type: 'static'
      });
      if (data && !data.error && data.id) { ok++; } else { fail++; }
    } catch (e) { fail++; }
  }

  if (status) status.textContent = '\u2705 Fertig: ' + ok + ' Tools erstellt' + (fail ? ', ' + fail + ' fehlgeschlagen (bitte einzeln nachziehen)' : '') + '. Sie erscheinen im Space "tools-abnehmen".';
  if (btn) { btn.disabled = false; btn.style.opacity = '1'; }
  running = false;

  try {
    if (window.AdminToolGenerator && AdminToolGenerator.loadTools) {
      await AdminToolGenerator.loadTools();
      AdminToolGenerator.render();
      setTimeout(injectButton, 100);
    }
  } catch (e) {}
}

// Patch render, damit der Button nach jedem Neu-Rendern wieder da ist
function patchRender() {
  if (typeof AdminToolGenerator === 'undefined' || !AdminToolGenerator.render) {
    return setTimeout(patchRender, 300);
  }
  if (AdminToolGenerator.__abnehmPatched) return;
  AdminToolGenerator.__abnehmPatched = true;
  var _orig = AdminToolGenerator.render.bind(AdminToolGenerator);
  AdminToolGenerator.render = function (app) {
    _orig(app);
    setTimeout(injectButton, 80);
  };
}
patchRender();

})();
