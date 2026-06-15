<?php
/**
 * glulando.de — Bulk Mail AI Controller v1.2
 *
 * KI-Texter fuer Rundmails. Erzeugt ODER verbessert konversionsstarke
 * E-Mail-Texte (Betreff + Body) mit Gemini (Fallback-Chain im AiService).
 *
 * POST /api/v1/admin/bulk-mail/ai-draft
 *   mode = 'generate' -> aus Stichwort/Briefing einen kompletten Entwurf
 *   mode = 'improve'  -> bestehenden Betreff+Text konversionsstaerker machen
 *
 * Antwort: { subject, body } — sauber geparst aus der KI-Ausgabe.
 *
 * v1.2: Kurs-Link-Format korrigiert auf SPA-Hash-Route
 *       {baseUrl}/#/courses/{slug} (Plural + Hash). Vorher /course/{slug}
 *       -> 404, weil keine gueltige SPA-Route.
 * v1.1: Echte, veroeffentlichte Kurse der Community werden als Kontext
 *       mitgegeben. Die KI darf NUR diese echten Kursnamen verwenden und den
 *       passenden echten Kurs-Link einbauen (keine erfundenen Kurse, keine
 *       Platzhalter-Links). Gibt es keine passenden Kurse, wird auf die
 *       Community allgemein verlinkt.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;

class BulkMailAiController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function draft(): void
    {
        $webappId = (int)$GLOBALS['webapp_id'];
        $data = json_decode(file_get_contents('php://input'), true) ?: [];

        $mode = ($data['mode'] ?? 'generate') === 'improve' ? 'improve' : 'generate';
        $type = ($data['campaign_type'] ?? '') === 'marketing' ? 'marketing' : 'reactivation';
        $briefing = trim((string)($data['briefing'] ?? ''));
        $curSubject = trim((string)($data['subject'] ?? ''));
        $curBody = trim((string)($data['body'] ?? ''));

        // Eingabe-Check je nach Modus.
        if ($mode === 'generate' && $briefing === '') {
            Response::error('Bitte ein kurzes Stichwort oder Briefing angeben.', 422); return;
        }
        if ($mode === 'improve' && $curBody === '') {
            Response::error('Es gibt noch keinen Text zum Verbessern.', 422); return;
        }

        // Community-Name + Subdomain fuer persoenlichen Ton und echte Links.
        $webapp = $this->db->queryOne(
            "SELECT name, subdomain FROM webapps WHERE id = ?",
            [$webappId]
        );
        $appName = $webapp->name ?? 'unsere Community';
        $subdomain = trim((string)($webapp->subdomain ?? ''));
        $baseUrl = $subdomain !== ''
            ? "https://{$subdomain}.glulando.de"
            : "https://glulando.de";

        // Echte, veroeffentlichte Kurse als Kontext (gegen Halluzination).
        $courseContext = $this->buildCourseContext($webappId, $baseUrl);

        $typeBrief = $type === 'marketing'
            ? "Es ist eine WERBE-Mail (Angebot/Produkt) an Newsletter-Abonnenten. Wecke Interesse, betone den Nutzen, baue eine klare Handlungsaufforderung ein."
            : "Es ist eine REAKTIVIERUNGS-Mail an bestehende Mitglieder, die laenger nicht aktiv waren. Ziel: sie freundlich zurueck in die Community holen ('Komm zurueck'). Kein Verkaufsdruck.";

        $system = $this->buildSystemPrompt($appName, $typeBrief, $courseContext, $baseUrl);

        if ($mode === 'generate') {
            $userMsg = "Schreibe eine neue E-Mail.\n\nBriefing / Stichwort des Absenders:\n\"{$briefing}\"\n\n"
                . "Gib NUR ein JSON-Objekt zurueck, exakt in diesem Format, ohne Markdown, ohne Code-Fences:\n"
                . '{"subject":"<Betreffzeile>","body":"<E-Mail-Text>"}';
        } else {
            $userMsg = "Verbessere die folgende E-Mail, damit sie konversionsstaerker und angenehmer lesbar wird. "
                . "Behalte die Kernaussage, mach sie aber klarer, persoenlicher und mit besserer Handlungsaufforderung.\n\n"
                . "Aktueller Betreff:\n\"{$curSubject}\"\n\nAktueller Text:\n\"{$curBody}\"\n\n"
                . "Gib NUR ein JSON-Objekt zurueck, exakt in diesem Format, ohne Markdown, ohne Code-Fences:\n"
                . '{"subject":"<verbesserter Betreff>","body":"<verbesserter Text>"}';
        }

        try {
            $ai = new AiService();
            $res = $ai->chat($system, [['role' => 'user', 'content' => $userMsg]], 'gemini-2.5-flash', $webappId, 0.8, 1200);
            $parsed = $this->parseJson($res['content'] ?? '');
        } catch (\Throwable $e) {
            error_log('[BulkMailAi] draft failed: ' . $e->getMessage());
            Response::error('Die KI konnte gerade keinen Text erstellen. Bitte erneut versuchen.', 500);
            return;
        }

        if (!$parsed || empty($parsed['body'])) {
            Response::error('Die KI-Antwort konnte nicht verarbeitet werden. Bitte erneut versuchen.', 500);
            return;
        }

        Response::success([
            'subject' => trim((string)($parsed['subject'] ?? $curSubject)),
            'body'    => trim((string)$parsed['body']),
            'mode'    => $mode,
        ]);
    }

    /**
     * Liefert einen kompakten Textblock mit echten, veroeffentlichten Kursen
     * und ihren echten Links. Fail-silent: bei Fehler leerer Kontext.
     *
     * Link-Format: {baseUrl}/#/courses/{slug} — entspricht der SPA-Hash-Route
     * (siehe public/assets/js/community-course-link-slug-fix.js).
     */
    private function buildCourseContext(int $webappId, string $baseUrl): string
    {
        try {
            $rows = $this->db->query(
                "SELECT title, slug FROM courses
                 WHERE webapp_id = ? AND status = 'published'
                   AND title IS NOT NULL AND slug IS NOT NULL
                 ORDER BY updated_at DESC
                 LIMIT 15",
                [$webappId]
            );
        } catch (\Throwable $e) {
            error_log('[BulkMailAi] course context failed: ' . $e->getMessage());
            return '';
        }

        if (empty($rows)) {
            return '';
        }

        $lines = [];
        foreach ($rows as $r) {
            $title = trim((string)($r->title ?? ''));
            $slug = trim((string)($r->slug ?? ''));
            if ($title === '' || $slug === '') continue;
            $lines[] = "- \"{$title}\" -> {$baseUrl}/#/courses/{$slug}";
        }

        if (empty($lines)) {
            return '';
        }

        return implode("\n", $lines);
    }

    private function buildSystemPrompt(string $appName, string $typeBrief, string $courseContext, string $baseUrl): string
    {
        $prompt = "Du bist ein erfahrener deutschsprachiger E-Mail-Copywriter fuer Community- und Coaching-Marketing im DACH-Raum. "
            . "Du schreibst fuer die Community \"{$appName}\".\n\n"
            . "{$typeBrief}\n\n"
            . "REGELN fuer konversionsstarke, zustellbare E-Mails:\n"
            . "- Schreibe auf Deutsch, persoenliche Du-Ansprache, warm und authentisch.\n"
            . "- Starke, neugierig machende Betreffzeile (max. 55 Zeichen), KEINE Clickbait-Luegen.\n"
            . "- Klarer Aufbau: kurzer Einstieg, der Nutzen/das Warum, eine eindeutige Handlungsaufforderung.\n"
            . "- Kurze Absaetze, leicht lesbar auch auf dem Handy. 80-160 Woerter im Body.\n"
            . "- Genau EINE klare Handlungsaufforderung.\n"
            . "- VERMEIDE Spam-Ausloeser: keine DURCHGEHENDEN GROSSBUCHSTABEN, keine Ketten von Ausrufezeichen, "
            . "keine uebertriebenen Geld-/Reichtums-Versprechen, keine Woerter wie 'GRATIS!!!', '100% garantiert', 'Risikofrei'.\n"
            . "- Keine erfundenen Fakten, Zahlen oder Testimonials.\n"
            . "- Die Anrede ('Hallo ...') und der Abmelde-Hinweis werden vom System automatisch ergaenzt — schreibe sie NICHT selbst.\n"
            . "- Verwende keinen Platzhalter wie [Name]; starte direkt mit dem Inhalt.\n";

        if ($courseContext !== '') {
            $prompt .= "\nVERFUEGBARE ECHTE KURSE (Name -> echter Link):\n{$courseContext}\n\n"
                . "WICHTIG zu Kursen und Links:\n"
                . "- Erfinde NIEMALS einen Kursnamen. Wenn du einen Kurs erwaehnst, nutze AUSSCHLIESSLICH einen Titel exakt aus der Liste oben.\n"
                . "- Baue immer einen ECHTEN Link ein — nutze die Kurs-Links GENAU wie oben angegeben (inkl. /#/courses/), oder, wenn kein bestimmter Kurs gemeint ist, {$baseUrl} (die Community).\n"
                . "- Aendere die Links NICHT, kuerze sie nicht und erfinde keine neuen Pfade.\n"
                . "- Verwende NIEMALS Platzhalter wie [Link], [Link zur Community] oder [Kursname]. Schreibe die echte URL direkt in den Text.\n"
                . "- Passt das Briefing zu keinem der Kurse, schreibe allgemein ueber die Community und verlinke {$baseUrl}.";
        } else {
            $prompt .= "\nWICHTIG zu Links:\n"
                . "- Erfinde KEINE konkreten Kursnamen.\n"
                . "- Baue immer den echten Community-Link {$baseUrl} ein.\n"
                . "- Verwende NIEMALS Platzhalter wie [Link] oder [Link zur Community]. Schreibe die echte URL direkt in den Text.";
        }

        return $prompt;
    }

    /**
     * Robustes JSON-Parsing: entfernt evtl. Code-Fences und schneidet auf das
     * erste {...} zu, falls das Modell Text drumherum liefert.
     */
    private function parseJson(string $raw): ?array
    {
        $s = trim($raw);
        $s = preg_replace('/^```(?:json)?/i', '', $s);
        $s = preg_replace('/```$/', '', trim($s));
        $s = trim($s);

        $decoded = json_decode($s, true);
        if (is_array($decoded)) return $decoded;

        // Fallback: erstes {...} extrahieren.
        if (preg_match('/\{.*\}/s', $s, $m)) {
            $decoded = json_decode($m[0], true);
            if (is_array($decoded)) return $decoded;
        }
        return null;
    }
}
