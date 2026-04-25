<?php
/**
 * glulando.de — Launch Controller v1.1
 * v1.1: + voice_samples (Stilvorlagen fuer KI)
 *       + checkout_url (segment-spezifischer CTA)
 *       + unsubscribe() public Endpoint (token-basiert, ohne Login)
 * v1.0: CRUD + Stats + Top-up + Test-Mail
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;

class LaunchController
{
    private const VALID_STATUS = ['draft','prelaunch','active','sold_out','closed'];
    private Database $db;

    public function __construct() { $this->db = Database::getInstance(); }

    public function index(): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user);
        $rows = $this->db->query(
            "SELECT id, name, status, prelaunch_starts_at, starts_at, ends_at,
                    seats_total, seats_sold, wave, product_url, created_at
             FROM launches WHERE webapp_id = ? ORDER BY starts_at DESC",
            [$webapp->id]
        );
        Response::success(['launches' => array_map(fn($l) => $this->shape($l), $rows)]);
    }

    public function show(array $params): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user);
        $id = (int)($params['id'] ?? 0);
        $l = $this->db->queryOne("SELECT * FROM launches WHERE id = ? AND webapp_id = ?", [$id, $webapp->id]);
        if (!$l) Response::error('Nicht gefunden', 404);
        Response::success(['launch' => $this->shape($l, true), 'stats' => $this->stats($id)]);
    }

    public function store(): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user);
        $in = json_decode(file_get_contents('php://input'), true) ?: [];

        $name = trim($in['name'] ?? '');
        $prelaunch = $in['prelaunch_starts_at'] ?? '';
        $start = $in['starts_at'] ?? '';
        $end = $in['ends_at'] ?? '';
        $seats = max(1, (int)($in['seats_total'] ?? 100));

        if ($name === '') Response::error('Name erforderlich', 422);
        if (!strtotime($prelaunch) || !strtotime($start) || !strtotime($end)) Response::error('Datum ungueltig', 422);
        if (strtotime($prelaunch) > strtotime($start)) Response::error('Pre-Launch muss vor Launch-Start liegen', 422);
        if (strtotime($start) >= strtotime($end)) Response::error('Launch-Ende muss nach Start liegen', 422);

        $id = $this->db->insert(
            "INSERT INTO launches (webapp_id, name, product_description, product_url, checkout_url, tone, voice_samples,
                                   prelaunch_starts_at, starts_at, ends_at, seats_total, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'draft')",
            [
                $webapp->id, $name,
                trim($in['product_description'] ?? '') ?: null,
                trim($in['product_url'] ?? '') ?: null,
                trim($in['checkout_url'] ?? '') ?: null,
                trim($in['tone'] ?? '') ?: null,
                trim($in['voice_samples'] ?? '') ?: null,
                date('Y-m-d H:i:s', strtotime($prelaunch)),
                date('Y-m-d H:i:s', strtotime($start)),
                date('Y-m-d H:i:s', strtotime($end)),
                $seats,
            ]
        );
        Response::success(['id' => $id], 'Launch erstellt', 201);
    }

    public function update(array $params): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user);
        $id = (int)($params['id'] ?? 0);
        $l = $this->db->queryOne("SELECT id, status FROM launches WHERE id = ? AND webapp_id = ?", [$id, $webapp->id]);
        if (!$l) Response::error('Nicht gefunden', 404);

        $in = json_decode(file_get_contents('php://input'), true) ?: [];
        $sets = []; $vals = [];

        if (isset($in['name'])) {
            $name = trim($in['name']);
            if ($name === '') Response::error('Name darf nicht leer sein', 422);
            $sets[] = 'name = ?'; $vals[] = $name;
        }
        foreach (['product_description','product_url','checkout_url','tone','voice_samples'] as $f) {
            if (array_key_exists($f, $in)) {
                $sets[] = "{$f} = ?"; $vals[] = trim($in[$f]) ?: null;
            }
        }
        foreach (['prelaunch_starts_at','starts_at','ends_at'] as $f) {
            if (isset($in[$f]) && strtotime($in[$f])) {
                $sets[] = "{$f} = ?"; $vals[] = date('Y-m-d H:i:s', strtotime($in[$f]));
            }
        }
        if (isset($in['seats_total'])) {
            $sets[] = 'seats_total = ?'; $vals[] = max(1, (int)$in['seats_total']);
        }
        if (isset($in['status']) && in_array($in['status'], self::VALID_STATUS)) {
            $sets[] = 'status = ?'; $vals[] = $in['status'];
        }
        if (empty($sets)) Response::error('Nichts zu aktualisieren', 422);

        $vals[] = $id;
        $this->db->execute("UPDATE launches SET " . implode(', ', $sets) . " WHERE id = ?", $vals);
        Response::success(null, 'Aktualisiert');
    }

    public function destroy(array $params): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user);
        $id = (int)($params['id'] ?? 0);
        $l = $this->db->queryOne("SELECT id FROM launches WHERE id = ? AND webapp_id = ?", [$id, $webapp->id]);
        if (!$l) Response::error('Nicht gefunden', 404);
        $this->db->execute("DELETE FROM launch_mail_log WHERE launch_id = ?", [$id]);
        $this->db->execute("DELETE FROM launch_purchases WHERE launch_id = ?", [$id]);
        $this->db->execute("DELETE FROM launches WHERE id = ?", [$id]);
        Response::success(null, 'Geloescht');
    }

    public function topUpSeats(array $params): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user);
        $id = (int)($params['id'] ?? 0);
        $in = json_decode(file_get_contents('php://input'), true) ?: [];
        $add = max(1, (int)($in['add_seats'] ?? 0));

        $l = $this->db->queryOne("SELECT * FROM launches WHERE id = ? AND webapp_id = ?", [$id, $webapp->id]);
        if (!$l) Response::error('Nicht gefunden', 404);
        if ($l->status === 'closed') Response::error('Launch ist beendet', 422);

        $newTotal = (int)$l->seats_total + $add;
        $newWave = (int)$l->wave + 1;
        $newStatus = ($l->status === 'sold_out') ? 'active' : $l->status;

        $this->db->execute(
            "UPDATE launches SET seats_total = ?, wave = ?, status = ? WHERE id = ?",
            [$newTotal, $newWave, $newStatus, $id]
        );
        Response::success(['seats_total' => $newTotal, 'wave' => $newWave], "Welle {$newWave}: +{$add} Plaetze");
    }

    public function sendTestMail(array $params): void
    {
        $user = $this->auth(); $webapp = $this->webapp($user);
        $id = (int)($params['id'] ?? 0);
        $in = json_decode(file_get_contents('php://input'), true) ?: [];
        $email = trim($in['email'] ?? $user->email ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) Response::error('E-Mail ungueltig', 422);

        $l = $this->db->queryOne("SELECT * FROM launches WHERE id = ? AND webapp_id = ?", [$id, $webapp->id]);
        if (!$l) Response::error('Nicht gefunden', 404);

        try {
            $mail = new \Glulando\Services\MailService();
            $body = "<p>Dies ist eine <strong>Test-Mail</strong> fuer den Launch <strong>" . htmlspecialchars($l->name) . "</strong>.</p>"
                  . "<p>Im echten Versand wird hier ein KI-generierter, personalisierter Text stehen — abhaengig vom Verhalten des Empfaengers.</p>"
                  . "<p>Phase: <em>" . htmlspecialchars($l->status) . "</em><br>"
                  . "Plaetze: " . ((int)$l->seats_total - (int)$l->seats_sold) . " / " . (int)$l->seats_total . " frei</p>";
            $html = $this->buildTestHtml('Launch-Test: ' . $l->name, $body, $l->product_url ?? '');
            $ok = $mail->send($email, 'Test', '[TEST] ' . $l->name, $html);
            if (!$ok) Response::error('Mail-Versand fehlgeschlagen (Mailjet pruefen)', 500);
            Response::success(null, "Test-Mail an {$email} gesendet");
        } catch (\Throwable $e) {
            Response::error('Fehler: ' . $e->getMessage(), 500);
        }
    }

    /**
     * v1.1: Public Unsubscribe-Endpoint. Token-validiert, kein Login.
     * URL: GET /launch-unsub?u={user_id}&w={webapp_id}&t={token}
     * Token = makeToken() (siehe LaunchMailEngine).
     */
    public function unsubscribe(): void
    {
        $userId = (int)($_GET['u'] ?? 0);
        $webappId = (int)($_GET['w'] ?? 0);
        $token = trim($_GET['t'] ?? '');

        if (!$userId || !$webappId || !$token) {
            $this->renderUnsubPage('Ungueltiger Link', 'Der Abmelde-Link ist nicht korrekt. Bitte pruefe die URL oder kontaktiere uns.', false);
            return;
        }

        $expected = \Glulando\Services\LaunchMailEngine::makeUnsubToken($userId, $webappId);
        if (!hash_equals($expected, $token)) {
            $this->renderUnsubPage('Link abgelaufen', 'Der Abmelde-Link ist nicht gueltig.', false);
            return;
        }

        try {
            $this->db->execute(
                "INSERT IGNORE INTO launch_unsubscribes (user_id, webapp_id) VALUES (?, ?)",
                [$userId, $webappId]
            );
        } catch (\Throwable $e) { error_log('[Launch unsub] ' . $e->getMessage()); }

        $this->renderUnsubPage('Du bist abgemeldet', 'Du erhaeltst keine Launch-Mails mehr von uns. Andere Mails (z.B. zu deinem Account oder Kaeufen) bleiben unberuehrt.', true);
    }

    private function renderUnsubPage(string $title, string $msg, bool $success): void
    {
        $color = $success ? '#16a34a' : '#dc2626';
        $icon = $success ? '✓' : '⚠';
        header('Content-Type: text/html; charset=utf-8');
        echo "<!DOCTYPE html><html lang='de'><head><meta charset='utf-8'><meta name='viewport' content='width=device-width,initial-scale=1'><title>" . htmlspecialchars($title) . "</title></head>"
           . "<body style='margin:0;padding:0;background:#f4f4f5;font-family:-apple-system,BlinkMacSystemFont,sans-serif;min-height:100vh;display:flex;align-items:center;justify-content:center'>"
           . "<div style='background:#fff;max-width:480px;width:90%;border-radius:12px;padding:40px 32px;text-align:center;box-shadow:0 4px 12px rgba(0,0,0,.08)'>"
           . "<div style='width:64px;height:64px;border-radius:50%;background:" . $color . "20;color:" . $color . ";font-size:32px;font-weight:700;display:flex;align-items:center;justify-content:center;margin:0 auto 20px'>" . $icon . "</div>"
           . "<h1 style='margin:0 0 12px;font-size:22px;color:#1e293b'>" . htmlspecialchars($title) . "</h1>"
           . "<p style='margin:0;color:#64748b;line-height:1.6;font-size:15px'>" . htmlspecialchars($msg) . "</p>"
           . "<p style='margin:24px 0 0;font-size:13px;color:#94a3b8'><a href='https://glulando.de' style='color:#4f46e5;text-decoration:none'>← zurueck zu glulando.de</a></p>"
           . "</div></body></html>";
        exit;
    }

    private function buildTestHtml(string $headline, string $body, string $ctaUrl): string
    {
        $cta = '';
        if ($ctaUrl) {
            $u = htmlspecialchars($ctaUrl);
            $cta = "<table cellpadding='0' cellspacing='0' style='margin:24px auto'><tr><td style='background:#4f46e5;border-radius:8px;padding:14px 28px'>"
                 . "<a href='{$u}' style='color:#fff;text-decoration:none;font-weight:600'>Jetzt ansehen</a></td></tr></table>";
        }
        $h = htmlspecialchars($headline);
        return "<!DOCTYPE html><html><body style='margin:0;background:#f4f4f5;font-family:-apple-system,sans-serif'>"
             . "<table width='100%' cellspacing='0' cellpadding='0' style='padding:32px 16px'><tr><td align='center'>"
             . "<table width='560' style='background:#fff;border-radius:8px;overflow:hidden'>"
             . "<tr><td style='background:#0f0f0f;padding:20px 24px'><span style='color:#e8c97a;font-size:20px;font-weight:700'>glulando</span></td></tr>"
             . "<tr><td style='padding:32px 24px'><h1 style='margin:0 0 16px;font-size:22px;color:#1e293b'>{$h}</h1>"
             . "<div style='font-size:15px;line-height:1.6;color:#475569'>{$body}</div>{$cta}</td></tr>"
             . "</table></td></tr></table></body></html>";
    }

    private function shape(object $l, bool $full = false): array
    {
        $remaining = max(0, (int)$l->seats_total - (int)$l->seats_sold);
        $base = [
            'id' => (int)$l->id, 'name' => $l->name, 'status' => $l->status,
            'prelaunch_starts_at' => $l->prelaunch_starts_at,
            'starts_at' => $l->starts_at, 'ends_at' => $l->ends_at,
            'seats_total' => (int)$l->seats_total, 'seats_sold' => (int)$l->seats_sold,
            'seats_remaining' => $remaining, 'wave' => (int)$l->wave,
            'product_url' => $l->product_url,
        ];
        if ($full) {
            $base['product_description'] = $l->product_description;
            $base['checkout_url'] = $l->checkout_url ?? null;
            $base['tone'] = $l->tone;
            $base['voice_samples'] = $l->voice_samples ?? null;
            $base['created_at'] = $l->created_at;
        }
        return $base;
    }

    private function stats(int $launchId): array
    {
        $m = $this->db->queryOne(
            "SELECT COUNT(*) AS sent, SUM(opened_at IS NOT NULL) AS opened,
                    SUM(clicked_at IS NOT NULL) AS clicked, SUM(purchased) AS converted
             FROM launch_mail_log WHERE launch_id = ?", [$launchId]
        );
        $bySegment = $this->db->query(
            "SELECT segment, COUNT(*) AS cnt FROM launch_mail_log WHERE launch_id = ? GROUP BY segment", [$launchId]
        );
        $sent = (int)($m->sent ?? 0);
        return [
            'mails_sent' => $sent,
            'mails_opened' => (int)($m->opened ?? 0),
            'mails_clicked' => (int)($m->clicked ?? 0),
            'open_rate' => $sent > 0 ? round((int)($m->opened ?? 0) / $sent * 100, 1) : 0,
            'click_rate' => $sent > 0 ? round((int)($m->clicked ?? 0) / $sent * 100, 1) : 0,
            'by_segment' => array_map(fn($r) => ['segment' => $r->segment, 'count' => (int)$r->cnt], $bySegment),
        ];
    }

    private function auth(): object { $u = $GLOBALS['auth_user'] ?? null; if (!$u) { Response::error('Nicht autorisiert', 401); exit; } return $u; }
    private function webapp(object $user): object {
        $w = Database::getInstance()->queryOne(
            "SELECT w.id FROM webapps w JOIN users u ON u.tenant_id = w.tenant_id WHERE u.id = ? AND w.status = 'active' LIMIT 1",
            [$user->sub]
        );
        if (!$w) { Response::error('Keine WebApp', 404); exit; }
        return $w;
    }
}
