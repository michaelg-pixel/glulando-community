<?php
/**
 * glulando.de — Legal Generator Controller v1.7
 * v1.7 02.07.2026: TIMEOUT-FIX AGB + Widerrufsbelehrung. Diese beiden Texte
 *       sind die laengsten. Ueber ein langsames model_content (z.B.
 *       claude-haiku) lief der synchrone Call in den 90s-cURL-Timeout des
 *       AiService -> Fallback-Provider startete neu (+90s) -> Gesamtzeit
 *       sprengte das Cloudflare-100s-Limit -> Antwort kam nie an -> Feld blieb
 *       leer ("KI roedelt ~5 Min, dann nichts"). Impressum/Datenschutz sind
 *       kuerzer und kamen durch. FIX: fuer Rechtstexte fest das schnelle
 *       gemini-2.5-flash-lite nutzen + Token-Budget 8000 -> 4500 (reicht auch
 *       fuer lange AGB). Greift NUR hier, aendert KEINE globalen Tenant-
 *       Settings. Bei Gemini-Fehler uebernimmt die AiService-Fallback-Chain.
 * v1.6 09.05.2026: + Pflicht-Abschnitt "Coach-Identitaet, Namens- und
 *       Bildverwendung" im AGB-Template. Neue Tenants bekommen so automatisch
 *       die Einwilligungsklausel fuer KI-Coach-Personalisierung gemaess
 *       §22 KUG + Art. 6 Abs. 1 lit. a DSGVO.
 * v1.5 08.05.2026: + EU-KI-VO Art. 5 (Manipulation/Social Scoring) Compliance-
 *       Klauseln in Datenschutz + AGB.
 *       - Datenschutz: KI-Coach + KI-Experten geben KEINE direkten
 *         Verkaufsempfehlungen (Art. 5 Abs. 1 lit. a/b)
 *       - AGB: Punktesystem ist Gamification, KEIN Social Scoring
 *         (Art. 5 Abs. 1 lit. c)
 *       - AGB: Neuer Abschnitt zu Affiliate-/Werbe-Empfehlungen
 *         (Werbung-Disclosure-Widget, UWG § 5a)
 * v1.4: REFACTOR auf AiServiceHelper::callRaw
 * v1.3: gemini-2.0-flash → 2.5-flash-lite, Provider-Order anthropic-first
 * v1.2: Multi-Provider Auto-Fallback
 * v1.1: KI-Pflichtabschnitt EU AI Act Art. 50
 * v1.0: KI-generierte Rechtstexte + Disclaimer-Logging
 *
 * POST /api/v1/admin/legal/generate   → KI-Text generieren
 * POST /api/v1/admin/legal/disclaimer → Disclaimer-Akzeptanz loggen
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;

class LegalGeneratorController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function generate(array $params = []): void
    {
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        $userId = (int)($GLOBALS['auth_user']->sub ?? 0);
        $data = json_decode(file_get_contents('php://input'), true) ?: [];

        $pageType = $data['page_type'] ?? '';
        $validTypes = ['impressum', 'datenschutz', 'agb', 'widerrufsbelehrung'];
        if (!in_array($pageType, $validTypes)) {
            Response::error('Ung\u{00fc}ltiger Seitentyp.', 422);
            return;
        }

        $system = "Du bist ein Experte f\u{00fc}r deutsches Internetrecht (DSGVO, TMG, UWG, BGB) "
                . "und kennst die EU-KI-Verordnung (AI Act, Verordnung (EU) 2024/1689) "
                . "einschliesslich der Verbotstatbestaende aus Art. 5 (Manipulation, "
                . "Ausbeutung von Schutzbeduerftigen, Social Scoring) und der "
                . "Transparenzpflichten aus Art. 50. "
                . "Erstelle vollst\u{00e4}ndige, professionelle Rechtstexte auf Deutsch. "
                . "Verwende HTML-Formatierung (h2, h3, p, ul, li). "
                . "WICHTIG: Dies ist ein ENTWURF, der von einem Anwalt gepr\u{00fc}ft werden sollte.";

        $userPrompt = $this->buildUserPrompt($pageType, $data);

        // v1.7: TIMEOUT-FIX — Rechtstexte fest ueber das schnelle Gemini
        // Flash-Lite generieren (Key liegt vor), Token-Budget 4500. Umgeht das
        // langsame model_content (Haiku) NUR fuer Legal, ohne globale Settings
        // zu aendern. Bei Fehler greift die AiService-Fallback-Chain automatisch.
        try {
            $ai = new AiService();
            $legalModel = 'gemini-2.5-flash-lite';
            $r = $ai->chat(
                $system,
                [['role' => 'user', 'content' => $userPrompt]],
                $legalModel,
                $webappId,
                0.3,
                4500
            );
            $result = ['success' => true, 'content' => $r['content'] ?? '', 'model' => $r['model'] ?? $legalModel];
        } catch (\Throwable $e) {
            $result = ['success' => false, 'content' => '', 'error' => $e->getMessage()];
        }

        if (!$result['success']) {
            $err = $result['error'] ?? 'unknown';
            error_log("[LegalGenerator] webapp={$webappId} type={$pageType} FAIL: {$err}");

            $userMsg = 'KI-Generierung fehlgeschlagen.';
            if (stripos($err, 'kein KI-API-Key') !== false || stripos($err, 'Kein API-Key') !== false) {
                $userMsg = 'Kein KI-Provider konfiguriert. Bitte hinterlege einen Anthropic-, '
                         . 'OpenAI- oder Gemini-Key unter Einstellungen \u{2192} Integrationen.';
            } elseif (stripos($err, 'Alle KI-Provider') !== false) {
                $userMsg = 'Alle KI-Provider haben fehlgeschlagen. Details: ' . $err;
            } else {
                $userMsg = 'KI-Generierung fehlgeschlagen: ' . $err;
            }

            Response::error($userMsg, 502);
            return;
        }

        $content = trim($result['content'] ?? '');
        if (empty($content)) {
            Response::error('KI hat keinen Text geliefert. Bitte erneut versuchen.', 502);
            return;
        }

        Response::success([
            'content'      => $content,
            'page_type'    => $pageType,
            'model'        => $result['model'] ?? null,
            'generated_at' => date('c'),
        ]);
    }

    public function logDisclaimer(array $params = []): void
    {
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        $userId = (int)($GLOBALS['auth_user']->sub ?? 0);
        $data = json_decode(file_get_contents('php://input'), true) ?: [];

        $pageType = $data['page_type'] ?? '';
        $disclaimerText = $data['disclaimer_text'] ?? '';

        if (empty($pageType) || empty($disclaimerText)) {
            Response::error('page_type und disclaimer_text erforderlich.', 422);
            return;
        }

        $this->db->insert(
            "INSERT INTO legal_disclaimer_log (webapp_id, user_id, page_type, disclaimer_text, ip_address) VALUES (?, ?, ?, ?, ?)",
            [$webappId, $userId, $pageType, $disclaimerText, $_SERVER['REMOTE_ADDR'] ?? null]
        );

        Response::success(['logged' => true, 'timestamp' => date('c')]);
    }

    private function buildUserPrompt(string $type, array $data): string
    {
        $company = $data['company_name'] ?? '[Firmenname]';
        $owner = $data['owner_name'] ?? '[Vor- und Nachname]';
        $address = $data['address'] ?? '[Stra\u{00df}e, PLZ Ort]';
        $email = $data['email'] ?? '[E-Mail]';
        $phone = $data['phone'] ?? '[Telefon]';
        $ustId = $data['ust_id'] ?? '';
        $registerEntry = $data['register_entry'] ?? '';
        $website = $data['website'] ?? '[www.beispiel.de]';

        $info = "Firmendaten:\n- Firma: {$company}\n- Inhaber: {$owner}\n- Adresse: {$address}\n"
              . "- E-Mail: {$email}\n- Telefon: {$phone}\n- Webseite: {$website}\n";
        if ($ustId) $info .= "- USt-IdNr.: {$ustId}\n";
        if ($registerEntry) $info .= "- Registereintrag: {$registerEntry}\n";

        switch ($type) {
            case 'impressum':
                return $info . "\nErstelle ein vollst\u{00e4}ndiges Impressum gem\u{00e4}\u{00df} \u{00a7}5 TMG / \u{00a7}5 DDG inkl. aller Pflichtangaben.";

            case 'datenschutz':
                $services = $data['services'] ?? 'Kontaktformular, Newsletter, KI-Chat, KI-Community-Agenten, Cookies';
                return $info . "\nGenutzte Dienste: {$services}\n"
                     . "\nErstelle eine vollst\u{00e4}ndige Datenschutzerkl\u{00e4}rung gem\u{00e4}\u{00df} DSGVO Art. 13/14. "
                     . "Beinhalte: Verantwortlicher, Hosting, Cookies, Kontaktformular, Newsletter, "
                     . "Rechte der Betroffenen, Widerruf, Beschwerderecht, Auftragsverarbeitung.\n\n"
                     . "PFLICHT: Erstelle einen eigenen Abschnitt <h2>Einsatz von K\u{00fc}nstlicher Intelligenz (KI)</h2> mit:\n"
                     . "- Hinweis dass KI-Agenten in der Community automatisch Beitr\u{00e4}ge/Kommentare erzeugen.\n"
                     . "- Welche Daten verarbeitet werden (Profile, Beitr\u{00e4}ge, Interaktionen).\n"
                     . "- Eingesetzte KI-Anbieter: OpenAI, Anthropic, Google, fal.ai, ElevenLabs.\n"
                     . "- Hinweis auf AVV gem\u{00e4}\u{00df} Art. 28 DSGVO.\n"
                     . "- Drittlandtransfer: USA, EU-US Data Privacy Framework / Standardvertragsklauseln (Art. 46 DSGVO).\n"
                     . "- Rechtsgrundlage: Art. 6 Abs. 1 lit. b und f DSGVO.\n"
                     . "- Transparenz EU-KI-VO Art. 50: KI-Inhalte sind als \u{1F916} KI-Badge gekennzeichnet.\n"
                     . "- Speicherdauer + Rechte (Art. 15-22 DSGVO).\n"
                     . "- Hinweis dass KEINE vollautomatische Entscheidung iSv Art. 22 DSGVO stattfindet.\n\n"
                     . "PFLICHT: Erstelle einen weiteren Abschnitt <h2>Schutz vor Manipulation (EU-KI-VO Art. 5)</h2> mit:\n"
                     . "- KI-Coach und KI-Experten geben in der Community KEINE direkten Verkaufs- "
                     . "  oder Kaufempfehlungen, sondern liefern ausschliesslich Wissen, Antworten und Coaching.\n"
                     . "- Affiliate-/Werbeempfehlungen werden ausschliesslich ueber gesonderte, klar als "
                     . "  'Werbung / Affiliate' gekennzeichnete Bereiche (Empfehlungs-Widget) ausgespielt.\n"
                     . "- Es findet keine Ausnutzung schutzbeduerftiger Personen, keine unterschwellige "
                     . "  Beeinflussung und keine manipulative Verhaltenssteuerung iSv Art. 5 Abs. 1 lit. a/b "
                     . "  EU-KI-VO statt.\n"
                     . "- Punkte/Gamification: Mitglieder koennen durch Aktivitaet Punkte sammeln. "
                     . "  Diese sind reines Gamification-Tool zur Engagement-Foerderung und stellen "
                     . "  KEIN Social Scoring iSv Art. 5 Abs. 1 lit. c EU-KI-VO dar \u{2014} sie werden "
                     . "  nicht zur Bewertung der Vertrauenswuerdigkeit oder fuer Nachteile in "
                     . "  unzusammenhaengenden Lebensbereichen verwendet.\n"
                     . "- Punkte werden nicht fuer Kaufverhalten oder Affiliate-Klicks vergeben.\n";

            case 'agb':
                $productType = $data['product_type'] ?? 'Community-Mitgliedschaft, Affiliate-Empfehlungen';
                return $info . "\nProdukte/Dienstleistungen: {$productType}\n"
                     . "\nErstelle vollst\u{00e4}ndige AGB f\u{00fc}r einen Online-Anbieter. "
                     . "Beinhalte: Geltungsbereich, Vertragsschluss, Preise, Zahlung, Lieferung, "
                     . "Widerrufsrecht, Haftung, Datenschutz-Verweis, Schlussbestimmungen.\n\n"
                     . "PFLICHT: Eigener Abschnitt <h3>KI-gest\u{00fc}tzte Inhalte</h3> mit:\n"
                     . "- KI-Agenten erzeugen automatisch Beitr\u{00e4}ge und Antworten.\n"
                     . "- KI-Inhalte sind als \u{1F916} KI-Badge gekennzeichnet (EU-KI-VO Art. 50).\n"
                     . "- Anbieter haftet nicht f\u{00fc}r inhaltliche Richtigkeit KI-generierter Aussagen.\n"
                     . "- Nutzer akzeptiert KI-Interaktionen mit Vertragsschluss.\n\n"
                     . "PFLICHT: Eigener Abschnitt <h3>Coach-Identit\u{00e4}t, Namens- und Bildverwendung</h3> mit:\n"
                     . "- Der KI-Coach traegt typischerweise den Namen, das Profilbild und (sofern hinterlegt) "
                     . "  den Schreibstil sowie die Inhalte des Anbieters bzw. des jeweiligen Tarif-Inhabers (Coach).\n"
                     . "- Mit Buchung des Tarifs willigt der Coach ausdruecklich darin ein, dass sein Name, "
                     . "  sein Profilbild und seine bereitgestellten Materialien (z.B. Kursinhalte, FAQs, "
                     . "  Schreibstil, Posts) zur Personalisierung des KI-Coaches und der KI-Experten "
                     . "  verwendet werden duerfen (Einwilligung iSv \u{00a7} 22 KUG &amp; Art. 6 Abs. 1 lit. a DSGVO).\n"
                     . "- KI-generierte Beitraege gelten ausdruecklich NICHT als persoenliche Aussage des Coaches "
                     . "  und werden mit dem Hinweis '\u{1F916} KI' gekennzeichnet.\n"
                     . "- Diese Einwilligung kann jederzeit ueber die Account-Einstellungen oder per E-Mail "
                     . "  widerrufen werden; mit Widerruf endet der automatisierte KI-Betrieb der Community.\n\n"
                     . "PFLICHT: Eigener Abschnitt <h3>Verbot manipulativer KI-Praktiken (EU-KI-VO Art. 5)</h3> mit:\n"
                     . "- Anbieter setzt keine KI-Systeme ein, die zur Manipulation, zur Ausnutzung von "
                     . "  Schutzbeduerftigen oder zum Social Scoring (Art. 5 EU-KI-VO) eingesetzt werden.\n"
                     . "- KI-Personas (KI-Coach, KI-Experten) geben standardmaessig keine direkten "
                     . "  Verkaufsempfehlungen ab. Falls einzelne Anbieter ihre KI auf eigene Verantwortung "
                     . "  und mit zusaetzlichen rechtlichen Sicherungen aktivieren, muessen sie dies "
                     . "  ausdruecklich bestaetigen und sind allein verantwortlich.\n\n"
                     . "PFLICHT: Eigener Abschnitt <h3>Affiliate- und Werbeempfehlungen</h3> mit:\n"
                     . "- Empfehlungen mit Affiliate-Links erscheinen ausschliesslich in einem klar "
                     . "  als 'Werbung / Affiliate' gekennzeichneten Bereich (Sidebar-Widget).\n"
                     . "- Beim Kauf ueber diese Links erhaelt der Anbieter ggf. eine Provision (UWG \u{00a7} 5a Abs. 4).\n"
                     . "- Die Kennzeichnung erfolgt sichtbar oberhalb des Empfehlungs-Inhalts.\n\n"
                     . "PFLICHT: Eigener Abschnitt <h3>Punkte- und Belohnungssystem</h3> mit:\n"
                     . "- Mitglieder koennen durch Aktivitaeten (Login, Beitraege, Kommentare, Lernfortschritt) "
                     . "  Punkte sammeln. Punkte sind ein Gamification-Element zur Foerderung des Engagements.\n"
                     . "- Punkte stellen kein Social Scoring iSv Art. 5 Abs. 1 lit. c EU-KI-VO dar.\n"
                     . "- Punkte koennen gegen Inhalte oder Belohnungen eingeloest werden, NICHT gegen Bargeld.\n"
                     . "- Punkte werden NICHT fuer Kaufverhalten oder Affiliate-Klicks vergeben.\n"
                     . "- Anbieter behaelt sich vor, das Punktesystem mit angemessener Vorankuendigung zu aendern.";

            case 'widerrufsbelehrung':
                return $info . "\nErstelle eine Widerrufsbelehrung gem\u{00e4}\u{00df} BGB \u{00a7}\u{00a7} 355ff f\u{00fc}r digitale Inhalte und Dienstleistungen. "
                     . "Inkl. Muster-Widerrufsformular gem\u{00e4}\u{00df} Anlage 2 zu Art. 246a \u{00a7} 1 Abs. 2 S. 1 Nr. 1 EGBGB.";
        }

        return $info;
    }
}
