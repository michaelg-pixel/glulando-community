<?php
/**
 * glulando.de — MailQuotaAlertService v1.0 (21.08.2026)
 *
 * WARN-ONLY. Dieser Service blockiert NIEMALS einen Mailversand.
 * Er liest den Mailjet-Verbrauch des laufenden Monats, vergleicht ihn mit
 * dem gebuchten Kontingent und schickt bei 70/85/95 % eine einmalige
 * Warnmail an platform_admin_emails. Faellt der Service aus, laeuft der
 * Versand unveraendert weiter (fail-open by design).
 *
 * Bewusste Entscheidung gegen einen Auto-Throttle: ein Blocker im Sendepfad
 * kann bei einem Zaehl- oder Klassifikationsfehler transaktionale Mails
 * (Zugangsdaten, Double-Opt-in) unterdruecken. Das Risiko ist groesser als
 * der Nutzen. Der Mensch entscheidet, was gestoppt wird.
 *
 * Kennzahl ist nicht der Ist-Verbrauch allein, sondern
 *   max(Prognose Monatsende, Ist + fest eingeplante Mails)
 * — identisch zur Ampel in SuperAdminMailQuotaController.
 *
 * Dedup ueber platform_settings['mailjet_quota_alert_state']:
 *   {"month":"2026-08","fired":[70,85]}
 * Monatswechsel setzt den Zustand automatisch zurueck.
 *
 * Aufruf: runMailQuotaAlert() aus cli/cron-hourly.php
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class MailQuotaAlertService
{
    private const QUOTA_KEY   = 'mailjet_monthly_quota';
    private const STATE_KEY   = 'mailjet_quota_alert_state';
    private const DEFAULT_QUOTA = 15000;
    private const THRESHOLDS  = [70, 85, 95];

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /**
     * Prueft den Stand und schickt ggf. genau eine Warnmail.
     * @return array{checked:bool,percent:?int,fired:?int,reason:?string}
     */
    public function run(): array
    {
        $quota = (int) ($this->getSetting(self::QUOTA_KEY) ?? 0);
        if ($quota < 1) $quota = self::DEFAULT_QUOTA;

        $sent = $this->fetchSentThisMonth();
        if ($sent === null) {
            return ['checked' => false, 'percent' => null, 'fired' => null, 'reason' => 'mailjet_unreachable'];
        }

        $dayNow   = (int) date('j');
        $dayTotal = (int) date('t');
        $forecast = $dayNow > 0 ? (int) round(($sent / $dayNow) * $dayTotal) : $sent;

        $planned = $this->plannedMails();
        $check   = max($forecast, $sent + $planned['total']);
        $percent = (int) round($check / $quota * 100);

        $threshold = null;
        foreach (self::THRESHOLDS as $t) {
            if ($percent >= $t) $threshold = $t;
        }
        if ($threshold === null) {
            return ['checked' => true, 'percent' => $percent, 'fired' => null, 'reason' => 'below_threshold'];
        }

        $state = $this->readState();
        if (in_array($threshold, $state['fired'], true)) {
            return ['checked' => true, 'percent' => $percent, 'fired' => null, 'reason' => 'already_sent'];
        }

        $ok = $this->sendAlert($threshold, $percent, $quota, $sent, $forecast, $planned);
        if ($ok) {
            $state['fired'][] = $threshold;
            $this->writeState($state);
        }

        return ['checked' => true, 'percent' => $percent, 'fired' => $ok ? $threshold : null, 'reason' => null];
    }

    // ── MAILJET IST-VERBRAUCH ──
    private function fetchSentThisMonth(): ?int
    {
        try {
            $cfg = MailjetConfigHelper::resolve(1);
            if (empty($cfg['key']) || empty($cfg['secret'])) return null;

            $url = 'https://api.mailjet.com/v3/REST/statcounters?' . http_build_query([
                'CounterSource'     => 'APIKey',
                'CounterTiming'     => 'Message',
                'CounterResolution' => 'Day',
                'FromTS'            => strtotime('first day of this month 00:00:00'),
                'ToTS'              => time(),
                'Limit'             => 100,
            ]);

            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 12,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_USERPWD        => $cfg['key'] . ':' . $cfg['secret'],
                CURLOPT_HTTPHEADER     => ['Accept: application/json'],
            ]);
            $raw  = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($raw === false || $code !== 200) return null;
            $json = json_decode((string) $raw, true);
            if (!is_array($json) || !isset($json['Data']) || !is_array($json['Data'])) return null;

            $sum = 0;
            foreach ($json['Data'] as $row) {
                $sum += (int) ($row['MessageSentCount'] ?? 0);
            }
            return $sum;
        } catch (\Throwable $e) {
            error_log('[MailQuotaAlert] fetch: ' . $e->getMessage());
            return null;
        }
    }

    // ── FEST EINGEPLANTE MAILS BIS MONATSENDE ──
    private function plannedMails(): array
    {
        $end = date('Y-m-t 23:59:59');
        $wsf = 0; $wlc = 0;

        try {
            $r = $this->db->queryOne(
                "SELECT COUNT(*) AS c
                   FROM wsf_run_steps rs
                   JOIN wsf_steps s ON s.id = rs.step_id
                  WHERE rs.status = 'pending' AND s.channel = 'email' AND rs.due_at <= ?",
                [$end]
            );
            $wsf = (int) ($r->c ?? 0);
        } catch (\Throwable $e) { error_log('[MailQuotaAlert wsf] ' . $e->getMessage()); }

        try {
            $r = $this->db->queryOne(
                "SELECT COUNT(*) AS c
                   FROM wlc_recipients
                  WHERE status = 'pending' AND next_send_at IS NOT NULL AND next_send_at <= ?",
                [$end]
            );
            $wlc = (int) ($r->c ?? 0);
        } catch (\Throwable $e) { error_log('[MailQuotaAlert wlc] ' . $e->getMessage()); }

        return ['wsf' => $wsf, 'wlc' => $wlc, 'total' => $wsf + $wlc];
    }

    // ── WARNMAIL ──
    private function sendAlert(int $threshold, int $percent, int $quota, int $sent, int $forecast, array $planned): bool
    {
        try {
            $recipients = $this->adminRecipients();
            if (empty($recipients)) { error_log('[MailQuotaAlert] Keine Empfaenger'); return false; }

            $cfg = MailjetConfigHelper::resolve(1);
            if (empty($cfg['key']) || empty($cfg['secret'])) return false;

            $n     = fn(int $v) => number_format($v, 0, ',', '.');
            $color = $threshold >= 95 ? '#b91c1c' : ($threshold >= 85 ? '#c2410c' : '#a16207');
            $rest  = max(0, $quota - $sent);
            $url   = 'https://community.glulando.de/superadmin/mailjet';

            $rows = ''
                . $this->row('Kontingent', $n($quota) . ' Mails')
                . $this->row('Bereits gesendet', $n($sent) . ' (' . (int) round($sent / $quota * 100) . ' %)')
                . $this->row('Noch frei', $n($rest))
                . $this->row('Prognose Monatsende', $n($forecast))
                . $this->row('Fest eingeplant', $n($planned['total']) . ' (Workshop-Funnel ' . $n($planned['wsf']) . ' · Lead-Kampagnen ' . $n($planned['wlc']) . ')');

            $html = "<!DOCTYPE html><html lang='de'><head><meta charset='utf-8'>"
                . "<meta name='viewport' content='width=device-width,initial-scale=1'></head>"
                . "<body style='margin:0;padding:0;background:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,sans-serif;'>"
                . "<table width='100%' cellspacing='0' cellpadding='0' style='background:#f4f4f5;padding:24px 12px;'><tr><td align='center'>"
                . "<table cellspacing='0' cellpadding='0' style='width:100%;max-width:560px;background:#fff;border-radius:8px;overflow:hidden;'>"
                . "<tr><td style='background:{$color};padding:18px 24px;'><span style='color:#fff;font-size:18px;font-weight:700;'>Mail-Kontingent: {$percent} % erreicht</span></td></tr>"
                . "<tr><td style='padding:24px;'>"
                . "<p style='margin:0 0 16px;font-size:15px;color:#1e293b;line-height:1.5;'>Hochgerechnet auf das Monatsende werden <b>{$percent} %</b> des Kontingents verbraucht. Es wurde nichts gestoppt \u{2014} alle Mails laufen normal weiter.</p>"
                . "<table cellspacing='0' cellpadding='0' style='width:100%;font-size:14px;color:#334155;border-collapse:collapse;'>{$rows}</table>"
                . "<table cellspacing='0' cellpadding='0' style='margin:22px 0 0;'><tr><td style='background:#1E40AF;border-radius:6px;padding:14px 24px;'>"
                . "<a href='{$url}' style='color:#fff;text-decoration:none;font-weight:600;font-size:15px;display:inline-block;'>Kontingent pruefen \u{2192}</a></td></tr></table>"
                . "<p style='margin:20px 0 0;font-size:13px;color:#64748b;line-height:1.5;'>Optionen: Kontingent bei Mailjet erhoehen, WLC-Lead-Kampagne pausieren oder Affiliate-Promo verschieben. Transaktionale Mails haben Vorrang.</p>"
                . "</td></tr></table></td></tr></table></body></html>";

            $subject = "Mail-Kontingent: {$percent} % \u{2014} " . $n($sent) . ' von ' . $n($quota);
            return $this->sendDirect($cfg, $recipients, $subject, $html);
        } catch (\Throwable $e) {
            error_log('[MailQuotaAlert] send: ' . $e->getMessage());
            return false;
        }
    }

    private function row(string $label, string $value): string
    {
        $l = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
        $v = htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
        return "<tr><td style='padding:6px 0;border-bottom:1px solid #f1f5f9;'><b>{$l}:</b> {$v}</td></tr>";
    }

    private function adminRecipients(): array
    {
        $out = [];
        try {
            $r = $this->db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'platform_admin_emails' LIMIT 1");
            if ($r && !empty($r->value)) {
                foreach (explode(',', (string) $r->value) as $e) {
                    $e = trim($e);
                    if ($e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL)) $out[] = $e;
                }
            }
        } catch (\Throwable $e) { error_log('[MailQuotaAlert] recipients: ' . $e->getMessage()); }
        return $out;
    }

    private function sendDirect(array $cfg, array $recipients, string $subject, string $html): bool
    {
        $payload = [
            'Messages' => [[
                'From'     => ['Email' => getenv('MAIL_FROM_EMAIL') ?: 'kontakt@glulando.de', 'Name' => 'Glulando System'],
                'To'       => array_map(fn($e) => ['Email' => $e, 'Name' => 'Glulando Admin'], $recipients),
                'Subject'  => $subject,
                'HTMLPart' => $html,
                'TextPart' => strip_tags(str_replace(['<br>', '</tr>', '</p>'], "\n", $html)),
            ]],
        ];
        // Eigener Mailserver statt Mailjet (MAIL_TRANSPORT=smtp).
        if (MailSmtpBridge::enabled()) {
            $r = MailSmtpBridge::deliverMany($payload);
            if (!$r['ok']) error_log('[MailQuotaAlert] SMTP: ' . $r['error']);
            return $r['ok'];
        }
        $ch = curl_init('https://api.mailjet.com/v3.1/send');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_USERPWD        => "{$cfg['key']}:{$cfg['secret']}",
        ]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);

        if ($err !== '')  { error_log("[MailQuotaAlert] cURL: {$err}"); return false; }
        if ($code >= 400) { error_log("[MailQuotaAlert] Mailjet HTTP {$code}: {$body}"); return false; }
        return true;
    }

    // ── STATE ──
    private function readState(): array
    {
        $raw = $this->getSetting(self::STATE_KEY);
        $d   = $raw ? json_decode($raw, true) : null;
        if (!is_array($d) || ($d['month'] ?? '') !== date('Y-m') || !isset($d['fired']) || !is_array($d['fired'])) {
            return ['month' => date('Y-m'), 'fired' => []];
        }
        return ['month' => date('Y-m'), 'fired' => array_map('intval', $d['fired'])];
    }

    private function writeState(array $state): void
    {
        $this->setSetting(self::STATE_KEY, json_encode([
            'month' => date('Y-m'),
            'fired' => array_values(array_unique(array_map('intval', $state['fired']))),
        ]));
    }

    private function getSetting(string $key): ?string
    {
        try {
            $r = $this->db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = ? LIMIT 1", [$key]);
            return $r ? (string) $r->value : null;
        } catch (\Throwable $e) { return null; }
    }

    private function setSetting(string $key, string $value): void
    {
        try {
            $exists = $this->db->queryOne("SELECT id FROM platform_settings WHERE `key` = ? LIMIT 1", [$key]);
            if ($exists) {
                $this->db->execute("UPDATE platform_settings SET `value` = ?, updated_at = NOW() WHERE id = ?", [$value, (int) $exists->id]);
            } else {
                $this->db->execute("INSERT INTO platform_settings (`key`, `value`, created_at, updated_at) VALUES (?, ?, NOW(), NOW())", [$key, $value]);
            }
        } catch (\Throwable $e) { error_log('[MailQuotaAlert] setState: ' . $e->getMessage()); }
    }
}
