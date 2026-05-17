<?php
/**
 * glulando.de - MemberSubscriptionController v1.0
 *
 * Liefert Subscription-Status fuer den eingeloggten Member:
 *  - next_billing_at, cancelled_at, billing_type, status
 *  - Pro Kurs/Bundle eine Zeile
 *
 * Endpoint: GET /api/v1/member/subscriptions
 *           GET /api/v1/member/subscriptions/{course_id}
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class MemberSubscriptionController
{
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function list(array $params): void
    {
        $uid = $this->uid();
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);

        $rows = $this->db->query(
            "SELECT e.id, e.course_id, e.status, e.source, e.billing_type,
                    e.subscription_status, e.next_billing_at, e.last_payment_at,
                    e.cancelled_at, e.enrolled_at,
                    c.title, c.thumbnail_url, c.price, c.digistore_product_id
             FROM course_enrollments e
             LEFT JOIN courses c ON c.id = e.course_id
             WHERE e.user_id = ? AND e.webapp_id = ?
             ORDER BY e.enrolled_at DESC",
            [$uid, $wid]
        );

        $out = [];
        foreach ($rows as $r) {
            $out[] = $this->format($r);
        }
        Response::success(['subscriptions' => $out]);
    }

    public function detail(array $params): void
    {
        $uid = $this->uid();
        $wid = (int)($GLOBALS['webapp_id'] ?? 0);
        $cid = (int)($params['course_id'] ?? 0);

        $row = $this->db->queryOne(
            "SELECT e.id, e.course_id, e.status, e.source, e.billing_type,
                    e.subscription_status, e.next_billing_at, e.last_payment_at,
                    e.cancelled_at, e.enrolled_at, e.order_id,
                    c.title, c.thumbnail_url, c.price, c.digistore_product_id
             FROM course_enrollments e
             LEFT JOIN courses c ON c.id = e.course_id
             WHERE e.user_id = ? AND e.webapp_id = ? AND e.course_id = ?
             ORDER BY e.id DESC LIMIT 1",
            [$uid, $wid, $cid]
        );
        if (!$row) { Response::error('Keine Buchung gefunden', 404); return; }
        Response::success(['subscription' => $this->format($row, true)]);
    }

    private function format(object $r, bool $includeOrder = false): array
    {
        $billingType = $r->billing_type ?: 'one_time';
        $isRecurring = in_array($billingType, ['monthly', 'yearly'], true);
        $subStatus   = $r->subscription_status ?: ($isRecurring ? 'active' : null);
        $nextBill    = $r->next_billing_at ? $r->next_billing_at : null;
        $cancelled   = !empty($r->cancelled_at);
        $accessUntil = $cancelled && $nextBill ? $nextBill : null;

        $statusLabel = match (true) {
            $r->status === 'revoked'              => 'Beendet',
            $subStatus === 'cancelled'            => 'Gekündigt - läuft bis ' . $this->fmtDate($nextBill),
            $subStatus === 'past_due'             => 'Zahlung ausstehend',
            $subStatus === 'expired'              => 'Abgelaufen',
            $isRecurring && $subStatus === 'active' => 'Aktiv - nächste Abbuchung ' . $this->fmtDate($nextBill),
            $billingType === 'lifetime'           => 'Lifetime',
            default                               => 'Aktiv',
        };

        $cancelInfo = null;
        if ($isRecurring && $r->status === 'active' && $subStatus === 'active' && !empty($r->digistore_product_id)) {
            $cancelInfo = [
                'method'     => 'digistore24',
                'help_text'  => 'Du kannst dein Abo jederzeit über die Bestellbestätigungs-Mail von Digistore24 kündigen. Suche nach "Bestellung verwalten".',
                'support_url'=> 'https://www.digistore24.com/buyer/orders',
            ];
        }

        $out = [
            'course_id'           => (int)$r->course_id,
            'title'               => $r->title ?? '',
            'thumbnail_url'       => $r->thumbnail_url ?? '',
            'status'              => $r->status,
            'billing_type'        => $billingType,
            'subscription_status' => $subStatus,
            'next_billing_at'     => $nextBill,
            'last_payment_at'     => $r->last_payment_at ?? null,
            'cancelled_at'        => $r->cancelled_at ?? null,
            'access_until'        => $accessUntil,
            'is_recurring'        => $isRecurring,
            'status_label'        => $statusLabel,
            'cancel_info'         => $cancelInfo,
            'source'              => $r->source,
        ];
        if ($includeOrder) $out['order_id'] = $r->order_id ?? null;
        return $out;
    }

    private function fmtDate(?string $iso): string
    {
        if (!$iso) return '—';
        $ts = strtotime($iso);
        return $ts ? date('d.m.Y', $ts) : '—';
    }

    private function uid(): int
    {
        $u = (int)($GLOBALS['user_id'] ?? 0);
        if ($u <= 0) { Response::error('Nicht eingeloggt', 401); exit; }
        return $u;
    }
}
