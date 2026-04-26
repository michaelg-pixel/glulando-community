<?php
/**
 * glulando.de — Refund Dispute Service v1.0
 *
 * Sammelt Beweise und sendet eine rechtssichere Einspruch-Mail an
 * den Vendor (TO) und Digistore24-Support (BCC) sobald ein Refund-IPN
 * eintrifft. Ziel: §356 Abs. 5 BGB Erloeschen-Argumentation
 * automatisiert mit konkreten Aktivierungs- und Nutzungsbelegen
 * untermauern, solange die 7-Tage Grace-Period laeuft.
 *
 * Zwei oeffentliche Eintritte:
 *   1. disputePlatformRefund($orderId)
 *      Aufgerufen von PlatformDigistoreController::handleRefund() bei
 *      Refunds von Glulando-Plattform-Features (feature_purchases).
 *
 *   2. disputeAdminProductRefund($orderId, $webappId, $email, $custom, $productId)
 *      Aufgerufen von MemberDigistoreController::handleRefund() bei
 *      Refunds von Admin-Kunden-Produkten (course_enrollments,
 *      credit_packages). Beweise werden je nach Produkttyp gesammelt.
 *
 * Beide Methoden sind fail-safe: Fehler werden geloggt, blockieren
 * aber niemals den eigentlichen Refund-Flow.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class RefundDisputeService
{
    private const DS24_SUPPORT_EMAIL = 'support@digistore24.com';
    private const DEFAULT_VENDOR_EMAIL = 'kontakt@michael-gluska.de';

    private Database $db;
    private MailService $mail;

    public function __construct()
    {
        $this->db   = Database::getInstance();
        $this->mail = new MailService();
    }

    // ═══════════════════════════════════════════════════
    // PUBLIC ENTRY POINTS
    // ═══════════════════════════════════════════════════

    public function disputePlatformRefund(string $orderId): bool
    {
        try {
            $purchase = $this->db->queryOne(
                "SELECT fp.*, pf.label AS feature_label, pf.icon AS feature_icon,
                        u.id AS user_id, u.email AS user_email, u.first_name, u.last_name,
                        u.last_login_at, u.registration_ip, u.created_at AS user_created_at
                 FROM feature_purchases fp
                 LEFT JOIN platform_features pf ON pf.feature_key = fp.feature_key
                 LEFT JOIN users u ON u.tenant_id = fp.tenant_id AND u.role IN ('admin','superadmin')
                 WHERE fp.digistore_order_id = ?
                 ORDER BY u.id = (SELECT owner_user_id FROM tenants WHERE id = fp.tenant_id) DESC
                 LIMIT 1",
                [$orderId]
            );
            if (!$purchase) {
                error_log("[RefundDispute] Plattform-Refund {$orderId}: Purchase nicht gefunden");
                return false;
            }

            $evidence = $this->collectPlatformEvidence($purchase);
            $vendorEmail = self::DEFAULT_VENDOR_EMAIL;
            $subject = "Einspruch Refund #{$orderId} \u{2013} Beweis der Vertragserf\u{00FC}llung (\u{00A7}356 Abs. 5 BGB)";
            $html = $this->buildDisputeHtml('platform', $evidence);

            return $this->sendDispute($vendorEmail, self::DS24_SUPPORT_EMAIL, $subject, $html, $orderId, 'platform');
        } catch (\Throwable $e) {
            error_log('[RefundDispute] Plattform-Dispute Fehler: ' . $e->getMessage());
            return false;
        }
    }

    public function disputeAdminProductRefund(string $orderId, int $webappId, string $email, ?string $custom = null, ?string $productId = null): bool
    {
        try {
            $webapp = $this->db->queryOne(
                "SELECT w.id, w.tenant_id, w.name, w.subdomain, t.owner_user_id
                 FROM webapps w
                 LEFT JOIN tenants t ON t.id = w.tenant_id
                 WHERE w.id = ?",
                [$webappId]
            );
            if (!$webapp) {
                error_log("[RefundDispute] Admin-Refund {$orderId}: Webapp {$webappId} nicht gefunden");
                return false;
            }

            $vendor = $webapp->owner_user_id ? $this->db->queryOne(
                "SELECT id, email, first_name, last_name FROM users WHERE id = ?",
                [$webapp->owner_user_id]
            ) : null;
            if (!$vendor || empty($vendor->email)) {
                error_log("[RefundDispute] Admin-Refund {$orderId}: Vendor-Email nicht ermittelbar");
                return false;
            }

            $buyer = $this->db->queryOne(
                "SELECT id, email, first_name, last_name, last_login_at, created_at
                 FROM users WHERE email = ? AND tenant_id = ? LIMIT 1",
                [$email, $webapp->tenant_id]
            );
            if (!$buyer) {
                error_log("[RefundDispute] Admin-Refund {$orderId}: Kaeufer {$email} nicht gefunden");
                return false;
            }

            $evidence = $this->collectAdminEvidence($buyer, $webapp, $orderId, $custom, $productId);
            $subject = "Einspruch Refund #{$orderId} \u{2013} Beweis der Vertragserf\u{00FC}llung (\u{00A7}356 Abs. 5 BGB)";
            $html = $this->buildDisputeHtml('admin', $evidence);

            return $this->sendDispute($vendor->email, self::DS24_SUPPORT_EMAIL, $subject, $html, $orderId, 'admin');
        } catch (\Throwable $e) {
            error_log('[RefundDispute] Admin-Dispute Fehler: ' . $e->getMessage());
            return false;
        }
    }

    // ═══════════════════════════════════════════════════
    // EVIDENCE COLLECTION
    // ═══════════════════════════════════════════════════

    private function collectPlatformEvidence(object $purchase): array
    {
        $userId = (int)($purchase->user_id ?? 0);
        $tenantId = (int)$purchase->tenant_id;
        $webappId = (int)$purchase->webapp_id;

        $flag = $this->db->queryOne(
            "SELECT activated_at, source FROM feature_flags
             WHERE webapp_id = ? AND feature = ? LIMIT 1",
            [$webappId, $purchase->feature_key]
        );

        $loginCount = $this->db->queryOne(
            "SELECT COUNT(*) AS cnt FROM audit_log
             WHERE admin_user_id = ? AND action IN ('login','user_login') AND created_at >= ?",
            [$userId, $purchase->purchased_at]
        );

        $consents = $this->db->query(
            "SELECT consent_type, version, action, created_at, ip_address
             FROM consent_log WHERE user_id = ? AND tenant_id = ?
             ORDER BY created_at ASC",
            [$userId, $tenantId]
        );

        return [
            'order_id'        => $purchase->digistore_order_id,
            'product_id'      => $purchase->digistore_product_id,
            'feature_key'     => $purchase->feature_key,
            'feature_label'   => $purchase->feature_label ?? $purchase->feature_key,
            'feature_icon'    => $purchase->feature_icon ?? '',
            'amount_eur'      => (float)$purchase->amount_eur,
            'purchased_at'    => $purchase->purchased_at,
            'refunded_at'     => $purchase->refunded_at,
            'grace_until'     => $purchase->grace_until,
            'buyer_email'     => $purchase->user_email,
            'buyer_name'      => trim(($purchase->first_name ?? '') . ' ' . ($purchase->last_name ?? '')),
            'registration_ip' => $purchase->registration_ip,
            'user_created_at' => $purchase->user_created_at,
            'last_login_at'   => $purchase->last_login_at,
            'login_count'     => (int)($loginCount->cnt ?? 0),
            'activated_at'    => $flag->activated_at ?? null,
            'activation_source' => $flag->source ?? null,
            'consents'        => $consents,
        ];
    }

    private function collectAdminEvidence(object $buyer, object $webapp, string $orderId, ?string $custom, ?string $productId): array
    {
        $userId = (int)$buyer->id;
        $webappId = (int)$webapp->id;
        $tenantId = (int)$webapp->tenant_id;

        $loginCount = $this->db->queryOne(
            "SELECT COUNT(*) AS cnt FROM audit_log
             WHERE admin_user_id = ? AND action IN ('login','user_login')",
            [$userId]
        );

        $consents = $this->db->query(
            "SELECT consent_type, version, action, created_at, ip_address
             FROM consent_log WHERE user_id = ? AND tenant_id = ?
             ORDER BY created_at ASC",
            [$userId, $tenantId]
        );

        // Course-Enrollment via order_id
        $enrollment = $this->db->queryOne(
            "SELECT ce.id, ce.course_id, ce.enrolled_at, ce.status, c.title
             FROM course_enrollments ce
             LEFT JOIN courses c ON c.id = ce.course_id
             WHERE ce.order_id = ? AND ce.user_id = ? AND ce.webapp_id = ?
             LIMIT 1",
            [$orderId, $userId, $webappId]
        );

        $progress = null;
        $watchLog = null;
        if ($enrollment) {
            $progress = $this->db->queryOne(
                "SELECT COUNT(*) AS lessons_started,
                        SUM(CASE WHEN completed = 1 THEN 1 ELSE 0 END) AS lessons_completed,
                        MAX(updated_at) AS last_progress_at,
                        MAX(progress_seconds) AS max_seconds
                 FROM course_progress
                 WHERE user_id = ? AND course_id = ?",
                [$userId, $enrollment->course_id]
            );
            $watchLog = $this->db->queryOne(
                "SELECT COUNT(*) AS sessions, MIN(watch_date) AS first_watch, MAX(watch_date) AS last_watch
                 FROM video_watch_log
                 WHERE user_id = ? AND course_id = ? AND webapp_id = ?",
                [$userId, $enrollment->course_id, $webappId]
            );
        }

        // Credit-Transactions (falls Credit-Paket gekauft + genutzt)
        $credits = $this->db->queryOne(
            "SELECT COUNT(*) AS used_count, COALESCE(SUM(ABS(amount)),0) AS used_amount
             FROM credit_transactions
             WHERE user_id = ? AND webapp_id = ? AND type IN ('usage','spend','consume')",
            [$userId, $webappId]
        );

        return [
            'order_id'      => $orderId,
            'product_id'    => $productId,
            'custom'        => $custom,
            'webapp_name'   => $webapp->name,
            'webapp_subdomain' => $webapp->subdomain,
            'amount_eur'    => null,
            'buyer_email'   => $buyer->email,
            'buyer_name'    => trim(($buyer->first_name ?? '') . ' ' . ($buyer->last_name ?? '')),
            'user_created_at' => $buyer->created_at,
            'last_login_at' => $buyer->last_login_at,
            'login_count'   => (int)($loginCount->cnt ?? 0),
            'enrollment'    => $enrollment,
            'progress'      => $progress,
            'watch_log'     => $watchLog,
            'credits'       => $credits,
            'consents'      => $consents,
        ];
    }

    // ═══════════════════════════════════════════════════
    // MAIL BUILDING + SENDING
    // ═══════════════════════════════════════════════════

    private function sendDispute(string $vendorEmail, string $bccEmail, string $subject, string $html, string $orderId, string $type): bool
    {
        try {
            // Hauptmail an Vendor
            $sent = $this->mail->send($vendorEmail, 'Vendor', $subject, $html);

            // BCC-Kopie an DS24-Support (separater Versand fuer max. Kompatibilitaet)
            try {
                $this->mail->send($bccEmail, 'Digistore24 Support', $subject, $html);
            } catch (\Throwable $e) {
                error_log('[RefundDispute] BCC an DS24 fehlgeschlagen: ' . $e->getMessage());
            }

            // Audit-Log Eintrag
            try {
                $this->db->insert(
                    "INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, old_value, new_value, ip_address)
                     VALUES (0, 'refund_dispute_sent', 'order', 0, ?, ?, '')",
                    [$orderId, json_encode(['type' => $type, 'to' => $vendorEmail, 'bcc' => $bccEmail, 'sent' => (bool)$sent])]
                );
            } catch (\Throwable $e) { /* ignore audit failures */ }

            error_log("[RefundDispute] Dispute-Mail ({$type}) fuer Order {$orderId} an {$vendorEmail} gesendet");
            return (bool)$sent;
        } catch (\Throwable $e) {
            error_log('[RefundDispute] Send-Fehler: ' . $e->getMessage());
            return false;
        }
    }

    private function buildDisputeHtml(string $type, array $e): string
    {
        $orderId  = htmlspecialchars((string)($e['order_id'] ?? ''));
        $buyerName = htmlspecialchars($e['buyer_name'] ?? 'Unbekannt');
        $buyerEmail = htmlspecialchars($e['buyer_email'] ?? '');
        $purchasedAt = htmlspecialchars((string)($e['purchased_at'] ?? '\u{2014}'));
        $refundedAt  = htmlspecialchars((string)($e['refunded_at']  ?? '\u{2014}'));
        $loginCount  = (int)($e['login_count'] ?? 0);
        $lastLogin   = htmlspecialchars((string)($e['last_login_at'] ?? 'kein Login geloggt'));

        $productBlock = $type === 'platform'
            ? $this->buildPlatformProductBlock($e)
            : $this->buildAdminProductBlock($e);

        $usageBlock = $type === 'platform'
            ? $this->buildPlatformUsageBlock($e)
            : $this->buildAdminUsageBlock($e);

        $consentsHtml = $this->buildConsentsBlock($e['consents'] ?? []);

        return "<!DOCTYPE html><html><head><meta charset='utf-8'></head>
<body style='margin:0;padding:0;background:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,sans-serif;color:#1e293b;'>
<table width='100%' cellspacing='0' cellpadding='0' style='background:#f4f4f5;padding:24px 16px;'>
<tr><td align='center'>
<table width='680' cellspacing='0' cellpadding='0' style='background:#fff;border-radius:8px;overflow:hidden;max-width:680px;'>

  <tr><td style='background:#0f172a;padding:18px 24px;'>
    <span style='color:#fff;font-size:18px;font-weight:700;'>\u{26A0}\u{FE0F} Einspruch gegen Refund \u{2013} Order #{$orderId}</span>
  </td></tr>

  <tr><td style='padding:24px;'>
    <p style='margin:0 0 12px;font-size:14px;'>Sehr geehrtes Digistore24-Team,</p>
    <p style='margin:0 0 16px;font-size:14px;line-height:1.6;'>
      hiermit erhebe ich Einspruch gegen die R\u{00FC}ckforderung der oben genannten Bestellung.
      Die vertraglich geschuldete Leistung wurde vollst\u{00E4}ndig erbracht und vom K\u{00E4}ufer
      nachweislich genutzt. Das Widerrufsrecht ist gem\u{00E4}ss \u{00A7}356 Abs. 5 BGB erloschen.
      Die folgenden Belege dokumentieren Ausf\u{00FC}hrung und Nutzung.
    </p>

    <h2 style='margin:24px 0 8px;font-size:14px;color:#0f172a;border-bottom:2px solid #e2e8f0;padding-bottom:6px;'>1. Bestelldaten</h2>
    <table width='100%' cellspacing='0' cellpadding='0' style='font-size:13px;'>
      <tr><td style='padding:6px 0;color:#64748b;width:200px;'>Bestellnummer</td><td style='padding:6px 0;font-weight:600;font-family:monospace;'>{$orderId}</td></tr>
      <tr><td style='padding:6px 0;color:#64748b;'>K\u{00E4}ufer</td><td style='padding:6px 0;'>{$buyerName} &lt;{$buyerEmail}&gt;</td></tr>
      <tr><td style='padding:6px 0;color:#64748b;'>Bestellzeitpunkt</td><td style='padding:6px 0;'>{$purchasedAt}</td></tr>
      <tr><td style='padding:6px 0;color:#64748b;'>Refund eingeleitet</td><td style='padding:6px 0;'>{$refundedAt}</td></tr>
    </table>

    <h2 style='margin:24px 0 8px;font-size:14px;color:#0f172a;border-bottom:2px solid #e2e8f0;padding-bottom:6px;'>2. Erbrachte Leistung</h2>
    {$productBlock}

    <h2 style='margin:24px 0 8px;font-size:14px;color:#0f172a;border-bottom:2px solid #e2e8f0;padding-bottom:6px;'>3. Nutzungsbeleg</h2>
    <table width='100%' cellspacing='0' cellpadding='0' style='font-size:13px;'>
      <tr><td style='padding:6px 0;color:#64748b;width:200px;'>Logins seit Kauf</td><td style='padding:6px 0;font-weight:600;'>{$loginCount}</td></tr>
      <tr><td style='padding:6px 0;color:#64748b;'>Letzter Login</td><td style='padding:6px 0;'>{$lastLogin}</td></tr>
    </table>
    {$usageBlock}

    <h2 style='margin:24px 0 8px;font-size:14px;color:#0f172a;border-bottom:2px solid #e2e8f0;padding-bottom:6px;'>4. Einwilligungen des K\u{00E4}ufers</h2>
    {$consentsHtml}

    <table width='100%' cellspacing='0' cellpadding='0' style='background:#fef9ec;border:1px solid #fcd34d;border-radius:6px;margin:24px 0 0;'>
      <tr><td style='padding:14px 18px;'>
        <p style='margin:0 0 4px;font-size:13px;font-weight:700;color:#92400e;'>Rechtsgrundlage \u{00A7}356 Abs. 5 BGB</p>
        <p style='margin:0;font-size:12px;line-height:1.6;color:#78350f;'>
          Der K\u{00E4}ufer hat im Bestellprozess der sofortigen Bereitstellung des digitalen
          Inhalts ausdr\u{00FC}cklich zugestimmt und zur Kenntnis genommen, dass er mit Beginn
          der Ausf\u{00FC}hrung sein Widerrufsrecht verliert. Die Bereitstellung wurde
          unmittelbar nach Zahlungseingang vollzogen, der Zugang nachweislich genutzt.
          Eine R\u{00FC}ckabwicklung ist daher rechtlich ausgeschlossen.
        </p>
      </td></tr>
    </table>

    <p style='margin:24px 0 0;font-size:13px;line-height:1.6;'>
      Mit freundlichen Gr\u{00FC}ssen<br>
      <strong>(automatisch generierter Einspruch)</strong>
    </p>
  </td></tr>

  <tr><td style='padding:14px 24px;background:#f8fafc;font-size:11px;color:#94a3b8;text-align:center;line-height:1.5;'>
    Diese Mail wurde automatisch beim Eingang des Refund-IPNs erstellt. \u{00A0}
    Bestellnummer: {$orderId}
  </td></tr>

</table>
</td></tr>
</table>
</body></html>";
    }

    private function buildPlatformProductBlock(array $e): string
    {
        $icon = htmlspecialchars($e['feature_icon'] ?? '');
        $label = htmlspecialchars($e['feature_label'] ?? '');
        $key = htmlspecialchars($e['feature_key'] ?? '');
        $amount = number_format((float)$e['amount_eur'], 2, ',', '.') . ' EUR';
        $productId = htmlspecialchars((string)($e['product_id'] ?? ''));
        $activated = htmlspecialchars((string)($e['activated_at'] ?? 'nicht gesetzt'));
        $source = htmlspecialchars((string)($e['activation_source'] ?? '\u{2014}'));

        return "<table width='100%' cellspacing='0' cellpadding='0' style='font-size:13px;'>
            <tr><td style='padding:6px 0;color:#64748b;width:200px;'>Produkt</td><td style='padding:6px 0;font-weight:600;'>{$icon} {$label}</td></tr>
            <tr><td style='padding:6px 0;color:#64748b;'>Feature-Key</td><td style='padding:6px 0;font-family:monospace;'>{$key}</td></tr>
            <tr><td style='padding:6px 0;color:#64748b;'>Digistore-Produkt-ID</td><td style='padding:6px 0;font-family:monospace;'>{$productId}</td></tr>
            <tr><td style='padding:6px 0;color:#64748b;'>Betrag</td><td style='padding:6px 0;font-weight:600;'>{$amount}</td></tr>
            <tr style='background:#f0fdf4;'><td style='padding:8px 0;color:#16a34a;font-weight:700;'>Aktiviert am</td><td style='padding:8px 0;font-weight:700;color:#16a34a;'>{$activated}</td></tr>
            <tr><td style='padding:6px 0;color:#64748b;'>Aktivierungs-Quelle</td><td style='padding:6px 0;'>{$source}</td></tr>
        </table>";
    }

    private function buildAdminProductBlock(array $e): string
    {
        $webapp = htmlspecialchars($e['webapp_name'] ?? '');
        $subdomain = htmlspecialchars($e['webapp_subdomain'] ?? '');
        $productId = htmlspecialchars((string)($e['product_id'] ?? '\u{2014}'));
        $custom = htmlspecialchars((string)($e['custom'] ?? '\u{2014}'));

        $productLine = '';
        if (!empty($e['enrollment'])) {
            $courseTitle = htmlspecialchars($e['enrollment']->title ?? ('Kurs #' . $e['enrollment']->course_id));
            $enrolledAt = htmlspecialchars((string)$e['enrollment']->enrolled_at);
            $productLine = "<tr style='background:#f0fdf4;'><td style='padding:8px 0;color:#16a34a;font-weight:700;'>Kurs</td><td style='padding:8px 0;font-weight:700;color:#16a34a;'>{$courseTitle}</td></tr>
                <tr style='background:#f0fdf4;'><td style='padding:8px 0;color:#16a34a;font-weight:700;'>Eingeschrieben am</td><td style='padding:8px 0;font-weight:700;color:#16a34a;'>{$enrolledAt}</td></tr>";
        }

        return "<table width='100%' cellspacing='0' cellpadding='0' style='font-size:13px;'>
            <tr><td style='padding:6px 0;color:#64748b;width:200px;'>Mitgliederbereich</td><td style='padding:6px 0;font-weight:600;'>{$webapp} ({$subdomain}.glulando.de)</td></tr>
            <tr><td style='padding:6px 0;color:#64748b;'>Digistore-Produkt-ID</td><td style='padding:6px 0;font-family:monospace;'>{$productId}</td></tr>
            <tr><td style='padding:6px 0;color:#64748b;'>Custom-Parameter</td><td style='padding:6px 0;font-family:monospace;'>{$custom}</td></tr>
            {$productLine}
        </table>";
    }

    private function buildPlatformUsageBlock(array $e): string
    {
        return ''; // Logins reichen fuer Plattform — Beweis ist die Aktivierung in Block 2
    }

    private function buildAdminUsageBlock(array $e): string
    {
        $rows = '';
        if (!empty($e['progress']) && (int)($e['progress']->lessons_started ?? 0) > 0) {
            $started = (int)$e['progress']->lessons_started;
            $completed = (int)($e['progress']->lessons_completed ?? 0);
            $lastProgress = htmlspecialchars((string)($e['progress']->last_progress_at ?? '\u{2014}'));
            $rows .= "<tr style='background:#f0fdf4;'><td style='padding:8px 0;color:#16a34a;font-weight:700;'>Lektionen gestartet</td><td style='padding:8px 0;font-weight:700;color:#16a34a;'>{$started} (davon abgeschlossen: {$completed})</td></tr>
                <tr><td style='padding:6px 0;color:#64748b;'>Letzte Aktivit\u{00E4}t</td><td style='padding:6px 0;'>{$lastProgress}</td></tr>";
        }
        if (!empty($e['watch_log']) && (int)($e['watch_log']->sessions ?? 0) > 0) {
            $sessions = (int)$e['watch_log']->sessions;
            $first = htmlspecialchars((string)($e['watch_log']->first_watch ?? ''));
            $last = htmlspecialchars((string)($e['watch_log']->last_watch ?? ''));
            $rows .= "<tr style='background:#f0fdf4;'><td style='padding:8px 0;color:#16a34a;font-weight:700;'>Video-Sessions</td><td style='padding:8px 0;font-weight:700;color:#16a34a;'>{$sessions} ({$first} \u{2013} {$last})</td></tr>";
        }
        if (!empty($e['credits']) && (int)($e['credits']->used_count ?? 0) > 0) {
            $cnt = (int)$e['credits']->used_count;
            $amt = (int)$e['credits']->used_amount;
            $rows .= "<tr style='background:#f0fdf4;'><td style='padding:8px 0;color:#16a34a;font-weight:700;'>Credits verbraucht</td><td style='padding:8px 0;font-weight:700;color:#16a34a;'>{$cnt} Transaktionen, {$amt} Credits</td></tr>";
        }

        if ($rows === '') return '';
        return "<table width='100%' cellspacing='0' cellpadding='0' style='font-size:13px;margin-top:8px;'>{$rows}</table>";
    }

    private function buildConsentsBlock(array $consents): string
    {
        if (empty($consents)) {
            return "<p style='margin:0;font-size:13px;color:#64748b;font-style:italic;'>Keine Consent-Eintr\u{00E4}ge vorhanden.</p>";
        }
        $rows = '';
        foreach ($consents as $c) {
            $type = htmlspecialchars($c->consent_type);
            $version = htmlspecialchars($c->version);
            $action = htmlspecialchars($c->action);
            $when = htmlspecialchars((string)$c->created_at);
            $ip = htmlspecialchars((string)($c->ip_address ?? ''));
            $rows .= "<tr><td style='padding:5px 8px;border-bottom:1px solid #f1f5f9;'>{$type}</td>
                <td style='padding:5px 8px;border-bottom:1px solid #f1f5f9;'>v{$version}</td>
                <td style='padding:5px 8px;border-bottom:1px solid #f1f5f9;'>{$action}</td>
                <td style='padding:5px 8px;border-bottom:1px solid #f1f5f9;font-family:monospace;font-size:11px;'>{$when}</td>
                <td style='padding:5px 8px;border-bottom:1px solid #f1f5f9;font-family:monospace;font-size:11px;'>{$ip}</td></tr>";
        }
        return "<table width='100%' cellspacing='0' cellpadding='0' style='font-size:12px;border:1px solid #e2e8f0;border-radius:4px;'>
            <thead><tr style='background:#f8fafc;'>
                <th align='left' style='padding:6px 8px;color:#64748b;font-weight:600;'>Typ</th>
                <th align='left' style='padding:6px 8px;color:#64748b;font-weight:600;'>Version</th>
                <th align='left' style='padding:6px 8px;color:#64748b;font-weight:600;'>Aktion</th>
                <th align='left' style='padding:6px 8px;color:#64748b;font-weight:600;'>Zeitpunkt</th>
                <th align='left' style='padding:6px 8px;color:#64748b;font-weight:600;'>IP</th>
            </tr></thead>
            <tbody>{$rows}</tbody>
        </table>";
    }
}
