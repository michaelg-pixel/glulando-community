<?php
/**
 * glulando.de — ToolSalesController v1.7
 * v1.7: FIX Punkte-only-Tools. Ein Tool, das NUR per Punkte einloesbar ist
 *       (points_price gesetzt, is_paid=0), galt bisher als "gratis" und war
 *       ohne Punkte-Abzug offen. access() sperrt jetzt jedes Tool, das
 *       is_paid ODER points_price hat, bis der Member es besitzt
 *       (tool_purchases) — oder Admin ist. Damit greift die Punkte-Paywall.
 * v1.6: + Tages-Limit fuer Live-KI (generated_tools.daily_ai_limit) wird in
 *       setPricing() mitgespeichert (0/leer => NULL = unbegrenzt). Das Limit
 *       selbst wird in ToolAiController durchgesetzt.
 * v1.5: + PUNKTE-EINLOESUNG. Ein Tool kann jetzt (zusaetzlich zum DS24-Kauf)
 *       einen Punkte-Preis (generated_tools.points_price) haben. Member loesen
 *       es dann direkt mit Gamification-Punkten ein — ohne separates
 *       gamification_rewards-Objekt und ohne eigenen Space pro Tool.
 *         - setPricing() speichert points_price mit.
 *         - access()/myAccess() liefern points_price + Punktestand mit.
 *         - redeemWithPoints() (POST /tools/{id}/redeem-points): prueft Saldo,
 *           bucht 'spend', schreibt tool_purchases (amount_eur 0,
 *           order_id 'points-{id}-{uid}'), idempotent + transaktional. Punkte
 *           werden bei Fehler nie abgezogen. Enthaltener Kurs (linked_course_id)
 *           wird fail-silent mit freigeschaltet (source 'points').
 *       Punkte-Saldo-Formel identisch zu GamificationController.
 * v1.3: + thankYou() zeigt zweiten CTA "Direkt zum Kurs", wenn dem Tool ein
 *       aktiver (published) Videokurs zugeordnet ist. Deep-Link zur
 *       Kurs-Lernseite (https://{subdomain}.glulando.de/courses/{slug}/learn).
 * v1.2: + BUNDLE — Beim Kauf eines Tools mit zugeordnetem Videokurs
 *       (generated_tools.linked_course_id) wird der Kurs automatisch mit
 *       freigeschaltet (course_enrollments, source 'digistore24', idempotent,
 *       fail-silent). So kommt der Member direkt an den Kurs, ohne ihn separat
 *       zu kaufen. Greift im IPN (activateFromIpn) nach der Tool-Freischaltung.
 * v1.1: + thankYou() — Public DS24 Thank-You-Seite /danke/tool/{id}
 *       (Tenant-Subdomain, Branding, DS24-Abbuchungshinweis, CTA in die
 *       Community bzw. direkt in den zugeordneten Space).
 * v1.0: Tool-Verkauf via Digistore24 (Pattern analog SpaceCheckoutController).
 *
 * Admin:  PUT  /api/v1/admin/tools/generated/{id}/pricing
 * Member: GET  /api/v1/tools/my-access        — gekaufte Tool-IDs
 *         POST /api/v1/tools/{id}/checkout    — DS24-Checkout-URL
 *         POST /api/v1/tools/{id}/redeem-points — Punkte-Einloesung (v1.5)
 *         GET  /api/v1/tools/{id}/access      — signierte Tool-URL (falls gekauft/gratis)
 * Public: GET  /danke/tool/{id}               — DS24 Thank-You-Seite
 * IPN:    static activateFromIpn($data)       — Dispatch aus SpaceDigistoreController
 *         custom-Format: tool-{id}-user-{uid}-webapp-{wid}
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class ToolSalesController
{
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    private static function secret(): string
    {
        return getenv('JWT_SECRET') ?: ($_ENV['JWT_SECRET'] ?? 'gl-tool-fallback');
    }

    /** Tages-Token: stateless, heute + gestern gueltig. */
    public static function accessToken(int $toolId, string $day = ''): string
    {
        $day = $day ?: date('Ymd');
        return substr(hash_hmac('sha256', 'tool-' . $toolId . '-' . $day, self::secret()), 0, 24);
    }

    public static function verifyToken(int $toolId, string $token): bool
    {
        if ($token === '') return false;
        return hash_equals(self::accessToken($toolId), $token)
            || hash_equals(self::accessToken($toolId, date('Ymd', strtotime('-1 day'))), $token);
    }

    /** Punktestand eines Users (identische Formel wie GamificationController). */
    private function pointsBalance(int $userId, int $webappId): int
    {
        $row = $this->db->queryOne(
            "SELECT COALESCE(SUM(CASE WHEN type IN ('earn','admin','refund') THEN points ELSE -points END), 0) AS total
             FROM gamification_points WHERE user_id = ? AND webapp_id = ?",
            [$userId, $webappId]
        );
        return (int)($row->total ?? 0);
    }

    /** PUT /admin/tools/generated/{id}/pricing  Body: { is_paid, price_eur, digistore_product_id, points_price, daily_ai_limit } */
    public function setPricing(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert.', 401); return; }
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);
        $id = (int)($params['id'] ?? 0);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $tool = $this->db->queryOne("SELECT id, webapp_id FROM generated_tools WHERE id = ?", [$id]);
        if (!$tool || ($webappId && (int)$tool->webapp_id !== $webappId)) {
            Response::error('Tool nicht gefunden.', 404); return;
        }

        $isPaid = !empty($input['is_paid']) ? 1 : 0;
        $price  = isset($input['price_eur']) ? round((float)$input['price_eur'], 2) : null;
        $ds24   = trim((string)($input['digistore_product_id'] ?? ''));

        // v1.5: Punkte-Preis (0/leer => NULL = nicht per Punkte einloesbar).
        $pointsPrice = null;
        if (array_key_exists('points_price', $input)) {
            $pp = (int)$input['points_price'];
            $pointsPrice = $pp > 0 ? $pp : null;
        }

        // v1.6: Tages-Limit fuer Live-KI (0/leer => NULL = unbegrenzt).
        $dailyLimit = null;
        if (array_key_exists('daily_ai_limit', $input)) {
            $dl = (int)$input['daily_ai_limit'];
            $dailyLimit = $dl > 0 ? $dl : null;
        }

        if ($isPaid && ($price === null || $price <= 0)) {
            Response::error('Preis erforderlich (groesser 0).', 422); return;
        }
        if ($isPaid && $ds24 === '') {
            Response::error('Digistore24 Produkt-ID erforderlich.', 422); return;
        }

        $this->db->execute(
            "UPDATE generated_tools SET is_paid = ?, price_eur = ?, digistore_product_id = ?, points_price = ?, daily_ai_limit = ? WHERE id = ?",
            [$isPaid, $isPaid ? $price : null, $isPaid ? $ds24 : null, $pointsPrice, $dailyLimit, $id]
        );

        // Erfolgs-Meldung passend zur Konfiguration (DS24 und/oder Punkte).
        $msg = 'Gespeichert.';
        if ($isPaid && $pointsPrice) $msg = 'Tool ist kostenpflichtig (Digistore24) und per Punkte einlösbar.';
        elseif ($isPaid)            $msg = 'Tool ist jetzt kostenpflichtig (Digistore24).';
        elseif ($pointsPrice)       $msg = 'Tool ist jetzt nur per Punkte einlösbar (' . $pointsPrice . ' Punkte).';
        else                        $msg = 'Tool ist jetzt gratis.';

        Response::success(
            ['is_paid' => $isPaid, 'price_eur' => $price, 'points_price' => $pointsPrice, 'daily_ai_limit' => $dailyLimit],
            $msg
        );
    }

    /** GET /tools/my-access */
    public function myAccess(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert.', 401); return; }
        $rows = $this->db->query(
            "SELECT tool_id FROM tool_purchases WHERE user_id = ? AND status = 'active'",
            [$user->sub]
        );
        Response::success(['tool_ids' => array_map(fn($r) => (int)$r->tool_id, $rows ?: [])]);
    }

    /** GET /tools/{id}/access — liefert URL mit Token, wenn frei oder freigeschaltet. */
    public function access(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert.', 401); return; }
        $id = (int)($params['id'] ?? 0);

        $tool = $this->db->queryOne(
            "SELECT id, webapp_id, is_paid, price_eur, points_price, digistore_product_id, title FROM generated_tools WHERE id = ? AND status = 'active'",
            [$id]
        );
        if (!$tool) { Response::error('Tool nicht gefunden.', 404); return; }

        $roleRow = $this->db->queryOne("SELECT role FROM users WHERE id = ?", [$user->sub]);
        $isAdmin = ($roleRow->role ?? '') === 'admin';

        // v1.7: Ein Tool ist "gated" (braucht Freischaltung), wenn es
        // kostenpflichtig (DS24) ODER per Punkte einloesbar ist. Nur ein Tool
        // ohne beides ist wirklich frei.
        $pointsPrice = $tool->points_price !== null ? (int)$tool->points_price : null;
        $gated = ((int)$tool->is_paid === 1) || ($pointsPrice !== null && $pointsPrice > 0);

        $allowed = !$gated || $isAdmin;
        if (!$allowed) {
            $p = $this->db->queryOne(
                "SELECT id FROM tool_purchases WHERE tool_id = ? AND user_id = ? AND status = 'active'",
                [$id, $user->sub]
            );
            $allowed = (bool)$p;
        }

        $out = [
            'allowed'   => $allowed,
            'is_paid'   => (int)$tool->is_paid,
            'price_eur' => $tool->price_eur,
            'url'       => $allowed ? ('/tool/' . $id . '?k=' . self::accessToken($id)) : null,
        ];
        // Punkte-Option ausweisen, wenn ein Punkte-Preis gesetzt ist und der
        // Member das Tool noch nicht besitzt.
        if (!$allowed && $pointsPrice) {
            $out['points_price']   = $pointsPrice;
            $out['points_balance'] = $this->pointsBalance((int)$user->sub, (int)$tool->webapp_id);
            $out['can_redeem_points'] = $out['points_balance'] >= $pointsPrice;
        }
        Response::success($out);
    }

    /**
     * POST /tools/{id}/redeem-points — Tool mit Gamification-Punkten freischalten.
     * v1.5. Transaktional + idempotent; Punkte werden bei Fehler nie abgezogen.
     */
    public function redeemWithPoints(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert.', 401); return; }
        $id = (int)($params['id'] ?? 0);

        $tool = $this->db->queryOne(
            "SELECT id, webapp_id, title, points_price, linked_course_id FROM generated_tools WHERE id = ? AND status = 'active'",
            [$id]
        );
        if (!$tool) { Response::error('Tool nicht gefunden.', 404); return; }

        $pointsPrice = $tool->points_price !== null ? (int)$tool->points_price : 0;
        if ($pointsPrice <= 0) { Response::error('Dieses Tool ist nicht per Punkte einlösbar.', 422); return; }

        $webappId = (int)$tool->webapp_id;

        // Bereits freigeschaltet? -> idempotent, kein erneuter Abzug.
        $owned = $this->db->queryOne(
            "SELECT id FROM tool_purchases WHERE tool_id = ? AND user_id = ? AND status = 'active'",
            [$id, $user->sub]
        );
        if ($owned) {
            Response::success([
                'already' => true,
                'url'     => '/tool/' . $id . '?k=' . self::accessToken($id),
            ], 'Du hast dieses Tool bereits.');
            return;
        }

        $balance = $this->pointsBalance((int)$user->sub, $webappId);
        if ($balance < $pointsPrice) {
            Response::error('Nicht genug Punkte. Du brauchst ' . $pointsPrice . ', hast aber nur ' . $balance . '.', 422);
            return;
        }

        $this->db->beginTransaction();
        try {
            // Punkte abbuchen
            $this->db->insert(
                "INSERT INTO gamification_points (webapp_id, user_id, points, type, reason, reference_type, reference_id)
                 VALUES (?, ?, ?, 'spend', ?, 'tool', ?)",
                [$webappId, $user->sub, $pointsPrice, 'Tool freigeschaltet: ' . $tool->title, $id]
            );
            // Tool freischalten (dieselbe Tabelle wie DS24-Kauf), idempotent.
            $this->db->execute(
                "INSERT INTO tool_purchases (webapp_id, tool_id, user_id, order_id, amount_eur, status)
                 VALUES (?, ?, ?, ?, 0, 'active')
                 ON DUPLICATE KEY UPDATE status = 'active', order_id = VALUES(order_id)",
                [$webappId, $id, $user->sub, 'points-' . $id . '-' . $user->sub]
            );
            // Enthaltenen Kurs (Bundle) fail-silent mit freischalten.
            $courseId = (int)($tool->linked_course_id ?? 0);
            if ($courseId > 0) {
                $enrolled = $this->db->queryOne(
                    "SELECT id FROM course_enrollments WHERE user_id = ? AND course_id = ?",
                    [$user->sub, $courseId]
                );
                if (!$enrolled) {
                    $this->db->insert(
                        "INSERT INTO course_enrollments (user_id, course_id, webapp_id, source, status) VALUES (?, ?, ?, 'points', 'active')",
                        [$user->sub, $courseId, $webappId]
                    );
                }
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            error_log('[ToolSales::redeemWithPoints] Rollback (tool ' . $id . '): ' . $e->getMessage());
            Response::error('Einlösung fehlgeschlagen — Punkte wurden nicht abgezogen. Bitte erneut versuchen.', 500);
            return;
        }

        Response::success([
            'points_spent'     => $pointsPrice,
            'points_remaining' => $balance - $pointsPrice,
            'url'              => '/tool/' . $id . '?k=' . self::accessToken($id),
        ], '🎉 Tool freigeschaltet! Du findest es jetzt in deinen Tools.');
    }

    /** POST /tools/{id}/checkout — DS24-URL (analog SpaceCheckoutController). */
    public function checkout(array $params = []): void
    {
        $user = $GLOBALS['auth_user'] ?? null;
        if (!$user) { Response::error('Nicht autorisiert.', 401); return; }
        $id = (int)($params['id'] ?? 0);

        $tool = $this->db->queryOne(
            "SELECT id, webapp_id, is_paid, digistore_product_id FROM generated_tools WHERE id = ? AND status = 'active'",
            [$id]
        );
        if (!$tool) { Response::error('Tool nicht gefunden.', 404); return; }
        if (!$tool->is_paid) { Response::error('Dieses Tool ist kostenlos.', 422); return; }
        if (empty($tool->digistore_product_id)) { Response::error('Digistore24 nicht eingerichtet.', 503); return; }

        $existing = $this->db->queryOne(
            "SELECT id FROM tool_purchases WHERE tool_id = ? AND user_id = ? AND status = 'active'",
            [$id, $user->sub]
        );
        if ($existing) { Response::error('Bereits gekauft.', 409); return; }

        $u = $this->db->queryOne("SELECT email, first_name, last_name, name FROM users WHERE id = ?", [$user->sub]);
        $custom = "tool-{$id}-user-{$user->sub}-webapp-{$tool->webapp_id}";

        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        $query = [
            'email'      => $u->email ?? '',
            'first_name' => $u->first_name ?? ($u->name ?? ''),
            'last_name'  => $u->last_name ?? '',
            'custom'     => $custom,
        ];
        $aff = trim((string)($body['ref'] ?? ''));
        if ($aff !== '') $query['affiliate'] = $aff;

        $url = 'https://www.digistore24.com/product/' . urlencode($tool->digistore_product_id) . '/?' . http_build_query($query);
        Response::success(['provider' => 'digistore24', 'checkout_url' => $url]);
    }

    /** IPN-Aktivierung: custom = tool-{id}-user-{uid}-webapp-{wid}. Fallback: product_id + email. */
    public static function activateFromIpn(array $data): bool
    {
        $db = Database::getInstance();
        $custom  = (string)($data['custom'] ?? '');
        $email   = strtolower(trim((string)($data['email'] ?? $data['buyer_email'] ?? '')));
        $orderId = (string)($data['order_id'] ?? '');
        $amount  = isset($data['amount']) ? (float)$data['amount'] : null;

        $toolId = 0; $userId = null; $webappId = 0;
        if (preg_match('/^tool-(\d+)-user-(\d+)-webapp-(\d+)$/', $custom, $m)) {
            $toolId = (int)$m[1]; $userId = (int)$m[2]; $webappId = (int)$m[3];
        } elseif (!empty($data['product_id']) && $email !== '') {
            $t = $db->queryOne(
                "SELECT id, webapp_id FROM generated_tools WHERE digistore_product_id = ? AND is_paid = 1 LIMIT 1",
                [(string)$data['product_id']]
            );
            if ($t) { $toolId = (int)$t->id; $webappId = (int)$t->webapp_id; }
            if ($toolId) {
                $u = $db->queryOne("SELECT id FROM users WHERE LOWER(email) = ? LIMIT 1", [$email]);
                if ($u) $userId = (int)$u->id;
            }
        }
        if (!$toolId) return false;

        $db->execute(
            "INSERT INTO tool_purchases (webapp_id, tool_id, user_id, email, order_id, amount_eur, status)
             VALUES (?, ?, ?, ?, ?, ?, 'active')
             ON DUPLICATE KEY UPDATE status = 'active', order_id = VALUES(order_id)",
            [$webappId, $toolId, $userId, $email ?: null, $orderId ?: null, $amount]
        );

        // v1.2: Zugeordneten Videokurs automatisch mit freischalten (Bundle).
        // Fail-silent: ein Kurs-Fehler darf die Tool-Freischaltung nie kippen.
        if ($userId) {
            self::enrollLinkedCourse($db, $toolId, $userId, $webappId, $orderId);
        }

        return true;
    }

    /**
     * v1.2: Schaltet den dem Tool zugeordneten Kurs (linked_course_id) fuer den
     * Kaeufer frei — idempotent (kein Doppel-Enroll) und fail-silent. Nutzt
     * source 'digistore24' (der Kurs kam ueber einen DS24-Kauf), da das
     * course_enrollments.source-ENUM keinen Bundle-Wert kennt.
     */
    private static function enrollLinkedCourse(Database $db, int $toolId, int $userId, int $webappId, string $orderId): void
    {
        try {
            $tool = $db->queryOne(
                "SELECT linked_course_id FROM generated_tools WHERE id = ?",
                [$toolId]
            );
            $courseId = (int)($tool->linked_course_id ?? 0);
            if ($courseId <= 0) return;

            // Kurs existiert + zugehoerige webapp_id ermitteln (fuer NOT-NULL-Spalte).
            $course = $db->queryOne(
                "SELECT id, webapp_id FROM courses WHERE id = ? LIMIT 1",
                [$courseId]
            );
            if (!$course) return;
            $courseWid = (int)$course->webapp_id ?: $webappId;

            // Bereits (aktiv) eingeschrieben? -> idempotent, ggf. reaktivieren.
            $existing = $db->queryOne(
                "SELECT id, status FROM course_enrollments WHERE user_id = ? AND course_id = ? LIMIT 1",
                [$userId, $courseId]
            );
            if ($existing) {
                if ((string)$existing->status !== 'active') {
                    $db->execute(
                        "UPDATE course_enrollments SET status = 'active' WHERE id = ?",
                        [(int)$existing->id]
                    );
                }
                return;
            }

            $db->execute(
                "INSERT INTO course_enrollments
                    (user_id, course_id, webapp_id, source, status, order_id, enrolled_at, created_at)
                 VALUES (?, ?, ?, 'digistore24', 'active', ?, NOW(), NOW())",
                [$userId, $courseId, $courseWid, $orderId ?: null]
            );
        } catch (\Throwable $e) {
            error_log('[ToolSales] enrollLinkedCourse Fehler (tool ' . $toolId . '): ' . $e->getMessage());
        }
    }

    /** IPN Refund/Chargeback. */
    public static function refundFromIpn(array $data): void
    {
        $db = Database::getInstance();
        $orderId = (string)($data['order_id'] ?? '');
        if ($orderId === '') return;
        $db->execute("UPDATE tool_purchases SET status = 'refunded' WHERE order_id = ?", [$orderId]);
    }

    /**
     * GET /danke/tool/{id} — Public DS24 Thank-You-Seite (v1.1).
     * Zugang wird durch den DS24-IPN automatisch freigeschaltet; CTA fuehrt
     * in die Community (Space-Auto-Open, wenn Tool einem Space zugeordnet ist).
     */
    public function thankYou(array $params = []): void
    {
        $id = (int)($params['id'] ?? 0);
        $webappId = (int)($GLOBALS['webapp_id'] ?? 0);

        $sql = "SELECT gt.id, gt.title, gt.price_eur, gt.space_id,
                       w.name AS community_name, w.primary_color, w.logo_url, w.subdomain,
                       c.slug AS course_slug, c.title AS course_title, c.status AS course_status
                FROM generated_tools gt
                JOIN webapps w ON w.id = gt.webapp_id
                LEFT JOIN courses c ON c.id = gt.linked_course_id
                WHERE gt.id = ? AND gt.status = 'active'";
        $args = [$id];
        if ($webappId) { $sql .= " AND gt.webapp_id = ?"; $args[] = $webappId; }
        $tool = $this->db->queryOne($sql, $args);

        header('Content-Type: text/html; charset=utf-8');
        if (!$tool) {
            http_response_code(404);
            echo '<!doctype html><meta charset="utf-8"><title>404</title><body style="font-family:system-ui;text-align:center;padding:60px">Tool nicht gefunden.</body>';
            return;
        }

        $color = $tool->primary_color ?: '#10B981';
        $name  = htmlspecialchars(mb_substr((string)$tool->title, 0, 80), ENT_QUOTES, 'UTF-8');
        $cName = htmlspecialchars($tool->community_name ?: 'Community', ENT_QUOTES, 'UTF-8');
        $price = $tool->price_eur ? number_format((float)$tool->price_eur, 2, ',', '.') . ' € einmalig' : '';
        $cta   = $tool->space_id ? '/dashboard?openSpace=' . (int)$tool->space_id : '/dashboard';

        // v1.3: Zweiter CTA direkt zur Kurs-Lernseite, wenn ein aktiver Kurs
        // zugeordnet ist (der Kurs wird per IPN automatisch mit freigeschaltet).
        $courseCtaHtml = '';
        if (!empty($tool->course_slug) && ($tool->course_status ?? '') === 'published') {
            $courseUrl = 'https://' . rawurlencode((string)$tool->subdomain) . '.glulando.de/courses/' . rawurlencode((string)$tool->course_slug) . '/learn';
            $courseHref = htmlspecialchars($courseUrl, ENT_QUOTES, 'UTF-8');
            $courseName = htmlspecialchars(mb_substr((string)($tool->course_title ?: 'Zum Kurs'), 0, 60), ENT_QUOTES, 'UTF-8');
            $courseCtaHtml = '<a href="' . $courseHref . '" class="cta cta2">&#127891; Direkt zum Kurs: ' . $courseName
                . ' <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg></a>';
        }

        $logoUrl = '';
        if (!empty($tool->logo_url)) {
            $cand = $tool->logo_url;
            if (str_starts_with($cand, '/uploads/')) {
                if (is_file(__DIR__ . '/../../public' . $cand)) $logoUrl = htmlspecialchars($cand, ENT_QUOTES, 'UTF-8');
            } elseif (preg_match('#^https?://#i', $cand)) {
                $logoUrl = htmlspecialchars($cand, ENT_QUOTES, 'UTF-8');
            }
        }

        echo '<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Vielen Dank — ' . $name . '</title><style>'
            . '*{box-sizing:border-box;margin:0;padding:0}html,body{min-height:100%;background:linear-gradient(180deg,#f8fafc 0%,#fff 60%);font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',sans-serif;color:#1e293b}'
            . '.wrap{min-height:100vh;display:flex;flex-direction:column;align-items:center;justify-content:center;padding:32px 20px;text-align:center}'
            . '.brand{display:flex;flex-direction:column;align-items:center;gap:8px;margin-bottom:28px}.brand img{max-width:120px;max-height:60px;object-fit:contain}.brand-name{font-size:14px;font-weight:600;color:#475569}'
            . '.check{width:80px;height:80px;border-radius:50%;background:' . $color . ';display:flex;align-items:center;justify-content:center;margin-bottom:24px;box-shadow:0 8px 24px ' . $color . '33}.check svg{width:40px;height:40px;color:#fff}'
            . 'h1{font-size:clamp(24px,5vw,34px);font-weight:800;margin-bottom:12px;line-height:1.2}.lead{font-size:17px;color:#64748b;margin-bottom:8px;max-width:520px}'
            . '.card{background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:20px;margin:28px 0;max-width:440px;width:100%;display:flex;align-items:center;gap:14px;text-align:left;box-shadow:0 2px 12px rgba(0,0,0,.04)}'
            . '.tico{width:56px;height:56px;border-radius:14px;background:#f1f5f9;display:flex;align-items:center;justify-content:center;font-size:26px;flex-shrink:0}'
            . '.tmeta{flex:1;min-width:0}.tname{font-weight:700;font-size:16px;margin-bottom:4px}.tprice{font-size:13px;color:#64748b}'
            . '.cta{display:inline-flex;align-items:center;gap:8px;background:' . $color . ';color:#fff;padding:14px 28px;border-radius:12px;text-decoration:none;font-weight:700;font-size:15px;min-height:44px;box-shadow:0 4px 14px ' . $color . '40}'
            . '.cta2{margin-top:12px;background:#fff;color:#0f172a;border:1.5px solid ' . $color . ';box-shadow:none}'
            . '.cta svg{width:16px;height:16px}'
            . '.ds24{margin-top:32px;padding:14px 18px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;font-size:12px;color:#64748b;max-width:440px;display:flex;align-items:center;gap:10px;line-height:1.5;text-align:left}'
            . '.ds24 svg{flex-shrink:0;width:20px;height:20px;color:#94a3b8}'
            . '.foot{margin-top:32px;padding-top:18px;border-top:1px solid #e2e8f0;width:100%;max-width:440px;display:flex;flex-direction:column;align-items:center;gap:10px}'
            . '.foot-legal{display:flex;align-items:center;gap:14px;flex-wrap:wrap;justify-content:center}.foot-legal a{font-size:12px;color:#64748b;text-decoration:none}.foot-name{font-size:12px;color:#94a3b8}.sep{color:#cbd5e1;font-size:12px}'
            . '@media(max-width:480px){.wrap{padding:24px 16px}.card{padding:16px}}'
            . '</style></head><body><div class="wrap">'
            . '<div class="brand">' . ($logoUrl ? '<img src="' . $logoUrl . '" alt="' . $cName . '" onerror="this.style.display=\'none\';">' : '') . '<div class="brand-name">' . $cName . '</div></div>'
            . '<div class="check"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg></div>'
            . '<h1>Vielen Dank f&uuml;r deinen Kauf!</h1>'
            . '<p class="lead">Dein Zugang zu <strong>' . $name . '</strong> wird automatisch freigeschaltet &mdash; das dauert nur wenige Sekunden.</p>'
            . '<div class="card"><div class="tico">&#128736;&#65039;</div><div class="tmeta"><div class="tname">' . $name . '</div>' . ($price ? '<div class="tprice">' . $price . '</div>' : '') . '</div></div>'
            . '<a href="' . $cta . '" class="cta">Jetzt zum Tool in der Community <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg></a>'
            . $courseCtaHtml
            . '<div class="ds24"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>'
            . '<span>Die Abbuchung erfolgt durch <strong>Digistore24 GmbH</strong>. Du erh&auml;ltst die Rechnung per E-Mail.</span></div>'
            . '<div class="foot"><div class="foot-legal"><a href="/legal/impressum">Impressum</a><span class="sep">&middot;</span><a href="/legal/datenschutz">Datenschutz</a><span class="sep">&middot;</span><a href="/legal/agb">AGB</a></div><div class="foot-name">' . $cName . '</div></div>'
            . '</div></body></html>';
    }
}
