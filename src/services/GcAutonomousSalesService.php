<?php
/**
 * glulando.de — GC Autonomous Sales Service v1.0
 * Schliesst die 3 Luecken im autonomen Gruppencoaching-Verkaufszyklus:
 *
 * 1. announceInFeed()  — Community-Post wenn Workshop erstellt wird
 * 2. enrichPrompt()    — Sales-Kontext + Einwandbehandlung in KI-Antworten
 * 3. followUpAfter()   — Nachfass an Teilnehmer die nicht gekauft haben
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class GcAutonomousSalesService
{
    private static function db(): Database { return Database::getInstance(); }

    // ═══════════════════════════════════════════
    // 1. Community-Ankuendigungs-Post
    // ═══════════════════════════════════════════

    public static function announceInFeed(int $wid, int $roomId): ?int
    {
        $db = self::db();
        $room = $db->queryOne("SELECT title, description, scheduled_at, duration_minutes, target_course_id FROM group_coaching_rooms WHERE id = ?", [$roomId]);
        if (!$room) return null;

        $admin = $db->queryOne("SELECT u.id, w.bubble_coach_name, u.first_name FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$wid]);
        if (!$admin) return null;

        $coachName = $admin->bubble_coach_name ?: $admin->first_name ?: 'Coach';
        $courseTitle = '';
        if ($room->target_course_id) {
            $c = $db->queryOne("SELECT title FROM courses WHERE id = ?", [$room->target_course_id]);
            $courseTitle = $c->title ?? '';
        }

        $date = $room->scheduled_at ? date('d.m. \u\m H:i', strtotime($room->scheduled_at)) : 'bald';
        $dur = (int)($room->duration_minutes ?: 45);

        $ai = new AiService();
        $sys = "Du bist {$coachName}. Schreibe einen Community-Post der zum Workshop einlaedt. Kurz, persoenlich, motivierend. Max 150 Woerter. Kein Markdown.";
        $prompt = "Workshop: \"{$room->title}\"\nBeschreibung: {$room->description}\nWann: {$date}\nDauer: {$dur} Min\n"
            . ($courseTitle ? "Passender Kurs: \"{$courseTitle}\"\n" : '')
            . "Schreibe den Einladungs-Post. Ende mit Link zum Raum: /group-coaching/{$roomId}";

        try {
            $r = $ai->chat($sys, [['role' => 'user', 'content' => $prompt]], '', $wid, 0.9, 300);
            $content = trim($r['content'] ?? '');
            if (empty($content) || mb_strlen($content) < 30) return null;

            if (!str_contains($content, "/group-coaching/{$roomId}")) {
                $content .= "\n\n\xF0\x9F\x91\x89 /group-coaching/{$roomId}";
            }

            return $db->insert(
                "INSERT INTO posts (webapp_id, user_id, content, is_ai_generated, metadata, likes_count, comments_count, created_at, last_activity_at) VALUES (?, ?, ?, 1, ?, 0, 0, NOW(), NOW())",
                [$wid, $admin->id, $content, json_encode(['type' => 'gc_announcement', 'room_id' => $roomId])]
            );
        } catch (\Throwable $e) {
            error_log("GcAnnounce: " . $e->getMessage());
            return null;
        }
    }

    // ═══════════════════════════════════════════
    // 2. Sales-Kontext fuer KI-Prompt anreichern
    // ═══════════════════════════════════════════

    public static function enrichPrompt(int $wid, int $roomId): string
    {
        $db = self::db();
        $room = $db->queryOne("SELECT target_course_id, cta_url FROM group_coaching_rooms WHERE id = ?", [$roomId]);
        if (!$room || !$room->target_course_id) return '';

        $cid = (int)$room->target_course_id;
        $course = $db->queryOne(
            "SELECT c.title, c.description, c.price, c.target_audience,
                    (SELECT COUNT(*) FROM course_videos cv WHERE cv.course_id = c.id) AS lessons,
                    (SELECT COUNT(*) FROM course_enrollments ce WHERE ce.course_id = c.id) AS enrollments
             FROM courses c WHERE c.id = ?", [$cid]
        );
        if (!$course) return '';

        $prod = $db->queryOne("SELECT price_eur, benefits, pain_points, purchase_url FROM product_catalog WHERE ref_course_id = ? AND webapp_id = ? AND active = 1 LIMIT 1", [$cid, $wid]);
        $price = $prod ? (float)$prod->price_eur : (float)($course->price ?: 0);
        $checkoutUrl = $room->cta_url ?: ($prod->purchase_url ?? '');

        $tools = $db->query("SELECT name, icon FROM course_tools WHERE course_id = ? AND code_status = 'ready' AND active = 1", [$cid]);
        $toolList = !empty($tools) ? implode(', ', array_map(fn($t) => ($t->icon ?: "\xF0\x9F\x9B\xA0") . ' ' . $t->name, $tools)) : '';

        $block = "\n\n--- VERKAUFS-INTELLIGENZ (nur wenn es NATUERLICH passt) ---\n"
            . "KURS: \"{$course->title}\" ({$course->lessons} Lektionen, " . number_format($price, 0, ',', '.') . " EUR)\n"
            . ($course->description ? "Beschreibung: " . mb_substr($course->description, 0, 200) . "\n" : '')
            . ($prod && $prod->benefits ? "Vorteile: {$prod->benefits}\n" : '')
            . ($toolList ? "Bonus-Tools inklusive: {$toolList}\n" : '')
            . ((int)$course->enrollments > 3 ? "Social Proof: {$course->enrollments} Teilnehmer\n" : '')
            . ($checkoutUrl ? "Checkout: {$checkoutUrl}\n" : '')
            . "\nEINWANDBEHANDLUNG:\n"
            . "- \"Zu teuer\" → Wert betonen, Tools als Bonus, ggf. Ratenzahlung erwaehnen\n"
            . "- \"Keine Zeit\" → \"Videos sind 5-10 Min, flexibel abrufbar\"\n"
            . "- \"Unsicher\" → \"Die ersten 2 Videos sind kostenlos — probier rein!\"\n"
            . "- \"Spaeter\" → \"Klar!\" Punkt. Nicht draengen.\n\n"
            . "REGELN: Empfehle den Kurs NUR wenn ein Teilnehmer eine Frage stellt die der Kurs beantwortet.\n"
            . "Nie pushy. Mehrwert zuerst. Checkout-Link nur wenn genuines Interesse da ist.\n";

        return $block;
    }

    // ═══════════════════════════════════════════
    // 3. Follow-up nach Session-Ende
    // ═══════════════════════════════════════════

    public static function followUpAfterSession(int $roomId): int
    {
        $db = self::db();
        $room = $db->queryOne("SELECT webapp_id, title, target_course_id FROM group_coaching_rooms WHERE id = ? AND status = 'ended'", [$roomId]);
        if (!$room || !$room->target_course_id) return 0;

        $wid = (int)$room->webapp_id;
        $cid = (int)$room->target_course_id;

        // Teilnehmer die den Kurs NICHT gekauft haben
        $nonBuyers = $db->query(
            "SELECT p.user_id, u.first_name, u.name
             FROM group_coaching_participants p
             JOIN users u ON p.user_id = u.id
             WHERE p.room_id = ?
               AND p.user_id NOT IN (SELECT ce.user_id FROM course_enrollments ce WHERE ce.course_id = ?)
               AND p.messages_sent > 0",
            [$roomId, $cid]
        );
        if (empty($nonBuyers)) return 0;

        $course = $db->queryOne("SELECT title FROM courses WHERE id = ?", [$cid]);
        $courseTitle = $course->title ?? 'Kurs';
        $admin = $db->queryOne("SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'admin' LIMIT 1", [$wid]);
        if (!$admin) return 0;

        $sent = 0;
        foreach ($nonBuyers as $member) {
            $firstName = $member->first_name ?: explode(' ', $member->name ?? '')[0] ?: 'Hey';

            $db->insert(
                "INSERT INTO notifications (user_id, webapp_id, type, title, message, link, is_read, created_at) VALUES (?, ?, 'gc_followup', ?, ?, ?, 0, NOW())",
                [
                    $member->user_id, $wid,
                    "\xF0\x9F\x92\xAC Workshop-Nachbereitung",
                    "{$firstName}, hattest du noch Fragen zu \"{$courseTitle}\"? Schreib mir gerne!",
                    "/group-coaching/{$roomId}",
                ]
            );
            $sent++;
        }

        return $sent;
    }
}
