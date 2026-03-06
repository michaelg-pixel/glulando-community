<?php
/**
 * WebinarLandingGeneratorController — KI-Prompt fuer Webinar Landing Pages
 * POST /api/v1/admin/generate/webinar-landing
 * Generiert: Headlines, Benefits, Testimonials, Trust, Host-Bio, Danke-Seite
 * v1.0 — 2026-03-06
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class WebinarLandingGeneratorController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function generate(array $params): void
    {
        $user = $this->getAuthUser();
        $webapp = $this->getWebApp($user);
        $input = $this->getJsonInput();

        $topic = trim($input['topic'] ?? '');
        if (empty($topic)) { Response::error('Thema ist erforderlich.', 422); }

        $niche = $input['niche'] ?? '';
        $hostName = $input['host_name'] ?? '';

        $systemPrompt = "Du bist ein erfahrener Conversion-Copywriter und Webinar-Marketing-Experte.
Antworte auf Deutsch. Verwende professionelle, vertrauenserweckende Sprache — KEINE Emojis.
Erstelle eine vollstaendige Webinar-Landing-Page mit allen Elementen.
WICHTIG: Antworte NUR mit validem JSON — kein Markdown, keine Backticks, kein Text drumherum.
Testimonials sollen realistisch klingen (deutsche Namen, spezifische Ergebnisse, verschiedene Staedte).
Trust-Elemente sollen Vertrauen und Sicherheit vermitteln (DSGVO, keine Kosten, kein Spam).
Benefits nummeriert mit konkretem Mehrwert — was lernt der Teilnehmer KONKRET.
Danke-Seite soll die Vorfreude steigern und zum Bestaetigungs-Klick motivieren.";

        $userPrompt = "Erstelle eine komplette, conversion-optimierte Webinar-Landing-Page zum Thema: \"{$topic}\"
" . ($niche ? "Zielgruppe: {$niche}\n" : "") . ($hostName ? "Gastgeber: {$hostName}\n" : "") . "

Antworte NUR mit diesem JSON-Objekt:
{
  \"headline\": \"Starke Headline ohne Emojis (max 12 Worte, Neugier weckend)\",
  \"subheadline\": \"Erklaerung in 1-2 Saetzen was der Teilnehmer lernt und warum es relevant ist\",
  \"cta_button\": \"Button-Text (aktiv, dringend, z.B. Kostenlos teilnehmen)\",
  \"brand_name\": \"Markenname fuer die Navigation\",
  \"benefits_headline\": \"Ueberschrift fuer den Benefits-Bereich\",
  \"benefits\": [
    {\"title\": \"Benefit-Titel 1\", \"text\": \"Konkreter Nutzen in 1-2 Saetzen\"},
    {\"title\": \"Benefit-Titel 2\", \"text\": \"...\"},
    {\"title\": \"Benefit-Titel 3\", \"text\": \"...\"},
    {\"title\": \"Benefit-Titel 4\", \"text\": \"...\"},
    {\"title\": \"Benefit-Titel 5\", \"text\": \"...\"},
    {\"title\": \"Benefit-Titel 6\", \"text\": \"...\"}
  ],
  \"proof_stats\": [
    {\"value\": \"Zahl (z.B. 2.847)\", \"label\": \"Beschreibung (z.B. Bisherige Teilnehmer)\"},
    {\"value\": \"Zahl\", \"label\": \"...\"},
    {\"value\": \"Zahl\", \"label\": \"...\"}
  ],
  \"testimonials\": [
    {\"name\": \"Vorname N.\", \"role\": \"Beruf, Stadt\", \"text\": \"Authentisches Zitat mit konkretem Ergebnis (2-3 Saetze)\"},
    {\"name\": \"...\", \"role\": \"...\", \"text\": \"...\"},
    {\"name\": \"...\", \"role\": \"...\", \"text\": \"...\"}
  ],
  \"host_name\": \"" . ($hostName ?: 'Gastgeber-Name') . "\",
  \"host_title\": \"Titel/Expertise des Gastgebers\",
  \"host_bio\": \"Kurze Bio (2-3 Saetze, Erfahrung und Ergebnisse)\",
  \"host_credentials\": [\"Credential 1\", \"Credential 2\", \"Credential 3\"],
  \"trust_1\": \"Trust-Element 1 (z.B. 100% kostenlos & unverbindlich)\",
  \"trust_2\": \"Trust-Element 2 (z.B. Kein Spam, jederzeit abmeldbar)\",
  \"trust_3\": \"Trust-Element 3 (z.B. DSGVO-konform & SSL-verschluesselt)\",
  \"thank_you_headline\": \"Danke-Seite Headline (Vorfreude weckend)\",
  \"thank_you_text\": \"Danke-Seite Text (Bestaetigungs-Mail erwaehnen, naechste Schritte)\"
}";

        // Use same AI engine as ContentGeneratorController
        $gen = new ContentGeneratorController();
        $reflection = new \ReflectionMethod($gen, 'callAI');
        $reflection->setAccessible(true);
        $result = $reflection->invoke($gen, $webapp, $systemPrompt, $userPrompt);

        if (!$result['success']) {
            Response::error('Generierung fehlgeschlagen: ' . $result['error'], 500);
        }

        // Parse JSON response
        $clean = preg_replace('/^```(?:json)?\s*/m', '', $result['content']);
        $clean = preg_replace('/\s*```$/m', '', $clean);
        $clean = trim($clean);
        $parsed = json_decode($clean, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            if (preg_match('/\{[\s\S]*\}/m', $clean, $matches)) {
                $parsed = json_decode($matches[0], true);
            }
        }

        // Deduct credits
        try {
            $balance = $this->db->queryOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$webapp->id]);
            if ($balance && (int) $balance->balance >= 2) {
                $this->db->execute("UPDATE webapp_credits SET balance = balance - 2 WHERE webapp_id = ?", [$webapp->id]);
            }
        } catch (\Exception $e) {}

        Response::success([
            'content' => $parsed,
            'credits_used' => 2,
            'provider' => $result['provider'] ?? 'unknown',
        ], 'Webinar-Landing-Page generiert.');
    }

    private function getAuthUser(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
    private function getWebApp(object $user): object { $w = $this->db->queryOne("SELECT w.id, w.tenant_id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1", [$user->sub]); if (!$w) { Response::error('Keine aktive WebApp.', 404); exit; } return $w; }
    private function getJsonInput(): array { return json_decode(file_get_contents('php://input'), true) ?: []; }
}
