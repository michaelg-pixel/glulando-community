<?php
/**
 * glulando.de — Winback Automation Service v1.1
 * v1.1 26.06.2026: Rolle erweitert von u.role='member' auf
 *       u.role IN ('member','free'). Grund: In Lite registrieren sich
 *       Community-Mitglieder als 'free' (DOI). Mit der alten 'member'-only
 *       Bedingung wurde die gesamte Zielgruppe (inaktive Free-Member)
 *       uebersprungen -> Winback feuerte faktisch nie. Logik/Eskalation
 *       unveraendert.
 * v1.0: Erkennt inaktive Members und startet automatische Rettungs-Kette:
 *
 * Tag 7:  Push-Notification ("Du fehlst uns!")
 * Tag 14: Persoenliche KI-Chat-Nachricht
 * Tag 21: Rabatt-Coupon fuer naechsten Kurs
 * Tag 30: KI-Anruf (nur bei Premium + Consent + Telefon)
 *
 * Cron: taeglich (daily) — cron/process-winback.php
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WinbackAutomationService
{
    private Database $db;
    public function __construct() { $this->db = Database::getInstance(); }

    public function run(): array
    {
        $stats = ['push' => 0, 'dm' => 0, 'coupon' => 0, 'call' => 0, 'skipped' => 0];

        $webapps = $this->db->query("SELECT w.id, w.name, w.bubble_coach_name FROM webapps w JOIN community_ai_config c ON c.webapp_id = w.id WHERE w.status = 'active' AND c.enabled = 1");

        foreach ($webapps ?: [] as $wa) {
            $wid = (int)$wa->id;
            $coachName = $wa->bubble_coach_name ?: $wa->name ?: 'Coach';

            // Inaktive Members finden (letzte Aktivitaet = letzter Post/Comment/Login)
            // v1.1: role IN ('member','free') — Free-Member sind in Lite die
            // eigentliche Community-Zielgruppe (DOI-Registrierung).
            $inactive = $this->db->query(
                "SELECT u.id, u.first_name, u.name, u.phone, u.access_level,
                        DATEDIFF(NOW(), GREATEST(
                            COALESCE(u.last_login_at, u.created_at),
                            COALESCE((SELECT MAX(p.created_at) FROM posts p WHERE p.user_id = u.id), '2000-01-01'),
                            COALESCE((SELECT MAX(cm.created_at) FROM chat_messages cm WHERE cm.user_id = u.id), '2000-01-01')
                        )) AS inactive_days
                 FROM users u
                 JOIN webapps w ON w.tenant_id = u.tenant_id
                 WHERE w.id = ? AND u.role IN ('member','free')
                   AND u.status = 'active'
                   AND u.created_at < DATE_SUB(NOW(), INTERVAL 14 DAY)
                 HAVING inactive_days >= 7
                 ORDER BY inactive_days DESC LIMIT 50", [$wid]
            );

            foreach ($inactive ?: [] as $m) {
                $uid = (int)$m->id;
                $days = (int)$m->inactive_days;
                $firstName = $m->first_name ?: explode(' ', $m->name ?? '')[0] ?: '';

                // Schon eine Aktion in diesem Zeitfenster?
                $recent = $this->db->queryOne(
                    "SELECT id FROM winback_actions WHERE webapp_id = ? AND user_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 6 DAY)", [$wid, $uid]
                );
                if ($recent) { $stats['skipped']++; continue; }

                if ($days >= 30 && $m->access_level === 'premium') {
                    // Tag 30+: KI-Anruf (nur Premium mit Telefon + Consent)
                    if ($this->scheduleWinbackCall($wid, $uid, $m, $coachName)) {
                        $this->logAction($wid, $uid, $days, 'call');
                        $stats['call']++;
                    } else {
                        $this->sendCoupon($wid, $uid, $firstName, $coachName, $days);
                        $stats['coupon']++;
                    }
                } elseif ($days >= 21) {
                    // Tag 21-29: Rabatt-Coupon
                    $this->sendCoupon($wid, $uid, $firstName, $coachName, $days);
                    $stats['coupon']++;
                } elseif ($days >= 14) {
                    // Tag 14-20: Persoenliche KI-Nachricht
                    $this->sendPersonalDm($wid, $uid, $firstName, $coachName);
                    $stats['dm']++;
                } elseif ($days >= 7) {
                    // Tag 7-13: Push-Notification
                    $this->sendWinbackPush($wid, $uid, $firstName, $coachName);
                    $stats['push']++;
                }
            }
        }
        return $stats;
    }

    private function sendWinbackPush(int $wid, int $uid, string $name, string $coach): void
    {
        $messages = [
            "{$name}, wir vermissen dich! {$coach} hat neue Inhalte fuer dich.",
            "Hey {$name}! Die Community wartet auf dich. Schau mal rein!",
            "{$name}, dein Fortschritt wartet auf dich. Mach heute weiter!",
        ];
        $msg = $messages[array_rand($messages)];
        try {
            (new PushService())->sendToUser($uid, $wid, 'Wir vermissen dich!', $msg, '/dashboard');
        } catch (\Throwable $e) {}
        $this->logAction($wid, $uid, 7, 'push', ['message' => $msg]);
    }

    private function sendPersonalDm(int $wid, int $uid, string $name, string $coach): void
    {
        $admin = $this->db->queryOne("SELECT id FROM users WHERE tenant_id = (SELECT tenant_id FROM webapps WHERE id = ?) AND role = 'admin' LIMIT 1", [$wid]);
        if (!$admin) return;

        // KI-generierte persoenliche Nachricht
        $prompt = "Du bist {$coach}. Schreibe eine kurze, persoenliche Nachricht an {$name} der seit 2 Wochen nicht mehr aktiv war. Max 3 Saetze. Motivierend, nicht vorwurfsvoll. Frage was los ist.";
        try {
            $ai = new AiService();
            $r = $ai->chat($prompt, [['role' => 'user', 'content' => 'Schreibe die Nachricht.']], '', $wid, 0.9, 150);
            $content = trim($r['content'] ?? '');
            if (empty($content)) $content = "{$name}, ich habe gemerkt dass du eine Weile nicht da warst. Alles ok? Melde dich gerne!";
        } catch (\Throwable $e) {
            $content = "{$name}, ich habe gemerkt dass du eine Weile nicht da warst. Alles ok? Melde dich gerne!";
        }

        $this->db->insert("INSERT INTO notifications (user_id, webapp_id, type, title, message, link, is_read, created_at) VALUES (?, ?, 'winback_dm', ?, ?, '/dashboard', 0, NOW())",
            [$uid, $wid, "\xF0\x9F\x92\xAC Nachricht von {$coach}", $content]);
        $this->logAction($wid, $uid, 14, 'chat_dm', ['content' => $content]);
    }

    private function sendCoupon(int $wid, int $uid, string $name, string $coach, int $days): void
    {
        // Finde den guenstigsten Premium-Kurs
        $course = $this->db->queryOne(
            "SELECT c.id, c.title, c.price FROM courses c WHERE c.webapp_id = ? AND c.status = 'published' AND c.access_level = 'premium' AND c.price > 0
             AND c.id NOT IN (SELECT ce.course_id FROM course_enrollments ce WHERE ce.user_id = ?)
             ORDER BY c.price ASC LIMIT 1", [$wid, $uid]
        );
        if (!$course) {
            $this->sendPersonalDm($wid, $uid, $name, $coach);
            return;
        }

        $discount = $days >= 28 ? 30 : 20;
        $code = 'WINBACK' . strtoupper(substr(md5($uid . $wid . date('Ymd')), 0, 6));

        $this->db->insert("INSERT INTO notifications (user_id, webapp_id, type, title, message, link, is_read, created_at) VALUES (?, ?, 'winback_coupon', ?, ?, ?, 0, NOW())",
            [$uid, $wid,
             "\xF0\x9F\x8E\x81 {$discount}% Rabatt fuer dich!",
             "{$name}, wir moechten dir den Wiedereinstieg leicht machen: {$discount}% auf \"{$course->title}\" mit Code {$code}",
             "/courses/{$course->id}"]);
        $this->logAction($wid, $uid, $days, 'coupon', ['course_id' => $course->id, 'code' => $code, 'discount' => $discount]);
    }

    private function scheduleWinbackCall(int $wid, int $uid, object $member, string $coach): bool
    {
        if (empty($member->phone)) return false;
        if (!TelephonyDiscoveryService::isConfigured($wid)) return false;
        $consent = $this->db->queryOne("SELECT granted FROM telephony_consents WHERE webapp_id = ? AND user_id = ? AND consent_type = 'outbound_followup' AND granted = 1 AND revoked_at IS NULL", [$wid, $uid]);
        if (!$consent) return false;

        $firstName = $member->first_name ?: explode(' ', $member->name ?? '')[0] ?: '';
        $script = "Du bist {$coach}. {$firstName} war 30+ Tage inaktiv. Frage freundlich wie es geht, ob alles ok ist, und ob du helfen kannst. Max 3 Min. Nicht verkaufen, nur Beziehung pflegen.";

        $this->db->insert(
            "INSERT INTO telephony_scheduled_calls (webapp_id, user_id, call_type, scheduled_at, phone_number, script_prompt, max_duration, status) VALUES (?, ?, 'winback', DATE_ADD(NOW(), INTERVAL 2 HOUR), ?, ?, 3, 'pending')",
            [$wid, $uid, $member->phone, $script]
        );
        return true;
    }

    private function logAction(int $wid, int $uid, int $days, string $type, array $data = []): void
    {
        $this->db->insert("INSERT INTO winback_actions (webapp_id, user_id, inactive_days, action_type, action_data) VALUES (?, ?, ?, ?, ?)",
            [$wid, $uid, $days, $type, !empty($data) ? json_encode($data) : null]);
    }
}
