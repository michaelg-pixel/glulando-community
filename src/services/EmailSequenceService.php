<?php
/**
 * glulando.de — Email Sequence Service v1.7
 * v1.7 01.01.2027: processQueue() beendet Eintraege geloeschter Nutzer.
 *   detectTriggers() ueberspringt Sequenzen ohne Schritte.
 * v1.6 18.06.2026: BUGFIX Button ohne Link. renderCtaButton() machte relative
 *   cta_url (z.B. /community, /login) NICHT absolut — relative Links sind in
 *   Email-Clients ungueltig und werden ignoriert (Button ohne href). Jetzt
 *   werden fuehrende /-Pfade mit APP_URL praefixiert.
 * v1.5 17.06.2026: COMPLIANCE. Pre-Send Marketing-Unsubscribe-Check in
 *   processQueue(). sendRaw() ruft MailService::send() ohne $marketing-Flag
 *   (= transaktional) auf, wodurch Sequenz-Mails die Newsletter-Abmeldung
 *   ignoriert haetten. Da ALLE Sequenzen (registration/inactivity/manual/
 *   course_*) Marketing-/Nurture-Natur sind, wird vor jedem Versand
 *   UnsubscribeService::isUnsubscribed(email,'marketing') geprueft. Abgemeldete
 *   Empfaenger: Enrollment -> 'completed' (kein Versand, kein erneuter Versuch).
 * v1.4 17.06.2026: + inactivity-Trigger (role member/free, last_login NULL od.
 *   >inactive_days, Stopp via still_inactive-Condition).
 * v1.3 12.06.2026: BUGFIX Versand (Umlaute + fehlender CTA-Link).
 * v1.2 30.05.2026: + manual-Trigger member_no_community.
 * v1.1 25.05.2026: still_inactive zaehlt Posts ODER Kommentare als aktiv.
 *
 * Trigger-Typen:
 * - registration:      Willkommens-Serie (3 Emails)
 * - course_complete:   Upsell zum naechsten Kurs
 * - course_stalled:    Motivation bei 20-80% Fortschritt + 5 Tage Pause
 * - workshop_no_buy:   Follow-up nach Workshop ohne Kauf
 * - inactivity:        Reaktivierung inaktiver Mitglieder (DOI, ohne Push)
 * - manual (audience): Mitglieder-Nurture (member_no_community)
 *
 * Cron: hourly — processQueue()
 * Cron: daily  — detectTriggers()
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class EmailSequenceService
{
    private Database $db;
    public function __construct() { $this->db = Database::getInstance(); }

    /** Cron (daily): Neue Trigger erkennen und Members in Sequenzen einschreiben */
    public function detectTriggers(): array
    {
        $stats = ['enrolled' => 0, 'skipped' => 0];
        $sequences = $this->db->query("SELECT * FROM email_sequences WHERE active = 1");
        if (empty($sequences)) return $stats;

        foreach ($sequences as $seq) {
            $wid = (int)$seq->webapp_id;

            // Ohne Schritte nicht einschreiben: der Eintrag wuerde ohne Mail beendet und die
            // Person bekaeme auch spaeter angelegte Schritte nie.
            $firstStep = $this->db->queryOne("SELECT delay_hours FROM email_sequence_steps WHERE sequence_id = ? ORDER BY step_number ASC LIMIT 1", [$seq->id]);
            if (!$firstStep) continue;

            $candidates = $this->findCandidates($seq);

            foreach ($candidates as $uid) {
                // Schon eingeschrieben?
                $exists = $this->db->queryOne("SELECT id FROM email_sequence_enrollments WHERE sequence_id = ? AND user_id = ?", [$seq->id, $uid]);
                if ($exists) { $stats['skipped']++; continue; }

                // User hat Email?
                $user = $this->db->queryOne("SELECT email FROM users WHERE id = ? AND email IS NOT NULL AND email != ''", [$uid]);
                if (!$user) { $stats['skipped']++; continue; }

                $delayH = (int)($firstStep->delay_hours ?? 24);

                $this->db->insert(
                    "INSERT INTO email_sequence_enrollments (sequence_id, user_id, webapp_id, current_step, status, next_send_at, enrolled_at) VALUES (?, ?, ?, 0, 'active', DATE_ADD(NOW(), INTERVAL ? HOUR), NOW())",
                    [$seq->id, $uid, $wid, $delayH]
                );
                $stats['enrolled']++;
            }
        }
        return $stats;
    }

    /** Cron (hourly): Faellige Emails versenden */
    public function processQueue(): array
    {
        $stats = ['sent' => 0, 'completed' => 0, 'failed' => 0];

        // v1.7: Eintraege geloeschter Nutzer beenden. Der JOIN unten liest sie nie,
        // sie blieben sonst fuer immer 'active'. Kontakt-Eintraege (user_id NULL) bleiben.
        $this->db->execute(
            "UPDATE email_sequence_enrollments e LEFT JOIN users u ON u.id = e.user_id
                SET e.status = 'completed', e.completed_at = NOW()
              WHERE e.status = 'active' AND e.user_id IS NOT NULL AND u.id IS NULL"
        );

        $due = $this->db->query(
            "SELECT e.*, s.name AS seq_name, u.email, u.first_name, u.name AS user_name
             FROM email_sequence_enrollments e
             JOIN email_sequences s ON e.sequence_id = s.id
             JOIN users u ON e.user_id = u.id
             WHERE e.status = 'active' AND e.next_send_at <= NOW()
             ORDER BY e.next_send_at ASC LIMIT 30"
        );

        foreach ($due ?: [] as $enrollment) {
            $nextStepNum = (int)$enrollment->current_step + 1;
            $step = $this->db->queryOne(
                "SELECT * FROM email_sequence_steps WHERE sequence_id = ? AND step_number = ?",
                [$enrollment->sequence_id, $nextStepNum]
            );

            if (!$step) {
                // Keine weiteren Steps → Sequenz abgeschlossen
                $this->db->execute("UPDATE email_sequence_enrollments SET status = 'completed', completed_at = NOW() WHERE id = ?", [$enrollment->id]);
                $stats['completed']++;
                continue;
            }

            // v1.5: Marketing-Unsubscribe-Check. sendRaw() laeuft als transaktional
            // (kein $marketing-Flag) und wuerde sonst die Newsletter-Abmeldung
            // ignorieren. Alle Sequenzen sind Marketing/Nurture -> Abgemeldete
            // nicht anschreiben, Enrollment sauber beenden.
            if (UnsubscribeService::isUnsubscribed((string)$enrollment->email, 'marketing')) {
                $this->db->execute("UPDATE email_sequence_enrollments SET status = 'completed', completed_at = NOW() WHERE id = ?", [$enrollment->id]);
                $stats['completed']++;
                continue;
            }

            // Condition-Check (z.B. "not_enrolled:5" = nur senden wenn nicht in Kurs 5)
            if ($step->condition_check && !$this->checkCondition($step->condition_check, (int)$enrollment->user_id, (int)$enrollment->webapp_id)) {
                // Condition nicht erfuellt -> bei Stopp-Conditions Sequenz beenden (converted),
                // sonst nur Step ueberspringen.
                if (in_array($step->condition_check, ['still_inactive', 'not_registered_community'], true)) {
                    $this->db->execute("UPDATE email_sequence_enrollments SET status = 'converted', completed_at = NOW() WHERE id = ?", [$enrollment->id]);
                    $stats['completed']++;
                    continue;
                }
                $this->advanceStep($enrollment, $nextStepNum);
                $stats['completed']++;
                continue;
            }

            // Email personalisieren + senden
            $firstName = $enrollment->first_name ?: explode(' ', $enrollment->user_name ?? '')[0] ?: 'Hey';
            $ctaUrl    = $step->cta_url ?? '';
            $ctaText   = $step->cta_text ?: 'Jetzt ansehen';

            $subject = str_replace('{name}', $firstName, (string)$step->subject);
            $body    = str_replace(['{name}', '{cta_url}', '{cta_text}'], [$firstName, $ctaUrl ?: '#', $ctaText], (string)$step->body_html);

            // v1.3 (1): Umlaute normalisieren (ASCII ae/oe/ue/ss -> echte Umlaute)
            $subject = GermanUmlautFixer::fix($subject);
            $body    = GermanUmlautFixer::fix($body);

            // v1.3 (2): Fehlenden CTA-Button automatisch anhaengen, wenn cta_url
            // gesetzt ist, der Body aber keinen Link enthaelt.
            if ($ctaUrl !== '' && stripos($body, '<a ') === false && strpos($body, '{cta_url}') === false) {
                $body .= $this->renderCtaButton($ctaUrl, $ctaText);
            }

            try {
                $mail = new MailService();
                $mail->sendRaw($enrollment->email, $firstName, $subject, $body, (int)$enrollment->webapp_id);
                $this->advanceStep($enrollment, $nextStepNum);
                $stats['sent']++;
            } catch (\Throwable $e) {
                error_log("[EmailSeq] Send failed: " . $e->getMessage());
                $stats['failed']++;
            }
        }
        return $stats;
    }

    /**
     * v1.3: Mail-tauglicher CTA-Button (table-based, mobil-sicher).
     * v1.6: Relative Pfade (/login) werden zu absoluter URL — relative Links
     *       sind in Email-Clients ungueltig (Button ohne funktionierenden href).
     */
    private function renderCtaButton(string $url, string $text): string
    {
        if ($url !== '' && $url[0] === '/') {
            $url = rtrim(getenv('APP_URL') ?: 'https://glulando.de', '/') . $url;
        }
        $url  = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
        $text = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
        return "<table role=\"presentation\" cellspacing=\"0\" cellpadding=\"0\" style=\"margin:24px 0;\">"
             . "<tr><td style=\"background-color:#4f46e5;border-radius:8px;\">"
             . "<a href=\"{$url}\" style=\"display:inline-block;padding:14px 28px;color:#ffffff;"
             . "text-decoration:none;font-weight:600;font-size:16px;\">{$text}</a>"
             . "</td></tr></table>";
    }

    /** KI generiert eine komplette Email-Sequenz fuer einen Trigger */
    public static function generateSequence(int $wid, string $triggerType, ?int $courseId = null): ?int
    {
        $db = Database::getInstance();
        $templates = self::getTemplate($triggerType, $wid, $courseId);
        if (!$templates) return null;

        $seqId = $db->insert(
            "INSERT INTO email_sequences (webapp_id, name, trigger_type, trigger_config, ai_generated) VALUES (?, ?, ?, ?, 1)",
            [$wid, $templates['name'], $triggerType, json_encode(['course_id' => $courseId])]
        );

        foreach ($templates['steps'] as $i => $step) {
            $db->insert(
                "INSERT INTO email_sequence_steps (sequence_id, step_number, delay_hours, subject, body_html, cta_url, cta_text, condition_check) VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                [$seqId, $i + 1, $step['delay'], $step['subject'], $step['body'], $step['cta_url'] ?? null, $step['cta_text'] ?? null, $step['condition'] ?? null]
            );
        }
        return $seqId;
    }

    // ═══ Interne Methoden ═══

    private function findCandidates(object $seq): array
    {
        $wid = (int)$seq->webapp_id;
        $cfg = json_decode($seq->trigger_config ?? '{}', true);
        $cid = (int)($cfg['course_id'] ?? 0);

        return match ($seq->trigger_type) {
            'registration' => array_map(fn($r) => (int)$r->id, $this->db->query(
                "SELECT u.id FROM users u JOIN webapps w ON w.tenant_id = u.tenant_id WHERE w.id = ? AND u.role = 'member' AND u.created_at > DATE_SUB(NOW(), INTERVAL 2 DAY) AND u.created_at < DATE_SUB(NOW(), INTERVAL 1 HOUR)", [$wid]) ?: []),

            'course_complete' => $cid ? array_map(fn($r) => (int)$r->user_id, $this->db->query(
                "SELECT DISTINCT cp.user_id FROM course_progress cp WHERE cp.course_id = ? AND cp.completed = 1 AND cp.updated_at > DATE_SUB(NOW(), INTERVAL 2 DAY)", [$cid]) ?: []) : [],

            'course_stalled' => $cid ? array_map(fn($r) => (int)$r->user_id, $this->db->query(
                "SELECT cp.user_id FROM course_progress cp WHERE cp.course_id = ? AND cp.completed = 0 AND cp.progress_percent BETWEEN 20 AND 80 AND cp.updated_at < DATE_SUB(NOW(), INTERVAL 5 DAY)", [$cid]) ?: []) : [],

            'workshop_no_buy' => array_map(fn($r) => (int)$r->user_id, $this->db->query(
                "SELECT p.user_id FROM group_coaching_participants p JOIN group_coaching_rooms r ON p.room_id = r.id WHERE r.webapp_id = ? AND r.status = 'ended' AND r.ended_at > DATE_SUB(NOW(), INTERVAL 2 DAY) AND r.target_course_id IS NOT NULL AND p.user_id NOT IN (SELECT ce.user_id FROM course_enrollments ce WHERE ce.course_id = r.target_course_id)", [$wid]) ?: []),

            // v1.4: Reaktivierung inaktiver Mitglieder. Rolle member ODER free
            // (free = kostenloses Mitgliedslevel), status active, Email vorhanden,
            // seit inactive_days (Default 14) nicht eingeloggt ODER nie eingeloggt.
            // admin/superadmin ausgeschlossen. Stopp via still_inactive-Condition.
            'inactivity' => array_map(fn($r) => (int)$r->id, $this->db->query(
                "SELECT u.id FROM users u
                   JOIN webapps w ON w.tenant_id = u.tenant_id
                  WHERE w.id = ?
                    AND u.role IN ('member','free')
                    AND u.status = 'active'
                    AND u.email IS NOT NULL AND u.email <> ''
                    AND (u.last_login_at IS NULL OR u.last_login_at < DATE_SUB(NOW(), INTERVAL ? DAY))
                    AND u.created_at < DATE_SUB(NOW(), INTERVAL 1 HOUR)",
                [$wid, (int)($cfg['inactive_days'] ?? 14)]) ?: []),

            // v1.2: Mitglieder-Nurture. DS24-Kurs-Kaeufer auf webapp_id=1, die NICHT
            // in einer echten Community registriert sind und sich noch nicht eingeloggt
            // haben. Kauf liegt 1h-7d zurueck (Puffer fuer Welcome-Mail + Login).
            'manual' => (($cfg['audience'] ?? '') === 'member_no_community')
                ? array_map(fn($r) => (int)$r->user_id, $this->db->query(
                    "SELECT DISTINCT ce.user_id
                       FROM course_enrollments ce
                       JOIN users u ON u.id = ce.user_id
                      WHERE ce.webapp_id = 1
                        AND ce.created_at > DATE_SUB(NOW(), INTERVAL 7 DAY)
                        AND ce.created_at < DATE_SUB(NOW(), INTERVAL 1 HOUR)
                        AND u.last_login_at IS NULL
                        AND u.email IS NOT NULL AND u.email <> ''
                        AND u.status = 'active'
                        AND NOT EXISTS (
                            SELECT 1 FROM user_community_memberships m
                             WHERE m.user_id = ce.user_id AND m.webapp_id <> 1
                        )", []) ?: [])
                : [],

            default => [],
        };
    }

    private function advanceStep(object $enrollment, int $completedStep): void
    {
        $nextStep = $this->db->queryOne("SELECT delay_hours FROM email_sequence_steps WHERE sequence_id = ? AND step_number = ?", [$enrollment->sequence_id, $completedStep + 1]);
        if ($nextStep) {
            $this->db->execute("UPDATE email_sequence_enrollments SET current_step = ?, next_send_at = DATE_ADD(NOW(), INTERVAL ? HOUR) WHERE id = ?",
                [$completedStep, (int)$nextStep->delay_hours, $enrollment->id]);
        } else {
            $this->db->execute("UPDATE email_sequence_enrollments SET status = 'completed', current_step = ?, completed_at = NOW() WHERE id = ?",
                [$completedStep, $enrollment->id]);
        }
    }

    private function checkCondition(string $condition, int $uid, int $wid): bool
    {
        if (str_starts_with($condition, 'not_enrolled:')) {
            $cid = (int)substr($condition, 13);
            return !$this->db->queryOne("SELECT id FROM course_enrollments WHERE user_id = ? AND course_id = ?", [$uid, $cid]);
        }
        if ($condition === 'still_inactive') {
            // v1.1: aktiv = Post ODER Kommentar in den letzten 3 Tagen.
            // true  = noch inaktiv -> Mail senden
            // false = aktiv geworden -> Step (und Folge-Nudges) ueberspringen
            $active = $this->db->queryOne(
                "SELECT 1 AS x FROM posts WHERE user_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 3 DAY)
                 UNION SELECT 1 FROM comments WHERE user_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 3 DAY) LIMIT 1",
                [$uid, $uid]
            );
            return !$active;
        }
        if ($condition === 'not_registered_community') {
            // v1.2: Stopp-Signal (beides). registriert = Beitritt zu echter Community
            // (membership webapp_id<>1) ODER eingeloggt (last_login_at gesetzt).
            // true  = noch NICHT registriert -> Mail senden
            // false = registriert/aktiv -> Serie beenden
            $registered = $this->db->queryOne(
                "SELECT 1 AS x FROM user_community_memberships WHERE user_id = ? AND webapp_id <> 1
                 UNION SELECT 1 FROM users WHERE id = ? AND last_login_at IS NOT NULL LIMIT 1",
                [$uid, $uid]
            );
            return !$registered;
        }
        return true;
    }

    private static function getTemplate(string $trigger, int $wid, ?int $courseId): ?array
    {
        $db = Database::getInstance();
        $wa = $db->queryOne("SELECT name, bubble_coach_name FROM webapps WHERE id = ?", [$wid]);
        $coach = $wa->bubble_coach_name ?: $wa->name ?: 'Coach';
        $course = $courseId ? $db->queryOne("SELECT title, price FROM courses WHERE id = ?", [$courseId]) : null;

        return match ($trigger) {
            'registration' => ['name' => 'Willkommen', 'steps' => [
                ['delay' => 1, 'subject' => 'Willkommen bei ' . ($wa->name ?? 'uns') . ', {name}!', 'body' => "<p>Hey {name},</p><p>schoen dass du dabei bist! Ich bin {$coach} und freue mich dich zu begleiten.</p><p>Schau dich in der Community um und stell dich gerne vor.</p>", 'cta_url' => '/dashboard', 'cta_text' => 'Zur Community'],
                ['delay' => 48, 'subject' => '{name}, hast du schon reingeschaut?', 'body' => "<p>Hey {name},</p><p>ich wollte kurz nachfragen ob du dich schon umgeschaut hast. Die Community ist der beste Ort um Fragen zu stellen.</p>", 'cta_url' => '/dashboard', 'cta_text' => 'Jetzt starten', 'condition' => 'still_inactive'],
                ['delay' => 120, 'subject' => 'Dein naechster Schritt, {name}', 'body' => "<p>Hey {name},</p><p>viele starten mit unserem beliebtesten Kurs. Schau mal rein!</p>", 'cta_url' => '/courses', 'cta_text' => 'Kurse entdecken', 'condition' => 'still_inactive'],
            ]],
            'course_complete' => ['name' => 'Nach Kurs: ' . ($course->title ?? 'Kurs'), 'steps' => [
                ['delay' => 24, 'subject' => 'Glueckwunsch {name}! Kurs abgeschlossen!', 'body' => "<p>Hey {name},</p><p>du hast \"{$course->title}\" abgeschlossen — stark! Was war dein groesster Aha-Moment?</p>", 'cta_url' => '/dashboard', 'cta_text' => 'Community besuchen'],
                ['delay' => 72, 'subject' => 'Bereit fuer den naechsten Level?', 'body' => "<p>Hey {name},</p><p>nach \"{$course->title}\" empfehle ich dir den naechsten Schritt. Schau dir unsere weiteren Kurse an.</p>", 'cta_url' => '/courses', 'cta_text' => 'Weitere Kurse'],
            ]],
            default => null,
        };
    }
}
