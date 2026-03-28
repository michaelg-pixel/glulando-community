<?php
/**
 * ContentPerformanceAlertsController v1.0
 * Leichtgewichtiger Endpoint: Gibt aktuelle Warnungen/Tipps
 * fuer die Bubble zurueck, basierend auf echten Performance-Daten.
 *
 * GET /api/v1/admin/bubble/performance-alerts
 * Response: { alerts: [{type, title, message, action?, data?}], tip? }
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class ContentPerformanceAlertsController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * GET /admin/bubble/performance-alerts?page=courses
     * Gibt maximal 2 Alerts + 1 Tipp zurueck.
     */
    public function getAlerts(array $params = []): void
    {
        $wid = $GLOBALS['webapp_id'] ?? null;
        if (!$wid) { Response::success(['alerts' => [], 'tip' => null]); return; }

        $page = $_GET['page'] ?? '';
        $alerts = [];
        $tip = null;

        // Seitenspezifische Alerts
        switch ($page) {
            case 'courses':
                $alerts = $this->courseAlerts($wid);
                $tip = $this->courseTip($wid);
                break;
            case 'webinars':
                $alerts = $this->webinarAlerts($wid);
                $tip = $this->webinarTip($wid);
                break;
            case 'funnels':
                $alerts = $this->funnelAlerts($wid);
                $tip = $this->funnelTip($wid);
                break;
            case 'vsls':
                $alerts = $this->vslAlerts($wid);
                break;
            case 'landing-pages':
                $alerts = $this->pageAlerts($wid);
                break;
            default:
                // Globale Top-Alerts (fuer Dashboard/Home)
                $alerts = $this->globalAlerts($wid);
                $tip = $this->globalTip($wid);
        }

        // Cooldown: Max 1 Alert-Set pro Seite pro Stunde
        $shown = $this->checkCooldown($wid, $page);
        if ($shown) {
            Response::success(['alerts' => [], 'tip' => null, 'cooldown' => true]);
            return;
        }

        if (!empty($alerts) || $tip) {
            $this->setCooldown($wid, $page);
        }

        Response::success([
            'alerts' => array_slice($alerts, 0, 2),
            'tip' => $tip,
        ]);
    }

    // ═══════════════════════════════════════════════════════════
    //  KURS-ALERTS
    // ═══════════════════════════════════════════════════════════

    private function courseAlerts(int $wid): array
    {
        $alerts = [];

        // Kurs mit niedriger Completion
        $low = $this->db->queryOne(
            "SELECT cp.content_id, cp.completion_rate, c.title
             FROM content_performance cp
             LEFT JOIN courses c ON c.id = cp.content_id
             WHERE cp.webapp_id = ? AND cp.content_type = 'course'
               AND cp.completion_rate IS NOT NULL AND cp.completion_rate < 30
               AND cp.total_views >= 5
             ORDER BY cp.completion_rate ASC LIMIT 1",
            [$wid]
        );
        if ($low && $low->title) {
            $alerts[] = [
                'type' => 'warning',
                'title' => "Niedrige Completion: {$low->title}",
                'message' => "Nur {$low->completion_rate}% der Teilnehmer schliessen den Kurs ab. Soll ich analysieren wo sie abspringen?",
                'action' => 'followup',
                'target' => "Analysiere den Kurs \"{$low->title}\" — wo brechen Teilnehmer ab und was kann ich verbessern?",
                'icon' => '📉',
            ];
        }

        // Kurs ohne Teilnehmer seit 14 Tagen
        $stale = $this->db->queryOne(
            "SELECT c.id, c.title FROM courses c
             WHERE c.webapp_id = ? AND c.status = 'active'
               AND c.id NOT IN (
                 SELECT DISTINCT course_id FROM course_progress WHERE updated_at >= DATE_SUB(NOW(), INTERVAL 14 DAY)
               )
             ORDER BY c.created_at DESC LIMIT 1",
            [$wid]
        );
        if ($stale && $stale->title) {
            $alerts[] = [
                'type' => 'info',
                'title' => "Kein Fortschritt: {$stale->title}",
                'message' => "Seit 14 Tagen hat niemand diesen Kurs weitergemacht. Push senden oder Kurs bewerben?",
                'action' => 'followup',
                'target' => "Erstelle eine Push-Nachricht um Mitglieder an den Kurs \"{$stale->title}\" zu erinnern.",
                'icon' => '😴',
            ];
        }

        return $alerts;
    }

    private function courseTip(int $wid): ?array
    {
        // Mindset-Module Tipp (wenn Admin keines hat)
        $hasMindset = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM content_performance
             WHERE webapp_id = ? AND content_type = 'course' AND has_mindset_module = 1", [$wid]
        );
        $total = $this->db->queryOne(
            "SELECT COUNT(*) as cnt FROM courses WHERE webapp_id = ? AND status = 'active'", [$wid]
        );

        if ((int)($total->cnt ?? 0) > 0 && (int)($hasMindset->cnt ?? 0) === 0) {
            return [
                'message' => "Tipp: Kurse mit Mindset-Modul am Anfang haben bis zu 15% h\u00f6here Completion. Soll ich eins f\u00fcr deinen Kurs erstellen?",
                'action' => 'followup',
                'target' => 'Erstelle ein Mindset-Modul als erstes Modul f\u00fcr meinen Kurs.',
                'icon' => '🧠',
            ];
        }
        return null;
    }

    // ═══════════════════════════════════════════════════════════
    //  WEBINAR-ALERTS
    // ═══════════════════════════════════════════════════════════

    private function webinarAlerts(int $wid): array
    {
        $alerts = [];

        $lowWatch = $this->db->queryOne(
            "SELECT cp.content_id, cp.avg_watch_percent, w.title
             FROM content_performance cp
             LEFT JOIN webinars w ON w.id = cp.content_id
             WHERE cp.webapp_id = ? AND cp.content_type = 'webinar'
               AND cp.avg_watch_percent IS NOT NULL AND cp.avg_watch_percent < 40
               AND cp.total_views >= 5
             ORDER BY cp.avg_watch_percent ASC LIMIT 1",
            [$wid]
        );
        if ($lowWatch && $lowWatch->title) {
            $alerts[] = [
                'type' => 'warning',
                'title' => "Nur {$lowWatch->avg_watch_percent}% Watch-Rate",
                'message' => "\"{$lowWatch->title}\" verliert fr\u00fch Zuschauer. Soll ich den Hook st\u00e4rker machen?",
                'action' => 'followup',
                'target' => "Optimiere den Hook meines Webinars \"{$lowWatch->title}\" — die Watch-Rate ist nur {$lowWatch->avg_watch_percent}%. Schreibe einen st\u00e4rkeren Einstieg.",
                'icon' => '📺',
            ];
        }

        return $alerts;
    }

    private function webinarTip(int $wid): ?array
    {
        $bestRatio = $this->db->queryOne(
            "SELECT content_pitch_ratio, AVG(conversion_rate) as avg_conv
             FROM content_performance
             WHERE content_type = 'webinar' AND conversion_rate IS NOT NULL
               AND content_pitch_ratio IS NOT NULL
             GROUP BY content_pitch_ratio
             HAVING COUNT(*) >= 3
             ORDER BY avg_conv DESC LIMIT 1"
        );
        if ($bestRatio && (float)$bestRatio->avg_conv > 0) {
            $pct = round((float)$bestRatio->content_pitch_ratio * 100);
            return [
                'message' => "Daten zeigen: {$pct}% Content, " . (100 - $pct) . "% Pitch ist das optimale Webinar-Timing. Stimmt dein CTA-Zeitpunkt?",
                'action' => 'followup',
                'target' => 'Pr\u00fcfe ob mein CTA-Zeitpunkt im Webinar optimal ist basierend auf den Plattform-Daten.',
                'icon' => '⏱️',
            ];
        }
        return null;
    }

    // ═══════════════════════════════════════════════════════════
    //  FUNNEL-ALERTS
    // ═══════════════════════════════════════════════════════════

    private function funnelAlerts(int $wid): array
    {
        $alerts = [];

        $lowConv = $this->db->queryOne(
            "SELECT cp.content_id, cp.conversion_rate, cp.total_views, f.title
             FROM content_performance cp
             LEFT JOIN funnels f ON f.id = cp.content_id
             WHERE cp.webapp_id = ? AND cp.content_type = 'funnel'
               AND cp.conversion_rate IS NOT NULL AND cp.conversion_rate < 2
               AND cp.total_views >= 50
             ORDER BY cp.total_views DESC LIMIT 1",
            [$wid]
        );
        if ($lowConv && $lowConv->title) {
            $alerts[] = [
                'type' => 'warning',
                'title' => "{$lowConv->conversion_rate}% Conversion bei {$lowConv->total_views} Views",
                'message' => "\"{$lowConv->title}\" bekommt Traffic aber konvertiert kaum. Headline oder CTA optimieren?",
                'action' => 'followup',
                'target' => "Analysiere meinen Funnel \"{$lowConv->title}\" — {$lowConv->conversion_rate}% Conversion bei {$lowConv->total_views} Views. Wo verliere ich Leads und was kann ich \u00e4ndern?",
                'icon' => '🎯',
            ];
        }

        // Funnel ohne Email-Sequenz
        $noEmail = $this->db->queryOne(
            "SELECT f.id, f.title FROM funnels f
             WHERE f.webapp_id = ? AND f.status = 'active'
               AND f.id NOT IN (SELECT DISTINCT funnel_id FROM funnel_email_sequences)
             LIMIT 1",
            [$wid]
        );
        if ($noEmail && $noEmail->title) {
            $alerts[] = [
                'type' => 'info',
                'title' => "Keine Follow-up Emails",
                'message' => "\"{$noEmail->title}\" hat keine Email-Sequenz. Follow-up Emails steigern Conversion um 30-50%.",
                'action' => 'followup',
                'target' => "Erstelle eine Email-Sequenz f\u00fcr meinen Funnel \"{$noEmail->title}\" mit 3-5 Follow-up Mails.",
                'icon' => '📧',
            ];
        }

        return $alerts;
    }

    private function funnelTip(int $wid): ?array
    {
        $bestType = $this->db->queryOne(
            "SELECT funnel_template_type, AVG(conversion_rate) as avg_conv, COUNT(*) as cnt
             FROM content_performance
             WHERE content_type = 'funnel' AND conversion_rate IS NOT NULL
             GROUP BY funnel_template_type
             HAVING cnt >= 3
             ORDER BY avg_conv DESC LIMIT 1"
        );
        if ($bestType && (float)$bestType->avg_conv > 0) {
            return [
                'message' => "'{$bestType->funnel_template_type}'-Funnels haben die beste Conversion ({$bestType->avg_conv}%). Soll ich dir einen erstellen?",
                'action' => 'followup',
                'target' => "Erstelle mir einen {$bestType->funnel_template_type}-Funnel basierend auf den besten Conversion-Daten.",
                'icon' => '🏆',
            ];
        }
        return null;
    }

    // ═══════════════════════════════════════════════════════════
    //  VSL + PAGE ALERTS
    // ═══════════════════════════════════════════════════════════

    private function vslAlerts(int $wid): array
    {
        $low = $this->db->queryOne(
            "SELECT cp.content_id, cp.conversion_rate, v.title
             FROM content_performance cp
             LEFT JOIN vsls v ON v.id = cp.content_id
             WHERE cp.webapp_id = ? AND cp.content_type = 'vsl'
               AND cp.conversion_rate IS NOT NULL AND cp.conversion_rate < 2
               AND cp.total_views >= 20
             ORDER BY cp.conversion_rate ASC LIMIT 1",
            [$wid]
        );
        if (!$low || !$low->title) return [];

        return [[
            'type' => 'warning',
            'title' => "VSL \"{$low->title}\": {$low->conversion_rate}% Conversion",
            'message' => "CTA zu sp\u00e4t oder Headline zu schwach? Soll ich optimieren?",
            'action' => 'followup',
            'target' => "Optimiere die Headline und das CTA-Timing meiner VSL \"{$low->title}\".",
            'icon' => '🎬',
        ]];
    }

    private function pageAlerts(int $wid): array
    {
        // Landing Pages ohne Views
        $noViews = $this->db->queryOne(
            "SELECT lp.id, lp.title FROM landing_pages lp
             WHERE lp.webapp_id = ? AND lp.status = 'published'
               AND (lp.view_count IS NULL OR lp.view_count = 0)
               AND lp.created_at < DATE_SUB(NOW(), INTERVAL 7 DAY)
             LIMIT 1",
            [$wid]
        );
        if (!$noViews || !$noViews->title) return [];

        return [[
            'type' => 'info',
            'title' => "Keine Views: {$noViews->title}",
            'message' => "Diese Seite ist live aber niemand besucht sie. In einen Funnel einbinden oder bewerben?",
            'action' => 'followup',
            'target' => "Wie kann ich mehr Traffic auf meine Landing Page \"{$noViews->title}\" bekommen?",
            'icon' => '👀',
        ]];
    }

    // ═══════════════════════════════════════════════════════════
    //  GLOBALE ALERTS (Dashboard/Home)
    // ═══════════════════════════════════════════════════════════

    private function globalAlerts(int $wid): array
    {
        $alerts = [];

        // Wichtigster Alert uber alle Content-Typen
        $worst = $this->db->queryOne(
            "SELECT content_type, content_id, conversion_rate, completion_rate,
                    avg_watch_percent, total_views
             FROM content_performance
             WHERE webapp_id = ? AND total_views >= 10
               AND (
                 (content_type IN ('funnel','vsl','webinar') AND conversion_rate IS NOT NULL AND conversion_rate < 2)
                 OR (content_type = 'course' AND completion_rate IS NOT NULL AND completion_rate < 25)
               )
             ORDER BY COALESCE(conversion_rate, completion_rate) ASC LIMIT 1",
            [$wid]
        );

        if ($worst) {
            $metric = $worst->conversion_rate ?? $worst->completion_rate;
            $label = match ($worst->content_type) {
                'funnel' => 'Funnel', 'webinar' => 'Webinar', 'vsl' => 'VSL', default => 'Kurs',
            };
            $alerts[] = [
                'type' => 'warning',
                'title' => "{$label} braucht Aufmerksamkeit",
                'message' => "Nur {$metric}% " . ($worst->conversion_rate ? 'Conversion' : 'Completion') . " bei {$worst->total_views} Views. Soll ich analysieren?",
                'action' => 'followup',
                'target' => "Analysiere meinen schlechtesten Content und gib mir 3 konkrete Verbesserungen.",
                'icon' => '⚠️',
            ];
        }

        return $alerts;
    }

    private function globalTip(int $wid): ?array
    {
        // Bester Content feiern
        $best = $this->db->queryOne(
            "SELECT content_type, content_id,
                    COALESCE(conversion_rate, completion_rate) as metric, total_views
             FROM content_performance
             WHERE webapp_id = ? AND total_views >= 10
               AND (conversion_rate IS NOT NULL OR completion_rate IS NOT NULL)
             ORDER BY COALESCE(conversion_rate, completion_rate) DESC LIMIT 1",
            [$wid]
        );
        if ($best && (float)$best->metric > 10) {
            $label = match ($best->content_type) {
                'funnel' => 'Funnel', 'webinar' => 'Webinar', 'vsl' => 'VSL', default => 'Kurs',
            };
            return [
                'message' => "Dein bester {$label} hat {$best->metric}% — das ist stark! Soll ich das Muster auf deinen anderen Content \u00fcbertragen?",
                'action' => 'followup',
                'target' => "Was macht meinen besten Content so erfolgreich? \u00dcbertrage die Erfolgsmuster auf meine schw\u00e4cheren Inhalte.",
                'icon' => '🏆',
            ];
        }
        return null;
    }

    // ═══════════════════════════════════════════════════════════

    private function checkCooldown(int $wid, string $page): bool
    {
        try {
            $key = "perf_alert_{$wid}_{$page}";
            $row = $this->db->queryOne(
                "SELECT id FROM agent_context WHERE webapp_id = ? AND context_key = ? AND expires_at > NOW()",
                [$wid, $key]
            );
            return (bool)$row;
        } catch (\Throwable $e) { return false; }
    }

    private function setCooldown(int $wid, string $page): void
    {
        try {
            $key = "perf_alert_{$wid}_{$page}";
            $this->db->execute(
                "INSERT INTO agent_context (webapp_id, user_id, context_key, context_value, expires_at, created_at)
                 VALUES (?, 0, ?, 'shown', DATE_ADD(NOW(), INTERVAL 1 HOUR), NOW())
                 ON DUPLICATE KEY UPDATE expires_at = DATE_ADD(NOW(), INTERVAL 1 HOUR)",
                [$wid, $key]
            );
        } catch (\Throwable $e) {}
    }
}
