<?php
/**
 * glulando.de — Admin Own Offers Controller v1.0 (Lite)
 *
 * CRUD fuer eigene Angebote des Admins (Coachings, eigene Produkte, Kurse).
 * Ergaenzung zu AdminAffiliateProductsController (DS24 nur).
 * Schreibt in product_catalog mit category='product' oder 'coaching', source='manual'.
 *
 * Endpoints:
 *   GET    /admin/own-offers
 *   POST   /admin/own-offers
 *   PATCH  /admin/own-offers/{id}
 *   DELETE /admin/own-offers/{id}
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class AdminOwnOffersController
{
    private Database $db;

    private const VALID_CATEGORIES = ['product', 'coaching'];
    private const VALID_BILLING = ['one_time', 'recurring', 'free'];
    private const VALID_INTERVAL = ['month', 'year', 'week'];

    public function __construct() { $this->db = Database::getInstance(); }

    public function list(array $params): void
    {
        $wid = $this->wid();
        $rows = $this->db->query(
            "SELECT id, name, description, price_eur, billing_type, billing_interval, currency,
                    category, purchase_url, target_audience, benefits, ai_pitch_hint,
                    priority, active, valid_until, created_at
             FROM product_catalog
             WHERE webapp_id = ? AND source = 'manual' AND category IN ('product','coaching')
             ORDER BY active DESC, priority DESC, created_at DESC",
            [$wid]
        );
        Response::success(['items' => $rows, 'count' => count($rows)]);
    }

    public function create(array $params): void
    {
        $wid = $this->wid();
        $in = $this->json();

        $errors = $this->validate($in, true);
        if ($errors) { Response::error('Validierungsfehler', 422, $errors); return; }

        $id = $this->db->insert(
            "INSERT INTO product_catalog
                (webapp_id, name, description, price_eur, billing_type, billing_interval,
                 currency, category, source, purchase_url, target_audience, benefits,
                 ai_pitch_hint, priority, active, sort_order, valid_until)
             VALUES (?, ?, ?, ?, ?, ?, 'eur', ?, 'manual', ?, ?, ?, ?, ?, 1, ?, ?)",
            [
                $wid,
                trim($in['name']),
                trim((string)($in['description'] ?? '')),
                (float)($in['price_eur'] ?? 0),
                $in['billing_type'] ?? 'one_time',
                ($in['billing_type'] ?? '') === 'recurring' ? ($in['billing_interval'] ?? 'month') : null,
                $in['category'],
                trim((string)($in['purchase_url'] ?? '')),
                trim((string)($in['target_audience'] ?? '')),
                trim((string)($in['benefits'] ?? '')),
                trim((string)($in['ai_pitch_hint'] ?? '')),
                max(0, min(10, (int)($in['priority'] ?? 5))),
                max(0, min(10, (int)($in['priority'] ?? 5))),
                $this->parseDate($in['valid_until'] ?? null),
            ]
        );
        Response::success(['id' => $id], 'Angebot angelegt', 201);
    }

    public function update(array $params): void
    {
        $wid = $this->wid();
        $id  = (int)($params['id'] ?? 0);
        if ($id <= 0) { Response::error('Ungueltige ID', 400); return; }

        $row = $this->db->queryOne(
            "SELECT id FROM product_catalog WHERE id = ? AND webapp_id = ? AND source = 'manual'",
            [$id, $wid]
        );
        if (!$row) { Response::error('Angebot nicht gefunden', 404); return; }

        $in = $this->json();
        $errors = $this->validate($in, false);
        if ($errors) { Response::error('Validierungsfehler', 422, $errors); return; }

        $allowed = ['name','description','price_eur','billing_type','billing_interval',
                    'category','purchase_url','target_audience','benefits',
                    'ai_pitch_hint','priority','active','valid_until'];
        $set = []; $vals = [];
        foreach ($allowed as $k) {
            if (!array_key_exists($k, $in)) continue;
            $set[] = "$k = ?";
            $v = $in[$k];
            if ($k === 'active') $v = (int)(bool)$v;
            elseif ($k === 'priority') $v = max(0, min(10, (int)$v));
            elseif ($k === 'price_eur') $v = (float)$v;
            elseif ($k === 'valid_until') $v = $this->parseDate($v);
            elseif ($k === 'billing_interval' && empty($v)) $v = null;
            else $v = trim((string)$v);
            $vals[] = $v;
        }
        if (!$set) { Response::error('Keine Aenderungen', 422); return; }
        $vals[] = $id;
        $this->db->execute("UPDATE product_catalog SET " . implode(', ', $set) . " WHERE id = ?", $vals);
        Response::success(null, 'Aktualisiert');
    }

    public function delete(array $params): void
    {
        $wid = $this->wid();
        $id  = (int)($params['id'] ?? 0);
        if ($id <= 0) { Response::error('Ungueltige ID', 400); return; }
        $this->db->execute(
            "DELETE FROM product_catalog WHERE id = ? AND webapp_id = ? AND source = 'manual'",
            [$id, $wid]
        );
        Response::success(null, 'Geloescht');
    }

    private function validate(array $in, bool $isCreate): array
    {
        $errors = [];
        if ($isCreate) {
            if (empty(trim((string)($in['name'] ?? '')))) $errors[] = 'Name erforderlich';
            $cat = $in['category'] ?? '';
            if (!in_array($cat, self::VALID_CATEGORIES, true)) $errors[] = "Kategorie muss 'product' oder 'coaching' sein";
        } else {
            if (isset($in['category']) && !in_array($in['category'], self::VALID_CATEGORIES, true)) $errors[] = 'Kategorie ungueltig';
            if (isset($in['name']) && empty(trim((string)$in['name']))) $errors[] = 'Name darf nicht leer sein';
        }
        if (isset($in['price_eur']) && (float)$in['price_eur'] < 0) $errors[] = 'Preis darf nicht negativ sein';
        if (isset($in['billing_type']) && !in_array($in['billing_type'], self::VALID_BILLING, true)) $errors[] = 'billing_type ungueltig';
        if (!empty($in['billing_interval']) && !in_array($in['billing_interval'], self::VALID_INTERVAL, true)) $errors[] = 'billing_interval ungueltig';
        return $errors;
    }

    private function parseDate($raw): ?string
    {
        if ($raw === null || $raw === '') return null;
        $ts = strtotime((string)$raw);
        return $ts ? date('Y-m-d H:i:s', $ts) : null;
    }

    private function wid(): int
    {
        $w = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($w <= 0) { Response::error('Webapp-Kontext fehlt', 400); exit; }
        return $w;
    }

    private function json(): array
    {
        return json_decode(file_get_contents('php://input'), true) ?: [];
    }
}
