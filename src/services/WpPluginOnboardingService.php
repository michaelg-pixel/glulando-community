<?php
/**
 * glulando.de — WpPluginOnboardingService v1.0 (20.05.2026)
 *
 * Onboarding-Email-Sequenz nach Plugin-Kauf:
 *   Day 1  -> "Bist du losgekommen?" (Erste Hilfe)
 *   Day 3  -> "Brauchst du Hilfe?" (Q&A-Space CTA)
 *   Day 7  -> "Review/Feedback erbeten" (Trustbuilder)
 *   Day 14 -> "Andere Plugins entdecken" (Cross-Sell)
 *
 * Trigger: WpPluginLicenseService -> scheduleSequence($licenseId)
 * Worker:  Stuendlicher Cron -> processPending()
 *
 * Verhalten:
 *   - Trial-Lizenzen: KEINE Sequence
 *   - Bundle: 1 Sequence pro Bundle (nicht pro Item)
 *     -> getriggert auf 1. Bundle-Lizenz, andere bekommen skipped
 *   - Refund: alle pending Steps -> cancelled
 *
 * Idempotenz: UNIQUE(license_id, step) verhindert Doppel-Eintraege.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WpPluginOnboardingService
{
    private const DAYS = ['day1' => 1, 'day3' => 3, 'day7' => 7, 'day14' => 14];

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * Schedulet alle 4 Onboarding-Mails fuer eine Lizenz.
     * Trial-Lizenzen werden uebersprungen.
     */
    public function scheduleSequence(int $licenseId): bool
    {
        if ($licenseId <= 0) return false;

        $lic = $this->db->queryOne(
            "SELECT id, plan, status FROM wp_plugin_licenses WHERE id = ?",
            [$licenseId]
        );
        if (!$lic) return false;
        if ($lic->plan === 'trial') return false;
        if ($lic->status !== 'active') return false;

        $now = time();
        foreach (self::DAYS as $step => $days) {
            $sendAt = date('Y-m-d H:i:s', $now + $days * 86400);
            try {
                $this->db->insert(
                    "INSERT INTO wp_plugin_onboarding_emails
                        (license_id, step, scheduled_at, status)
                     VALUES (?, ?, ?, 'pending')",
                    [$licenseId, $step, $sendAt]
                );
            } catch (\PDOException $e) {
                // UNIQUE-Duplikat -> bereits gescheduled, ignorieren
                if ($e->getCode() !== '23000') {
                    error_log("[WpPluginOnboarding] Schedule-Fehler: " . $e->getMessage());
                }
            }
        }
        return true;
    }

    /**
     * Cancelt alle pending Steps einer Lizenz (z.B. bei Refund).
     */
    public function cancelSequence(int $licenseId): int
    {
        if ($licenseId <= 0) return 0;
        return $this->db->execute(
            "UPDATE wp_plugin_onboarding_emails
                SET status = 'cancelled'
              WHERE license_id = ? AND status = 'pending'",
            [$licenseId]
        );
    }

    /**
     * Cron-Methode: holt faellige Mails + sendet sie.
     * Stuendlicher Cron via cli/cron-hourly.php aufrufen.
     */
    public function processPending(int $limit = 50): array
    {
        $due = $this->db->query(
            "SELECT o.id AS onb_id, o.step, o.license_id,
                    l.customer_email, l.license_key, l.plan,
                    l.ds24_order_id,
                    p.id AS plugin_id, p.name AS plugin_name, p.slug AS plugin_slug,
                    p.support_space_id, p.current_version
               FROM wp_plugin_onboarding_emails o
               JOIN wp_plugin_licenses l ON l.id = o.license_id
               JOIN wp_plugins p ON p.id = l.plugin_id
              WHERE o.status = 'pending'
                AND o.scheduled_at <= NOW()
                AND l.status = 'active'
           ORDER BY o.scheduled_at ASC
              LIMIT ?",
            [$limit]
        );

        $sent = 0; $failed = 0; $skipped = 0;
        foreach ($due as $row) {
            // Skip wenn Lizenz gleichzeitig refunded/expired wurde
            if (!in_array($row->plan, ['trial']) && !empty($row->customer_email)) {
                $supportLink = $this->buildSupportLink($row->support_space_id);
                $ok = $this->sendStepEmail(
                    (string)$row->step,
                    (string)$row->customer_email,
                    (string)$row->plugin_name,
                    (string)$row->plugin_slug,
                    (string)$row->license_key,
                    $supportLink
                );

                if ($ok) {
                    $this->db->execute(
                        "UPDATE wp_plugin_onboarding_emails
                            SET status = 'sent', sent_at = NOW()
                          WHERE id = ?",
                        [(int)$row->onb_id]
                    );
                    $sent++;
                } else {
                    $this->db->execute(
                        "UPDATE wp_plugin_onboarding_emails
                            SET status = 'failed',
                                error_message = 'Mail-Versand fehlgeschlagen'
                          WHERE id = ?",
                        [(int)$row->onb_id]
                    );
                    $failed++;
                }
            } else {
                $this->db->execute(
                    "UPDATE wp_plugin_onboarding_emails
                        SET status = 'cancelled'
                      WHERE id = ?",
                    [(int)$row->onb_id]
                );
                $skipped++;
            }
        }

        return ['sent' => $sent, 'failed' => $failed, 'skipped' => $skipped, 'total' => count($due)];
    }

    private function buildSupportLink($spaceId): ?string
    {
        if (!$spaceId) return null;
        $spaceId = (int)$spaceId;
        if ($spaceId <= 0) return null;
        $row = $this->db->queryOne(
            "SELECT id FROM community_spaces
              WHERE id = ? AND status = 'active'
                AND (is_archived = 0 OR is_archived IS NULL) LIMIT 1",
            [$spaceId]
        );
        return $row ? 'https://community.glulando.de/spaces/' . $spaceId : null;
    }

    private function sendStepEmail(string $step, string $email, string $pluginName,
                                    string $pluginSlug, string $licenseKey,
                                    ?string $supportLink): bool
    {
        try {
            $ms = new \Glulando\Services\MailService();
            if (!$ms->isConfigured()) return false;

            $template = $this->renderTemplate($step, $pluginName, $pluginSlug, $licenseKey, $supportLink);
            if (!$template) return false;

            return $ms->send($email, 'Hallo', $template['subject'], $template['html']);
        } catch (\Throwable $e) {
            error_log("[WpPluginOnboarding] Mail-Fehler ({$step}): " . $e->getMessage());
            return false;
        }
    }

    private function renderTemplate(string $step, string $pluginName, string $pluginSlug,
                                     string $licenseKey, ?string $supportLink): ?array
    {
        $pluginEsc = htmlspecialchars($pluginName, ENT_QUOTES, 'UTF-8');
        $slugEsc   = htmlspecialchars($pluginSlug, ENT_QUOTES, 'UTF-8');
        $keyEsc    = htmlspecialchars($licenseKey, ENT_QUOTES, 'UTF-8');

        $supportBtn = $supportLink
            ? "<div style='text-align:center;margin:18px 0'><a href='" . htmlspecialchars($supportLink, ENT_QUOTES, 'UTF-8') . "' style='display:inline-block;background:#4f46e5;color:#fff;text-decoration:none;font-weight:600;font-size:14px;padding:10px 20px;border-radius:6px'>\u{1F4AC} Zum Q&amp;A-Bereich</a></div>"
            : '';

        return match ($step) {
            'day1'  => $this->tplDay1($pluginEsc, $keyEsc, $supportBtn),
            'day3'  => $this->tplDay3($pluginEsc, $supportBtn),
            'day7'  => $this->tplDay7($pluginEsc, $slugEsc),
            'day14' => $this->tplDay14($pluginEsc),
            default => null,
        };
    }

    private function wrap(string $title, string $color, string $bodyHtml): array
    {
        $titleEsc = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        $html = "<!DOCTYPE html><html><body style='margin:0;background:#f4f4f5;font-family:sans-serif'>"
            . "<table width='100%' style='background:#f4f4f5;padding:32px 16px'><tr><td align='center'>"
            . "<table width='560' style='background:#fff;border-radius:8px;overflow:hidden'>"
            . "<tr><td style='background:{$color};padding:20px 24px;color:#fff;font-size:18px;font-weight:700'>{$titleEsc}</td></tr>"
            . "<tr><td style='padding:28px 24px;font-size:15px;line-height:1.6;color:#475569'>"
            . $bodyHtml
            . "<p style='font-size:12px;color:#94a3b8;margin-top:24px;border-top:1px solid #e2e8f0;padding-top:14px'>"
            . "Du erh\u00e4ltst diese Mail weil du eine Plugin-Lizenz bei Glulando gekauft hast.</p>"
            . "</td></tr></table></td></tr></table></body></html>";
        return ['html' => $html];
    }

    private function tplDay1(string $pluginEsc, string $keyEsc, string $supportBtn): array
    {
        $subject = "\u{1F914} Schon installiert? Hilfe zu {$pluginEsc}";
        $body = "<h2 style='margin:0 0 14px;font-size:20px;color:#1e293b'>Geht alles glatt?</h2>"
            . "<p>Falls du <strong>{$pluginEsc}</strong> noch nicht installiert hast \u2014 hier in 3 Schritten:</p>"
            . "<ol style='padding-left:20px;line-height:1.8'>"
            . "<li>WordPress \u2192 Plugins \u2192 <em>Installieren</em></li>"
            . "<li>ZIP hochladen \u2192 aktivieren</li>"
            . "<li>Settings \u2192 Lizenz-Key einf\u00fcgen:</li>"
            . "</ol>"
            . "<div style='background:#f8fafc;border-radius:6px;padding:12px;text-align:center;margin:12px 0'>"
            . "<code style='font-size:14px;color:#1E40AF;font-family:monospace'>{$keyEsc}</code></div>"
            . $supportBtn
            . "<p style='font-size:13px;color:#64748b'>Klemmt etwas? Antworte einfach auf diese Mail.</p>";
        $r = $this->wrap('Tag 1 - Installation', '#3b82f6', $body);
        return ['subject' => $subject, 'html' => $r['html']];
    }

    private function tplDay3(string $pluginEsc, string $supportBtn): array
    {
        $subject = "\u{1F4AC} Funktioniert {$pluginEsc} f\u00fcr dich?";
        $body = "<h2 style='margin:0 0 14px;font-size:20px;color:#1e293b'>Erste Erfahrungen?</h2>"
            . "<p>Du hast <strong>{$pluginEsc}</strong> jetzt 3 Tage in Verwendung. Wie l\u00e4uft's?</p>"
            . "<p>Falls du eine Frage hast oder etwas h\u00e4ngt: Der Q&amp;A-Bereich ist genau daf\u00fcr da. "
            . "KI-Coach antwortet meist in unter einer Minute, andere Power-User helfen mit.</p>"
            . $supportBtn
            . "<p>Du kannst auch direkt auf diese Mail antworten \u2014 ich lese mit.</p>";
        $r = $this->wrap('Tag 3 - Wie laeuft\'s?', '#10b981', $body);
        return ['subject' => $subject, 'html' => $r['html']];
    }

    private function tplDay7(string $pluginEsc, string $slugEsc): array
    {
        $subject = "\u{2B50} Hilfst du anderen mit {$pluginEsc}?";
        $body = "<h2 style='margin:0 0 14px;font-size:20px;color:#1e293b'>Bewertung erbeten</h2>"
            . "<p>Eine Woche mit <strong>{$pluginEsc}</strong> \u2014 falls es dir hilft, freue ich mich riesig "
            . "\u00fcber eine kurze Bewertung. Andere K\u00e4ufer treffen dadurch ihre Entscheidung.</p>"
            . "<div style='text-align:center;margin:18px 0'>"
            . "<a href='https://glulando.de/plugin/{$slugEsc}#review' style='display:inline-block;background:#f59e0b;color:#fff;text-decoration:none;font-weight:600;font-size:14px;padding:10px 22px;border-radius:6px'>"
            . "\u2B50\u2B50\u2B50\u2B50\u2B50 Jetzt bewerten</a></div>"
            . "<p style='font-size:13px;color:#64748b'>Auch konstruktive Kritik ist willkommen \u2014 ich nutze jedes Feedback f\u00fcr's n\u00e4chste Update.</p>";
        $r = $this->wrap('Tag 7 - Dein Feedback?', '#f59e0b', $body);
        return ['subject' => $subject, 'html' => $r['html']];
    }

    private function tplDay14(string $pluginEsc): array
    {
        $subject = "\u{1F381} Weitere Plugins die zu {$pluginEsc} passen";
        $body = "<h2 style='margin:0 0 14px;font-size:20px;color:#1e293b'>Du sparst Zeit. Wir bauen weiter.</h2>"
            . "<p>Du nutzt <strong>{$pluginEsc}</strong> seit 2 Wochen \u2014 vermutlich hat es sich schon "
            . "amortisiert. F\u00fcr K\u00e4ufer wie dich gibt es spezielle Bundle-Angebote auf weitere Plugins.</p>"
            . "<div style='text-align:center;margin:20px 0'>"
            . "<a href='https://glulando.de/wp-plugins' style='display:inline-block;background:#8b5cf6;color:#fff;text-decoration:none;font-weight:600;font-size:14px;padding:11px 24px;border-radius:6px'>"
            . "\u{1F50C} Plugin-Katalog ansehen</a></div>"
            . "<p style='font-size:13px;color:#64748b'>Als K\u00e4ufer bekommst du automatisch 30% Affiliate-Provision wenn du andere Plugins weiterempfiehlst.</p>";
        $r = $this->wrap('Tag 14 - Mehr Tools?', '#8b5cf6', $body);
        return ['subject' => $subject, 'html' => $r['html']];
    }
}
