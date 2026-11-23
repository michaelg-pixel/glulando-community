<?php
/**
 * glulando.de — RefundAlertService v1.0.1 (2026-05-30)
 *
 * Schickt bei einem Digistore24 Refund/Chargeback eine SOFORT-Warnmail an
 * Michael (platform_admin_emails) — inkl. Login-Nachweis des Kaeufers
 * (Anzahl Logins, erster/letzter Login) als Argumentationshilfe fuer den
 * DS24-Dispute. Reine interne Benachrichtigung: direkter Mailjet-Versand,
 * OHNE Unsubscribe-Footer/Check (das ist keine Marketing-Mail).
 *
 * v1.0.1: Fix — '\u2014' stand in einfachen Quotes (Literal statt Gedankenstrich).
 *
 * Aufruf aus BillingController::handleDigistoreRefund() — ganz am Anfang,
 * fehlertolerant in try/catch (darf die Refund-Verarbeitung nie brechen).
 *
 * DS24 sendet bei Chargebacks ebenfalls ein refund-artiges Event; dieser
 * Service unterscheidet nicht nach Produkttyp, sondern feuert generell.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class RefundAlertService
{
    /**
     * @param array $data  Roh-IPN-Daten von Digistore24
     */
    public static function notify(array $data): void
    {
        try {
            $db = Database::getInstance();

            $email     = strtolower(trim((string)($data['email'] ?? '')));
            $orderId   = (string)($data['order_id']   ?? '');
            $productId = (string)($data['product_id'] ?? '');
            $product   = (string)($data['product_name'] ?? $data['product_name_intern'] ?? '');
            $amount    = (float)($data['billing_amount'] ?? $data['amount_brutto'] ?? 0);
            $event     = (string)($data['event'] ?? 'refund');

            // Empfaenger (komma-separiert) aus platform_settings
            $row = $db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'platform_admin_emails' LIMIT 1");
            $recipients = [];
            if ($row && !empty($row->value)) {
                foreach (explode(',', (string)$row->value) as $r) {
                    $r = trim($r);
                    if ($r !== '' && filter_var($r, FILTER_VALIDATE_EMAIL)) $recipients[] = $r;
                }
            }
            if (empty($recipients)) { error_log('[RefundAlert] Keine Empfaenger (platform_admin_emails leer)'); return; }

            // Login-Nachweis zum Kaeufer (per Email -> user_id -> member_login_log)
            $loginInfo = self::loginProof($db, $email);

            $cfg = MailjetConfigHelper::resolve(1);
            if ($cfg['key'] === '' || $cfg['secret'] === '') { error_log('[RefundAlert] Mailjet nicht konfiguriert'); return; }

            $esc = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
            $eventLabel = ($event === 'chargeback') ? 'Chargeback (Rueckbuchung)' : 'Refund (Rueckerstattung)';
            $amountFmt = number_format($amount, 2, ',', '.') . ' ' . ($data['currency'] ?? 'EUR');

            $proofHtml = $loginInfo['found']
                ? "<tr><td style='padding:4px 0;'><b>Logins gesamt:</b> {$loginInfo['total']}</td></tr>"
                . "<tr><td style='padding:4px 0;'><b>Erster Login:</b> " . $esc($loginInfo['first']) . "</td></tr>"
                . "<tr><td style='padding:4px 0;'><b>Letzter Login:</b> " . $esc($loginInfo['last']) . "</td></tr>"
                : "<tr><td style='padding:4px 0;color:#b91c1c;'>Kein Login-Nachweis gefunden (User hat sich nie eingeloggt ODER andere E-Mail).</td></tr>";

            $proofHint = $loginInfo['found'] && $loginInfo['total'] > 0
                ? "<p style='margin:12px 0 0;font-size:13px;color:#047857;'>\u{2705} Der Kunde hat sich nachweislich eingeloggt und die Leistung genutzt \u{2014} starkes Argument fuer den Dispute.</p>"
                : "";

            $detailUrl = "https://community.glulando.de/superadmin/member-logins";

            $html = "<!DOCTYPE html><html lang='de'><head><meta charset='utf-8'></head>"
                . "<body style='margin:0;padding:0;background:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,sans-serif;'>"
                . "<table width='100%' cellspacing='0' cellpadding='0' style='background:#f4f4f5;padding:32px 16px;'><tr><td align='center'>"
                . "<table width='560' cellspacing='0' cellpadding='0' style='background:#fff;border-radius:8px;overflow:hidden;'>"
                . "<tr><td style='background:#b91c1c;padding:18px 24px;'><span style='color:#fff;font-size:18px;font-weight:700;'>\u{26A0}\u{FE0F} {$eventLabel}</span></td></tr>"
                . "<tr><td style='padding:28px 24px;'>"
                . "<p style='margin:0 0 16px;font-size:15px;color:#1e293b;'>Ein Kunde hat eine R\u{00FC}ckerstattung/R\u{00FC}ckbuchung ausgel\u{00F6}st:</p>"
                . "<table cellspacing='0' cellpadding='0' style='width:100%;font-size:14px;color:#334155;border-collapse:collapse;'>"
                . "<tr><td style='padding:4px 0;'><b>E-Mail:</b> " . $esc($email) . "</td></tr>"
                . "<tr><td style='padding:4px 0;'><b>Bestell-Nr.:</b> " . $esc($orderId) . "</td></tr>"
                . "<tr><td style='padding:4px 0;'><b>Produkt:</b> " . $esc($product ?: $productId) . "</td></tr>"
                . "<tr><td style='padding:4px 0;'><b>Betrag:</b> " . $esc($amountFmt) . "</td></tr>"
                . "</table>"
                . "<h3 style='font-size:14px;margin:20px 0 8px;border-bottom:2px solid #1e40af;padding-bottom:4px;'>\u{1F50D} Login-Nachweis</h3>"
                . "<table cellspacing='0' cellpadding='0' style='width:100%;font-size:14px;color:#334155;border-collapse:collapse;'>{$proofHtml}</table>"
                . $proofHint
                . "<table cellspacing='0' cellpadding='0' style='margin:22px 0 0;'><tr><td style='background:#1E40AF;border-radius:6px;padding:12px 24px;'>"
                . "<a href='{$detailUrl}' style='color:#fff;text-decoration:none;font-weight:600;font-size:15px;'>Login-Nachweis im Dashboard \u{2192}</a></td></tr></table>"
                . "<p style='margin:18px 0 0;font-size:12px;color:#94a3b8;'>Reiche den Nachweis bei Bedarf manuell im Digistore24-Dashboard ein.</p>"
                . "</td></tr></table></td></tr></table></body></html>";

            self::sendDirect($cfg, $recipients, "\u{26A0}\u{FE0F} {$eventLabel}: {$email} ({$amountFmt})", $html);
            error_log("[RefundAlert] Warnmail gesendet (Order {$orderId}, {$email})");
        } catch (\Throwable $e) {
            error_log('[RefundAlert] Fehler: ' . $e->getMessage());
        }
    }

    /**
     * @return array{found:bool,user_id:?int,total:int,first:string,last:string}
     */
    private static function loginProof(Database $db, string $email): array
    {
        $dash = "\u{2014}";
        $out = ['found' => false, 'user_id' => null, 'total' => 0, 'first' => $dash, 'last' => $dash];
        if ($email === '') return $out;

        $u = $db->queryOne("SELECT id FROM users WHERE email = ? LIMIT 1", [$email]);
        $userId = $u ? (int)$u->id : null;

        // Logins primaer ueber user_id, sonst ueber E-Mail im Log
        if ($userId) {
            $agg = $db->queryOne(
                "SELECT COUNT(*) AS total, MIN(logged_in_at) AS first_login, MAX(logged_in_at) AS last_login
                 FROM member_login_log WHERE user_id = ?",
                [$userId]
            );
        } else {
            $agg = $db->queryOne(
                "SELECT COUNT(*) AS total, MIN(logged_in_at) AS first_login, MAX(logged_in_at) AS last_login
                 FROM member_login_log WHERE email = ?",
                [$email]
            );
        }

        $out['user_id'] = $userId;
        if ($agg && (int)$agg->total > 0) {
            $out['found'] = true;
            $out['total'] = (int)$agg->total;
            $out['first'] = self::fmt($agg->first_login);
            $out['last']  = self::fmt($agg->last_login);
        }
        return $out;
    }

    private static function fmt($iso): string
    {
        if (!$iso) return "\u{2014}";
        $ts = strtotime((string)$iso);
        return $ts ? date('d.m.Y H:i', $ts) : (string)$iso;
    }

    private static function sendDirect(array $cfg, array $recipients, string $subject, string $html): void
    {
        $to = array_map(fn($e) => ['Email' => $e, 'Name' => 'Glulando Admin'], $recipients);
        $payload = [
            'Messages' => [[
                'From'     => ['Email' => getenv('MAIL_FROM_EMAIL') ?: 'kontakt@glulando.de', 'Name' => 'Glulando System'],
                'To'       => $to,
                'Subject'  => $subject,
                'HTMLPart' => $html,
                'TextPart' => strip_tags(str_replace(['<br>', '</tr>', '</p>'], "\n", $html)),
            ]],
        ];
        // Eigener Mailserver statt Mailjet (MAIL_TRANSPORT=smtp).
        if (MailSmtpBridge::enabled()) {
            $r = MailSmtpBridge::deliverMany($payload);
            if (!$r['ok']) error_log('[RefundAlert] SMTP: ' . $r['error']);
            return;
        }
        $ch = curl_init('https://api.mailjet.com/v3.1/send');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_USERPWD => "{$cfg['key']}:{$cfg['secret']}",
        ]);
        $body = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);
        if ($err)  error_log("[RefundAlert] cURL: {$err}");
        if ($code >= 400) error_log("[RefundAlert] Mailjet HTTP {$code}: {$body}");
    }
}
