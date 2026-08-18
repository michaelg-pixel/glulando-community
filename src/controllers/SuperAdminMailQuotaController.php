<?php
/**
 * SuperAdminMailQuotaController v1.0 (18.08.2026)
 *
 * Zeigt den Mailjet-Verbrauch des laufenden Monats gegen das gebuchte
 * Kontingent — plus eine Prognose zum Monatsende und die bereits fest
 * eingeplanten Mails (WSF-Funnel-Schritte + WLC-Lead-Kampagnen).
 *
 * Warum: bei Affiliate-Launches steigt die Zahl der Funnel-Mails sprunghaft.
 * Ohne Vorwarnung laeuft das Kontingent mitten in einer Sequenz leer und
 * angemeldete Teilnehmer bekommen ihre Erinnerungen nicht mehr.
 *
 * Ist-Verbrauch kommt aus der Mailjet-API (statcounters), nicht aus eigenen
 * Logs — nur Mailjet kennt ALLE Versandwege inkl. transaktionaler Mails.
 * Antwort wird 15 Minuten in platform_settings gecached (API-Limit schonen).
 *
 * Endpoints (Auth + Superadmin):
 *   GET   /superadmin/mailjet/quota[?refresh=1]
 *   PATCH /superadmin/mailjet/quota   { monthly_quota: 15000 }
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\MailjetConfigHelper;

class SuperAdminMailQuotaController
{
    private const CACHE_KEY  = 'mailjet_quota_cache';
    private const QUOTA_KEY  = 'mailjet_monthly_quota';
    private const CACHE_TTL  = 900; // 15 Minuten
    private const DEFAULT_QUOTA = 15000;

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    // ── STATUS ──
    public function index(array $params): void
    {
        $quota = (int) ($this->getSetting(self::QUOTA_KEY) ?? 0);
        if ($quota < 1) $quota = self::DEFAULT_QUOTA;

        $refresh = !empty($_GET['refresh']);
        $cached  = $refresh ? null : $this->readCache();

        $sent = null; $source = 'cache'; $error = null;
        if ($cached !== null) {
            $sent = $cached;
        } else {
            [$sent, $error] = $this->fetchSentThisMonth();
            if ($sent !== null) { $this->writeCache($sent); $source = 'api'; }
        }

        $dayNow   = (int) date('j');
        $dayTotal = (int) date('t');
        $forecast = ($sent !== null && $dayNow > 0)
            ? (int) round(($sent / $dayNow) * $dayTotal)
            : null;

        $planned = $this->plannedMails();
        $pct     = ($sent !== null && $quota > 0) ? min(999, (int) round($sent / $quota * 100)) : null;

        // Ampel: gruen < 70 %, gelb < 90 %, rot darueber — Prognose zaehlt mit
        $level = 'ok';
        $check = max((int) $forecast, (int) $sent + $planned['total']);
        if ($quota > 0 && $check >= $quota)             $level = 'danger';
        elseif ($quota > 0 && $check >= $quota * 0.75)  $level = 'warn';

        Response::success([
            'quota'        => $quota,
            'sent'         => $sent,
            'percent'      => $pct,
            'remaining'    => ($sent !== null) ? max(0, $quota - $sent) : null,
            'forecast'     => $forecast,
            'planned'      => $planned,
            'level'        => $level,
            'day'          => $dayNow,
            'days_total'   => $dayTotal,
            'source'       => $source,
            'error'        => $error,
            'updated_at'   => date('d.m.Y H:i'),
        ]);
    }

    // ── KONTINGENT SETZEN ──
    public function update(array $params): void
    {
        $body  = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];
        $value = (int) ($body['monthly_quota'] ?? 0);
        if ($value < 100 || $value > 5000000) {
            Response::error('Kontingent muss zwischen 100 und 5.000.000 liegen.', 422);
            return;
        }
        $this->setSetting(self::QUOTA_KEY, (string) $value);
        Response::success(['quota' => $value]);
    }

    // ── MAILJET-API ──
    /** @return array{0:?int,1:?string} [gesendet, fehler] */
    private function fetchSentThisMonth(): array
    {
        $cfg = MailjetConfigHelper::resolve(1);
        if (empty($cfg['key']) || empty($cfg['secret'])) {
            return [null, 'Keine Mailjet-Zugangsdaten hinterlegt.'];
        }

        $from = strtotime('first day of this month 00:00:00');
        $url  = 'https://api.mailjet.com/v3/REST/statcounters?' . http_build_query([
            'CounterSource'     => 'APIKey',
            'CounterTiming'     => 'Message',
            'CounterResolution' => 'Day',
            'FromTS'            => $from,
            'ToTS'              => time(),
            'Limit'             => 100,
        ]);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 12,
            CURLOPT_USERPWD        => $cfg['key'] . ':' . $cfg['secret'],
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
        ]);
        $raw  = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $cerr = curl_error($ch);
        curl_close($ch);

        if ($raw === false || $cerr !== '') return [null, 'Verbindungsfehler: ' . $cerr];
        if ($code !== 200)                  return [null, 'Mailjet antwortete mit HTTP ' . $code];

        $json = json_decode((string) $raw, true);
        if (!is_array($json) || !isset($json['Data']) || !is_array($json['Data'])) {
            return [null, 'Unerwartete Antwort von Mailjet.'];
        }

        $sum = 0;
        foreach ($json['Data'] as $row) {
            $sum += (int) ($row['MessageSentCount'] ?? 0);
        }
        return [$sum, null];
    }

    // ── EINGEPLANTE MAILS BIS MONATSENDE ──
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
        } catch (\Throwable $e) { error_log('[MailQuota wsf] ' . $e->getMessage()); }

        try {
            $r = $this->db->queryOne(
                "SELECT COUNT(*) AS c
                   FROM wlc_recipients
                  WHERE status = 'pending' AND next_send_at IS NOT NULL AND next_send_at <= ?",
                [$end]
            );
            $wlc = (int) ($r->c ?? 0);
        } catch (\Throwable $e) { error_log('[MailQuota wlc] ' . $e->getMessage()); }

        return ['wsf' => $wsf, 'wlc' => $wlc, 'total' => $wsf + $wlc];
    }

    // ── PLATFORM SETTINGS ──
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
        } catch (\Throwable $e) { error_log('[MailQuota set] ' . $e->getMessage()); }
    }

    private function readCache(): ?int
    {
        $raw = $this->getSetting(self::CACHE_KEY);
        if ($raw === null) return null;
        $d = json_decode($raw, true);
        if (!is_array($d) || !isset($d['ts'], $d['sent'], $d['month'])) return null;
        if ($d['month'] !== date('Y-m')) return null;
        if ((time() - (int) $d['ts']) > self::CACHE_TTL) return null;
        return (int) $d['sent'];
    }

    private function writeCache(int $sent): void
    {
        $this->setSetting(self::CACHE_KEY, json_encode([
            'ts' => time(), 'sent' => $sent, 'month' => date('Y-m'),
        ]));
    }
}
