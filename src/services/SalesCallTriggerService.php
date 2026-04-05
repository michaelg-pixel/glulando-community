<?php
/**
 * glulando.de — Sales Call Trigger Service v1.0
 * Automatische KI-Sales-Anrufe nach Gruppencoaching-Sessions.
 *
 * Trigger-Bedingungen (ALLE muessen erfuellt sein):
 * 1. Kurs-Preis >= 197 EUR (High-Ticket)
 * 2. Member war aktiv im Workshop (messages_sent > 0)
 * 3. Member hat NICHT gekauft
 * 4. Member hat Telefonnummer hinterlegt
 * 5. Member hat outbound_sales Consent
 * 6. Telefonie ist fuer die WebApp konfiguriert
 * 7. Kein doppelter Anruf (nicht schon scheduled)
 *
 * Aufruf: SalesCallTriggerService::afterCoachingSession($roomId)
 * Wird aus GcAutonomousSalesService::followUpAfterSession() aufgerufen.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class SalesCallTriggerService
{
    private static function db(): Database { return Database::getInstance(); }

    /**
     * Nach Coaching-Session: Sales-Calls fuer High-Ticket-Kurse planen
     * @return array{scheduled: int, skipped_no_phone: int, skipped_no_consent: int}
     */
    public static function afterCoachingSession(int $roomId): array
    {
        $db = self::db();
        $stats = ['scheduled' => 0, 'skipped_no_phone' => 0, 'skipped_no_consent' => 0, 'skipped_low_price' => 0];

        $room = $db->queryOne(
            "SELECT r.webapp_id, r.title, r.target_course_id, r.ended_at
             FROM group_coaching_rooms r WHERE r.id = ? AND r.status = 'ended'",
            [$roomId]
        );
        if (!$room || !$room->target_course_id) return $stats;

        $wid = (int)$room->webapp_id;
        $cid = (int)$room->target_course_id;

        // Telefonie konfiguriert?
        if (!TelephonyDiscoveryService::isConfigured($wid)) return $stats;

        // Kurs laden + Preis pruefen
        $course = $db->queryOne(
            "SELECT c.title, c.price, cpt.price_eur
             FROM courses c LEFT JOIN course_price_tiers cpt ON cpt.id = c.price_tier_id
             WHERE c.id = ?", [$cid]
        );
        if (!$course) return $stats;

        $price = (float)($course->price_eur ?: $course->price ?: 0);
        if ($price < 197) { $stats['skipped_low_price'] = 1; return $stats; }

        // Checkout-URL bauen
        $checkoutUrl = self::buildCheckoutUrl($db, $wid, $cid);

        // Teilnehmer die aktiv waren aber nicht gekauft haben
        $candidates = $db->query(
            "SELECT p.user_id, u.first_name, u.name, u.phone, p.messages_sent
             FROM group_coaching_participants p
             JOIN users u ON p.user_id = u.id
             WHERE p.room_id = ? AND p.messages_sent > 0
               AND p.user_id NOT IN (SELECT ce.user_id FROM course_enrollments ce WHERE ce.course_id = ?)",
            [$roomId, $cid]
        );
        if (empty($candidates)) return $stats;

        // Letzte Nachrichten des Members im Room laden (fuer personalisierten Call)
        $roomMessages = $db->query(
            "SELECT user_id, content FROM group_coaching_messages
             WHERE room_id = ? AND role = 'user' AND moderation_status = 'approved'
             ORDER BY created_at DESC LIMIT 30",
            [$roomId]
        );
        $memberMsgs = [];
        foreach ($roomMessages as $m) {
            $uid = (int)$m->user_id;
            if (!isset($memberMsgs[$uid])) $memberMsgs[$uid] = [];
            if (count($memberMsgs[$uid]) < 3) $memberMsgs[$uid][] = mb_substr($m->content, 0, 150);
        }

        // Anruf 2h nach Session-Ende planen
        $callTime = date('Y-m-d H:i:s', strtotime($room->ended_at . ' +2 hours'));

        foreach ($candidates as $member) {
            $uid = (int)$member->user_id;
            $phone = trim($member->phone ?? '');

            // Kein Telefon?
            if (empty($phone)) {
                $stats['skipped_no_phone']++;
                // Fallback: Chat-Nachricht statt Anruf
                self::sendChatFollowup($db, $wid, $uid, $course->title, $member->first_name ?: $member->name);
                continue;
            }

            // Consent pruefen
            $consent = $db->queryOne(
                "SELECT granted FROM telephony_consents
                 WHERE webapp_id = ? AND user_id = ? AND consent_type = 'outbound_sales'
                   AND granted = 1 AND revoked_at IS NULL",
                [$wid, $uid]
            );
            if (!$consent) {
                $stats['skipped_no_consent']++;
                self::sendChatFollowup($db, $wid, $uid, $course->title, $member->first_name ?: $member->name);
                continue;
            }

            // Doppelt-Check: Schon ein Call scheduled?
            $existing = $db->queryOne(
                "SELECT id FROM telephony_scheduled_calls
                 WHERE webapp_id = ? AND user_id = ? AND course_id = ?
                   AND status IN ('pending','calling')
                   AND created_at > DATE_SUB(NOW(), INTERVAL 48 HOUR)",
                [$wid, $uid, $cid]
            );
            if ($existing) continue;

            // Call-Script generieren
            $firstName = $member->first_name ?: explode(' ', $member->name ?? '')[0] ?: '';
            $msgs = $memberMsgs[$uid] ?? [];
            $script = self::buildCallScript($firstName, $course->title, $price, $room->title, $msgs, $checkoutUrl);

            // Anruf planen
            $db->insert(
                "INSERT INTO telephony_scheduled_calls (webapp_id, user_id, call_type, course_id, room_id, scheduled_at, phone_number, script_prompt, context_data, max_duration, status, created_at)
                 VALUES (?, ?, 'sales', ?, ?, ?, ?, ?, ?, 5, 'pending', NOW())",
                [$wid, $uid, $cid, $roomId, $callTime, $phone, $script, json_encode([
                    'course_title' => $course->title,
                    'course_price' => $price,
                    'workshop_title' => $room->title,
                    'member_messages' => $msgs,
                    'checkout_url' => $checkoutUrl,
                ])]
            );

            $stats['scheduled']++;
        }

        if ($stats['scheduled'] > 0) {
            error_log("[SalesCallTrigger] Room #{$roomId}: {$stats['scheduled']} Calls geplant, {$stats['skipped_no_phone']} kein Telefon, {$stats['skipped_no_consent']} kein Consent");
        }

        return $stats;
    }

    /** KI-Anruf-Script generieren — personalisiert auf Basis der Workshop-Interaktion */
    private static function buildCallScript(string $firstName, string $courseTitle, float $price, string $workshopTitle, array $memberMessages, string $checkoutUrl): string
    {
        $msgContext = !empty($memberMessages)
            ? "Der Member hat im Workshop folgendes gesagt:\n" . implode("\n", array_map(fn($m) => "- \"{$m}\"", $memberMessages))
            : "Der Member war aktiv im Workshop aber hat keine spezifischen Fragen gestellt.";

        $priceStr = number_format($price, 0, ',', '.') . ' EUR';

        return "WICHTIG — Sprich diese Begruessung IMMER zuerst:
\"Hallo" . ($firstName ? " {$firstName}" : "") . ", hier ist der KI-Assistent. Dies ist ein automatisierter Anruf zu deiner Workshop-Teilnahme. Der Anruf wird nicht aufgezeichnet.\"

KONTEXT:
- Member hat am Workshop \"{$workshopTitle}\" teilgenommen
- Passender Kurs: \"{$courseTitle}\" ({$priceStr})
{$msgContext}

ZIEL: Herausfinden ob der Member noch Fragen hat und den Kurs empfehlen.

ABLAUF (max 5 Minuten):
1. Frage wie der Workshop gefallen hat (1 Min)
2. Beziehe dich auf seine Fragen/Beitraege im Workshop (1 Min)
3. Frage ob er noch offene Punkte hat (1 Min)
4. Wenn er interessiert klingt: Erwaehne den Kurs als naechsten Schritt (1 Min)
5. Biete an, den Checkout-Link per Chat zu schicken (30 Sek)

EINWANDBEHANDLUNG:
- \"Zu teuer\" → \"Ich verstehe. Der Kurs hat {$priceStr} — das sind X EUR pro Lektion. Soll ich dir die ersten kostenlosen Lektionen freischalten?\"
- \"Keine Zeit\" → \"Die Videos sind 5-10 Minuten. Du kannst sie jederzeit schauen.\"
- \"Muss darueber nachdenken\" → \"Klar, kein Problem! Ich schick dir den Link per Chat, dann kannst du in Ruhe schauen.\"
- \"Nein\" → \"Alles gut! Schoenen Tag noch.\" → Gespraech freundlich beenden.

REGELN:
- Maximal 5 Minuten. Nach 4 Min zum Abschluss kommen.
- NIE luegen oder Druck machen.
- Wenn Member nicht interessiert → sofort akzeptieren.
- Am Ende: \"Soll ich dir den Link zum Kurs per Chat schicken?\"
- Wenn ja → Checkout wird automatisch per Chat gesendet.";
    }

    /** Fallback: Chat-Nachricht statt Anruf (kein Telefon/kein Consent) */
    private static function sendChatFollowup(Database $db, int $wid, int $uid, string $courseTitle, string $memberName): void
    {
        $firstName = $memberName ? explode(' ', $memberName)[0] : '';
        $db->insert(
            "INSERT INTO notifications (user_id, webapp_id, type, title, message, link, is_read, created_at) VALUES (?, ?, 'gc_sales_followup', ?, ?, ?, 0, NOW())",
            [$uid, $wid,
             "\xF0\x9F\x8E\xAF Kurz nachgehakt",
             ($firstName ? "{$firstName}, d" : "D") . "u warst beim Workshop dabei — hat dir \"{$courseTitle}\" gefallen? Frag mich gerne!",
             "/dashboard"]
        );
    }

    private static function buildCheckoutUrl(Database $db, int $wid, int $cid): string
    {
        $prod = $db->queryOne("SELECT purchase_url FROM product_catalog WHERE ref_course_id = ? AND webapp_id = ? AND active = 1 LIMIT 1", [$cid, $wid]);
        if ($prod && !empty($prod->purchase_url)) return $prod->purchase_url;
        $tn = $db->queryOne("SELECT subdomain FROM tenants WHERE id = (SELECT tenant_id FROM webapps WHERE id = ?)", [$wid]);
        return "https://" . ($tn->subdomain ?? 'app') . ".glulando.de/courses/{$cid}/checkout";
    }
}
