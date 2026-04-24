<?php
/**
 * glulando.de — Course Email Sequence Controller v1.0
 *
 * Generiert eine 5-teilige Launch-E-Mail-Sequenz nach Kurs-Erstellung
 * und speichert sie als email_sequences + email_sequence_steps (trigger=course_enrolled).
 *
 * Versand-Weg:
 *  - Mailjet konfiguriert im Admin (/admin/settings/email):
 *      MailService::sendRaw() via MailjetConfigHelper zieht Admin-Keys automatisch.
 *  - Anderer Provider (ActiveCampaign, KlickTipp, etc.):
 *      Sequenz wird gespeichert, Response enthaelt "manual_export": true
 *      damit das UI einen Export-Button anzeigt.
 *  - Nichts konfiguriert:
 *      Response enthaelt "provider_missing": true + setup_url.
 *
 * Cron-Workflow (bereits vorhanden):
 *  - detectTriggers() schreibt User in Sequenz ein (course_enrolled: neuer Kaeufer)
 *  - processQueue() sendet faellige Mails via MailService
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\AiService;
use Glulando\Services\EncryptionService;

class CourseEmailSequenceController
{
    private Database $db;
    private AiService $ai;

    /** Welche Provider wir direkt per MailService verschicken koennen */
    private const DIRECT_SEND_PROVIDERS = ['mailjet'];

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
    }

    public function generate(array $params): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert', 401); return; }

        $wid   = (int) ($GLOBALS['webapp_id'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $courseId = (int) ($input['course_id'] ?? 0);

        if (!$wid || !$courseId) { Response::error('course_id fehlt', 422); return; }

        $course = $this->db->queryOne(
            "SELECT id, title, price, target_audience, salespage_id
             FROM courses WHERE id = ? AND webapp_id = ? LIMIT 1",
            [$courseId, $wid]
        );
        if (!$course) { Response::error('Kurs nicht gefunden', 404); return; }

        // Doppelte Sequenz verhindern
        $existing = $this->db->queryOne(
            "SELECT id FROM email_sequences
             WHERE webapp_id = ? AND trigger_type = 'course_enrolled'
               AND JSON_EXTRACT(trigger_config, '$.course_id') = ?
             LIMIT 1",
            [$wid, $courseId]
        );
        if ($existing) {
            $this->respondWithSequence($wid, (int) $existing->id, $course, 'existing');
            return;
        }

        // KI-Sequenz generieren
        $steps = $this->generateAiSteps($wid, $course);
        if (empty($steps)) {
            Response::error('Sequenz konnte nicht generiert werden', 500);
            return;
        }

        // Speichern
        $seqName = 'Launch-Serie: ' . $course->title;
        $seqId = $this->db->insert(
            "INSERT INTO email_sequences
                (webapp_id, name, trigger_type, trigger_config, active, ai_generated, created_at)
             VALUES (?, ?, 'course_enrolled', ?, 1, 1, NOW())",
            [$wid, $seqName, json_encode(['course_id' => $courseId])]
        );

        $spSlug = null;
        if ($course->salespage_id) {
            $sp = $this->db->queryOne("SELECT slug FROM landing_pages WHERE id = ?", [$course->salespage_id]);
            $spSlug = $sp->slug ?? null;
        }
        $ctaUrl = $spSlug ? "/p/{$spSlug}" : "/courses/{$courseId}";

        foreach ($steps as $i => $s) {
            $this->db->insert(
                "INSERT INTO email_sequence_steps
                    (sequence_id, step_number, delay_hours, subject, body_html, cta_url, cta_text, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, NOW())",
                [
                    $seqId,
                    $i + 1,
                    (int) $s['delay_hours'],
                    $s['subject'],
                    $s['body_html'],
                    $ctaUrl,
                    $s['cta_text'] ?? 'Jetzt ansehen',
                ]
            );
        }

        $this->respondWithSequence($wid, $seqId, $course, 'created');
    }

    private function respondWithSequence(int $wid, int $seqId, object $course, string $mode): void
    {
        $steps = $this->db->query(
            "SELECT step_number, delay_hours, subject, body_html, cta_text
             FROM email_sequence_steps WHERE sequence_id = ? ORDER BY step_number ASC",
            [$seqId]
        );

        $stepPreview = array_map(function ($s) {
            $plain = trim(strip_tags(str_replace(['<br>', '<br/>', '</p>'], "\n", $s->body_html)));
            return [
                'step'    => (int) $s->step_number,
                'delay'   => $this->formatDelay((int) $s->delay_hours),
                'subject' => $s->subject,
                'preview' => mb_substr($plain, 0, 120) . (mb_strlen($plain) > 120 ? '…' : ''),
            ];
        }, $steps ?: []);

        $provider = $this->getAdminProvider($wid);

        Response::success([
            'sequence_id'   => $seqId,
            'mode'          => $mode, // 'created' | 'existing'
            'course_title'  => $course->title,
            'steps'         => $stepPreview,
            'step_count'    => count($steps ?: []),
            'trigger'       => 'Nach Kurs-Kauf automatisch',
            'provider'      => $provider,
            'manage_url'    => '/admin/settings/email',
        ]);
    }

    /**
     * Liefert Info ueber den Admin-Mail-Provider.
     *  - configured / name / direct_send
     */
    private function getAdminProvider(int $wid): array
    {
        $row = $this->db->queryOne(
            "SELECT email_provider FROM webapp_api_configs WHERE webapp_id = ? LIMIT 1",
            [$wid]
        );
        $provider = $row->email_provider ?? '';

        if (empty($provider)) {
            return [
                'configured'  => false,
                'name'        => null,
                'direct_send' => false,
                'hint'        => 'Kein E-Mail-Provider konfiguriert. Bitte unter Einstellungen einrichten.',
            ];
        }

        $direct = in_array($provider, self::DIRECT_SEND_PROVIDERS, true);
        $label  = match ($provider) {
            'mailjet'        => 'Mailjet',
            'activecampaign' => 'ActiveCampaign',
            'klicktipp'      => 'Klick-Tipp',
            'getresponse'    => 'GetResponse',
            'mailchimp'      => 'Mailchimp',
            'sendinblue'     => 'Brevo',
            'quentn'         => 'Quentn',
            'cleverreach'    => 'CleverReach',
            'mailgun'        => 'Mailgun',
            'rapidmail'      => 'Rapidmail',
            'custom'         => 'Custom API',
            default          => ucfirst($provider),
        };

        return [
            'configured'  => true,
            'name'        => $label,
            'direct_send' => $direct,
            'hint'        => $direct
                ? "Wird automatisch ueber {$label} versendet."
                : "Sequenz gespeichert. Zum Versand kopiere die Texte in dein {$label}-Tool.",
        ];
    }

    /**
     * Generiert 5 Launch-Mails via KI.
     */
    private function generateAiSteps(int $wid, object $course): array
    {
        $title   = $course->title;
        $price   = (int) ($course->price ?? 0);
        $aud     = $course->target_audience ?? 'Kunden';

        $sys = <<<SYS
Du bist Top-Copywriter fuer E-Mail-Marketing (deutsch, Du-Form).
Du schreibst eine 5-teilige Launch-Sequenz nach Kurs-Kauf — jede Mail hat einen klaren Zweck:

1) SOFORT (0h): Kauf-Bestaetigung + Willkommen + Zugangslink
2) NACH 24h: Quick-Win — der erste Aha-Moment ohne dass der Kunde den Kurs oeffnen muss
3) NACH 72h: Vertiefung — gemeinsamer Schmerzpunkt, warum der Kurs JETZT wichtig ist
4) NACH 120h: Social Proof — Erfolgsgeschichte oder Mini-Case
5) NACH 168h (7 Tage): Next Steps — nachfassen, Community-Einladung, CTA zum Weitermachen

REGELN:
- Jede Mail 80-160 Woerter im Body (HTML mit <p> Tags, keine Sternchen, kein Markdown)
- Betreffzeilen unter 50 Zeichen, konkret, neugierig (keine Clickbait-Woerter wie "Wahnsinn")
- Du-Form, warm, wie von einem Mentor geschrieben
- Nutze {name} als Platzhalter fuer den Vornamen (wird im Versand ersetzt)
- Keine Ueberschriften, nur Fliesstext
- Am Ende jeder Mail max. 1 Satz, der zur Aktion ermutigt
- Kein "Hallo Platzhalter", sondern "Hey {name},"

AUSGABE: NUR valides JSON-Array mit 5 Objekten, kein Markdown, keine Kommentare.
SYS;

        $prompt = <<<P
Kurs-Titel: "{$title}"
Zielgruppe: {$aud}
Preis:      {$price}€

Erstelle die 5 Launch-Mails im JSON-Format:
[
  {"delay_hours":0,  "subject":"...", "body_html":"<p>Hey {name},</p><p>...</p>", "cta_text":"Jetzt starten"},
  {"delay_hours":24, "subject":"...", "body_html":"<p>...</p>", "cta_text":"..."},
  {"delay_hours":72, "subject":"...", "body_html":"<p>...</p>", "cta_text":"..."},
  {"delay_hours":120,"subject":"...", "body_html":"<p>...</p>", "cta_text":"..."},
  {"delay_hours":168,"subject":"...", "body_html":"<p>...</p>", "cta_text":"..."}
]
P;

        try {
            $r = $this->ai->chat($sys, [['role' => 'user', 'content' => $prompt]], '', $wid, 0.75, 3500);
            $parsed = $this->parseJson($r['content'] ?? '');
            if (is_array($parsed) && count($parsed) >= 3) {
                // Validieren + canonicalisieren
                $out = [];
                foreach ($parsed as $i => $step) {
                    if (empty($step['subject']) || empty($step['body_html'])) continue;
                    $out[] = [
                        'delay_hours' => (int) ($step['delay_hours'] ?? [0, 24, 72, 120, 168][$i] ?? 0),
                        'subject'     => mb_substr(trim($step['subject']), 0, 140),
                        'body_html'   => trim($step['body_html']),
                        'cta_text'    => trim($step['cta_text'] ?? 'Jetzt ansehen'),
                    ];
                }
                if (count($out) >= 3) return $out;
            }
        } catch (\Throwable $e) {
            error_log('[EmailSequence] AI-Fehler: ' . $e->getMessage());
        }

        // Fallback
        return [
            ['delay_hours' => 0,   'subject' => 'Willkommen zu ' . $title, 'body_html' => "<p>Hey {name},</p><p>herzlichen Glueckwunsch zu deiner Entscheidung fuer <strong>{$title}</strong>! Du hast jetzt Zugang zu allen Lektionen. Mein Tipp: Starte noch heute mit Lektion 1 — die ersten 15 Minuten geben dir bereits den entscheidenden Ueberblick.</p><p>Lass uns starten!</p>", 'cta_text' => 'Jetzt starten'],
            ['delay_hours' => 24,  'subject' => 'Dein erster Quick-Win', 'body_html' => "<p>Hey {name},</p><p>heute habe ich einen kleinen Impuls fuer dich: Die meisten unterschaetzen, wie viel sie schon wissen. Schau dir einmal die erste Lektion an — ich wette, du erkennst dich in einem der Punkte wieder.</p><p>Wie laeuft es bei dir?</p>", 'cta_text' => 'Weitermachen'],
            ['delay_hours' => 72,  'subject' => 'Warum jetzt der beste Zeitpunkt ist', 'body_html' => "<p>Hey {name},</p><p>das groesste Hindernis ist nie das Wissen — sondern das Dranbleiben. Deshalb baue dir kleine Routinen: 10 Minuten pro Tag reichen, um konstant Fortschritt zu sehen.</p><p>Bleib dran!</p>", 'cta_text' => 'Naechste Lektion'],
            ['delay_hours' => 120, 'subject' => 'So machen es andere', 'body_html' => "<p>Hey {name},</p><p>ich bekomme regelmaessig Feedback von Teilnehmern: Der entscheidende Moment kommt meist in Lektion 3 oder 4 — dort klickt es. Halte durch und gib dir den Raum, die Inhalte wirklich anzuwenden.</p>", 'cta_text' => 'Weiterlernen'],
            ['delay_hours' => 168, 'subject' => 'Eine Woche geschafft — wie weit bist du?', 'body_html' => "<p>Hey {name},</p><p>eine Woche ist vergangen. Falls du mittendrin steckst: Super. Falls du pausiert hast: Kein Problem, hol dir heute 20 Minuten und mach weiter. Bei Fragen melde dich gerne in der Community.</p>", 'cta_text' => 'Zum Kurs'],
        ];
    }

    private function formatDelay(int $hours): string
    {
        if ($hours <= 1) return 'Sofort';
        if ($hours < 48) return "+{$hours}h";
        $d = (int) round($hours / 24);
        return "+{$d} Tage";
    }

    private function parseJson(string $c): ?array
    {
        $c = preg_replace('/^```(?:json)?\s*/m', '', preg_replace('/\s*```$/m', '', trim($c)));
        $p = json_decode($c, true);
        if (!$p && preg_match('/\[[\s\S]*\]/m', $c, $m)) $p = json_decode($m[0], true);
        return $p;
    }
}
