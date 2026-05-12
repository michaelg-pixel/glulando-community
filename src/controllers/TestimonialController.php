<?php
/**
 * glulando.de — Testimonial Controller v1.1
 *
 * POST /api/v1/testimonials/submit               — Public, FormData
 * GET  /api/v1/admin/testimonials                — SuperAdmin: Liste
 * GET  /api/v1/admin/testimonials/settings/all   — SuperAdmin: Settings lesen
 * PATCH /api/v1/admin/testimonials/settings      — SuperAdmin: Settings speichern
 * GET  /api/v1/admin/testimonials/{id}           — SuperAdmin: Detail
 * PATCH /api/v1/admin/testimonials/{id}          — SuperAdmin: Status/Notes
 * DELETE /api/v1/admin/testimonials/{id}         — SuperAdmin: Löschen
 *
 * v1.1: + adminGetSettings / adminSaveSettings (Erklär-Video URL,
 *       Notification-Email, Erklär-Text aus platform_settings).
 */

namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\MailService;

class TestimonialController
{
    private const MAX_SIZE = 209715200; // 200 MB
    private const ALLOWED_MIME = ['video/mp4','video/quicktime','video/webm','video/x-m4v'];
    private const ALLOWED_EXT  = ['mp4','mov','webm','m4v'];

    private const SETTING_KEYS = [
        'testimonials_explainer_video_url',
        'testimonials_notify_email',
        'testimonials_explainer_text',
    ];

    /** POST /api/v1/testimonials/submit — Public Submit */
    public function submit(array $params = []): void
    {
        $name  = trim($_POST['name']  ?? '');
        $email = trim(strtolower($_POST['email'] ?? ''));
        $phone = trim($_POST['phone'] ?? '');
        $city  = trim($_POST['city']  ?? '');
        $msg   = trim($_POST['message'] ?? '');
        $script = (int)($_POST['selected_script'] ?? 0) ?: null;
        $consent = (int)($_POST['consent_advertising'] ?? 0);
        $consentText = substr(trim($_POST['consent_text'] ?? ''), 0, 5000);
        $videoUrl = trim($_POST['video_url'] ?? '');

        if ($name === '' || strlen($name) > 150) {
            Response::error('Bitte gib deinen Namen an.', 422); return;
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Response::error('Bitte gib eine gültige E-Mail-Adresse an.', 422); return;
        }
        if ($consent !== 1) {
            Response::error('Bitte bestätige die Einwilligung zur Werbenutzung.', 422); return;
        }
        $hasFile = isset($_FILES['video']) && $_FILES['video']['error'] === UPLOAD_ERR_OK;
        if (!$hasFile && $videoUrl === '') {
            Response::error('Bitte lade ein Video hoch oder gib einen Video-Link an.', 422); return;
        }
        if ($videoUrl !== '' && !filter_var($videoUrl, FILTER_VALIDATE_URL)) {
            Response::error('Der Video-Link ist ungültig.', 422); return;
        }

        $filePath = null; $fileSize = null;
        if ($hasFile) {
            $f = $_FILES['video'];
            if ($f['size'] > self::MAX_SIZE) {
                Response::error('Die Datei ist zu groß (max. 200 MB). Nutze stattdessen einen Video-Link.', 413); return;
            }
            $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, self::ALLOWED_EXT, true)) {
                Response::error('Ungültiges Datei-Format. Erlaubt: MP4, MOV, WEBM.', 415); return;
            }
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($f['tmp_name']);
            if (!in_array($mime, self::ALLOWED_MIME, true)) {
                Response::error('Datei ist kein gültiges Video.', 415); return;
            }

            $uploadDir = dirname(__DIR__, 2) . '/public/uploads/testimonials/';
            if (!is_dir($uploadDir)) { @mkdir($uploadDir, 0755, true); }
            if (!is_writable($uploadDir)) {
                error_log('[Testimonial] Upload-Dir nicht beschreibbar: ' . $uploadDir);
                Response::error('Server-Konfigurationsfehler. Bitte später erneut versuchen.', 500); return;
            }
            $slug = preg_replace('/[^a-z0-9]+/', '-', strtolower($this->utf8ToAscii($name)));
            $slug = trim($slug, '-') ?: 'video';
            $filename = date('Ymd_His') . '_' . substr(bin2hex(random_bytes(3)), 0, 6) . '_' . substr($slug, 0, 40) . '.' . $ext;
            $dest = $uploadDir . $filename;
            if (!move_uploaded_file($f['tmp_name'], $dest)) {
                error_log('[Testimonial] move_uploaded_file failed: ' . $dest);
                Response::error('Fehler beim Speichern der Datei.', 500); return;
            }
            @chmod($dest, 0644);
            $filePath = '/uploads/testimonials/' . $filename;
            $fileSize = (int)$f['size'];
        }

        $ip = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? null;
        $ua = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500);
        $db = Database::getInstance();

        $db->execute(
            "INSERT INTO testimonials (name, email, phone, city, consent_advertising, consent_text, consent_at, ip_address, user_agent, selected_script, video_url, video_file_path, video_file_size, message, status) VALUES (?,?,?,?,?,?,NOW(),?,?,?,?,?,?,?, 'new')",
            [$name, $email, $phone ?: null, $city ?: null, 1, $consentText ?: null, $ip, $ua, $script, $videoUrl ?: null, $filePath, $fileSize, $msg ?: null]
        );
        $id = (int)$db->lastInsertId();

        try {
            $notifyRow = $db->queryOne("SELECT `value` FROM platform_settings WHERE `key` = 'testimonials_notify_email'");
            $notify = trim($notifyRow->value ?? 'info@glulando.de');
            if ($notify) {
                (new MailService())->sendRaw(
                    $notify, 'Michael Gluska',
                    'Neues Testimonial #' . $id . ' von ' . $name,
                    $this->buildAdminMail($id, $name, $email, $phone, $city, $script, $videoUrl, $filePath, $msg)
                );
            }
        } catch (\Throwable $e) {
            error_log('[Testimonial] Mail Exception: ' . $e->getMessage());
        }

        Response::success(['id' => $id, 'message' => 'Vielen Dank für dein Testimonial!']);
    }

    /** GET /api/v1/admin/testimonials */
    public function adminList(array $params = []): void
    {
        $this->requireSuperAdmin();
        $db = Database::getInstance();
        $status = $_GET['status'] ?? null;
        $where = $status ? "WHERE status = ?" : "";
        $args  = $status ? [$status] : [];
        $rows = $db->query("SELECT id, name, email, phone, city, status, video_url, video_file_path, selected_script, created_at, processed_at FROM testimonials $where ORDER BY created_at DESC LIMIT 200", $args);
        $counts = $db->query("SELECT status, COUNT(*) AS n FROM testimonials GROUP BY status");
        $cnt = ['new' => 0, 'contacted' => 0, 'account_created' => 0, 'declined' => 0];
        foreach ($counts as $r) { $cnt[$r->status] = (int)$r->n; }
        Response::success(['items' => $rows, 'counts' => $cnt]);
    }

    /** GET /api/v1/admin/testimonials/{id} */
    public function adminDetail(array $params = []): void
    {
        $this->requireSuperAdmin();
        $id = (int)($params['id'] ?? 0);
        $row = Database::getInstance()->queryOne("SELECT * FROM testimonials WHERE id = ?", [$id]);
        if (!$row) { Response::error('Testimonial nicht gefunden.', 404); return; }
        Response::success(['item' => $row]);
    }

    /** PATCH /api/v1/admin/testimonials/{id} */
    public function adminUpdate(array $params = []): void
    {
        $uid = $this->requireSuperAdmin();
        $id = (int)($params['id'] ?? 0);
        $body = json_decode(file_get_contents('php://input'), true) ?? [];
        $status = $body['status'] ?? null;
        $notes  = $body['admin_notes'] ?? null;
        $valid = ['new','contacted','account_created','declined'];
        if ($status && !in_array($status, $valid, true)) {
            Response::error('Ungültiger Status.', 422); return;
        }
        $db = Database::getInstance();
        $exists = $db->queryOne("SELECT id FROM testimonials WHERE id = ?", [$id]);
        if (!$exists) { Response::error('Testimonial nicht gefunden.', 404); return; }

        $sets = []; $args = [];
        if ($status !== null) { $sets[] = 'status = ?'; $args[] = $status; $sets[] = 'processed_at = NOW()'; $sets[] = 'processed_by = ?'; $args[] = $uid; }
        if ($notes  !== null) { $sets[] = 'admin_notes = ?'; $args[] = (string)$notes; }
        if (!$sets) { Response::success(['updated' => false]); return; }
        $args[] = $id;
        $db->execute("UPDATE testimonials SET " . implode(', ', $sets) . " WHERE id = ?", $args);
        Response::success(['updated' => true, 'id' => $id]);
    }

    /** DELETE /api/v1/admin/testimonials/{id} */
    public function adminDelete(array $params = []): void
    {
        $this->requireSuperAdmin();
        $id = (int)($params['id'] ?? 0);
        $db = Database::getInstance();
        $row = $db->queryOne("SELECT video_file_path FROM testimonials WHERE id = ?", [$id]);
        if (!$row) { Response::error('Testimonial nicht gefunden.', 404); return; }
        if ($row->video_file_path) {
            $abs = dirname(__DIR__, 2) . '/public' . $row->video_file_path;
            if (is_file($abs)) { @unlink($abs); }
        }
        $db->execute("DELETE FROM testimonials WHERE id = ?", [$id]);
        Response::success(['deleted' => true]);
    }

    /** GET /api/v1/admin/testimonials/settings/all */
    public function adminGetSettings(array $params = []): void
    {
        $this->requireSuperAdmin();
        $db = Database::getInstance();
        $place = implode(',', array_fill(0, count(self::SETTING_KEYS), '?'));
        $rows = $db->query("SELECT `key`, `value` FROM platform_settings WHERE `key` IN ({$place})", self::SETTING_KEYS);
        $out = [];
        foreach (self::SETTING_KEYS as $k) $out[$k] = '';
        foreach ($rows as $r) $out[$r->key] = (string)$r->value;
        Response::success($out);
    }

    /** PATCH /api/v1/admin/testimonials/settings */
    public function adminSaveSettings(array $params = []): void
    {
        $this->requireSuperAdmin();
        $body = json_decode(file_get_contents('php://input'), true) ?? [];
        $db = Database::getInstance();
        $saved = 0;
        foreach (self::SETTING_KEYS as $k) {
            if (!array_key_exists($k, $body)) continue;
            $val = trim((string)$body[$k]);
            // Validierung
            if ($k === 'testimonials_explainer_video_url' && $val !== '' && !filter_var($val, FILTER_VALIDATE_URL)) {
                Response::error('Ungültige Video-URL.', 422); return;
            }
            if ($k === 'testimonials_notify_email' && $val !== '' && !filter_var($val, FILTER_VALIDATE_EMAIL)) {
                Response::error('Ungültige Notification-E-Mail.', 422); return;
            }
            $db->execute(
                "INSERT INTO platform_settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)",
                [$k, $val]
            );
            $saved++;
        }
        Response::success(['saved' => $saved]);
    }

    // ─── Helpers ────────────────────────────────────────────────────

    private function requireSuperAdmin(): int
    {
        $user = \Glulando\Middleware\AuthMiddleware::getUser();
        if (!$user || empty($user->is_superadmin)) {
            Response::error('Nicht autorisiert.', 403); exit;
        }
        return (int)$user->id;
    }

    private function utf8ToAscii(string $s): string
    {
        $map = ['ä'=>'ae','ö'=>'oe','ü'=>'ue','Ä'=>'Ae','Ö'=>'Oe','Ü'=>'Ue','ß'=>'ss'];
        $s = strtr($s, $map);
        if (function_exists('iconv')) {
            $c = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
            if ($c !== false) $s = $c;
        }
        return $s;
    }

    private function buildAdminMail(int $id, string $name, string $email, string $phone, string $city, ?int $script, string $videoUrl, ?string $filePath, string $msg): string
    {
        $scriptLabel = $script ? "Vorlage {$script}" : '—';
        $videoBlock = '';
        if ($filePath) {
            $videoBlock = '<p><strong>Video-Datei:</strong> <a href="https://glulando.de' . htmlspecialchars($filePath) . '">https://glulando.de' . htmlspecialchars($filePath) . '</a></p>';
        }
        if ($videoUrl) {
            $videoBlock .= '<p><strong>Video-Link:</strong> <a href="' . htmlspecialchars($videoUrl) . '">' . htmlspecialchars($videoUrl) . '</a></p>';
        }
        $msgBlock = $msg ? '<p><strong>Nachricht:</strong><br>' . nl2br(htmlspecialchars($msg)) . '</p>' : '';
        $adminLink = 'https://app.glulando.de/superadmin/testimonials/' . $id;
        return '<!DOCTYPE html><html><body style="font-family:-apple-system,sans-serif;background:#f4f4f5;padding:24px">
<div style="max-width:560px;margin:0 auto;background:#fff;border-radius:10px;padding:28px">
  <h2 style="margin:0 0 18px;color:#1e293b">Neues Testimonial #' . $id . '</h2>
  <p><strong>Name:</strong> ' . htmlspecialchars($name) . '</p>
  <p><strong>E-Mail:</strong> <a href="mailto:' . htmlspecialchars($email) . '">' . htmlspecialchars($email) . '</a></p>'
  . ($phone ? '<p><strong>Telefon:</strong> ' . htmlspecialchars($phone) . '</p>' : '')
  . ($city  ? '<p><strong>Stadt:</strong> ' . htmlspecialchars($city) . '</p>' : '')
  . '<p><strong>Genutzte Vorlage:</strong> ' . $scriptLabel . '</p>'
  . $videoBlock . $msgBlock
  . '<p style="margin:20px 0 0;padding:14px;background:#f1f5f9;border-radius:8px;font-size:13px;color:#475569">
    <strong>Einwilligung zur Werbenutzung:</strong> ✓ erteilt um ' . date('d.m.Y H:i') . '<br>
    <strong>Status:</strong> Neu — bitte manuell Account anlegen
  </p>
  <p style="margin-top:24px"><a href="' . $adminLink . '" style="background:#e8c97a;color:#0f0f0f;padding:12px 20px;border-radius:8px;text-decoration:none;font-weight:600">Im Dashboard öffnen</a></p>
</div></body></html>';
    }
}
