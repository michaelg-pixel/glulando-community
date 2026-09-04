<?php
/**
 * ArDigistoreController v1.1 (04.09.2026)
 *
 * v1.1: KAUF BEENDET DIE VERKAUFSKAMPAGNE. Bisher vergab der Kauf nur Tags
 *       und startete die Folgekampagne — die laufende Verkaufsstrecke lief
 *       weiter und schickte dem frischen Kaeufer weiter "letzte Chance".
 *       Neu: ArPurchaseStopService::onOwnSale() vor dem Start der
 *       Folgekampagne.
 *       NUR BEI DER ERSTZAHLUNG: bei einer Abo-Folgezahlung wuerde der
 *       Stopp Monat fuer Monat erneut laufen und irgendwann eine
 *       Folgekampagne treffen, die denselben Produktlink im
 *       Auslieferungstext traegt.
 *
 * IPN-Endpunkt fuer die Kaeufe der Autoresponder-Kunden.
 *
 * ZWECK: aus einem Digistore24-Kauf wird ein Kontakt mit Kauf-Tag, alle
 * aktiven Kampagnen mit dem Startelement "Kauf ueber Digistore24" starten
 * fuer diesen Kontakt, und die Kampagne, die das gekaufte Produkt bewirbt,
 * endet fuer ihn.
 *
 * WARUM EIGENER ENDPUNKT JE MANDANT: die bestehenden DS24-Webhooks
 * (member/space/features/transformation/hermes) buchen Zugaenge in der
 * Plattform. Hier geht es um fremde Produkte fremder Verkaeufer — ihre
 * Kaeufer duerfen keinen Plattform-Zugang bekommen. Deshalb ein eigener Weg
 * mit der webapp_id in der URL:
 *
 *   https://glulando.de/api/webhooks/digistore24/ar/{webappId}
 *
 * SIGNATUR: gegen die IPN-Passphrase des Mandanten aus webapp_api_configs.
 * Ist keine hinterlegt, wird der Aufruf ABGELEHNT — anders als bei den
 * Plattform-Webhooks, wo eine fehlende Passphrase nur eine Warnung ist. Hier
 * koennte sonst jeder fremde Kontakte in fremde Kampagnen einbuchen.
 *
 * EINWILLIGUNG: ein Kauf ist keine Newsletter-Anmeldung. Der Kontakt wird
 * deshalb mit consent_proof = 'legacy' und Quelle 'ds24' angelegt — Werbung
 * an Bestandskunden ist eine eigene Rechtsgrundlage (§ 7 Abs. 3 UWG) und
 * darf nicht als Double-Opt-in ausgewiesen werden.
 *
 * Antwortet immer mit HTTP 200 (ausser bei falscher Signatur), sonst
 * wiederholt Digistore24 die Zustellung endlos.
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\ArFlowRunnerService;
use Glulando\Services\ArPurchaseStopService;
use Glulando\Services\ContactService;
use Glulando\Services\EncryptionService;

class ArDigistoreController
{
    public function webhook(array $params = []): void
    {
        $wid  = (int)($params['webappId'] ?? 0);
        $data = $_POST ?: [];
        $event = (string)($data['event'] ?? '');

        // Verbindungstest von Digistore24 -> sofort 200.
        if ($event === '') {
            Response::success(['message' => 'OK']);
            return;
        }
        if ($wid <= 0) {
            Response::error('Unbekannter Mandant.', 404);
            return;
        }
        if (!$this->verify($wid, $data)) {
            error_log("[ArDS24] Ungueltige Signatur fuer webapp={$wid}");
            Response::error('Ungueltige Signatur.', 403);
            return;
        }

        $orderId   = (string)($data['order_id'] ?? '');
        $productId = (string)($data['product_id'] ?? '');
        $email     = (string)($data['email'] ?? '');
        $name      = trim((string)($data['address_first_name'] ?? '') . ' ' .
                          (string)($data['address_last_name'] ?? ''));

        // Erstzahlung? DS24 zaehlt Raten und Abo-Zahlungen in
        // pay_sequence_no hoch. Fehlt das Feld, ist es eine Einmalzahlung.
        $seq   = (int)($data['pay_sequence_no'] ?? 1);
        $first = $seq <= 1;

        if ($email === '') {
            Response::success(['message' => 'OK']);
            return;
        }

        // Dedup — DS24 wiederholt IPNs bei Fehlern.
        if ($orderId !== '' && $this->seen($wid, $event, $orderId, $productId)) {
            Response::success(['message' => 'Already processed']);
            return;
        }

        try {
            if (in_array($event, ['payment', 'subscription_payment'], true)) {
                $this->onPayment($wid, $email, $name, $productId, $orderId, $first);
            } elseif (in_array($event, ['refund', 'chargeback'], true)) {
                $this->onRefund($wid, $email, $productId);
            }
        } catch (\Throwable $e) {
            // Niemals 500 an DS24 — sonst laeuft die Wiederholung endlos.
            error_log('[ArDS24] Fehler: ' . $e->getMessage());
        }

        $this->log($wid, $event, $orderId, $productId, $email);
        Response::success(['message' => 'OK']);
    }

    // ────────────────────────────────────────────── Faelle

    private function onPayment(int $wid, string $email, string $name, string $productId,
                               string $orderId, bool $firstPayment = true): void
    {
        $cid = ContactService::upsert($wid, $email, [
            'name'          => $name !== '' ? $name : null,
            'status'        => 'confirmed',
            'consent_proof' => 'legacy',   // Kauf, nicht Double-Opt-in
            'consent_at'    => date('Y-m-d H:i:s'),
            'source'        => 'ds24',
            'source_detail' => $productId !== '' ? ('produkt-' . $productId) : null,
            'meta'          => ['purchased' => true, 'order_id' => $orderId],
        ]);
        if ($cid <= 0) {
            error_log("[ArDS24] Kontakt konnte nicht angelegt werden: {$email}");
            return;
        }

        // Zwei Tags: einer fuer "hat gekauft", einer je Produkt. Damit laesst
        // sich sowohl allgemein als auch produktgenau segmentieren.
        ContactService::tag($cid, $wid, 'kaeufer', 'ds24', "K\u{00E4}ufer");
        if ($productId !== '') {
            ContactService::tag($cid, $wid, 'gekauft-' . $productId, 'ds24', 'Gekauft: ' . $productId);
        }

        // v1.1: Zuerst die Werbung beenden, dann die Folgekampagne starten.
        // Diese Reihenfolge ist Absicht — sie stellt sicher, dass der Stopp
        // niemals einen Lauf trifft, der eine Sekunde spaeter erst entsteht.
        if ($firstPayment && $productId !== '') {
            try {
                ArPurchaseStopService::onOwnSale($wid, $cid, $productId, $orderId);
            } catch (\Throwable $e) {
                error_log('[ArDS24] Kaufstopp: ' . $e->getMessage());
            }
        }

        // Kauf-Kampagnen starten. Tag-Kampagnen greifen zusaetzlich beim
        // naechsten Cron-Lauf, weil dort nach vergebenen Tags gesucht wird.
        ArFlowRunnerService::onPurchase($cid, $wid, $productId);
    }

    /**
     * Rueckerstattung. Der Kontakt bleibt bestehen — geloescht wird nichts,
     * was der Verkaeufer noch braucht. Er bekommt nur den Kauf-Tag entzogen
     * und laufende Kampagnen werden angehalten, damit keine "Danke fuer
     * deinen Kauf"-Mail an jemanden geht, der sein Geld zurueckhat.
     */
    private function onRefund(int $wid, string $email, string $productId): void
    {
        $cid = ContactService::idOf($wid, $email);
        if ($cid <= 0) return;

        ContactService::untag($cid, $wid, 'kaeufer');
        if ($productId !== '') ContactService::untag($cid, $wid, 'gekauft-' . $productId);
        ContactService::tag($cid, $wid, 'rueckerstattung', 'ds24', 'R\u{00FC}ckerstattung');

        // Produktsperre aufheben: wer zurueckgibt, darf wieder beworben
        // werden. Der gestoppte Verkaufslauf bleibt gestoppt — er stuende
        // mitten in einer Abfolge, deren Zeitbezug nicht mehr stimmt.
        try {
            ArPurchaseStopService::onRefund($wid, $cid, $productId);
        } catch (\Throwable $e) {
            error_log('[ArDS24] Sperre loesen: ' . $e->getMessage());
        }

        try {
            Database::getInstance()->execute(
                "UPDATE ar_flow_runs r
                   JOIN ar_flow_nodes n ON n.flow_id = r.flow_id AND n.type = 'start_purchase'
                    SET r.status = 'stopped', r.updated_at = NOW()
                  WHERE r.contact_id = ? AND r.webapp_id = ? AND r.status = 'active'",
                [$cid, $wid]
            );
        } catch (\Throwable $e) {
            error_log('[ArDS24] Stopp nach Rueckerstattung: ' . $e->getMessage());
        }
    }

    // ────────────────────────────────────────────── intern

    private function seen(int $wid, string $event, string $orderId, string $productId): bool
    {
        try {
            $key = "ar:{$wid}:{$event}:{$orderId}:{$productId}";
            $dup = Database::getInstance()->queryOne(
                "SELECT id FROM audit_log
                  WHERE action = 'ar_ds24_ipn' AND old_value->>'$' = ? LIMIT 1",
                [$key]
            );
            return (bool)$dup;
        } catch (\Throwable $e) {
            return false;   // im Zweifel verarbeiten statt verwerfen
        }
    }

    private function log(int $wid, string $event, string $orderId, string $productId, string $email): void
    {
        if ($orderId === '') return;
        try {
            Database::getInstance()->insert(
                "INSERT INTO audit_log (admin_user_id, action, entity_type, entity_id, old_value, new_value, ip_address)
                 VALUES (0, 'ar_ds24_ipn', 'order', ?, ?, ?, ?)",
                [
                    $wid,
                    json_encode("ar:{$wid}:{$event}:{$orderId}:{$productId}"),
                    json_encode(['event' => $event, 'product_id' => $productId, 'email' => $email]),
                    $_SERVER['REMOTE_ADDR'] ?? '',
                ]
            );
        } catch (\Throwable $e) {
            error_log('[ArDS24] Audit-Log: ' . $e->getMessage());
        }
    }

    /**
     * Signatur gegen die IPN-Passphrase des Mandanten. Ohne Passphrase wird
     * abgelehnt — hier haengen fremde Kontaktlisten dran.
     */
    private function verify(int $wid, array $data): bool
    {
        $pass = '';
        try {
            $row = Database::getInstance()->queryOne(
                "SELECT digistore_ipn_password FROM webapp_api_configs WHERE webapp_id = ?", [$wid]
            );
            if ($row && !empty($row->digistore_ipn_password)) {
                $pass = (string)EncryptionService::getInstance()->decryptSafe($row->digistore_ipn_password);
            }
        } catch (\Throwable $e) {
            error_log('[ArDS24] IPN-Lookup: ' . $e->getMessage());
        }
        if ($pass === '') {
            error_log("[ArDS24] Keine IPN-Passphrase fuer webapp={$wid} - abgelehnt.");
            return false;
        }

        $sign = (string)($data['sha_sign'] ?? '');
        unset($data['sha_sign']);
        ksort($data);

        $s = '';
        foreach ($data as $k => $v) {
            if ($v !== '') $s .= strtoupper($k) . '=' . $v . $pass;
        }
        return hash_equals(strtoupper(sha1($s)), strtoupper($sign));
    }
}
