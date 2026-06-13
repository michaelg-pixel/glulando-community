<?php
/**
 * glulando.de — WpPluginOnboardingService v1.3 (13.06.2026)
 *
 * v1.3 (13.06.2026): tplDay3() geschaerft. Statt vagem "Wie laeuft's?" jetzt
 *   eine konkrete Aufforderung, die ERSTE Business-Frage im Q&A-Bereich zu
 *   stellen. Das ist der Trigger, der die KI-Experten-Verkaufslogik startet
 *   (erst wenn der Kaeufer fragt, empfehlen die Experten Kurse/Produkte).
 *   Nur tplDay3() geaendert, sonst identisch zu v1.2.
 * v1.2 (20.05.2026): Day-14-Mail mit Affiliate-CTA
 *   - processPending() JOIN auf wp_plugin_affiliates fuer share_token
 *   - tplDay14() bekommt Token -> One-Click Affiliate-Signup-Link
 * v1.1 Bugfix: LIMIT inline statt Parameter
 * v1.0: Day 1/3/7/14 Sequence
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WpPluginOnboardingService
{
    private const DAYS = ['day1' => 1, 'day3' => 3, 'day7' => 7, 'day14' => 14];

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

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
                if ($e->getCode() !== '23000') {
                    error_log("[WpPluginOnboarding] Schedule-Fehler: " . $e->getMessage());
                }
            }
        }
        return true;
    }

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

    public function processPending(int $limit = 50): array
    {
        $limit = max(1, min(200, (int)$limit));

        // v1.2: + LEFT JOIN wp_plugin_affiliates fuer share_token (Day-14 CTA)
        $due = $this->db->query(
            "SELECT o.id AS onb_id, o.step, o.license_id,
                    l.customer_email, l.license_key, l.plan,
                    l.ds24_order_id,
                    p.id AS plugin_id, p.name AS plugin_name, p.slug AS plugin_slug,
                    p.support_space_id, p.current_version,
                    a.share_token AS affiliate_token,
                    a.ds24_affiliate_id AS affiliate_ds24_id
               FROM wp_plugin_onboarding_emails o
               JOIN wp_plugin_licenses l ON l.id = o.license_id
               JOIN wp_plugins p ON p.id = l.plugin_id
          LEFT JOIN wp_plugin_affiliates a ON a.license_id = l.id
              WHERE o.status = 'pending'
                AND o.scheduled_at <= NOW()
                AND l.status = 'active'
           ORDER BY o.scheduled_at ASC
              LIMIT {$limit}"
        );

        $sent = 0; $failed = 0; $skipped = 0;
        foreach ($due as $row) {
            if ($row->plan !== 'trial' && !empty($row->customer_email)) {
                $supportLink = $this->buildSupportLink($row->support_space_id);
                $affiliateToken = (string)($row->affiliate_token ?? '');
                $affiliateAlreadyActive = !empty($row->affiliate_ds24_id);

                $ok = $this->sendStepEmail(
                    (string)$row->step,
                    (string)$row->customer_email,
                    (string)$row->plugin_name,
                    (string)$row->plugin_slug,
                    (string)$row->license_key,
                    $supportLink,
                    $affiliateToken,
                    $affiliateAlreadyActive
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
                                    ?string $supportLink,
                                    string $affiliateToken = '',
                                    bool $affiliateActive = false): bool
    {
        try {
            $ms = new \Glulando\Services\MailService();
            if (!$ms->isConfigured()) return false;

            $template = $this->renderTemplate($step, $pluginName, $pluginSlug, $licenseKey,
                $supportLink, $affiliateToken, $affiliateActive);
            if (!$template) return false;

            return $ms->send($email, 'Hallo', $template['subject'], $template['html']);
        } catch (\Throwable $e) {
            error_log("[WpPluginOnboarding] Mail-Fehler ({$step}): " . $e->getMessage());
            return false;
        }
    }

    private function renderTemplate(string $step, string $pluginName, string $pluginSlug,
                                     string $licenseKey, ?string $supportLink,
                                     string $affiliateToken,
                                     bool $affiliateActive): ?array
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
            'day14' => $this->tplDay14($pluginEsc, $affiliateToken, $affiliateActive),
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
        // v1.3: Verkaufstrigger statt Smalltalk. Ziel: die ERSTE Business-Frage
        // im Q&A-Bereich provozieren — denn erst dann greifen die KI-Experten
        // und empfehlen passende Kurse/Produkte. Konkrete Frage-Beispiele
        // senken die Hemmschwelle, ueberhaupt zu schreiben.
        $subject = "\u{1F680} Deine erste Frage \u2014 wir bringen dein Business voran";
        $body = "<h2 style='margin:0 0 14px;font-size:20px;color:#1e293b'>Mehr als nur ein Plugin</h2>"
            . "<p><strong>{$pluginEsc}</strong> ist erst der Anfang. In der Community helfen wir dir, "
            . "dein Online-Business wirklich aufzubauen \u2014 mit echten Antworten auf deine Fragen.</p>"
            . "<p style='margin:14px 0 6px'><strong>Stell jetzt deine erste Frage.</strong> Zum Beispiel:</p>"
            . "<ul style='padding-left:20px;line-height:1.8;margin:0 0 6px'>"
            . "<li>\u201eWie hole ich mit {$pluginEsc} mehr Leads?\u201c</li>"
            . "<li>\u201eWoran sollte ich als N\u00e4chstes arbeiten?\u201c</li>"
            . "<li>\u201eWie baue ich daraus ein echtes Business?\u201c</li>"
            . "</ul>"
            . "<p style='font-size:13.5px;color:#64748b'>Unser KI-Coach und erfahrene Mitglieder antworten dir \u2014 meist in unter einer Minute.</p>"
            . $supportBtn
            . "<p style='font-size:13px;color:#64748b'>Du kannst auch direkt auf diese Mail antworten \u2014 ich lese mit.</p>";
        $r = $this->wrap('Tag 3 - Stell deine erste Frage', '#10b981', $body);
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
            . "<p style='font-size:13px;color:#64748b'>Auch konstruktive Kritik ist willkommen.</p>";
        $r = $this->wrap('Tag 7 - Dein Feedback?', '#f59e0b', $body);
        return ['subject' => $subject, 'html' => $r['html']];
    }

    /**
     * v1.2: Day 14 mit Affiliate-CTA.
     * Wenn affiliateToken vorhanden: One-Click Signup-Link.
     * Wenn bereits aktiv: Link zum Affiliate-Dashboard.
     */
    private function tplDay14(string $pluginEsc, string $affiliateToken, bool $affiliateActive): array
    {
        $subject = "\u{1F4B0} Verdiene 30% Provision \u2014 {$pluginEsc}";

        $affiliateBlock = '';
        if ($affiliateToken !== '') {
            $tokEsc = htmlspecialchars($affiliateToken, ENT_QUOTES, 'UTF-8');
            if ($affiliateActive) {
                // Bereits aktiviert -> direkt zum Dashboard
                $affiliateBlock = "<div style='background:#f0fdf4;border:2px solid #10b981;border-radius:10px;padding:18px;margin:18px 0;text-align:center'>"
                    . "<div style='font-size:16px;font-weight:700;color:#065f46;margin-bottom:6px'>\u2713 Du bist Affiliate-Partner</div>"
                    . "<div style='font-size:13px;color:#065f46;margin-bottom:14px'>Sieh deine Affiliate-Links \u00fcber alle Plugins.</div>"
                    . "<a href='https://glulando.de/affiliate-dashboard?t={$tokEsc}' style='display:inline-block;background:#10b981;color:#fff;text-decoration:none;font-weight:600;font-size:14px;padding:11px 24px;border-radius:6px'>"
                    . "\u{1F517} Affiliate-Links anzeigen</a></div>";
            } else {
                // Noch nicht aktiviert -> One-Click Signup
                $affiliateBlock = "<div style='background:#fdf4ff;border:2px solid #a855f7;border-radius:10px;padding:18px;margin:18px 0;text-align:center'>"
                    . "<div style='font-size:18px;font-weight:700;color:#7e22ce;margin-bottom:8px'>\u{1F4B0} Werde Affiliate</div>"
                    . "<div style='font-size:14px;color:#7e22ce;margin-bottom:14px;line-height:1.5'>"
                    . "30% Provision auf alle Plugin-Verk\u00e4ufe \u00fcber deinen Link.<br>"
                    . "<strong>1 Klick \u2014 sofort startbereit.</strong></div>"
                    . "<a href='https://glulando.de/affiliate-signup?t={$tokEsc}' style='display:inline-block;background:#a855f7;color:#fff;text-decoration:none;font-weight:600;font-size:15px;padding:12px 28px;border-radius:6px'>"
                    . "\u26A1 Jetzt Affiliate werden</a></div>";
            }
        }

        $body = "<h2 style='margin:0 0 14px;font-size:20px;color:#1e293b'>Du sparst Zeit. Verdiene mit.</h2>"
            . "<p>Du nutzt <strong>{$pluginEsc}</strong> seit 2 Wochen \u2014 vermutlich hat es sich schon amortisiert.</p>"
            . "<p>Hier ist der schnellste Weg mehr daraus zu machen: <strong>Empfiehl unsere Plugins und verdiene 30% Provision</strong> auf jeden Verkauf.</p>"
            . $affiliateBlock
            . "<div style='text-align:center;margin:14px 0'>"
            . "<a href='https://glulando.de/wp-plugins' style='display:inline-block;background:#8b5cf6;color:#fff;text-decoration:none;font-weight:600;font-size:14px;padding:11px 24px;border-radius:6px'>"
            . "\u{1F50C} Plugin-Katalog ansehen</a></div>";
        $r = $this->wrap('Tag 14 - Werde Affiliate', '#a855f7', $body);
        return ['subject' => $subject, 'html' => $r['html']];
    }
}
