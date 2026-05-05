<?php
/**
 * glulando.de — Legal Generator Controller v1.3
 * v1.3 05.05.2026: FIX gemini-2.0-flash deprecated → gemini-2.5-flash-lite
 *       (Migration siehe AiService::migrateModelString — alte Modelle geben 404).
 *       FIX Provider-Order: Anthropic → OpenAI → Gemini (DSGVO-Reihenfolge
 *       analog AiService v2.7 — Claude/OpenAI haben auto-DPA via Commercial Terms,
 *       Gemini Free-Tier ist NICHT DSGVO-konform).
 *       + Defensive $apiKey-Init vor Loop.
 * v1.2: + Multi-Provider Auto-Fallback (vorher: Hardcoded Gemini → 500
 *       bei platform_ai_fallback_blocked=1). getKeySafe() pro Provider.
 * v1.1: Datenschutz/AGB-Prompts mit KI-Pflichtabschnitt (EU AI Act Art. 50)
 * v1.0: KI-generierte Rechtstexte + Disclaimer-Logging
 *
 * POST /api/v1/admin/legal/generate   → KI-Text generieren
 * POST /api/v1/admin/legal/disclaimer → Disclaimer-Akzeptanz loggen
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\IntegrationKeyHelper;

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
            Response::error('Ungültiger Seitentyp.', 422);
            return;
        }

        $prompt = $this->buildPrompt($pageType, $data);

        // v1.3: DSGVO-Reihenfolge — Claude/OpenAI haben auto-DPA, Gemini erst danach
        $provider = null;
        $apiKey = '';
        foreach (['anthropic', 'openai', 'gemini'] as $slug) {
            $key = IntegrationKeyHelper::getKeySafe($slug, $webappId);
            if (!empty($key)) { $provider = $slug; $apiKey = $key; break; }
        }

        if ($provider === null) {
            Response::error(
                'Kein KI-Provider konfiguriert. Bitte hinterlege einen API-Key '
                . '(Anthropic, OpenAI oder Gemini) unter Einstellungen → Integrationen.',
                400
            );
            return;
        }

        try {
            $content = $this->callProvider($provider, $apiKey, $prompt);

            if (empty(trim($content))) {
                Response::error('KI hat keinen Text generiert. Bitte erneut versuchen.', 502);
                return;
            }

            Response::success([
                'content'      => $content,
                'page_type'    => $pageType,
                'provider'     => $provider,
                'generated_at' => date('c'),
            ]);
        } catch (\Throwable $e) {
            error_log("[LegalGenerator] {$provider} webapp={$webappId} type={$pageType}: " . $e->getMessage());
            Response::error('KI-Generierung fehlgeschlagen. Bitte erneut versuchen.', 502);
        }
    }

    /**
     * v1.3: Aktuelle Modell-Strings (siehe AiService v2.7).
     */
    private function callProvider(string $provider, string $apiKey, string $prompt): string
    {
        switch ($provider) {
            case 'anthropic':
                $payload = [
                    'model' => 'claude-haiku-4-5-20251001',
                    'max_tokens' => 4096,
                    'messages' => [['role' => 'user', 'content' => $prompt]],
                ];
                $res = $this->httpPost('https://api.anthropic.com/v1/messages', $payload, [
                    'Content-Type: application/json',
                    'x-api-key: ' . $apiKey,
                    'anthropic-version: 2023-06-01',
                ]);
                $text = '';
                foreach (($res['content'] ?? []) as $b) {
                    if (($b['type'] ?? '') === 'text') $text .= $b['text'];
                }
                return $text;

            case 'openai':
                $payload = [
                    'model' => 'gpt-4o-mini',
                    'messages' => [['role' => 'user', 'content' => $prompt]],
                    'temperature' => 0.3,
                    'max_tokens' => 4096,
                ];
                $res = $this->httpPost('https://api.openai.com/v1/chat/completions', $payload, [
                    'Content-Type: application/json',
                    'Authorization: Bearer ' . $apiKey,
                ]);
                return $res['choices'][0]['message']['content'] ?? '';

            case 'gemini':
                // v1.3: 2.5-flash-lite (2.0-flash deprecated → 404)
                $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash-lite:generateContent?key={$apiKey}";
                $payload = [
                    'contents' => [['parts' => [['text' => $prompt]]]],
                    'generationConfig' => ['temperature' => 0.3, 'maxOutputTokens' => 8192],
                ];
                $res = $this->httpPost($url, $payload, ['Content-Type: application/json']);
                return $res['candidates'][0]['content']['parts'][0]['text'] ?? '';
        }
        throw new \RuntimeException("Unbekannter Provider: {$provider}");
    }

    private function httpPost(string $url, array $payload, array $headers): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 90,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        $raw = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($raw === false) throw new \RuntimeException("cURL: {$err}");
        if ($code >= 400) throw new \RuntimeException("HTTP {$code}: " . substr($raw, 0, 300));

        $json = json_decode($raw, true);
        if (!is_array($json)) throw new \RuntimeException("Invalid JSON response");
        return $json;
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

    private function buildPrompt(string $type, array $data): string
    {
        $company = $data['company_name'] ?? '[Firmenname]';
        $owner = $data['owner_name'] ?? '[Vor- und Nachname]';
        $address = $data['address'] ?? '[Straße, PLZ Ort]';
        $email = $data['email'] ?? '[E-Mail]';
        $phone = $data['phone'] ?? '[Telefon]';
        $ustId = $data['ust_id'] ?? '';
        $registerEntry = $data['register_entry'] ?? '';
        $website = $data['website'] ?? '[www.beispiel.de]';

        $base = "Du bist ein Experte für deutsches Internetrecht (DSGVO, TMG, UWG, BGB) "
              . "und kennst die EU-KI-Verordnung (AI Act, Verordnung (EU) 2024/1689). "
              . "Erstelle einen vollständigen, professionellen {$type}-Text auf Deutsch für eine Webseite. "
              . "Der Text muss dem aktuellen deutschen Recht und der EU-KI-Verordnung entsprechen (Stand 2025/2026). "
              . "Verwende HTML-Formatierung (h2, h3, p, ul, li). "
              . "WICHTIG: Dies ist ein ENTWURF, der von einem Anwalt geprüft werden sollte.\n\n";

        $info = "Firmendaten:\n- Firma: {$company}\n- Inhaber: {$owner}\n- Adresse: {$address}\n"
              . "- E-Mail: {$email}\n- Telefon: {$phone}\n- Webseite: {$website}\n";
        if ($ustId) $info .= "- USt-IdNr.: {$ustId}\n";
        if ($registerEntry) $info .= "- Registereintrag: {$registerEntry}\n";

        switch ($type) {
            case 'impressum':
                return $base . $info . "\nErstelle ein vollständiges Impressum gemäß §5 TMG / §5 DDG inkl. aller Pflichtangaben.";

            case 'datenschutz':
                $services = $data['services'] ?? 'Kontaktformular, Newsletter, KI-Chat, KI-Community-Agenten, Cookies';
                return $base . $info . "\nGenutzte Dienste: {$services}\n"
                     . "\nErstelle eine vollständige Datenschutzerklärung gemäß DSGVO Art. 13/14. "
                     . "Beinhalte: Verantwortlicher, Hosting, Cookies, Kontaktformular, Newsletter, "
                     . "Rechte der Betroffenen, Widerruf, Beschwerderecht, Auftragsverarbeitung.\n\n"
                     . "PFLICHT: Erstelle einen eigenen, ausführlichen Abschnitt mit der Überschrift "
                     . "<h2>Einsatz von Künstlicher Intelligenz (KI)</h2>. Dieser muss enthalten:\n"
                     . "- Hinweis: Diese Plattform setzt KI-Agenten ein, die in der Community automatisch Beiträge, Kommentare und Antworten erzeugen.\n"
                     . "- Welche personenbezogenen Daten verarbeitet werden: öffentliche Profil-Daten, Beiträge, Kommentare, Interaktionen.\n"
                     . "- Eingesetzte KI-Anbieter (Auftragsverarbeiter): OpenAI (GPT-Modelle), Anthropic (Claude), Google (Gemini), fal.ai (Bildgenerierung), ElevenLabs / Cartesia (Sprachsynthese).\n"
                     . "- Hinweis dass mit allen Anbietern Auftragsverarbeitungsverträge (AVV) gemäß Art. 28 DSGVO bestehen bzw. abgeschlossen werden.\n"
                     . "- Drittlandtransfer: KI-Anbieter sitzen teils in den USA. Übermittlung erfolgt auf Basis EU-US Data Privacy Framework und/oder EU-Standardvertragsklauseln (Art. 46 DSGVO).\n"
                     . "- Rechtsgrundlage: Art. 6 Abs. 1 lit. b DSGVO (Vertragserfüllung) und Art. 6 Abs. 1 lit. f DSGVO (berechtigtes Interesse: 24/7-Community-Support).\n"
                     . "- Transparenz nach EU-KI-Verordnung Art. 50: Alle KI-generierten Inhalte sind in der Plattform sichtbar als KI gekennzeichnet (🤖 KI-Badge).\n"
                     . "- Speicherdauer: Beiträge und Kommentare werden gespeichert solange die Mitgliedschaft besteht, danach gemäß gesetzlicher Aufbewahrungsfristen.\n"
                     . "- Rechte: Recht auf manuelle Bearbeitung statt automatisierter Entscheidung, Widerruf der Einwilligung, Auskunft, Löschung (Art. 15-22 DSGVO).\n"
                     . "- Hinweis dass keine vollautomatisierte Entscheidung mit rechtlicher Wirkung im Sinne von Art. 22 DSGVO stattfindet (KI assistiert, ersetzt keine menschliche Entscheidung).";

            case 'agb':
                $productType = $data['product_type'] ?? 'digitale Produkte, Online-Kurse, Community-Mitgliedschaft';
                return $base . $info . "\nProdukte/Dienstleistungen: {$productType}\n"
                     . "\nErstelle vollständige AGB für einen Online-Anbieter digitaler Produkte. "
                     . "Beinhalte: Geltungsbereich, Vertragsschluss, Preise, Zahlung, Lieferung, "
                     . "Widerrufsrecht, Haftung, Datenschutz-Verweis, Schlussbestimmungen.\n\n"
                     . "PFLICHT: Eigener Abschnitt <h3>KI-gestützte Inhalte</h3> mit folgenden Hinweisen:\n"
                     . "- Die Community-Plattform setzt KI-Agenten ein, die automatisch Beiträge und Antworten erzeugen.\n"
                     . "- KI-Inhalte sind sichtbar als solche gekennzeichnet (🤖 KI-Badge gemäß EU-KI-Verordnung Art. 50).\n"
                     . "- Der Anbieter übernimmt keine Haftung für die inhaltliche Richtigkeit KI-generierter Aussagen — diese ersetzen keine fachliche, rechtliche oder medizinische Beratung.\n"
                     . "- Der Nutzer akzeptiert mit Vertragsschluss, dass Interaktionen mit KI-Agenten Bestandteil der Plattform sind.";

            case 'widerrufsbelehrung':
                return $base . $info . "\nErstelle eine Widerrufsbelehrung gemäß BGB §§ 355ff für digitale Inhalte und Dienstleistungen. "
                     . "Inkl. Muster-Widerrufsformular gemäß Anlage 2 zu Art. 246a § 1 Abs. 2 S. 1 Nr. 1 EGBGB.";
        }

        return $base . $info;
    }
}
