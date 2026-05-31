<?php
/**
 * Leadtabo — Legal-Inhalte
 * Path: public/leadtabo/lib/legal-content.php
 *
 * Reine Texte (Impressum, Datenschutz, AGB) als Array. Gerendert von
 * legal.php. Getrennt gehalten, damit legal.php schlank bleibt.
 *
 * RECHTSHINWEIS: Diese Texte sind eine sorgfältige Vorlage, ersetzen
 * aber keine anwaltliche Pruefung. Vor Launch pruefen lassen.
 *
 * Anbieter: Michael Gluska, Berlin (= Betreiber Glulando/Leadtabo).
 * Version: 1.0  (Stand: Mai 2026)
 */

namespace Leadtabo;

if (!function_exists('Leadtabo\\legal_pages')) {

function legal_pages(): array
{
    $stand = 'Stand: Mai 2026';

    $impressum = <<<HTML
<h1>Impressum</h1>
<p><em>Angaben gemäß § 5 DDG</em></p>
<h2>Anbieter</h2>
<p><strong>Michael Gluska</strong><br>
Märkische Allee 198<br>
12679 Berlin<br>
Deutschland</p>
<p>Leadtabo ist ein Produkt von Michael Gluska (Marke „Glulando").</p>
<h2>Kontakt</h2>
<p>Telefon: 0151 14153305<br>
E-Mail: <a href="mailto:kontakt@glulando.de">kontakt@glulando.de</a></p>
<h2>Umsatzsteuer-ID</h2>
<p>USt-IdNr. gemäß § 27a UStG: DE255388694<br>
Steuernummer: 3330960592</p>
<h2>Verantwortlich für den Inhalt</h2>
<p>Michael Gluska, Anschrift wie oben.</p>
<h2>EU-Streitschlichtung</h2>
<p>Die Europäische Kommission stellt eine Plattform zur Online-Streitbeilegung (OS) bereit:
<a href="https://ec.europa.eu/consumers/odr" target="_blank" rel="noopener">ec.europa.eu/consumers/odr</a>.
Wir sind nicht verpflichtet und nicht bereit, an Streitbeilegungsverfahren vor einer
Verbraucherschlichtungsstelle teilzunehmen.</p>
<h2>Haftung für Inhalte und Links</h2>
<p>Als Diensteanbieter sind wir gemäß § 7 Abs. 1 DDG für eigene Inhalte verantwortlich.
Für Inhalte externer Links ist der jeweilige Anbieter verantwortlich.</p>
HTML;

    $datenschutz = <<<HTML
<h1>Datenschutzerklärung</h1>
<p><em>Gemäß DSGVO (EU) 2016/679 — {$stand}</em></p>

<h2>1. Verantwortlicher</h2>
<p>Michael Gluska, Märkische Allee 198, 12679 Berlin<br>
E-Mail: <a href="mailto:kontakt@glulando.de">kontakt@glulando.de</a></p>

<h2>2. Welche Daten wir verarbeiten</h2>
<p>Bei der Nutzung von Leadtabo verarbeiten wir folgende Daten:</p>
<ul>
<li><strong>Anmeldedaten:</strong> E-Mail-Adresse, Firmenname, Website-URL, Branche.</li>
<li><strong>Technische Daten:</strong> gekürzte bzw. gehashte IP-Adresse, Browser-Typ,
Zeitpunkt des Zugriffs.</li>
<li><strong>Tracking-Daten (nur mit Einwilligung):</strong> Herkunfts-Kampagne (UTM-Parameter),
zur Messung unserer Werbung.</li>
</ul>

<h2>3. Zwecke und Rechtsgrundlagen</h2>
<ul>
<li><strong>Vertragsanbahnung und -durchführung</strong> (Art. 6 Abs. 1 lit. b DSGVO):
Bereitstellung der Sandbox und des Vertriebssystems.</li>
<li><strong>Double-Opt-In</strong> (Art. 6 Abs. 1 lit. a DSGVO): Wir senden eine
Bestätigungs-E-Mail, um sicherzustellen, dass die Anmeldung von Ihnen stammt.</li>
<li><strong>Marketing-Tracking</strong> (Art. 6 Abs. 1 lit. a DSGVO): Nur nach Ihrer
ausdrücklichen Einwilligung über den Cookie-Hinweis.</li>
<li><strong>Berechtigtes Interesse</strong> (Art. 6 Abs. 1 lit. f DSGVO): IT-Sicherheit,
Missbrauchs- und Betrugsvermeidung.</li>
</ul>

<h2>4. Cookies und Tracking</h2>
<p>Technisch notwendige Cookies (z. B. Login-Session) setzen wir auf Grundlage von
§ 25 Abs. 2 TDDDG ohne Einwilligung. Marketing-Cookies (UTM-Tracking) setzen wir erst
nach Ihrer Einwilligung. Diese können Sie jederzeit über den Cookie-Hinweis widerrufen.</p>

<h2>5. Empfänger / Auftragsverarbeiter</h2>
<p>Wir setzen sorgfältig ausgewählte Dienstleister ein, mit denen
Auftragsverarbeitungsverträge bestehen:</p>
<ul>
<li><strong>Hostinger / Hosting</strong> — Serverbetrieb (Standort EU/Deutschland).</li>
<li><strong>Mailjet (Sinch)</strong> — Versand transaktionaler E-Mails.</li>
<li><strong>Cloudflare</strong> — Content-Delivery und Sicherheit.</li>
<li><strong>KI-Dienstleister</strong> — zur Textverarbeitung; es werden keine
Klardaten ohne Erforderlichkeit übermittelt.</li>
</ul>

<h2>6. Speicherdauer</h2>
<p>Wir speichern Daten nur so lange, wie es für die genannten Zwecke erforderlich ist
oder gesetzliche Aufbewahrungspflichten bestehen. Nicht bestätigte Anmeldungen werden
nach spätestens 30 Tagen gelöscht.</p>

<h2>7. Ihre Rechte</h2>
<p>Sie haben das Recht auf Auskunft (Art. 15), Berichtigung (Art. 16), Löschung (Art. 17),
Einschränkung (Art. 18), Datenübertragbarkeit (Art. 20) und Widerspruch (Art. 21).
Erteilte Einwilligungen können Sie jederzeit mit Wirkung für die Zukunft widerrufen.
Wenden Sie sich dazu an <a href="mailto:kontakt@glulando.de">kontakt@glulando.de</a>.
Zudem besteht ein Beschwerderecht bei einer Datenschutz-Aufsichtsbehörde.</p>

<h2>8. Hinweis zu KI-gestützten Funktionen</h2>
<p>Leadtabo nutzt KI-Systeme zur automatisierten Vorqualifizierung von Anfragen.
Inhalte, die mithilfe von KI erstellt werden, werden als solche gekennzeichnet
(Art. 50 EU-KI-Verordnung). Es findet keine automatisierte Entscheidung mit
rechtlicher Wirkung im Sinne von Art. 22 DSGVO ohne menschliche Prüfung statt.</p>
HTML;

    $agb = <<<HTML
<h1>Allgemeine Geschäftsbedingungen (AGB)</h1>
<p><em>{$stand}</em></p>

<h2>1. Geltungsbereich</h2>
<p>Diese AGB gelten für die Nutzung der Software „Leadtabo", angeboten von Michael Gluska
(nachfolgend „Anbieter"). Leadtabo richtet sich ausschließlich an Unternehmer im Sinne
des § 14 BGB.</p>

<h2>2. Leistungsgegenstand</h2>
<p>Leadtabo stellt ein KI-gestütztes System zur Vorqualifizierung von Anfragen sowie
zugehörige Werkzeuge (z. B. Lead-Verwaltung, Buchungsfunktionen) als Software-as-a-Service
bereit. Der konkrete Funktionsumfang ergibt sich aus der jeweiligen Produktbeschreibung.</p>

<h2>3. Sandbox / Testzugang</h2>
<p>Der Anbieter kann einen kostenlosen Sandbox-Zugang bereitstellen. Dieser dient
ausschließlich Testzwecken und kann jederzeit ohne Angabe von Gründen geändert oder
eingestellt werden. Ein Anspruch auf dauerhafte Verfügbarkeit besteht nicht.</p>

<h2>4. Preise und Zahlung</h2>
<p>Die Nutzung im aktiven Tarif kostet 299 € pro Monat bzw. 2.990 € pro Jahr (jeweils
zzgl. gesetzlicher Umsatzsteuer). Für die Frühvogel-Cohort gelten gesonderte, im
Bestellprozess ausgewiesene Konditionen. Die Abrechnung erfolgt über den jeweils
angegebenen Zahlungsdienstleister.</p>

<h2>5. Laufzeit und Kündigung</h2>
<p>Monatliche Tarife sind monatlich kündbar, Jahrestarife zum Ende der Laufzeit.
Die Kündigung bedarf der Textform (z. B. E-Mail).</p>

<h2>6. Pflichten des Nutzers</h2>
<p>Der Nutzer ist verpflichtet, die Software nicht missbräuchlich zu nutzen, keine
rechtswidrigen Inhalte zu verarbeiten und die geltenden Datenschutzbestimmungen
gegenüber seinen eigenen Kontakten einzuhalten.</p>

<h2>7. Verfügbarkeit</h2>
<p>Der Anbieter bemüht sich um eine hohe Verfügbarkeit, schuldet jedoch keine
ununterbrochene Verfügbarkeit. Wartungsfenster und höhere Gewalt bleiben vorbehalten.</p>

<h2>8. Haftung</h2>
<p>Der Anbieter haftet unbeschränkt bei Vorsatz und grober Fahrlässigkeit sowie bei
Verletzung von Leben, Körper oder Gesundheit. Bei einfacher Fahrlässigkeit haftet der
Anbieter nur bei Verletzung wesentlicher Vertragspflichten und begrenzt auf den
vertragstypisch vorhersehbaren Schaden.</p>

<h2>9. Schlussbestimmungen</h2>
<p>Es gilt das Recht der Bundesrepublik Deutschland. Sollten einzelne Bestimmungen
unwirksam sein, bleibt die Wirksamkeit der übrigen Bestimmungen unberührt.</p>
HTML;

    return [
        'impressum'   => ['title' => 'Impressum',            'html' => $impressum],
        'datenschutz' => ['title' => 'Datenschutzerklärung', 'html' => $datenschutz],
        'agb'         => ['title' => 'AGB',                   'html' => $agb],
    ];
}

} // function_exists guard
