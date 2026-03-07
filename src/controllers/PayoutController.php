<?php
/**
 * glulando.de — PayoutController v2.0
 * Verwaltet Stripe-Auszahlungen + lexoffice Beleggenerierung
 * Zwei Belege: Gutschrift (Provisionen) + Eingangsbeleg (Stripe-Gebühren)
 * SuperAdmin-only
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\LexofficeService;

class PayoutController
{
    /**
     * GET /api/v1/superadmin/payouts — Liste aller Payouts
     */
    public function index(array $params = []): void
    {
        $db = Database::getInstance();
        $page = max(1, (int)($_GET['page'] ?? 1));
        $limit = 20;
        $offset = ($page - 1) * $limit;

        $total = $db->queryOne("SELECT COUNT(*) as cnt FROM stripe_payouts")->cnt ?? 0;
        $payouts = $db->query(
            "SELECT * FROM stripe_payouts ORDER BY created_at DESC LIMIT ? OFFSET ?",
            [$limit, $offset]
        );

        Response::success([
            'payouts' => $payouts,
            'total' => (int)$total,
            'page' => $page,
            'pages' => ceil($total / $limit),
        ]);
    }

    /**
     * POST /api/v1/superadmin/payouts/{id}/retry-lexoffice — Belege erneut erstellen
     */
    public function retryLexoffice(string $id = ''): void
    {
        $db = Database::getInstance();
        $payout = $db->queryOne("SELECT * FROM stripe_payouts WHERE id = ?", [(int)$id]);
        if (!$payout) { Response::error('Payout nicht gefunden', 404); return; }

        $lex = new LexofficeService();
        if (!$lex->isConfigured()) {
            Response::error('lexoffice API-Key nicht konfiguriert', 400);
            return;
        }

        $result = $lex->createPayoutVouchers([
            'stripe_payout_id' => $payout->stripe_payout_id,
            'amount_cents' => $payout->amount_cents,
            'fee_cents' => $payout->fee_cents,
            'net_cents' => $payout->net_cents,
            'arrival_date' => $payout->arrival_date,
        ]);

        if ($result && $result['status'] === 'created') {
            $voucherIds = json_encode(array_filter([
                'credit_note' => $result['credit_note_id'] ?? null,
                'expense' => $result['expense_id'] ?? null,
            ]));
            $db->execute(
                "UPDATE stripe_payouts SET lexoffice_voucher_id = ?, lexoffice_status = 'created', error_message = NULL, updated_at = NOW() WHERE id = ?",
                [$voucherIds, (int)$id]
            );
            Response::success($result);
        } else {
            $errMsg = 'lexoffice Fehler — siehe Logs';
            $db->execute(
                "UPDATE stripe_payouts SET lexoffice_status = 'error', error_message = ?, updated_at = NOW() WHERE id = ?",
                [$errMsg, (int)$id]
            );
            Response::error($errMsg, 500);
        }
    }

    /**
     * GET /api/v1/superadmin/payouts/stats — Zusammenfassung
     */
    public function stats(array $params = []): void
    {
        $db = Database::getInstance();
        $stats = $db->queryOne("
            SELECT 
                COUNT(*) as total_payouts,
                COALESCE(SUM(amount_cents), 0) as total_amount,
                COALESCE(SUM(fee_cents), 0) as total_fees,
                COALESCE(SUM(net_cents), 0) as total_net,
                SUM(CASE WHEN lexoffice_status = 'created' THEN 1 ELSE 0 END) as belege_ok,
                SUM(CASE WHEN lexoffice_status = 'error' THEN 1 ELSE 0 END) as belege_fehler,
                SUM(CASE WHEN lexoffice_status = 'pending' THEN 1 ELSE 0 END) as belege_offen
            FROM stripe_payouts
        ");

        Response::success([
            'total_payouts' => (int)($stats->total_payouts ?? 0),
            'total_amount' => round(($stats->total_amount ?? 0) / 100, 2),
            'total_fees' => round(($stats->total_fees ?? 0) / 100, 2),
            'total_net' => round(($stats->total_net ?? 0) / 100, 2),
            'belege_ok' => (int)($stats->belege_ok ?? 0),
            'belege_fehler' => (int)($stats->belege_fehler ?? 0),
            'belege_offen' => (int)($stats->belege_offen ?? 0),
        ]);
    }

    /**
     * Stripe Webhook: payout.paid → Belege erstellen
     */
    public static function handlePayoutWebhook(array $event): void
    {
        if ($event['type'] !== 'payout.paid') return;

        $payout = $event['data']['object'];
        $db = Database::getInstance();

        // Duplikat-Check
        $existing = $db->queryOne(
            "SELECT id FROM stripe_payouts WHERE stripe_payout_id = ?",
            [$payout['id']]
        );
        if ($existing) return;

        $amountCents = $payout['amount'] ?? 0;
        $arrivalDate = isset($payout['arrival_date'])
            ? date('Y-m-d', $payout['arrival_date'])
            : date('Y-m-d');

        // Stripe Payout enthält keine Gebühren direkt — 
        // Gebühren werden separat über Balance Transactions berechnet.
        // Hier erstmal Brutto = Netto, Gebühren können manuell
        // oder per Cronjob nachträglich aus Stripe geholt werden.
        $feeCents = 0;
        $netCents = $amountCents;

        // Payout speichern
        $db->insert('stripe_payouts', [
            'stripe_payout_id' => $payout['id'],
            'amount_cents' => $amountCents,
            'fee_cents' => $feeCents,
            'net_cents' => $netCents,
            'currency' => $payout['currency'] ?? 'eur',
            'arrival_date' => $arrivalDate,
            'status' => $payout['status'] ?? 'paid',
            'lexoffice_status' => 'pending',
        ]);

        // lexoffice Belege erstellen
        $lex = new LexofficeService();
        if (!$lex->isConfigured()) {
            error_log("PayoutController: lexoffice nicht konfiguriert");
            return;
        }

        $result = $lex->createPayoutVouchers([
            'stripe_payout_id' => $payout['id'],
            'amount_cents' => $amountCents,
            'fee_cents' => $feeCents,
            'net_cents' => $netCents,
            'arrival_date' => $arrivalDate,
        ]);

        if ($result && $result['status'] === 'created') {
            $voucherIds = json_encode(array_filter([
                'credit_note' => $result['credit_note_id'] ?? null,
                'expense' => $result['expense_id'] ?? null,
            ]));
            $db->execute(
                "UPDATE stripe_payouts SET lexoffice_voucher_id = ?, lexoffice_status = 'created' WHERE stripe_payout_id = ?",
                [$voucherIds, $payout['id']]
            );
            error_log("PayoutController: lexoffice Belege erstellt für {$payout['id']}");
        } else {
            $db->execute(
                "UPDATE stripe_payouts SET lexoffice_status = 'error', error_message = 'Automatische Erstellung fehlgeschlagen' WHERE stripe_payout_id = ?",
                [$payout['id']]
            );
        }
    }
}
