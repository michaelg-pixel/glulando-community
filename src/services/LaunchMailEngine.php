<?php
/**
 * glulando.de — Launch Mail Engine v1.0
 *
 * KI-getriebene, verhaltensbasierte Launch-Mails.
 * Wiederverwendbar fuer alle Community-Launches (11.6., 11.9., usw.).
 *
 * Cron: stuendlich via run.php -> runLaunchMailEngine()
 *
 * Logik:
 *   1) Status pro Launch updaten (Sold-out -> ggf. Welle 2, Ablauf -> closed)
 *   2) Erreichbare Empfaenger laden (Community-Mitglieder mit Email, nicht-fake)
 *   3) Pro User: Segment klassifizieren -> Versand-Entscheidung -> KI-Mail -> Versand -> Log
 *
 * Anti-Spam:
 *   - max 1 Mail / 36h pro User pro Launch
 *   - max 5 Mails total pro User pro Launch
 *   - Quiet Hours 22:00-08:00 (Versand pausiert)
 *   - Skip nach Kauf
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class LaunchMailEngine
{
    private const MAX_MAILS_PER_USER = 5;
    private const COOLDOWN_HOURS = 36;
    private const QUIET_START = 22;
    private const QUIET_END = 8;
    private const BATCH_SIZE = 30;  // Max Mails pro Cron-Tick (API-Schonung)

    private Database $db;
    private AiService $ai;
    private MailService $mail;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->ai = new AiService();
        $this->mail = new MailService();
    }

    public function runForActiveLaunches(): array
    {
        $hour = (int)date('G');
        if ($hour < self::QUIET_END || $hour >= self::QUIET_START) {
            return ['skipped' => 'quiet_hours'];
        }

        $launches = $this->db->query(
            "SELECT * FROM launches
             WHERE status IN ('prelaunch','active','sold_out')
               AND prelaunch_starts_at <= NOW()
               AND ends_at >= DATE_SUB(NOW(), INTERVAL 1 DAY)"
        );

        $totals = ['launches' => 0, 'sent' => 0, 'skipped' => 0, 'errors' => 0];
        foreach ($launches as $l) {
            $stats = $this->processLaunch($l);
            $totals['launches']++;
            $totals['sent']   += $stats['sent'];
            $totals['skipped']+= $stats['skipped'];
            $totals['errors'] += $stats['errors'];
        }
        return $totals;
    }

    private function processLaunch(object $l): array
    {
        $stats = ['sent' => 0, 'skipped' => 0, 'errors' => 0];

        // 1) Status-Refresh
        $l = $this->refreshLaunchStatus($l);
        if (in_array($l->status, ['draft','closed'])) {
            return $stats;
        }

        // 2) Empfaenger laden — Community-Mitglieder mit Email, nicht gekauft
        $candidates = $this->db->query(
            "SELECT u.id, u.email, u.name, u.created_at AS joined_at
             FROM users u
             JOIN user_community_memberships ucm ON ucm.user_id = u.id
             WHERE ucm.webapp_id = ?
               AND u.email IS NOT NULL AND u.email != ''
               AND (ucm.muted = 0 OR ucm.muted IS NULL)
               AND u.id NOT IN (SELECT user_id FROM launch_purchases WHERE launch_id = ? AND user_id IS NOT NULL)
             ORDER BY u.created_at DESC
             LIMIT 500",
            [$l->webapp_id, $l->id]
        );

        if (empty($candidates)) return $stats;

        $remaining = max(0, (int)$l->seats_total - (int)$l->seats_sold);
        $sentThisTick = 0;

        foreach ($candidates as $u) {
            if ($sentThisTick >= self::BATCH_SIZE) break;

            $decision = $this->shouldSendNow((int)$l->id, (int)$u->id);
            if (!$decision['ok']) { $stats['skipped']++; continue; }

            $segment = $this->classifySegment($l, $u);
            // Phase-Gate: in Pre-Launch nur warm-up Segmente, in active ALLE
            if ($l->status === 'prelaunch' && !in_array($segment, ['warmup','engaged'])) {
                $stats['skipped']++;
                continue;
            }

            try {
                $mail = $this->generateMailWithAi($l, $u, $segment, $remaining);
                if (empty($mail['subject']) || empty($mail['body'])) {
                    $stats['skipped']++;
                    continue;
                }

                $ok = $this->mail->send(
                    $u->email,
                    $u->name ?: 'Mitglied',
                    $mail['subject'],
                    $this->wrapBody($mail['body'], $l->product_url ?? '')
                );

                if ($ok) {
                    $this->db->insert(
                        "INSERT INTO launch_mail_log (launch_id, user_id, segment, subject, body, sent_at)
                         VALUES (?, ?, ?, ?, ?, NOW())",
                        [$l->id, $u->id, $segment, mb_substr($mail['subject'], 0, 300), $mail['body']]
                    );
                    $stats['sent']++;
                    $sentThisTick++;
                } else {
                    $stats['errors']++;
                }
            } catch (\Throwable $e) {
                error_log("[LaunchMailEngine] launch={$l->id} user={$u->id}: " . $e->getMessage());
                $stats['errors']++;
            }
        }

        return $stats;
    }

    private function refreshLaunchStatus(object $l): object
    {
        $now = time();
        $status = $l->status;

        if ($status === 'draft') return $l;
        if ($now > strtotime($l->ends_at)) {
            $this->db->execute("UPDATE launches SET status='closed' WHERE id=?", [$l->id]);
            $l->status = 'closed';
            return $l;
        }
        if ((int)$l->seats_sold >= (int)$l->seats_total) {
            if ($status !== 'sold_out') {
                $this->db->execute("UPDATE launches SET status='sold_out' WHERE id=?", [$l->id]);
                $l->status = 'sold_out';
            }
            return $l;
        }
        if ($status === 'prelaunch' && $now >= strtotime($l->starts_at)) {
            $this->db->execute("UPDATE launches SET status='active' WHERE id=?", [$l->id]);
            $l->status = 'active';
        } elseif ($status === 'sold_out' && (int)$l->seats_sold < (int)$l->seats_total) {
            // Welle 2+ wurde aufgestockt -> wieder active
            $this->db->execute("UPDATE launches SET status='active' WHERE id=?", [$l->id]);
            $l->status = 'active';
        }
        return $l;
    }

    private function shouldSendNow(int $launchId, int $userId): array
    {
        $row = $this->db->queryOne(
            "SELECT COUNT(*) AS total, MAX(sent_at) AS last_at
             FROM launch_mail_log WHERE launch_id=? AND user_id=?",
            [$launchId, $userId]
        );
        $total = (int)($row->total ?? 0);
        if ($total >= self::MAX_MAILS_PER_USER) return ['ok' => false, 'reason' => 'max_reached'];
        if ($row->last_at && (time() - strtotime($row->last_at)) < self::COOLDOWN_HOURS * 3600) {
            return ['ok' => false, 'reason' => 'cooldown'];
        }
        return ['ok' => true];
    }

    private function classifySegment(object $l, object $u): string
    {
        // Hat User die Salespage besucht? (funnel_step_views — kann leer sein)
        $visits = 0;
        if (!empty($l->product_url)) {
            $r = $this->db->queryOne(
                "SELECT COUNT(*) AS c FROM funnel_step_views WHERE webapp_id=? AND user_id=? AND visited_at > ?",
                [$l->webapp_id, $u->id, $l->prelaunch_starts_at]
            );
            $visits = (int)($r->c ?? 0);
        }

        // Engagement in Community (Posts/Comments seit Pre-Launch)
        $r = $this->db->queryOne(
            "SELECT (SELECT COUNT(*) FROM posts WHERE user_id=? AND webapp_id=? AND created_at > ?) AS p,
                    (SELECT COUNT(*) FROM comments WHERE user_id=? AND webapp_id=? AND created_at > ?) AS c",
            [$u->id, $l->webapp_id, $l->prelaunch_starts_at, $u->id, $l->webapp_id, $l->prelaunch_starts_at]
        );
        $engagement = (int)($r->p ?? 0) + (int)($r->c ?? 0);

        // Vorherige Launch-Mails geoeffnet?
        $r = $this->db->queryOne(
            "SELECT COUNT(*) AS sent, SUM(opened_at IS NOT NULL) AS opened
             FROM launch_mail_log WHERE launch_id=? AND user_id=?",
            [$l->id, $u->id]
        );
        $prevSent = (int)($r->sent ?? 0);
        $prevOpened = (int)($r->opened ?? 0);

        // Klassifikation (heuristisch — KI bekommt diese Signale spaeter mit)
        if ($visits >= 2) return 'hot_lead';
        if ($visits >= 1) return 'warm_lead';
        if ($prevSent >= 2 && $prevOpened === 0) return 'silent';
        if ($engagement >= 2) return 'engaged';
        if ($prevSent === 0) return 'warmup';
        return 'standard';
    }

    private function generateMailWithAi(object $l, object $u, string $segment, int $remaining): array
    {
        $tone = trim($l->tone ?? '');
        $product = trim($l->product_description ?? $l->name);
        $name = $u->name ?: 'Mitglied';
        $hoursLeft = max(0, (int)((strtotime($l->ends_at) - time()) / 3600));

        $phaseHint = match($l->status) {
            'prelaunch' => "Pre-Launch — kein Verkauf, nur Vorfreude/Klarheit. Launch beginnt am " . date('d.m.Y H:i', strtotime($l->starts_at)) . ".",
            'active'    => "Launch ist offen. {$remaining} von {$l->seats_total} Plaetzen frei. Endet in {$hoursLeft}h.",
            'sold_out'  => "Aktuelle Welle ausverkauft. KEIN Druck — Wartelisten-Hinweis.",
            default     => "",
        };

        $segmentHint = match($segment) {
            'hot_lead'  => "User hat Salespage mehrfach besucht aber nicht gekauft. Direkt aufs Zoegern eingehen, eine konkrete Frage stellen.",
            'warm_lead' => "User hat Salespage einmal besucht. Sanfter Reminder, Mehrwert vor Verkauf.",
            'silent'    => "User oeffnet nichts. Anderer Hook noetig — Subject muss neugierig machen, kurzer Body.",
            'engaged'   => "User ist aktiv in der Community. Wertschaetzung, persoenlicher Ton.",
            'warmup'    => "Erste Mail. Kein Verkauf — Vorfreude und Klarheit was kommt.",
            default     => "Standard-Member.",
        };

        $system = "Du schreibst Launch-Mails fuer eine Community auf glulando.de.\n"
                . "Stil: persoenlich, ehrlich, kein Marketing-Geschwurbel, KEINE Emojis im Subject.\n"
                . "Sprache: Deutsch, du-Form.\n"
                . ($tone ? "Tonalitaet: {$tone}\n" : "")
                . "Antwort-Format: NUR ein JSON-Objekt, keine Erklaerung drumherum.\n"
                . "Format: {\"subject\":\"...\",\"body\":\"<p>...</p>\"}\n"
                . "Body als HTML mit <p>-Tags. Maximal 5 kurze Absaetze. Kein eigener CTA-Button — der wird automatisch angehaengt.";

        $user = "Empfaenger: {$name}\n"
              . "Produkt/Angebot: {$product}\n"
              . "Phase: {$phaseHint}\n"
              . "Segment: {$segment} — {$segmentHint}\n"
              . "Plaetze frei: {$remaining}\n\n"
              . "Schreibe Subject + Body. NUR JSON.";

        $model = $this->ai->resolveModel((int)$l->webapp_id, 'coaching');
        $resp = $this->ai->chat($system, [['role'=>'user','content'=>$user]], $model, (int)$l->webapp_id, 0.8, 700);
        $content = $resp['content'] ?? '';

        // JSON extrahieren
        if (preg_match('/\{.*\}/s', $content, $m)) $content = $m[0];
        $parsed = json_decode($content, true);
        if (!is_array($parsed)) return ['subject' => '', 'body' => ''];

        return [
            'subject' => trim($parsed['subject'] ?? ''),
            'body'    => trim($parsed['body'] ?? ''),
        ];
    }

    private function wrapBody(string $body, string $ctaUrl): string
    {
        if (empty($ctaUrl)) return $body;
        $btn = "<table role='presentation' cellspacing='0' cellpadding='0' style='margin:24px 0;'>"
             . "<tr><td style='background:#4f46e5;border-radius:8px;padding:14px 28px;'>"
             . "<a href='" . htmlspecialchars($ctaUrl) . "' style='color:#fff;text-decoration:none;font-weight:600;font-size:16px;'>Mehr erfahren</a>"
             . "</td></tr></table>";
        return $body . $btn;
    }

    /** Wird vom Stripe/Digistore-Webhook aufgerufen, wenn ein Kauf einem Launch zuzuordnen ist. */
    public static function recordPurchase(int $launchId, ?int $userId, string $email, int $amountCents, string $source, string $externalId = ''): bool
    {
        $db = Database::getInstance();
        try {
            $db->insert(
                "INSERT INTO launch_purchases (launch_id, user_id, email, amount_cents, source, external_id, purchased_at)
                 VALUES (?, ?, ?, ?, ?, ?, NOW())",
                [$launchId, $userId, $email, $amountCents, $source, $externalId ?: null]
            );
            $db->execute("UPDATE launches SET seats_sold = seats_sold + 1 WHERE id = ?", [$launchId]);
            return true;
        } catch (\Throwable $e) {
            error_log("[LaunchMailEngine] recordPurchase: " . $e->getMessage());
            return false;
        }
    }
}
