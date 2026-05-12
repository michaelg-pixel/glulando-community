<?php
/**
 * glulando.de — Course Certificate Controller v1.0
 *
 * Verwaltung + Ausstellung von Kurs-Zertifikaten.
 *  - Admin konfiguriert Design pro Kurs (Toggle enabled, Titel, Issuer, Farben, Logo).
 *  - Member ruft /courses/{slug}/certificate auf → System pruft Voraussetzungen
 *    (alle Lektionen abgeschlossen) und stellt Zertifikat aus (issued_certificates).
 *  - Oeffentliche HTML-View via /zertifikat/{number} fuer Print/Share.
 *
 * Endpoints:
 *   GET   /admin/courses/{id}/certificate          (Admin) — Config laden
 *   PUT   /admin/courses/{id}/certificate          (Admin) — Config speichern
 *   POST  /courses/{slug}/certificate              (Member) — Ausstellen oder existierendes laden
 *   GET   /zertifikat/{number}                     (Public HTML) — Print-View
 */
namespace Glulando\Controllers;

use Glulando\Core\Database;
use Glulando\Core\Response;
use Glulando\Services\FeatureService;

class CourseCertificateController
{
    private Database $db;
    private FeatureService $features;
    private const FEATURE_KEY = 'video_courses';

    public function __construct()
    {
        $this->db = Database::getInstance();
        $this->features = new FeatureService();
    }

    // ───────────────────────────────────────────────────────────────
    // Admin: Config laden / speichern
    // ───────────────────────────────────────────────────────────────
    public function getConfig(array $params): void
    {
        $this->requireFeature();
        $wid = $this->wid();
        $cid = (int)($params['id'] ?? 0);
        if (!$this->ownsCourse($cid, $wid)) { Response::error('Kurs nicht gefunden', 404); return; }

        $cfg = $this->db->queryOne(
            "SELECT * FROM course_certificates WHERE course_id = ?",
            [$cid]
        );
        if (!$cfg) {
            // Default-Config zurueckgeben (noch nicht persistiert)
            $cfg = (object)[
                'enabled'       => 0,
                'title'         => 'Teilnahmezertifikat',
                'subtitle'      => 'fuer die erfolgreiche Teilnahme',
                'description'   => null,
                'issuer_name'   => '',
                'issuer_title'  => 'Coach',
                'signature_url' => null,
                'logo_url'      => null,
                'bg_color'      => '#ffffff',
                'accent_color'  => '#6366f1',
                'text_color'    => '#1e293b',
                'require_all_videos' => 1,
                'send_email'    => 1,
            ];
        }
        Response::success(['config' => $cfg]);
    }

    public function saveConfig(array $params): void
    {
        $this->requireFeature();
        $wid = $this->wid();
        $cid = (int)($params['id'] ?? 0);
        if (!$this->ownsCourse($cid, $wid)) { Response::error('Kurs nicht gefunden', 404); return; }

        $in = json_decode(file_get_contents('php://input'), true) ?: [];

        $fields = [
            'enabled'             => (int)(bool)($in['enabled'] ?? false),
            'title'               => mb_substr(trim((string)($in['title'] ?? 'Teilnahmezertifikat')), 0, 255),
            'subtitle'            => mb_substr(trim((string)($in['subtitle'] ?? '')), 0, 255) ?: null,
            'description'         => trim((string)($in['description'] ?? '')) ?: null,
            'issuer_name'         => mb_substr(trim((string)($in['issuer_name'] ?? '')), 0, 255) ?: null,
            'issuer_title'        => mb_substr(trim((string)($in['issuer_title'] ?? '')), 0, 255) ?: null,
            'signature_url'       => mb_substr(trim((string)($in['signature_url'] ?? '')), 0, 500) ?: null,
            'logo_url'            => mb_substr(trim((string)($in['logo_url'] ?? '')), 0, 500) ?: null,
            'bg_color'            => $this->validHex($in['bg_color'] ?? '#ffffff', '#ffffff'),
            'accent_color'        => $this->validHex($in['accent_color'] ?? '#6366f1', '#6366f1'),
            'text_color'          => $this->validHex($in['text_color'] ?? '#1e293b', '#1e293b'),
            'require_all_videos'  => (int)(bool)($in['require_all_videos'] ?? true),
            'send_email'          => (int)(bool)($in['send_email'] ?? true),
        ];

        $existing = $this->db->queryOne("SELECT id FROM course_certificates WHERE course_id = ?", [$cid]);
        if ($existing) {
            $set = []; $vals = [];
            foreach ($fields as $k => $v) { $set[] = "$k = ?"; $vals[] = $v; }
            $vals[] = (int)$existing->id;
            $this->db->execute("UPDATE course_certificates SET " . implode(', ', $set) . " WHERE id = ?", $vals);
        } else {
            $cols = array_merge(['webapp_id', 'course_id'], array_keys($fields));
            $vals = array_merge([$wid, $cid], array_values($fields));
            $ph = implode(',', array_fill(0, count($cols), '?'));
            $this->db->insert("INSERT INTO course_certificates (" . implode(',', $cols) . ") VALUES ($ph)", $vals);
        }
        Response::success(null, 'Zertifikat-Einstellungen gespeichert');
    }

    // ───────────────────────────────────────────────────────────────
    // Member: Ausstellen oder existierendes Zertifikat laden
    // ───────────────────────────────────────────────────────────────
    public function issueForMember(array $params): void
    {
        $wid  = $this->wid();
        $uid  = $this->uid();
        $slug = trim((string)($params['slug'] ?? ''));

        $course = $this->db->queryOne(
            "SELECT id, title FROM courses WHERE webapp_id = ? AND slug = ? AND status = 'published'",
            [$wid, $slug]
        );
        if (!$course) { Response::error('Kurs nicht gefunden', 404); return; }

        $enrollment = $this->db->queryOne(
            "SELECT id FROM course_enrollments
             WHERE course_id = ? AND user_id = ? AND status = 'active'",
            [$course->id, $uid]
        );
        if (!$enrollment) { Response::error('Kein Zugriff', 403); return; }

        $cfg = $this->db->queryOne(
            "SELECT * FROM course_certificates WHERE course_id = ? AND enabled = 1",
            [$course->id]
        );
        if (!$cfg) { Response::error('Fuer diesen Kurs ist kein Zertifikat aktiviert', 422); return; }

        // Bedingung: alle Lektionen abgeschlossen
        if ((int)$cfg->require_all_videos === 1) {
            $tot = $this->db->queryOne("SELECT COUNT(*) AS n FROM course_videos WHERE course_id = ?", [$course->id]);
            $done = $this->db->queryOne(
                "SELECT COUNT(*) AS n FROM course_progress
                 WHERE user_id = ? AND course_id = ? AND completed = 1",
                [$uid, $course->id]
            );
            if ((int)$done->n < (int)$tot->n || (int)$tot->n === 0) {
                Response::error('Bitte erst alle Lektionen abschliessen', 422);
                return;
            }
        }

        // Schon ausgestellt?
        $existing = $this->db->queryOne(
            "SELECT id, certificate_number, issued_at FROM issued_certificates
             WHERE user_id = ? AND course_id = ?",
            [$uid, $course->id]
        );
        if ($existing) {
            Response::success([
                'certificate_number' => $existing->certificate_number,
                'issued_at'          => $existing->issued_at,
                'url'                => '/zertifikat/' . $existing->certificate_number,
                'already_issued'     => true,
            ]);
            return;
        }

        $user = $this->db->queryOne("SELECT id, name, first_name, last_name FROM users WHERE id = ?", [$uid]);
        $memberName = trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')) ?: ($user->name ?? 'Teilnehmer');

        $certNumber = $this->generateCertNumber();
        $this->db->insert(
            "INSERT INTO issued_certificates
                (webapp_id, course_id, user_id, certificate_id, certificate_number,
                 member_name, course_title, issued_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())",
            [$wid, (int)$course->id, $uid, (int)$cfg->id, $certNumber, $memberName, (string)$course->title]
        );

        Response::success([
            'certificate_number' => $certNumber,
            'url'                => '/zertifikat/' . $certNumber,
            'already_issued'     => false,
        ], 'Zertifikat ausgestellt');
    }

    // ───────────────────────────────────────────────────────────────
    // Public: HTML-View (printable)
    // ───────────────────────────────────────────────────────────────
    public function showHtml(array $params): void
    {
        $number = trim((string)($params['number'] ?? ''));
        if ($number === '') { $this->render404(); return; }

        $row = $this->db->queryOne(
            "SELECT ic.*, cc.title AS cert_title, cc.subtitle, cc.description AS cert_desc,
                    cc.issuer_name, cc.issuer_title, cc.signature_url, cc.logo_url,
                    cc.bg_color, cc.accent_color, cc.text_color
             FROM issued_certificates ic
             JOIN course_certificates cc ON cc.id = ic.certificate_id
             WHERE ic.certificate_number = ?",
            [$number]
        );
        if (!$row) { $this->render404(); return; }

        $this->renderCertificate($row);
    }

    // ───────────────────────────────────────────────────────────────
    // Rendering
    // ───────────────────────────────────────────────────────────────
    private function renderCertificate(object $r): void
    {
        $title = htmlspecialchars((string)($r->cert_title ?: 'Teilnahmezertifikat'));
        $subtitle = htmlspecialchars((string)($r->subtitle ?? ''));
        $desc = htmlspecialchars((string)($r->cert_desc ?? ''));
        $name = htmlspecialchars((string)$r->member_name);
        $courseTitle = htmlspecialchars((string)$r->course_title);
        $issuerName = htmlspecialchars((string)($r->issuer_name ?? ''));
        $issuerTitle = htmlspecialchars((string)($r->issuer_title ?? 'Coach'));
        $signature = $r->signature_url ? '<img src="' . htmlspecialchars($r->signature_url) . '" alt="" style="max-height:60px;margin-bottom:4px">' : '';
        $logo = $r->logo_url ? '<img src="' . htmlspecialchars($r->logo_url) . '" alt="" style="max-height:50px;margin-bottom:18px">' : '';
        $bg = $this->validHex($r->bg_color, '#ffffff');
        $accent = $this->validHex($r->accent_color, '#6366f1');
        $text = $this->validHex($r->text_color, '#1e293b');
        $date = date('d.m.Y', strtotime((string)$r->issued_at));
        $certNum = htmlspecialchars((string)$r->certificate_number);

        header('Content-Type: text/html; charset=utf-8');
        echo "<!DOCTYPE html>
<html lang='de'><head>
<meta charset='UTF-8'>
<meta name='viewport' content='width=device-width,initial-scale=1'>
<meta name='robots' content='noindex,nofollow'>
<title>Zertifikat - {$courseTitle}</title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:Georgia,'Times New Roman',serif;background:#f1f5f9;padding:20px;color:{$text}}
.toolbar{max-width:900px;margin:0 auto 16px;display:flex;justify-content:flex-end;gap:8px;flex-wrap:wrap}
.btn{background:#fff;border:1px solid #cbd5e1;color:#475569;padding:8px 14px;border-radius:8px;cursor:pointer;font-size:13px;font-weight:600;text-decoration:none;display:inline-flex;align-items:center;gap:6px}
.btn-primary{background:{$accent};color:#fff;border-color:{$accent}}
.cert{max-width:900px;margin:0 auto;background:{$bg};border:8px double {$accent};border-radius:6px;padding:60px 50px;text-align:center;box-shadow:0 10px 40px rgba(0,0,0,.08);min-height:600px;position:relative}
.cert::before,.cert::after{content:'';position:absolute;width:60px;height:60px;border:3px solid {$accent}}
.cert::before{top:18px;left:18px;border-right:none;border-bottom:none}
.cert::after{bottom:18px;right:18px;border-left:none;border-top:none}
.title{font-size:36px;font-weight:700;color:{$accent};letter-spacing:2px;text-transform:uppercase;margin-bottom:6px}
.subtitle{font-size:15px;color:#64748b;font-style:italic;margin-bottom:32px}
.recipient-label{font-size:13px;color:#94a3b8;text-transform:uppercase;letter-spacing:2px;margin-bottom:10px}
.recipient-name{font-size:42px;font-weight:400;color:{$text};font-family:'Brush Script MT',cursive;margin:0 0 32px;border-bottom:2px solid {$accent};display:inline-block;padding:0 30px 6px}
.course-label{font-size:15px;color:#64748b;margin-bottom:8px;line-height:1.5}
.course-name{font-size:22px;font-weight:700;color:{$text};margin-bottom:24px;padding:0 20px;line-height:1.3}
.cert-desc{font-size:14px;color:#64748b;max-width:640px;margin:0 auto 30px;line-height:1.6;font-style:italic}
.footer{display:flex;justify-content:space-between;align-items:flex-end;margin-top:40px;gap:30px;flex-wrap:wrap}
.col{flex:1;min-width:200px;text-align:center}
.sig-line{border-top:1.5px solid {$text};padding-top:6px;font-size:13px;color:#64748b}
.sig-line strong{display:block;font-size:14px;color:{$text};margin-bottom:1px}
.cert-num{position:absolute;bottom:14px;left:50%;transform:translateX(-50%);font-size:10px;color:#94a3b8;letter-spacing:1px}
@media print{
  body{background:#fff;padding:0}
  .toolbar{display:none}
  .cert{box-shadow:none;border-width:6px;page-break-inside:avoid;min-height:auto}
  @page{size:A4 landscape;margin:8mm}
}
@media (max-width:640px){
  .cert{padding:36px 22px}
  .title{font-size:24px;letter-spacing:1px}
  .recipient-name{font-size:30px;padding:0 16px 4px}
  .course-name{font-size:17px}
  .footer{flex-direction:column;gap:24px}
}
</style>
</head><body>
<div class='toolbar'>
  <a href='javascript:window.print()' class='btn btn-primary'>&#128424; Als PDF drucken</a>
  <a href='javascript:history.back()' class='btn'>&larr; Zurueck</a>
</div>
<div class='cert'>
  {$logo}
  <div class='title'>{$title}</div>
  " . ($subtitle !== '' ? "<div class='subtitle'>{$subtitle}</div>" : '') . "
  <div class='recipient-label'>Hiermit wird bescheinigt, dass</div>
  <div class='recipient-name'>{$name}</div>
  <div class='course-label'>erfolgreich den Kurs</div>
  <div class='course-name'>&laquo;{$courseTitle}&raquo;</div>
  " . ($desc !== '' ? "<div class='cert-desc'>{$desc}</div>" : '') . "
  <div class='footer'>
    <div class='col'>
      <div class='sig-line'><strong>{$date}</strong>Datum</div>
    </div>
    <div class='col'>
      {$signature}
      <div class='sig-line'><strong>" . ($issuerName ?: '&nbsp;') . "</strong>{$issuerTitle}</div>
    </div>
  </div>
  <div class='cert-num'>Zertifikat-Nr.: {$certNum}</div>
</div>
</body></html>";
    }

    private function render404(): void
    {
        http_response_code(404);
        header('Content-Type: text/html; charset=utf-8');
        echo "<!DOCTYPE html><html><head><meta charset='UTF-8'><title>Nicht gefunden</title></head>
<body style='font-family:sans-serif;text-align:center;padding:60px;color:#475569'>
<h1>Zertifikat nicht gefunden</h1>
<p>Die angegebene Zertifikatsnummer ist ungueltig.</p>
<a href='/' style='color:#6366f1'>&larr; Zur Startseite</a>
</body></html>";
    }

    // ───────────────────────────────────────────────────────────────
    // Helpers
    // ───────────────────────────────────────────────────────────────
    private function generateCertNumber(): string
    {
        for ($i = 0; $i < 5; $i++) {
            $num = 'GLU-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(4)));
            $exists = $this->db->queryOne("SELECT id FROM issued_certificates WHERE certificate_number = ?", [$num]);
            if (!$exists) return $num;
        }
        return 'GLU-' . date('YmdHis') . '-' . random_int(1000, 9999);
    }

    private function validHex(?string $color, string $fallback): string
    {
        $c = trim((string)$color);
        return preg_match('/^#[0-9a-fA-F]{6}$/', $c) ? $c : $fallback;
    }

    private function requireFeature(): void
    {
        if (!$this->features->hasPurchased($this->tid(), self::FEATURE_KEY)) {
            Response::error('Videokurs-Modul nicht aktiviert', 402);
            exit;
        }
    }

    private function ownsCourse(int $id, int $wid): bool
    {
        if ($id <= 0) return false;
        $r = $this->db->queryOne("SELECT id FROM courses WHERE id = ? AND webapp_id = ?", [$id, $wid]);
        return $r !== null;
    }

    private function wid(): int
    {
        $w = (int)($GLOBALS['webapp_id'] ?? 0);
        if ($w <= 0) { Response::error('Webapp-Kontext fehlt', 400); exit; }
        return $w;
    }

    private function tid(): int
    {
        $r = $this->db->queryOne("SELECT tenant_id FROM webapps WHERE id = ?", [$this->wid()]);
        $t = (int)($r->tenant_id ?? 0);
        if ($t <= 0) { Response::error('Tenant-Kontext fehlt', 400); exit; }
        return $t;
    }

    private function uid(): int
    {
        $u = $GLOBALS['auth_user'] ?? null;
        $id = (int)($u->id ?? $u->sub ?? 0);
        if ($id <= 0) { Response::error('Auth fehlt', 401); exit; }
        return $id;
    }
}
