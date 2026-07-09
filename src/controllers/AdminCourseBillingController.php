<?php
/**
 * glulando.de - AdminCourseBillingController v1.1
 *
 * Dedizierter Endpoint zum Setzen von billing_type (one_time/monthly/
 * yearly/lifetime) fuer Kurse und Bundles - ohne den grossen
 * AdminCourseController anzufassen.
 *
 * Endpoints:
 *   GET  /api/v1/admin/courses/{id}/billing   -> aktuelle Billing-Settings
 *   POST /api/v1/admin/courses/{id}/billing   -> billing_type setzen
 *   GET  /api/v1/admin/bundles/{id}/billing   -> aktuelle Billing-Settings
 *   POST /api/v1/admin/bundles/{id}/billing   -> billing_type setzen
 *
 * Body: { billing_type: 'monthly', billing_period_days: 30 }
 *
 * v1.1: + webhook_url in beiden GET-Responses. Liefert die DS24-Webhook-/
 *       IPN-URL, die der Admin im DS24-Produkt hinterlegen muss, um Kurs/
 *       Bundle zu verknuepfen. Bewusst der PLATTFORM-Endpoint
 *       (/api/webhooks/digistore24) statt des tenant-/subdomain-gebundenen
 *       Member-Endpoints: dieser findet Kurse GLOBAL ueber die
 *       digistore_product_id (CoursePaymentService) und ist damit
 *       unabhaengig davon, welche Subdomain im DS24-Produkt steht — genau
 *       wie der robuste WP-Plugin-Flow. Verhindert die Subdomain-Falle
 *       (Kurs auf Community A, Webhook-URL zeigt auf Community B -> nichts
 *       wird freigeschaltet).
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class AdminCourseBillingController
{
    private const TYPES = ['one_time', 'monthly', 'yearly', 'lifetime'];
    private Database $db;

    public function __construct()
    {
        $this->db = Database::getInstance();
    }

    public function getCourseBilling(array $params): void
    {
        $wid = $this->wid();
        $id  = (int)($params['id'] ?? 0);
        $row = $this->db->queryOne(
            "SELECT id, title, billing_type, billing_period_days, price, digistore_product_id
             FROM courses WHERE id = ? AND webapp_id = ?",
            [$id, $wid]
        );
        if (!$row) { Response::error('Kurs nicht gefunden', 404); return; }
        Response::success([
            'id'                   => (int)$row->id,
            'title'                => $row->title,
            'billing_type'         => $row->billing_type ?: 'one_time',
            'billing_period_days'  => $row->billing_period_days ? (int)$row->billing_period_days : null,
            'price'                => $row->price !== null ? (float)$row->price : null,
            'digistore_product_id' => $row->digistore_product_id ?: '',
            'allowed_types'        => self::TYPES,
            'webhook_url'          => $this->webhookUrl(),
        ]);
    }

    public function setCourseBilling(array $params): void
    {
        $wid = $this->wid();
        $id  = (int)($params['id'] ?? 0);
        if (!$this->db->queryOne("SELECT id FROM courses WHERE id = ? AND webapp_id = ?", [$id, $wid])) {
            Response::error('Kurs nicht gefunden', 404);
            return;
        }
        [$type, $days] = $this->parseInput();
        $this->db->execute(
            "UPDATE courses SET billing_type = ?, billing_period_days = ? WHERE id = ?",
            [$type, $days, $id]
        );
        Response::success(['billing_type' => $type, 'billing_period_days' => $days], 'Abrechnung aktualisiert');
    }

    public function getBundleBilling(array $params): void
    {
        $wid = $this->wid();
        $id  = (int)($params['id'] ?? 0);
        $row = $this->db->queryOne(
            "SELECT id, name AS title, billing_type, bundle_price, digistore_product_id
             FROM course_bundles WHERE id = ? AND webapp_id = ?",
            [$id, $wid]
        );
        if (!$row) { Response::error('Bundle nicht gefunden', 404); return; }
        Response::success([
            'id'                   => (int)$row->id,
            'title'                => $row->title,
            'billing_type'         => $row->billing_type ?: 'one_time',
            'price'                => $row->bundle_price !== null ? (float)$row->bundle_price : null,
            'digistore_product_id' => $row->digistore_product_id ?: '',
            'allowed_types'        => self::TYPES,
            'webhook_url'          => $this->webhookUrl(),
        ]);
    }

    public function setBundleBilling(array $params): void
    {
        $wid = $this->wid();
        $id  = (int)($params['id'] ?? 0);
        if (!$this->db->queryOne("SELECT id FROM course_bundles WHERE id = ? AND webapp_id = ?", [$id, $wid])) {
            Response::error('Bundle nicht gefunden', 404);
            return;
        }
        [$type, ] = $this->parseInput();
        $this->db->execute(
            "UPDATE course_bundles SET billing_type = ? WHERE id = ?",
            [$type, $id]
        );
        Response::success(['billing_type' => $type], 'Abrechnung aktualisiert');
    }

    /**
     * v1.1: DS24-Webhook-/IPN-URL fuer Kurs-/Bundle-Verknuepfung.
     * Bewusst der PLATTFORM-Endpoint: dieser findet Kurse global ueber die
     * digistore_product_id (CoursePaymentService::activateFromDs24) und ist
     * damit unabhaengig von der Subdomain im DS24-Produkt. Host wird aus dem
     * Request abgeleitet (community.glulando.de o.ae.), damit die URL immer
     * zur aktuellen Plattform passt; Fallback community.glulando.de.
     */
    private function webhookUrl(): string
    {
        $host = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? '')));
        if (str_contains($host, ':')) { $host = explode(':', $host)[0]; }
        if ($host === '' || !preg_match('/^[a-z0-9.\-]+$/', $host)) {
            $host = 'community.glulando.de';
        }
        return 'https://' . $host . '/api/webhooks/digistore24';
    }

    private function parseInput(): array
    {
        $in = json_decode(file_get_contents('php://input'), true) ?: [];
        $type = strtolower(trim((string)($in['billing_type'] ?? 'one_time')));
        if (!in_array($type, self::TYPES, true)) {
            Response::error('Ungueltiger billing_type. Erlaubt: ' . implode(', ', self::TYPES), 422);
            exit;
        }
        $days = isset($in['billing_period_days']) && (int)$in['billing_period_days'] > 0
            ? (int)$in['billing_period_days']
            : null;
        return [$type, $days];
    }

    private function wid(): int
    {
        $w = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($w <= 0) { Response::error('Webapp-Kontext fehlt', 400); exit; }
        return $w;
    }
}
