<?php
/**
 * glulando.de — Sales Escalation Service v1.0
 * Entscheidet ob Text-Verkauf reicht oder Video-Eskalation noetig ist.
 *
 * Strategie:
 *   Stufe 1: Text-Verkauf (Einwandbehandlung) — kostet 0 Extra-Credits
 *   Stufe 2: Video-Nachfass (HeyGen) — nur fuer warme Leads (~1-2€)
 *
 * Signale werden getrackt und die KI bekommt eine klare Empfehlung.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SalesEscalationService
{
    private static Database $db;

    private static function db(): Database
    {
        if (!isset(self::$db)) self::$db = Database::getInstance();
        return self::$db;
    }

    // ═══════════════════════════════════════════
    // Signal-Tracking
    // ═══════════════════════════════════════════

    /**
     * Trackt ein Interest-Signal
     * Aufgerufen vom Agent wenn er einen Kurs erwaehnt oder Member fragt
     */
    public static function trackSignal(int $webappId, int $userId, int $courseId, string $type, array $data = []): void
    {
        try {
            self::db()->insert(
                "INSERT INTO course_interest_signals (webapp_id, user_id, course_id, signal_type, signal_data, created_at) VALUES (?, ?, ?, ?, ?, NOW())",
                [$webappId, $userId, $courseId, $type, json_encode($data)]
            );
        } catch (\Throwable $e) {
            error_log("SalesEscalation trackSignal: " . $e->getMessage());
        }
    }

    // ═══════════════════════════════════════════
    // Eskalations-Entscheidung
    // ═══════════════════════════════════════════

    /**
     * Gibt fuer jeden Kurs eine Verkaufs-Empfehlung zurueck
     * Wird in den Agent-Prompt injiziert
     */
    public static function getEscalationContext(int $webappId, int $userId): string
    {
        $db = self::db();

        // Alle Signale der letzten 30 Tage fuer diesen Member
        $signals = $db->query(
            "SELECT course_id, signal_type, created_at
             FROM course_interest_signals
             WHERE webapp_id = ? AND user_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)
             ORDER BY created_at DESC",
            [$webappId, $userId]
        );

        if (empty($signals)) return '';

        // Pro Kurs gruppieren
        $byCourse = [];
        foreach ($signals as $s) {
            $cid = (int)$s->course_id;
            if (!isset($byCourse[$cid])) $byCourse[$cid] = [];
            $byCourse[$cid][] = $s;
        }

        // Enrolled Kurse (brauchen keinen Verkauf mehr)
        $enrolled = $db->query(
            "SELECT course_id FROM course_enrollments WHERE user_id = ? AND webapp_id = ?",
            [$userId, $webappId]
        );
        $enrolledIds = array_column($enrolled ?: [], 'course_id');

        $block = "\n\n**Verkaufs-Eskalation fuer diesen Member:**\n";
        $hasContent = false;

        foreach ($byCourse as $courseId => $courseSignals) {
            if (in_array($courseId, $enrolledIds)) continue;

            $course = $db->queryOne("SELECT title FROM courses WHERE id = ?", [$courseId]);
            if (!$course) continue;

            $decision = self::decide($courseSignals);
            if ($decision['action'] === 'none') continue;

            $hasContent = true;
            $block .= "\n\"{$course->title}\" → {$decision['instruction']}\n";
        }

        if (!$hasContent) return '';
        return $block;
    }

    /**
     * Entscheidungslogik pro Kurs
     */
    private static function decide(array $signals): array
    {
        $types = array_column($signals, 'signal_type');
        $mentionCount = count(array_filter($types, fn($t) => $t === 'mentioned'));
        $objections = count(array_filter($types, fn($t) => $t === 'objection'));
        $nudges = count(array_filter($types, fn($t) => $t === 'nudged'));
        $videoSent = in_array('video_sent', $types);
        $asked = in_array('asked', $types);

        // Schon Video geschickt → nicht nochmal
        if ($videoSent) {
            return ['action' => 'none', 'instruction' => ''];
        }

        // Stufe 2: Video-Eskalation
        // Bedingung: Kurs wurde 3+ mal erwaehnt ODER 2+ Einwaende ODER
        //            1+ Nudge ohne Enrollment
        if ($mentionCount >= 3 || $objections >= 2 || ($nudges >= 1 && $mentionCount >= 2)) {
            return [
                'action' => 'video',
                'instruction' => "STUFE 2 — Dieser Member hat mehrfach Interesse gezeigt"
                    . ($objections > 0 ? " und {$objections}x Einwaende geaeussert" : '')
                    . ". Erstelle ein personalisiertes Verkaufsvideo (HeyGen) als Closer."
                    . " Sag z.B.: \"Ich hab dir ein kurzes Video erstellt das zeigt warum der Kurs perfekt fuer dich ist.\""
            ];
        }

        // Stufe 1.5: Sanfter Nudge (wurde erwaehnt, Member hat gefragt)
        if ($asked || $mentionCount >= 2) {
            return [
                'action' => 'nudge',
                'instruction' => "STUFE 1 (Nachfass) — Member hat Interesse gezeigt."
                    . " Erwaehne den Kurs nochmal natuerlich, nutze Einwandbehandlung wenn noetig."
                    . " Noch KEIN Video noetig — Text reicht."
            ];
        }

        // Stufe 1: Ersterwaehnung — einfach natuerlich empfehlen
        if ($mentionCount >= 1) {
            return [
                'action' => 'soft',
                'instruction' => "STUFE 1 — Kurs wurde schon erwaehnt. Nicht nochmal wiederholen ausser Member fragt."
            ];
        }

        return ['action' => 'none', 'instruction' => ''];
    }

    // ═══════════════════════════════════════════
    // Hilfsfunktionen fuer Agent-Actions
    // ═══════════════════════════════════════════

    /**
     * Prueft ob Video-Eskalation fuer einen bestimmten Kurs sinnvoll ist
     * Kann vom Agent-Executor aufgerufen werden
     */
    public static function shouldCreateVideo(int $webappId, int $userId, int $courseId): array
    {
        $db = self::db();

        // Schon enrolled?
        $enrolled = $db->queryOne(
            "SELECT id FROM course_enrollments WHERE user_id = ? AND course_id = ?",
            [$userId, $courseId]
        );
        if ($enrolled) return ['should' => false, 'reason' => 'already_enrolled'];

        // Schon Video geschickt?
        $videoSent = $db->queryOne(
            "SELECT id FROM course_interest_signals WHERE user_id = ? AND course_id = ? AND signal_type = 'video_sent'",
            [$userId, $courseId]
        );
        if ($videoSent) return ['should' => false, 'reason' => 'video_already_sent'];

        // Signale zaehlen
        $signals = $db->query(
            "SELECT signal_type FROM course_interest_signals WHERE user_id = ? AND course_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 30 DAY)",
            [$userId, $courseId]
        );
        $types = array_column($signals ?: [], 'signal_type');
        $mentions = count(array_filter($types, fn($t) => $t === 'mentioned'));
        $objections = count(array_filter($types, fn($t) => $t === 'objection'));
        $nudges = count(array_filter($types, fn($t) => $t === 'nudged'));

        if ($mentions >= 3 || $objections >= 2 || ($nudges >= 1 && $mentions >= 2)) {
            return ['should' => true, 'reason' => 'warm_lead', 'mentions' => $mentions, 'objections' => $objections];
        }

        return ['should' => false, 'reason' => 'not_warm_enough', 'mentions' => $mentions];
    }

    /**
     * Generiert ein Verkaufs-Skript fuer das HeyGen-Video
     */
    public static function generateVideoScript(int $webappId, int $userId, int $courseId): ?string
    {
        $db = self::db();

        $course = $db->queryOne("SELECT * FROM courses WHERE id = ?", [$courseId]);
        $user = $db->queryOne("SELECT name, first_name FROM users WHERE id = ?", [$userId]);
        if (!$course || !$user) return null;

        $firstName = $user->first_name ?: explode(' ', $user->name ?? '')[0] ?: 'du';

        // Einwaende laden fuer personalisiertes Skript
        $objections = $db->query(
            "SELECT signal_data FROM course_interest_signals WHERE user_id = ? AND course_id = ? AND signal_type = 'objection' ORDER BY created_at DESC LIMIT 3",
            [$userId, $courseId]
        );
        $objectionTexts = [];
        foreach ($objections ?: [] as $o) {
            $d = json_decode($o->signal_data, true);
            if (!empty($d['text'])) $objectionTexts[] = $d['text'];
        }

        $ai = new AiService();
        $system = "Du schreibst ein 60-90 Sekunden Verkaufs-Skript fuer ein Avatar-Video. "
            . "Persoenlich, warm, direkt. Sprich den Member mit Vornamen an. "
            . "NUR das Skript, kein Markdown, keine Anweisungen.";

        $prompt = "Erstelle ein Verkaufs-Skript fuer:\n"
            . "Kurs: \"{$course->title}\"\n"
            . "Beschreibung: {$course->description}\n"
            . "Fuer: {$firstName}\n";

        if (!empty($objectionTexts)) {
            $prompt .= "Bisherige Einwaende die der Member hatte:\n- " . implode("\n- ", $objectionTexts)
                . "\nAdressiere diese Einwaende im Video!\n";
        }

        $prompt .= "\nStruktur: Begruessung mit Name → Problem ansprechen → Kurs als Loesung → Einwand entkraeften → CTA";

        try {
            $result = $ai->chat($system, [['role' => 'user', 'content' => $prompt]], '', $webappId, 0.8, 500);
            return trim($result['content'] ?? '');
        } catch (\Throwable $e) {
            error_log("SalesEscalation VideoScript: " . $e->getMessage());
            return null;
        }
    }
}
