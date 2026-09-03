<?php
/**
 * glulando.de — WlcPurchaseService v1.0.1 (03.09.2026)
 *
 * Verknuepft DS24-Kaeufe mit den WLC-Lead-Kampagnen:
 *  - Kauft ein Empfaenger das in wlc_campaigns.ds24_product_id hinterlegte
 *    Produkt, wird er in dieser Kampagne auf status='converted' gesetzt
 *    (keine weiteren Mails der Sequenz).
 *  - Ist wlc_campaigns.next_campaign_id gesetzt, wird er dort als neuer
 *    Empfaenger angelegt (step=0, pending). Startzeitpunkt der ersten Mail:
 *    NOW() + next_campaign_delay_hours (0 = sofort, Versandfenster regelt
 *    weiterhin der WlcRunner).
 *
 * v1.0.1: FIX — Einreihung in die Folgekampagne NUR bei tatsaechlicher
 *   Konversion (pending/done -> converted). Vorher haette auch ein
 *   'stopped' (= abgemeldeter) oder 'failed' Empfaenger die Folgekampagne
 *   bekommen — ein Abgemeldeter darf keine neue Sequenz erhalten.
 *
 * ARCHITEKTUR: Laeuft als Cron-Poller ueber audit_log statt als Hook im
 * MemberDigistoreController. Gruende:
 *  1. Plattform-Produkte (OptinPilot/Glulando) verlassen memberWebhook()
 *     frueh ueber die Delegations-Weiche — ein Hook nach handlePayment()
 *     wuerde sie NIE sehen. audit_log enthaelt BEIDE Pfade
 *     (member_ds24_ipn + platform_ds24_ipn, je mit event/product_id/email).
 *  2. Kein Voll-Rewrite der grossen IPN-Controller noetig (additiv).
 *
 * Idempotenz: Cursor in wlc_purchase_state (id=1) + Status-Guards +
 * UNIQUE(campaign_id,email) auf wlc_recipients (INSERT IGNORE).
 * Komplett fail-silent je Eintrag — ein defekter Eintrag blockiert nie den Rest.
 */

namespace Glulando\Services;

use Glulando\Core\Database;

class WlcPurchaseService
{
    private const BATCH = 500;
    private const EVENTS = ['payment', 'subscription_payment'];

    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    /** Cron-Einstieg. Gibt Anzahl verarbeiteter Kaeufe zurueck. */
    public function run(): int
    {
        // Ohne konfigurierte Produkt-Kampagne ist nichts zu tun — spart
        // den audit_log-Scan in jedem Minutenlauf.
        $any = $this->db->queryOne(
            "SELECT id FROM wlc_campaigns WHERE ds24_product_id IS NOT NULL AND ds24_product_id <> '' LIMIT 1"
        );
        if (!$any) { $this->advanceCursorToMax(); return 0; }

        $cur = $this->db->queryOne("SELECT last_audit_id FROM wlc_purchase_state WHERE id = 1");
        $lastId = $cur ? (int)$cur->last_audit_id : 0;

        $rows = $this->db->query(
            "SELECT id, new_value FROM audit_log
             WHERE id > ? AND action IN ('member_ds24_ipn','platform_ds24_ipn')
             ORDER BY id ASC LIMIT " . self::BATCH,
            [$lastId]
        );
        if (!$rows) return 0;

        $handled = 0;
        $maxId = $lastId;
        foreach ($rows as $r) {
            $maxId = max($maxId, (int)$r->id);
            try {
                $v = json_decode((string)$r->new_value, true);
                if (!is_array($v)) continue;
                $event   = (string)($v['event'] ?? '');
                $email   = strtolower(trim((string)($v['email'] ?? '')));
                $product = trim((string)($v['product_id'] ?? ''));
                if (!in_array($event, self::EVENTS, true) || $email === '' || $product === '') continue;
                $handled += $this->handlePurchase($email, $product);
            } catch (\Throwable $e) {
                error_log('[WlcPurchase] Eintrag ' . $r->id . ' Fehler: ' . $e->getMessage());
            }
        }

        $this->db->execute("UPDATE wlc_purchase_state SET last_audit_id = ? WHERE id = 1", [$maxId]);
        return $handled;
    }

    /** Ein Kauf -> alle Kampagnen mit diesem Produkt. */
    private function handlePurchase(string $email, string $productId): int
    {
        $campaigns = $this->db->query(
            "SELECT id, webapp_id, next_campaign_id, next_campaign_delay_hours
             FROM wlc_campaigns WHERE ds24_product_id = ?",
            [$productId]
        );
        if (!$campaigns) return 0;

        $n = 0;
        foreach ($campaigns as $c) {
            $rec = $this->db->queryOne(
                "SELECT id, name, status FROM wlc_recipients
                 WHERE campaign_id = ? AND email = ? LIMIT 1",
                [(int)$c->id, $email]
            );
            if (!$rec) continue; // Kaeufer war nie in dieser Kampagne

            // v1.0.1: NUR pending/done -> converted + Folgekampagne.
            // 'converted' = bereits verarbeitet (Dedup), 'stopped' = abgemeldet
            // (darf keine neue Sequenz bekommen), 'failed' = unzustellbar.
            if (!in_array((string)$rec->status, ['pending', 'done'], true)) continue;

            $this->db->execute(
                "UPDATE wlc_recipients SET status = 'converted', converted_at = NOW()
                 WHERE id = ? AND status IN ('pending','done')",
                [(int)$rec->id]
            );
            $this->db->execute(
                "UPDATE wlc_campaigns SET converted_count = converted_count + 1 WHERE id = ?",
                [(int)$c->id]
            );
            error_log("[WlcPurchase] {$email} in Kampagne {$c->id} converted (Produkt {$productId})");
            $n++;

            $this->enrollNext($c, $email, (string)($rec->name ?? ''));
        }
        return $n;
    }

    /** In die Folgekampagne einreihen (falls konfiguriert). */
    private function enrollNext(object $c, string $email, string $name): void
    {
        $nextId = (int)($c->next_campaign_id ?? 0);
        if ($nextId <= 0 || $nextId === (int)$c->id) return;

        $next = $this->db->queryOne(
            "SELECT id, webapp_id FROM wlc_campaigns WHERE id = ? LIMIT 1", [$nextId]
        );
        if (!$next) { error_log("[WlcPurchase] Folgekampagne {$nextId} nicht gefunden"); return; }

        // Verzoegerung: validierter Integer wird direkt interpoliert —
        // INTERVAL ? HOUR ist in PDO unzuverlaessig (Projekt-Learning).
        $delay = max(0, min(2160, (int)($c->next_campaign_delay_hours ?? 0)));

        // UNIQUE(campaign_id,email) faengt Dubletten; war der Empfaenger dort
        // schon (auch converted/stopped), passiert bewusst nichts.
        $this->db->execute(
            "INSERT IGNORE INTO wlc_recipients
               (campaign_id, webapp_id, email, name, token, step, next_send_at, status, attempts)
             VALUES (?,?,?,?,?,0, DATE_ADD(NOW(), INTERVAL {$delay} HOUR), 'pending', 0)",
            [(int)$next->id, (int)$next->webapp_id, $email, $name, bin2hex(random_bytes(16))]
        );
        $this->db->execute(
            "UPDATE wlc_campaigns SET total_recipients =
               (SELECT COUNT(*) FROM wlc_recipients WHERE campaign_id = ?) WHERE id = ?",
            [(int)$next->id, (int)$next->id]
        );
        error_log("[WlcPurchase] {$email} -> Folgekampagne {$nextId} (Start +{$delay}h)");
    }

    /** Cursor nachziehen, damit er bei spaeterer Aktivierung nicht Altbestand abarbeitet. */
    private function advanceCursorToMax(): void
    {
        try {
            $this->db->execute(
                "UPDATE wlc_purchase_state SET last_audit_id =
                   (SELECT COALESCE(MAX(id),0) FROM audit_log) WHERE id = 1"
            );
        } catch (\Throwable $e) {
            error_log('[WlcPurchase] Cursor-Advance Fehler: ' . $e->getMessage());
        }
    }
}
