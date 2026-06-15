<?php
/**
 * glulando.de — Bulk Mail Service v1.3
 * v1.3 15.06.2026: + Link-Rewrite + Signatur.
 *      (1) Alle http(s)-Links im Nachrichtentext werden durch den Login-Link
 *          der Community ({subdomain}.glulando.de/login) ersetzt — so landen
 *          Members immer zuerst im Login und werden danach ins Ziel geleitet,
 *          statt auf einer evtl. nicht erreichbaren Direkt-URL.
 *      (2) Unter die Nachricht kommt automatisch die Signatur "LG\n{Coach}".
 *          Coach-Name = webapps.coach_display_name (Fallback: appName).
 *      Coach-Name + Subdomain werden 1x pro Lauf gecached (statisch je webapp).
 * v1.2 14.06.2026: Echter Kampagnen-Versand ruft MailService::send(..., marketing:true)
 *      auf. Damit respektiert die Rundmail jetzt die Newsletter-Abmeldung
 *      (scope 'marketing') — abgemeldete Members bekommen weder Werbung noch
 *      Reaktivierung. sendTest() bleibt transaktional (false), damit die
 *      Admin-Vorschau immer ankommt, auch wenn der Admin selbst abgemeldet ist.
 * v1.1 13.06.2026: + sendTest() — schickt die fertige Kampagne als Vorschau
 *      an EINE Adresse (kein DB-Eintrag, keine Members betroffen). Nutzt
 *      dasselbe HTML wie der echte Versand, damit der Admin sieht, wie die
 *      Mail bei den Members ankommt.
 *
 * Versendet Rundmails an Community-Members mit eingebautem Rechts-Filter:
 *
 *   campaign_type = 'reactivation'  -> alle Members (Bestandsnachricht, z.B.
 *       "Komm zurueck in die Community"). Service-Mail an eigene Mitglieder.
 *   campaign_type = 'marketing'     -> NUR Members mit dokumentierter
 *       Newsletter-Einwilligung (consent_log consent_type='marketing_email').
 *       Werbung ohne Opt-in ist nach DACH-Recht (UWG §7) unzulaessig.
 *
 * Zusaetzlicher Inaktivitaets-Filter (filter_inactive_days): nur Members,
 * die seit X Tagen nicht eingeloggt waren.
 *
 * Doppelversand-Schutz: bulk_mail_recipients (UNIQUE campaign_id+user_id).
 * Nur verifizierte Members (email_verified_at IS NOT NULL) werden angemailt.
 *
 * Abmeldung: MailService prueft scope 'marketing' (send(..., marketing:true)).
 * Reaktivierung gilt rechtlich ebenfalls als Werbung und wird daher bei
 * Abmeldung mit-geblockt.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class BulkMailService
{
    private Database $db;

    // Sicherheitslimit pro Lauf, damit ein Cron-Tick nicht ewig blockiert.
    private const BATCH_LIMIT = 200;

    // Cache je webapp_id: ['login' => loginUrl, 'coach' => coachName]
    private array $brandCache = [];

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    /**
     * Baut die WHERE-Bedingung + Parameter fuer die Empfaenger-Selektion.
     * Zentrale Stelle fuer die Rechtslogik (reactivation vs marketing).
     *
     * @return array{0:string,1:array} [whereSql, params]
     */
    private function buildRecipientFilter(int $tenantId, string $type, ?int $inactiveDays): array
    {
        $where = [
            "u.tenant_id = ?",
            "u.role IN ('member','free')",
            "u.status = 'active'",
            "u.email IS NOT NULL AND u.email != ''",
            "u.email_verified_at IS NOT NULL",
        ];
        $params = [$tenantId];

        // Marketing -> nur mit dokumentierter Newsletter-Einwilligung.
        if ($type === 'marketing') {
            $where[] = "EXISTS (SELECT 1 FROM consent_log cl
                                WHERE cl.user_id = u.id
                                  AND cl.consent_type = 'marketing_email'
                                  AND cl.action = 'accepted')";
        }

        // Optional: nur inaktive Members (seit X Tagen nicht eingeloggt).
        if ($inactiveDays !== null && $inactiveDays > 0) {
            $where[] = "(u.last_login_at IS NULL OR u.last_login_at < DATE_SUB(NOW(), INTERVAL ? DAY))";
            $params[] = $inactiveDays;
        }

        return ['WHERE ' . implode(' AND ', $where), $params];
    }

    /**
     * Zaehlt, wie viele Members eine Kampagne mit diesen Einstellungen
     * erreichen wuerde. Fuer den ehrlichen Empfaenger-Zaehler im UI.
     */
    public function previewCount(int $tenantId, string $type, ?int $inactiveDays): int
    {
        [$whereSql, $params] = $this->buildRecipientFilter($tenantId, $type, $inactiveDays);
        $row = $this->db->queryOne("SELECT COUNT(*) AS c FROM users u {$whereSql}", $params);
        return (int)($row->c ?? 0);
    }

    /**
     * Liefert (gecacht) Login-URL + Coach-Name fuer eine Community.
     *
     * @return array{login:string,coach:string}
     */
    private function brand(int $webappId, string $appName): array
    {
        if (isset($this->brandCache[$webappId])) return $this->brandCache[$webappId];

        $sub = '';
        $coach = '';
        try {
            $w = $this->db->queryOne("SELECT subdomain, coach_display_name FROM webapps WHERE id = ?", [$webappId]);
            $sub = trim((string)($w->subdomain ?? ''));
            $coach = trim((string)($w->coach_display_name ?? ''));
        } catch (\Throwable $e) {
            error_log("[BulkMail] brand lookup failed w#{$webappId}: " . $e->getMessage());
        }

        $base = $sub !== '' ? "https://{$sub}.glulando.de" : "https://glulando.de";
        $this->brandCache[$webappId] = [
            'login' => $base . '/login',
            'coach' => $coach !== '' ? $coach : $appName,
        ];
        return $this->brandCache[$webappId];
    }

    /**
     * v1.1: Schickt eine Test-/Vorschau-Mail an EINE Adresse.
     * Kein DB-Eintrag, kein Member wird angeschrieben. Verwendet exakt das
     * gleiche HTML wie der echte Versand (inkl. CTA + Abmelde-Hinweis), nur
     * mit "[TEST]"-Praefix im Betreff. Transaktional (marketing=false), damit
     * die Vorschau auch dann ankommt, wenn der Admin selbst abgemeldet ist.
     *
     * @return bool true bei erfolgreichem Versand
     */
    public function sendTest(int $webappId, string $toEmail, string $type, string $subject, string $body, string $ctaText = '', string $ctaUrl = ''): bool
    {
        $webapp = $this->db->queryOne("SELECT name, primary_color FROM webapps WHERE id = ?", [$webappId]);
        $appName = $webapp->name ?? 'Deine Community';
        $accent  = $webapp->primary_color ?? '#1E40AF';

        $type = $type === 'marketing' ? 'marketing' : 'reactivation';
        $html = $this->buildHtml($appName, $accent, 'Test', $body, $ctaText, $ctaUrl, $webappId, 0, $type);

        try {
            return (new MailService())->send($toEmail, 'Test', '[TEST] ' . $subject, $html);
        } catch (\Throwable $e) {
            error_log("[BulkMail] test send failed to {$toEmail}: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Verarbeitet eine Kampagne: selektiert Empfaenger, versendet die Mail,
     * loggt jeden Versand (idempotent). Wird sowohl bei "sofort senden" als
     * auch vom Cron (geplante Kampagne) aufgerufen.
     *
     * @return array{sent:int,failed:int,skipped:int,done:bool}
     */
    public function processCampaign(int $campaignId): array
    {
        $stats = ['sent' => 0, 'failed' => 0, 'skipped' => 0, 'done' => false];

        $c = $this->db->queryOne("SELECT * FROM bulk_mail_campaigns WHERE id = ?", [$campaignId]);
        if (!$c) return $stats;

        $tenant = $this->db->queryOne("SELECT tenant_id FROM webapps WHERE id = ?", [(int)$c->webapp_id]);
        $tenantId = (int)($tenant->tenant_id ?? 0);
        if ($tenantId <= 0) return $stats;

        $this->db->execute(
            "UPDATE bulk_mail_campaigns SET status = 'sending', started_at = COALESCE(started_at, NOW()), last_run_at = NOW() WHERE id = ?",
            [$campaignId]
        );

        [$whereSql, $params] = $this->buildRecipientFilter($tenantId, (string)$c->campaign_type, $c->filter_inactive_days !== null ? (int)$c->filter_inactive_days : null);

        // Empfaenger, die in DIESER Kampagne noch nicht angemailt wurden.
        $rows = $this->db->query(
            "SELECT u.id, u.email, u.first_name, u.name FROM users u
              {$whereSql}
                AND NOT EXISTS (SELECT 1 FROM bulk_mail_recipients r WHERE r.campaign_id = ? AND r.user_id = u.id)
              ORDER BY u.id ASC
              LIMIT " . self::BATCH_LIMIT,
            array_merge($params, [$campaignId])
        );

        if (empty($rows)) {
            $this->finalize($campaignId, (string)$c->recurrence);
            $stats['done'] = true;
            return $stats;
        }

        $mail = new MailService();
        $webapp = $this->db->queryOne("SELECT name, primary_color FROM webapps WHERE id = ?", [(int)$c->webapp_id]);
        $appName = $webapp->name ?? 'Deine Community';
        $accent  = $webapp->primary_color ?? '#1E40AF';

        foreach ($rows as $u) {
            $firstName = $u->first_name ?: ($u->name ?: '');
            $html = $this->buildHtml($appName, $accent, $firstName, (string)$c->body, (string)$c->cta_text, (string)$c->cta_url, (int)$c->webapp_id, (int)$u->id, (string)$c->campaign_type);

            try {
                // marketing:true -> respektiert Newsletter-Abmeldung (Werbung + Reaktivierung).
                $ok = $mail->send($u->email, $firstName ?: 'Mitglied', (string)$c->subject, $html, '', true);
            } catch (\Throwable $e) {
                $ok = false;
                error_log("[BulkMail] send failed c#{$campaignId} u#{$u->id}: " . $e->getMessage());
            }

            // Idempotent loggen (UNIQUE campaign+user verhindert Doppelversand).
            // Abgemeldete -> $ok=false -> als 'failed' geloggt, werden nicht erneut versucht.
            $this->db->execute(
                "INSERT IGNORE INTO bulk_mail_recipients (campaign_id, user_id, email, status, error) VALUES (?, ?, ?, ?, ?)",
                [$campaignId, (int)$u->id, $u->email, $ok ? 'sent' : 'failed', $ok ? null : 'send_error']
            );

            if ($ok) $stats['sent']++; else $stats['failed']++;
            usleep(120000); // ~8/Sek — schont Mail-API-Limits
        }

        $this->db->execute(
            "UPDATE bulk_mail_campaigns SET sent_count = sent_count + ?, failed_count = failed_count + ? WHERE id = ?",
            [$stats['sent'], $stats['failed'], $campaignId]
        );

        // Weniger als ein voller Batch -> fertig.
        if (count($rows) < self::BATCH_LIMIT) {
            $this->finalize($campaignId, (string)$c->recurrence);
            $stats['done'] = true;
        }

        return $stats;
    }

    /**
     * Schliesst eine Kampagne ab. Bei Wiederholung (weekly/monthly) wird sie
     * neu terminiert und das Empfaenger-Log geleert, damit der naechste Lauf
     * wieder alle passenden Members erreicht.
     */
    private function finalize(int $campaignId, string $recurrence): void
    {
        $totalRow = $this->db->queryOne("SELECT total_recipients FROM bulk_mail_campaigns WHERE id = ?", [$campaignId]);

        if ($recurrence === 'weekly' || $recurrence === 'monthly') {
            $interval = $recurrence === 'weekly' ? '7 DAY' : '1 MONTH';
            $this->db->execute("DELETE FROM bulk_mail_recipients WHERE campaign_id = ?", [$campaignId]);
            $this->db->execute(
                "UPDATE bulk_mail_campaigns
                    SET status = 'scheduled',
                        scheduled_at = DATE_ADD(NOW(), INTERVAL {$interval}),
                        sent_count = 0, failed_count = 0, started_at = NULL, finished_at = NULL
                  WHERE id = ?",
                [$campaignId]
            );
        } else {
            $this->db->execute(
                "UPDATE bulk_mail_campaigns SET status = 'sent', finished_at = NOW() WHERE id = ?",
                [$campaignId]
            );
        }
    }

    /**
     * Ersetzt alle http(s)-Links im ROHTEXT durch den Login-Link der Community.
     * Laeuft VOR htmlspecialchars/nl2br, arbeitet also auf dem reinen Text.
     */
    private function rewriteLinksToLogin(string $message, string $loginUrl): string
    {
        return preg_replace('/https?:\/\/[^\s<>"\)]+/i', $loginUrl, $message);
    }

    /**
     * Baut das Mail-HTML. Enthaelt Anrede, Nachricht, Signatur, optionalen
     * CTA-Button und einen Abmelde-Hinweis (Pflicht bei Rundmails).
     */
    private function buildHtml(string $appName, string $accent, string $firstName, string $message, string $ctaText, string $ctaUrl, int $webappId, int $userId, string $type): string
    {
        $brand = $this->brand($webappId, $appName);
        $loginUrl = $brand['login'];
        $coachName = $brand['coach'];

        $safeName = htmlspecialchars($firstName ?: 'zusammen', ENT_QUOTES);

        // (1) Direkt-Links im Text -> Login-Link.
        $message = $this->rewriteLinksToLogin($message, $loginUrl);
        $body = nl2br(htmlspecialchars($message, ENT_QUOTES));

        // (2) Signatur unter die Nachricht.
        $signature = "<div style='margin-top:20px;'>LG<br>" . htmlspecialchars($coachName, ENT_QUOTES) . "</div>";

        // CTA-Button: ebenfalls auf Login umleiten (statt Direkt-URL).
        $cta = '';
        if ($ctaText !== '') {
            $u = htmlspecialchars($loginUrl, ENT_QUOTES);
            $t = htmlspecialchars($ctaText, ENT_QUOTES);
            $cta = "<table role='presentation' cellspacing='0' cellpadding='0' style='margin:24px auto;'><tr><td style='background:{$accent};border-radius:6px;padding:14px 28px;'><a href='{$u}' style='color:#fff;text-decoration:none;font-weight:600;font-size:16px;'>{$t}</a></td></tr></table>";
        }

        // Abmelde-Hinweis: Pflicht bei Werbung, sinnvoll auch bei Reaktivierung.
        $unsubNote = $type === 'marketing'
            ? "Du erh&auml;ltst diese E-Mail, weil du den Newsletter abonniert hast. Abmelden kannst du dich jederzeit in deinen Profil-Einstellungen."
            : "Du erh&auml;ltst diese E-Mail als Mitglied von {$appName}. Benachrichtigungen kannst du in deinen Profil-Einstellungen anpassen.";

        return "<!DOCTYPE html><html><head><meta charset='utf-8'><meta name='viewport' content='width=device-width,initial-scale=1'></head>"
            . "<body style='margin:0;padding:0;background:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,\"Segoe UI\",sans-serif;'>"
            . "<table role='presentation' width='100%' cellspacing='0' cellpadding='0' style='background:#f4f4f5;padding:32px 16px;'><tr><td align='center'>"
            . "<table role='presentation' width='560' cellspacing='0' cellpadding='0' style='max-width:560px;background:#fff;border-radius:8px;overflow:hidden;'>"
            . "<tr><td style='background:{$accent};padding:20px 24px;'><span style='color:#fff;font-size:20px;font-weight:700;'>" . htmlspecialchars($appName, ENT_QUOTES) . "</span></td></tr>"
            . "<tr><td style='padding:32px 24px;'><div style='font-size:15px;line-height:1.6;color:#475569;'><p>Hallo {$safeName},</p><div>{$body}</div>{$signature}</div>{$cta}</td></tr>"
            . "<tr><td style='padding:16px 24px;background:#f8fafc;font-size:12px;color:#94a3b8;text-align:center;line-height:1.5;'>{$unsubNote}<br>{$appName} &mdash; Powered by glulando.de</td></tr>"
            . "</table></td></tr></table></body></html>";
    }
}
