<?php
/**
 * FunnelEmailStatsService v1.0
 * Holt Email-Stats von Autoresponder-Providern und aktualisiert funnel_email_sequences.
 * Analysiert Conversion-Zahlen und gibt KI-Empfehlungen.
 *
 * Unterstuetzte Stat-Quellen:
 *   KlickTipp, ActiveCampaign, GetResponse, Mailchimp, Brevo, Mailjet
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class FunnelEmailStatsService
{
    private Database $db;
    private EncryptionService $enc;

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->enc = EncryptionService::getInstance();
    }

    /**
     * Holt Stats fuer alle Email-Sequenzen eines Funnels.
     * Returned array mit pro-Email-Stats + Gesamt-Analyse.
     */
    public function fetchAndUpdate(int $funnelId, int $webappId): array
    {
        $config = $this->loadConfig($webappId);
        if (!$config) return ['error' => 'Kein Email-Provider konfiguriert.'];

        $emails = $this->db->query(
            "SELECT * FROM funnel_email_sequences WHERE funnel_id = ? ORDER BY delay_hours",
            [$funnelId]
        );
        if (empty($emails)) return ['error' => 'Keine Emails im Funnel.'];

        $stats = [];
        foreach ($emails as $e) {
            $providerStats = $this->fetchFromProvider($config, $e);
            if ($providerStats) {
                $this->db->execute(
                    "UPDATE funnel_email_sequences SET stats_sent=?, stats_opened=?, stats_clicked=? WHERE id=?",
                    [$providerStats['sent'], $providerStats['opened'], $providerStats['clicked'], $e->id]
                );
                $stats[] = array_merge(['id' => $e->id, 'subject' => $e->subject, 'delay_hours' => $e->delay_hours], $providerStats);
            } else {
                $stats[] = ['id' => $e->id, 'subject' => $e->subject, 'delay_hours' => $e->delay_hours,
                    'sent' => (int)$e->stats_sent, 'opened' => (int)$e->stats_opened, 'clicked' => (int)$e->stats_clicked];
            }
        }

        return ['stats' => $stats, 'analysis' => $this->analyzeStats($stats)];
    }

    /**
     * KI-gestuetzte Analyse der Email-Performance.
     */
    public function analyzeStats(array $stats): array
    {
        $issues = [];
        $totalSent = $totalOpened = $totalClicked = 0;

        foreach ($stats as $i => $s) {
            $sent = $s['sent'] ?? 0;
            $opened = $s['opened'] ?? 0;
            $clicked = $s['clicked'] ?? 0;
            $totalSent += $sent; $totalOpened += $opened; $totalClicked += $clicked;

            if ($sent < 10) continue; // Zu wenig Daten

            $openRate = round($opened / $sent * 100, 1);
            $clickRate = $sent > 0 ? round($clicked / $sent * 100, 1) : 0;
            $subject = $s['subject'] ?? 'Mail ' . ($i + 1);

            if ($openRate < 15) {
                $issues[] = ['type' => 'warning', 'mail' => $subject,
                    'title' => "Niedrige Oeffnungsrate ({$openRate}%)",
                    'tip' => 'Betreffzeile ueberarbeiten. Kuerzer, neugieriger, personalisiert.'];
            }
            if ($openRate > 30 && $clickRate < 2) {
                $issues[] = ['type' => 'info', 'mail' => $subject,
                    'title' => "Gute Opens ({$openRate}%), wenig Clicks ({$clickRate}%)",
                    'tip' => 'CTA im Text staerker machen. Button statt Link, Farbe auffaellig.'];
            }
            if ($i > 0 && $sent > 0) {
                $prevSent = $stats[$i - 1]['sent'] ?? 0;
                if ($prevSent > 0) {
                    $dropoff = round((1 - $sent / $prevSent) * 100, 1);
                    if ($dropoff > 40) {
                        $issues[] = ['type' => 'warning', 'mail' => $subject,
                            'title' => "{$dropoff}% Abmeldungen vor dieser Mail",
                            'tip' => 'Vorherige Mail war zu aggressiv oder irrelevant.'];
                    }
                }
            }
        }

        $avgOpen = $totalSent > 0 ? round($totalOpened / $totalSent * 100, 1) : 0;
        $avgClick = $totalSent > 0 ? round($totalClicked / $totalSent * 100, 1) : 0;

        return [
            'total_sent' => $totalSent, 'total_opened' => $totalOpened, 'total_clicked' => $totalClicked,
            'avg_open_rate' => $avgOpen, 'avg_click_rate' => $avgClick,
            'health' => $avgOpen >= 25 ? 'good' : ($avgOpen >= 15 ? 'ok' : 'poor'),
            'issues' => $issues,
        ];
    }

    /**
     * Conversion-Zahlen: Email → Landing Page Views → Purchases
     */
    public function conversionAnalysis(int $funnelId): array
    {
        $funnel = $this->db->queryOne("SELECT * FROM funnels WHERE id = ?", [$funnelId]);
        if (!$funnel) return [];

        $steps = $this->db->query(
            "SELECT fs.id, fs.title, fs.step_type, fs.step_order,
                    lp.view_count, lp.conversion_count
             FROM funnel_steps fs
             LEFT JOIN landing_pages lp ON lp.funnel_step_id = fs.id
             WHERE fs.funnel_id = ? ORDER BY fs.step_order", [$funnelId]
        );

        $emailStats = $this->db->queryOne(
            "SELECT SUM(stats_sent) as sent, SUM(stats_opened) as opened, SUM(stats_clicked) as clicked
             FROM funnel_email_sequences WHERE funnel_id = ?", [$funnelId]
        );

        $flow = [];
        foreach ($steps as $s) {
            $flow[] = [
                'step' => $s->title, 'type' => $s->step_type, 'order' => $s->step_order,
                'views' => (int)($s->view_count ?? 0), 'conversions' => (int)($s->conversion_count ?? 0),
                'rate' => $s->view_count > 0 ? round($s->conversion_count / $s->view_count * 100, 1) : 0,
            ];
        }

        // Gesamt-Conversion: Erste Seite Views → letzte Seite Conversions
        $firstViews = $flow[0]['views'] ?? 0;
        $lastConv = end($flow)['conversions'] ?? 0;
        $totalRate = $firstViews > 0 ? round($lastConv / $firstViews * 100, 1) : 0;

        return [
            'funnel_title' => $funnel->title,
            'flow' => $flow,
            'email' => [
                'sent' => (int)($emailStats->sent ?? 0),
                'opened' => (int)($emailStats->opened ?? 0),
                'clicked' => (int)($emailStats->clicked ?? 0),
            ],
            'total_conversion_rate' => $totalRate,
            'total_views' => $firstViews,
            'total_conversions' => $lastConv,
        ];
    }

    // ── Provider Stats Fetching ─────────────────────

    private function fetchFromProvider(array $config, object $email): ?array
    {
        $tag = $email->autoresponder_value ?? '';
        if (empty($tag)) return null;

        return match ($config['provider']) {
            'klicktipp'      => $this->fetchKlickTipp($config, $tag),
            'activecampaign' => $this->fetchActiveCampaign($config, $tag),
            'brevo','sendinblue' => $this->fetchBrevo($config, $tag),
            'mailchimp'      => $this->fetchMailchimp($config, $tag),
            'getresponse'    => $this->fetchGetResponse($config, $tag),
            default => null,
        };
    }

    private function fetchKlickTipp(array $c, string $tag): ?array
    {
        $r = $this->http('GET', "https://api.klicktipp.com/tag/{$tag}/stats", [], ['X-Auth-Token: ' . $c['api_key']]);
        $d = json_decode($r['body'] ?? '', true);
        return $d ? ['sent' => (int)($d['sent'] ?? 0), 'opened' => (int)($d['opened'] ?? 0), 'clicked' => (int)($d['clicked'] ?? 0)] : null;
    }

    private function fetchActiveCampaign(array $c, string $campaignId): ?array
    {
        $base = rtrim($c['api_url'], '/');
        $r = $this->http('GET', "{$base}/api/3/campaigns/{$campaignId}", [], ['Api-Token: ' . $c['api_key']]);
        $d = json_decode($r['body'] ?? '', true);
        $camp = $d['campaign'] ?? null;
        return $camp ? ['sent' => (int)($camp['send_amt'] ?? 0), 'opened' => (int)($camp['uniqueopens'] ?? 0), 'clicked' => (int)($camp['uniquelinkclicks'] ?? 0)] : null;
    }

    private function fetchBrevo(array $c, string $campaignId): ?array
    {
        $r = $this->http('GET', "https://api.brevo.com/v3/emailCampaigns/{$campaignId}", [], ['api-key: ' . $c['api_key']]);
        $d = json_decode($r['body'] ?? '', true);
        $s = $d['statistics']['globalStats'] ?? null;
        return $s ? ['sent' => (int)($s['sent'] ?? 0), 'opened' => (int)($s['uniqueOpens'] ?? 0), 'clicked' => (int)($s['uniqueClicks'] ?? 0)] : null;
    }

    private function fetchMailchimp(array $c, string $campaignId): ?array
    {
        $dc = explode('-', $c['api_key']); $datacenter = end($dc);
        $r = $this->http('GET', "https://{$datacenter}.api.mailchimp.com/3.0/reports/{$campaignId}",
            [], ['Authorization: Basic ' . base64_encode("x:{$c['api_key']}")]);
        $d = json_decode($r['body'] ?? '', true);
        return $d ? ['sent' => (int)($d['emails_sent'] ?? 0), 'opened' => (int)($d['opens']['unique_opens'] ?? 0),
            'clicked' => (int)($d['clicks']['unique_clicks'] ?? 0)] : null;
    }

    private function fetchGetResponse(array $c, string $campaignId): ?array
    {
        $r = $this->http('GET', "https://api.getresponse.com/v3/newsletters/{$campaignId}/statistics",
            [], ['X-Auth-Token: api-key ' . $c['api_key']]);
        $d = json_decode($r['body'] ?? '', true);
        return $d ? ['sent' => (int)($d['sent'] ?? 0), 'opened' => (int)($d['uniqueOpened'] ?? 0), 'clicked' => (int)($d['uniqueClicked'] ?? 0)] : null;
    }

    private function loadConfig(int $webappId): ?array
    {
        $row = $this->db->queryOne(
            "SELECT email_provider, email_api_key, email_api_url, email_list_id, mailjet_api_secret
             FROM webapp_api_configs WHERE webapp_id = ?", [$webappId]
        );
        if (!$row || empty($row->email_provider)) return null;
        return [
            'provider' => $row->email_provider,
            'api_key'  => $this->enc->decryptSafe($row->email_api_key ?? ''),
            'api_url'  => $row->email_api_url ?? '',
            'list_id'  => $row->email_list_id ?? '',
        ];
    }

    private function http(string $method, string $url, array $data = [], array $headers = []): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_HTTPHEADER => $headers]);
        if ($method === 'POST') { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data)); }
        $body = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        return ['code' => $code, 'body' => $body];
    }
}
